<?php
/* Signed time token for the forms (anti-bot check in common.php). */

require __DIR__ . '/common.php';

header('Cache-Control: no-store');
reply(['token' => issue_token()]);
