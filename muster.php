<?php

declare(strict_types=1);

/**
 * Foto punto di raccolta per sede — endpoint pubblico (Meta WhatsApp header image).
 * Query: ?b=<branch_id>&k=<assembly_photo_token>
 */
require_once __DIR__ . '/db_connect.php';

$branchId = (int) ($_GET['b'] ?? 0);
$key = trim((string) ($_GET['k'] ?? ''));
if ($branchId <= 0 || $key === '' || !preg_match('/^[a-f0-9]{32}$/i', $key)) {
    http_response_code(404);
    exit('Foto non trovata.');
}

$b = hqBranchById($pdo, $branchId);
if (!$b) {
    http_response_code(404);
    exit('Foto non trovata.');
}
$token = trim((string) ($b['assembly_photo_token'] ?? ''));
if ($token === '' || !hash_equals($token, $key)) {
    http_response_code(403);
    exit('Accesso negato.');
}

$path = hqBranchMusterPhotoPath($pdo, $branchId);
if ($path === '' || !is_file($path)) {
    http_response_code(404);
    exit('Foto non trovata.');
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = match ($ext) {
    'jpg', 'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    default => 'application/octet-stream',
};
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
