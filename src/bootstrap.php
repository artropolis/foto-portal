<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Vienna');

// Grundeinstellungen. Eine optionale config.php im Projektordner kann Werte überschreiben.
$config = [
    'data_dir'   => dirname(__DIR__) . '/data',
    'site_name'  => 'Arne Müseler',
    'homepage'   => 'https://arne-mueseler.com',
    'thumb_size' => 600,
    'large_size' => 2400,
];
if (is_file(dirname(__DIR__) . '/config.php')) {
    $config = array_merge($config, (array) require dirname(__DIR__) . '/config.php');
}
define('DATA_DIR', rtrim($config['data_dir'], '/'));
define('SITE_NAME', $config['site_name']);
define('HOMEPAGE', $config['homepage']);
define('THUMB_SIZE', (int) $config['thumb_size']);
define('LARGE_SIZE', (int) $config['large_size']);

foreach (['', '/originals', '/previews', '/tmp'] as $sub) {
    if (!is_dir(DATA_DIR . $sub)) {
        @mkdir(DATA_DIR . $sub, 0750, true);
    }
}
if (!is_file(DATA_DIR . '/.htaccess')) {
    @file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\n");
}

if (!is_file(DATA_DIR . '/backup_token')) {
    // Schlüssel für die automatische Sicherung; nur über SSH lesbar.
    @file_put_contents(DATA_DIR . '/backup_token', bin2hex(random_bytes(24)));
    @chmod(DATA_DIR . '/backup_token', 0600);
}

require __DIR__ . '/Db.php';
require __DIR__ . '/Raw.php';
require __DIR__ . '/Preview.php';
require __DIR__ . '/Zip.php';
require __DIR__ . '/helpers.php';

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('fp');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => $secure,
    'httponly' => true, 'samesite' => 'Lax',
]);
ini_set('session.gc_maxlifetime', '1209600');
session_start();
