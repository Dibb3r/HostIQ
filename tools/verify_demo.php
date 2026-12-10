<?php
require dirname(__DIR__) . '/db_connect.php';
echo 'companies=' . count(hqCompanies($pdo)) . PHP_EOL;
$demo = hqCompanyBySlug($pdo, 'demo');
$cid = (int) ($demo['id'] ?? 0);
echo 'demo_id=' . $cid . PHP_EOL;
echo 'people=' . count(hqPeople($pdo, $cid)) . PHP_EOL;
foreach (['employee', 'supplier', 'client', 'consultant'] as $c) {
    echo $c . '=' . count(hqPeople($pdo, $cid, $c)) . PHP_EOL;
}
echo 'platform=' . (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='platform'")->fetchColumn() . PHP_EOL;
echo 'company_admin=' . (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('company_admin','admin')")->fetchColumn() . PHP_EOL;
echo 'payments=' . count(hqCompanyPayments($pdo, $cid)) . PHP_EOL;
