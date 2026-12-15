<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$token = strtolower(trim((string) ($_GET['t'] ?? '')));
$badge = strtolower(trim((string) ($_GET['b'] ?? '')));
$payload = '';
if ($token !== '' && accVisitByToken($pdo, $token)) {
    $payload = accQrVisitPayload($token);
} elseif ($badge !== '' && accBadgeByToken($pdo, $badge)) {
    $payload = accQrBadgePayload($badge);
}
if ($payload === '') {
    http_response_code(404);
    exit;
}
$png = accQrPng($payload);
if ($png !== null) {
    header('Content-Type: image/png');
    header('Cache-Control: private, max-age=3600');
    echo $png;
    exit;
}
$svg = accQrSvg($payload);
if ($svg !== '') {
    header('Content-Type: image/svg+xml; charset=UTF-8');
    header('Cache-Control: private, max-age=3600');
    echo $svg;
    exit;
}
http_response_code(503);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Generazione QR non disponibile.';
