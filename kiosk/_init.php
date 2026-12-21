<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/layout.php';

accKioskHeaders();

$gate = accGateByToken($pdo, (string) ($_REQUEST['g'] ?? ''));
if (!$gate) {
    http_response_code(403);
    exit('Questo tablet non è abbinato a un ingresso. Crea il collegamento da HostIQ → Sedi → Ingressi.');
}
$GLOBALS['hq_kiosk_gate'] = $gate;
