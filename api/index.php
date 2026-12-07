<?php
/* Complaint with images: sends the report and the images to the team. */

require __DIR__ . '/common.php';

const MSG = [
	'en' => [
		'date' => 'date', 'ticket' => 'ticket', 'location' => 'location', 'coordinates' => 'coordinates',
		'email' => 'email', 'description' => 'description', 'images' => 'images', 'subject' => 'PhotoComplaint Report',
	],
	'es' => [
		'date' => 'fecha', 'ticket' => 'ID', 'location' => 'ubicación', 'coordinates' => 'coordenadas',
		'email' => 'correo', 'description' => 'descripción', 'images' => 'imágenes', 'subject' => 'Informe Fotodenuncia',
	],
];

guard_request('index', 5);
$files = accepted_files(5, 10 * 1024 * 1024, true);

$t = MSG[language()];
$ticket = newticket();
date_default_timezone_set('Europe/Madrid');
$html = implode("\n", [
	'<table width="100%" border="1" cellspacing="0" cellpadding="5" role="presentation" style="margin-bottom:1rem">',
	row($t['date'], date('d-m-Y H:i:s')),
	row($t['ticket'], $ticket),
	row($t['email'], htmlspecialchars(filter_var(post_text('email'), FILTER_SANITIZE_EMAIL))),
	row($t['location'], htmlspecialchars(post_text('location'))),
	row($t['coordinates'], htmlspecialchars(post_text('coordinates'))),
	row($t['description'], nl2br(htmlspecialchars(post_text('description')))),
	files_row($t['images'], $files),
	'</table>',
]);

$status = send_to_team($t['subject'] . ' TK: ' . $ticket, $html, 'Fotodenuncia / PhotoComplaint', $files);
reply(['status' => $status, 'ticket' => $ticket, 'files' => array_column($files, 'name')]);
