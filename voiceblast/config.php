<?php
define('ASTERISK_HOST', 'localhost');
define('ASTERISK_PORT', 5038);
define('ASTERISK_USER', 'sendcron');
define('ASTERISK_PASS', '1234');

define('DB_HOST', 'localhost');
define('DB_NAME', 'asterisk');
define('DB_USER', 'cron');
define('DB_PASS', '1234');

// USE THE EXISTING PUBLIC DIRECTORY
define('UPLOAD_DIR', '/srv/www/htdocs/ZhdVvjVEFjrrg0DoTdrWKnw4SVhVqVew/');
define('MAX_FILE_SIZE', 50 * 1024 * 1024);
define('ALLOWED_EXTENSIONS', ['wav', 'mp3', 'gsm', 'alaw', 'ulaw']);

// Base URL for accessing files
define('BASE_URL', 'https://' . ($_SERVER['HTTP_HOST'] ?? '43.231.78.149') . '/ZhdVvjVEFjrrg0DoTdrWKnw4SVhVqVew/');

ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json');
?>
