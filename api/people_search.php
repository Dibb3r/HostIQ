<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

header('Content-Type: application/json; charset=UTF-8');

if (!accUser()) {
    http_response_code(403);
    echo '[]';
    exit;
}
if (!accIsAdmin() && !accCan('badges') && !accCan('people') && !accCan('visits')) {
    http_response_code(403);
    echo '[]';
    exit;
}

$q = (string) ($_GET['q'] ?? '');
$category = (string) ($_GET['category'] ?? '');
$companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
$rows = function_exists('hqSearchPeople')
    ? hqSearchPeople($pdo, $q, $companyId, $category, 20)
    : [];
echo json_encode($rows, JSON_UNESCAPED_UNICODE);
