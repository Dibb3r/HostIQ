<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

if (accIsPartner()) {
    accExitTenantConsole();
    accFlash('Sei tornato alla console partner.');
    accRedirect('partner/index.php');
}

hqRequirePlatform();
accExitTenantConsole();
accFlash('Sei tornato alla Platform Core-One.');
accRedirect('platform/index.php');
