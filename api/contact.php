<?php
/* Contact form, with at most one image. */

require __DIR__ . '/common.php';

const MSG = [
	'en' => [
		'date' => 'date', 'ticket' => 'ticket', 'id' => 'ID', 'type' => 'type',
		'email' => 'email', 'description' => 'description', 'images' => 'images', 'subject' => 'PhotoComplaint Contact',
	],
	'es' => [
		'date' => 'fecha', 'ticket' => 'ticket', 'id' => 'ID', 'type' => 'tipo',
		'email' => 'correo', 'description' => 'descripción', 'images' => 'imágenes', 'subject' => 'Contacto Fotodenuncia',
	],
];

guard_request('contact', 5);
$files = accepted_files(1, 5 * 1024 * 1024, false);

$t = MSG[language()];
$ticket = newticket();
date_default_timezone_set('Europe/Madrid');
$rows = [
	'<table width="100%" border="1" cellspacing="0" cellpadding="5" role="presentation" style="margin-bottom:1rem">',
	row($t['date'], date('d-m-Y H:i:s')),
	row($t['ticket'], $ticket),
	row($t['type'], htmlspecialchars(post_text('type'))),
	row($t['id'], htmlspecialchars(post_text('id'))),
	row($t['email'], htmlspecialchars(filter_var(post_text('email'), FILTER_SANITIZE_EMAIL))),
	row($t['description'], nl2br(htmlspecialchars(post_text('description')))),
];
if ($files) {
	$rows[] = files_row($t['images'], $files);
}
$rows[] = '</table>';

$status = send_to_team($t['subject'] . ' TK: ' . $ticket, implode("\n", $rows), 'Contacto Fotodenuncia / PhotoComplaint Contact', $files);
reply(['status' => $status, 'ticket' => $ticket]);
