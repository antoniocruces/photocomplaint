<?php
// Copy to config.local.php on the server (never versioned: this repository is public) and write the real addresses.
define('MAILFROM', 'sender@example.org');
define('MAILTO', [
	'index' => ['someone@example.org'],		// complaints (index.php)
	'contact' => ['someone@example.org'],	// contact form (contact.php)
]);
