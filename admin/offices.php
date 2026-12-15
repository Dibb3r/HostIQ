<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequireTenantOps();

// Compat: le «Zone uffici» sono unificate in admin/zones.php
$q = [];
if (isset($_GET['new'])) {
    $q['new'] = '1';
}
$q['kind'] = 'office';
accRedirect('admin/zones.php?' . http_build_query($q));
