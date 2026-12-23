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
$obscure = (bool) $gate;
$out = [];
foreach ($rows as $row) {
    $email = (string) $row['email'];
    $phone = (string) ($row['phone'] ?? '');
    $out[] = [
        'id' => (int) $row['id'],
        'formazione_id' => (int) $row['formazione_id'],
        'name' => (string) $row['name'],
        'email' => $obscure ? hqMaskEmail($email) : $email,
        'phone' => $obscure ? hqMaskPhone($phone) : $phone,
        'hint' => (string) $row['hint'],
    ];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
