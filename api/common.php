<?php
/*
 * Shared code of the two endpoints (index.php: complaints; contact.php: contact form).
 * Security review, December 2026: no errors shown to visitors, only images accepted (checked by content),
 * limits enforced in code, per-IP rate limit, escaped and safe attachment names, random tickets.
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Sender and recipients live outside the repository (this repository is public): api/config.local.php must define
// MAILFROM (address) and MAILTO (['index' => [addresses], 'contact' => [addresses]]).
if (is_file(__DIR__ . '/config.local.php')) {
	require __DIR__ . '/config.local.php';
}
define('LANGUAGES', ['es', 'en']);
define('IMAGE_TYPES', [
	'image/jpeg' => 'jpg',
	'image/png' => 'png',
	'image/webp' => 'webp',
	'image/heic' => 'heic',
	'image/heif' => 'heif',
]);
define('RATE_WINDOW', 3600);

function reply($payload, $code = 200) {
	http_response_code($code);
	header('Content-Type: application/json');
	echo json_encode($payload);
	exit();
}

// The front end shows its error message whenever no element of "status" is true.
function fail($reason, $code) {
	error_log('photocomplaint: ' . $reason);
	reply(['status' => [false], 'error' => $reason], $code);
}

function guard_request($endpoint, $max_per_hour) {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		fail('method not allowed', 405);
	}
	if (!defined('MAILFROM') || !defined('MAILTO') || empty(MAILTO[$endpoint])) {
		fail('sender or recipients not configured (api/config.local.php)', 500);
	}
	define('RECIPIENTS', MAILTO[$endpoint]);
	rate_limit($endpoint, $max_per_hour);
}

function language() {
	$language = isset($_POST['language']) ? (string) $_POST['language'] : 'es';
	return in_array($language, LANGUAGES, true) ? $language : 'es';
}

function post_text($name) {
	return isset($_POST[$name]) ? trim((string) $_POST[$name]) : '';
}

function rate_limit($endpoint, $max_per_hour) {
	$dir = sys_get_temp_dir() . '/photocomplaint-rate';
	if (!is_dir($dir)) {
		@mkdir($dir, 0700, true);
	}
	$file = $dir . '/' . hash('sha256', $endpoint . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
	$handle = @fopen($file, 'c+');
	if (!$handle) {
		return;
	}
	flock($handle, LOCK_EX);
	$now = time();
	$recent = array_filter(
		array_map('intval', explode("\n", stream_get_contents($handle))),
		function ($t) use ($now) { return $t > $now - RATE_WINDOW; }
	);
	if (count($recent) >= $max_per_hour) {
		flock($handle, LOCK_UN);
		fclose($handle);
		fail('too many requests', 429);
	}
	$recent[] = $now;
	ftruncate($handle, 0);
	rewind($handle);
	fwrite($handle, implode("\n", $recent));
	flock($handle, LOCK_UN);
	fclose($handle);
}

/*
 * Uploaded files, validated: at most $max_files, each up to $max_bytes, all of them images by content.
 * Returns [['path' => tmp path, 'name' => safe name for the mail, 'original' => name as sent], ...].
 */
function accepted_files($max_files, $max_bytes, $required) {
	$files = [];
	if (!empty($_FILES['files']['name'])) {
		$names = (array) $_FILES['files']['name'];
		$paths = (array) $_FILES['files']['tmp_name'];
		$errors = (array) $_FILES['files']['error'];
		$sizes = (array) $_FILES['files']['size'];
		$finfo = new finfo(FILEINFO_MIME_TYPE);
		foreach ($names as $i => $original) {
			if ($errors[$i] === UPLOAD_ERR_NO_FILE) {
				continue;
			}
			if ($errors[$i] !== UPLOAD_ERR_OK || !is_uploaded_file($paths[$i])) {
				fail('upload error', 400);
			}
			if ($sizes[$i] > $max_bytes || filesize($paths[$i]) > $max_bytes) {
				fail('file too large', 413);
			}
			$type = $finfo->file($paths[$i]);
			if (!isset(IMAGE_TYPES[$type])) {
				fail('file type not accepted: ' . $type, 415);
			}
			$files[] = [
				'path' => $paths[$i],
				'name' => sprintf('image-%d.%s', count($files) + 1, IMAGE_TYPES[$type]),
				'original' => (string) $original,
			];
		}
	}
	if (count($files) > $max_files) {
		fail('too many files', 413);
	}
	if ($required && !$files) {
		fail('no image', 400);
	}
	return $files;
}

function newticket() {
	return bin2hex(random_bytes(5));
}

function row($label, $value_html) {
	return '<tr><td>' . htmlspecialchars($label) . '</td><td>' . $value_html . '</td></tr>';
}

function files_row($label, $files) {
	$names = array_map(function ($f) {
		return htmlspecialchars($f['name'] . ' (' . $f['original'] . ')');
	}, $files);
	return row($label . ' [' . count($files) . ']', implode(', ', $names));
}

/* Mail with attachments. Every name in the MIME headers is the safe one built in accepted_files(). */
function multi_attach_mail($to, $subject, $message, $sender_name, $files) {
	$boundary = '==Multipart_Boundary_x' . bin2hex(random_bytes(8)) . 'x';
	$headers = 'From: ' . $sender_name . ' <' . MAILFROM . '>'
		. "\nMIME-Version: 1.0\nContent-Type: multipart/mixed;\n boundary=\"{$boundary}\"";
	$body = "--{$boundary}\nContent-Type: text/html; charset=\"UTF-8\"\nContent-Transfer-Encoding: 8bit\n\n" . $message . "\n\n";
	foreach ($files as $file) {
		$data = chunk_split(base64_encode(file_get_contents($file['path'])));
		$body .= "--{$boundary}\n"
			. "Content-Type: application/octet-stream; name=\"{$file['name']}\"\n"
			. "Content-Disposition: attachment; filename=\"{$file['name']}\"\n"
			. "Content-Transfer-Encoding: base64\n\n" . $data . "\n\n";
	}
	$body .= "--{$boundary}--";
	$subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
	return mail($to, $subject, $body, $headers, '-f' . MAILFROM);
}

function send_to_team($subject, $html, $sender_name, $files) {
	$status = [];
	foreach (RECIPIENTS as $address) {
		$status[] = multi_attach_mail($address, $subject, $html, $sender_name, $files);
	}
	return $status;
}
