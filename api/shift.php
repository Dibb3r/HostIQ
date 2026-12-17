<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

header('Content-Type: application/json; charset=UTF-8');

$gate = accGateByToken($pdo, (string) ($_GET['g'] ?? ''));
if (!accUser() && !$gate) {
    http_response_code(403);
    echo '{}';
    exit;
}
$email = strtolower(trim((string) ($_GET['email'] ?? '')));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['note' => '', 'warn' => false], JSON_UNESCAPED_UNICODE);
    exit;
}
// Rate limit già su db_connect; qui evita enumerazione massiva per IP+email.
$rlKey = 'shift:' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . ':' . $email;
if (!prascoRateLimit($rlKey, 20, 60)) {
    http_response_code(429);
    echo json_encode(['note' => '', 'warn' => false, 'error' => 'Troppe richieste'], JSON_UNESCAPED_UNICODE);
    exit;
}
$note = accWarehouseShiftNote($email);
$warn = $note !== '' && !str_contains($note, 'in turno');
echo json_encode(['note' => $note, 'warn' => $warn], JSON_UNESCAPED_UNICODE);
