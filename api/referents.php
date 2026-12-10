<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

header('Content-Type: application/json; charset=UTF-8');

$gate = accGateByToken($pdo, (string) ($_GET['g'] ?? ''));
if (!accUser() && !$gate) {
    http_response_code(403);
    echo '[]';
    exit;
}
$branchId = (int) ($gate['sd_branch_id'] ?? 0);
$rows = accSearchReferents((string) ($_GET['q'] ?? ''), $branchId);
$out = [];
foreach ($rows as $row) {
    $out[] = [
        'id' => (int) $row['id'],
        'formazione_id' => (int) $row['formazione_id'],
        'name' => (string) $row['name'],
        'email' => (string) $row['email'],
        'hint' => (string) $row['hint'],
    ];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
