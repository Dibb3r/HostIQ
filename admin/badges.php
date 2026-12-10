<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

$qs = [];
if (!empty($_GET['edit'])) {
    // Vecchia schermata consulenti → anagrafica unica Badge
    $qs['kind'] = 'consultant';
}
$target = 'admin/rfid_badges.php' . ($qs ? ('?' . http_build_query($qs)) : '');
accRedirect($target);
