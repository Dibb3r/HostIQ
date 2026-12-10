<?php

declare(strict_types=1);

/**
 * Serve il logo cliente da uploads/brand (cartella non pubblica).
 */
require_once __DIR__ . '/db_connect.php';

$path = accCompanyLogoPath($pdo);
if ($path === '' || !is_file($path)) {
    $fallback = accProductMarkPath();
    if ($fallback === '' || !is_file($fallback)) {
        http_response_code(404);
        exit('Logo non trovato.');
    }
    $path = $fallback;
}

$mime = accCompanyLogoMime($path);
$mtime = (int) (@filemtime($path) ?: time());
$etag = '"' . hash_file('sha256', $path) . '"';

header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=86400');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');

$inm = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
if ($inm !== '' && trim($inm) === $etag) {
    http_response_code(304);
    exit;
}

readfile($path);
exit;
