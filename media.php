<?php

declare(strict_types=1);

/**
 * Servizio media kiosk con Range requests (video grandi senza bloccare la pagina).
 * Bootstrap leggero: niente migrate schema a ogni chunk.
 */
require_once __DIR__ . '/includes/security/bootstrap.php';
require_once __DIR__ . '/includes/config_load.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/directory.php';
require_once __DIR__ . '/includes/kiosk_media.php';

if (session_status() === PHP_SESSION_NONE) {
    hqSecureSession('HOSTIQSESSID', '/');
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

try {
    $pdo = new PDO(
        'mysql:host=' . accCfg('DB_HOST', 'db') . ';dbname=' . accCfg('DB_NAME', 'hostiq') . ';charset=utf8mb4',
        accCfg('DB_USER', 'hostiq'),
        accCfg('DB_PASS', accCfg('DB_PASSWORD', '')),
        accPdoOptions()
    );
} catch (Throwable $e) {
    http_response_code(503);
    exit('Media non disponibile.');
}

$GLOBALS['pdo'] = $pdo;
require_once __DIR__ . '/includes/tenant.php';

$id = (int) ($_GET['id'] ?? 0);
$activeOnly = !accIsAdmin() && !accCan('media');
$row = accKioskMediaById($pdo, $id, false);
if (!$row || !accKioskMediaCanAccess($pdo, $row, $activeOnly)) {
    http_response_code(404);
    exit('Media non trovato.');
}
$path = accKioskMediaPath($row);
if ($path === '' || !is_file($path)) {
    http_response_code(404);
    exit('File non trovato.');
}

$mime = (string) ($row['mime'] ?: 'application/octet-stream');
$size = (int) (filesize($path) ?: 0);
if ($size < 0) {
    $size = 0;
}

@ini_set('zlib.output_compression', '0');
@ini_set('max_execution_time', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
header('Connection: close');

$start = 0;
$end = max(0, $size - 1);
$httpRange = $_SERVER['HTTP_RANGE'] ?? '';

if (is_string($httpRange) && preg_match('/bytes=(\d*)-(\d*)/', $httpRange, $m)) {
    if ($m[1] !== '') {
        $start = (int) $m[1];
    }
    if ($m[2] !== '') {
        $end = (int) $m[2];
    }
    if ($end >= $size) {
        $end = $size - 1;
    }
    if ($start > $end || $start >= $size || $size === 0) {
        http_response_code(416);
        header("Content-Range: bytes */{$size}");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes {$start}-{$end}/{$size}");
} else {
    http_response_code(200);
}

$length = $size > 0 ? ($end - $start + 1) : 0;
header('Content-Length: ' . $length);

if ($length <= 0) {
    exit;
}

$fp = fopen($path, 'rb');
if ($fp === false) {
    http_response_code(500);
    exit('Lettura file non riuscita.');
}
if ($start > 0) {
    fseek($fp, $start);
}

$sent = 0;
$chunk = 8192 * 16; // 128 KB
while (!feof($fp) && $sent < $length) {
    $read = (int) min($chunk, $length - $sent);
    $buf = fread($fp, $read);
    if ($buf === false || $buf === '') {
        break;
    }
    echo $buf;
    $sent += strlen($buf);
    flush();
}
fclose($fp);
exit;
