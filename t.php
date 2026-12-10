<?php

declare(strict_types=1);

/**
 * Landing corta per QR ingresso.
 * - Telefono / link: apre il pass ospite
 * - Totem (scanner): legge ?t= / ?b= dall'URL
 */
require_once __DIR__ . '/db_connect.php';

$visitToken = strtolower(trim((string) ($_GET['t'] ?? '')));
$badgeToken = strtolower(trim((string) ($_GET['b'] ?? '')));

if ($visitToken !== '' && accVisitByToken($pdo, $visitToken)) {
    header('Location: ' . accAppUrl('pass.php?t=' . rawurlencode($visitToken)), true, 302);
    exit;
}
if ($badgeToken !== '' && accBadgeByToken($pdo, $badgeToken)) {
    // Badge consulente: senza gate mostra istruzione via go.php (redirect pass-like)
    header('Location: ' . accAppUrl('kiosk/go.php?b=' . rawurlencode($badgeToken)), true, 302);
    exit;
}

http_response_code(404);
exit('QR non valido o scaduto.');
