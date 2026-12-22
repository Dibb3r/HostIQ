<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$orderId = (int) ($_GET['id'] ?? 0);
$order = $orderId > 0 ? hqBillingOrderById($pdo, $orderId) : null;
if (!$order || !hqQuotePdfCanAccess($pdo, $order)) {
    http_response_code(403);
    exit('Preventivo non disponibile.');
}

$path = hqQuotePdfAbsolutePath($order);
if ($path === '' || hqQuotePdfNeedsRebuild($path)) {
    $stored = hqQuotePdfStore($pdo, $orderId);
    $fresh = hqBillingOrderById($pdo, $orderId);
    if (is_array($fresh)) {
        $order = $fresh;
    }
    $rebuilt = hqQuotePdfAbsolutePath($order);
    if ($rebuilt !== '') {
        $path = $rebuilt;
    } elseif ($stored === '' && $path === '') {
        $path = '';
    }
}
if ($path === '') {
    http_response_code(404);
    exit('PDF non ancora emesso. Disponibile dopo l’offerta.');
}

$download = 'preventivo-' . $orderId . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $download . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . (string) filesize($path));
readfile($path);
exit;
