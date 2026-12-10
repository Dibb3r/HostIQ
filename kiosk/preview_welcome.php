<?php

declare(strict_types=1);

/**
 * Anteprima locale dello schermo welcome (solo loopback).
 * Non usare in produzione.
 */
require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$ok = in_array($ip, ['127.0.0.1', '::1'], true)
    || (function_exists('prascoIsLoopback') && prascoIsLoopback());
if (!$ok) {
    http_response_code(403);
    exit('Solo anteprima locale.');
}

$gate = [
    'token' => 'preview',
    'name' => 'Anteprima',
    'sd_branch_id' => accDefaultBranchId(),
];

accKioskStart($pdo, $gate, 'Benvenuto', false, true);
$playlist = accKioskStageBegin($pdo, 'Schermo di benvenuto');
?>
        <div class="welcome-cta-row">
            <button type="button" class="welcome-cta welcome-cta-in">
                <?php echo accIcon('in'); ?>
                <span>Fai il check in</span>
            </button>
            <button type="button" class="welcome-cta welcome-cta-out">
                <span>Fai il check out</span>
                <?php echo accIcon('out'); ?>
            </button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate, false);
