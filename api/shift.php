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
$note = accWarehouseShiftNote($email);
$warn = $note !== '' && !str_contains($note, 'in turno');
echo json_encode(['note' => $note, 'warn' => $warn], JSON_UNESCAPED_UNICODE);
