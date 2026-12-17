<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

hqRequireCompanyAdmin();
hqRequireTenantOps();

$personId = (int) ($_GET['id'] ?? 0);
$companyId = accWorkingCompanyId();
if ($personId <= 0) {
    http_response_code(400);
    exit('Persona mancante.');
}

$res = accExportPersonData($pdo, $personId, $companyId > 0 ? $companyId : 0);
if (empty($res['ok'])) {
    http_response_code(404);
    exit((string) ($res['error'] ?? 'Export non disponibile.'));
}

accAudit($pdo, 'export.person_dsar', 'person', $personId, [
    'company_id' => $companyId,
    'format' => 'json',
]);

$payload = $res['payload'] ?? [];
$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false) {
    http_response_code(500);
    exit('Serializzazione non riuscita.');
}

$stamp = date('Y-m-d_H-i');
header('Content-Type: application/json; charset=UTF-8');
header('Content-Disposition: attachment; filename="hostiq_dsar_person_' . $personId . '_' . $stamp . '.json"');
header('X-Content-Type-Options: nosniff');
echo $json;
exit;
