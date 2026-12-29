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
    || (function_exists('hqIsLoopback') && hqIsLoopback());
if (!$ok) {
    http_response_code(403);
    exit(__('kiosk.preview_local'));
}

$gate = [
    'token' => 'preview',
    'name' => __('kiosk.preview'),
    'sd_branch_id' => accDefaultBranchId(),
];

accKioskStart($pdo, $gate, __('kiosk.welcome'), false, true);
$playlist = accKioskStageBegin($pdo, __('kiosk.welcome_aria'));
?>
        <div class="welcome-cta-row">
            <button type="button" class="welcome-cta welcome-cta-in">
                <?php echo accIcon('in'); ?>
                <span><?php echo e(__('kiosk.checkin')); ?></span>
            </button>
            <button type="button" class="welcome-cta welcome-cta-out">
                <span><?php echo e(__('kiosk.checkout')); ?></span>
                <?php echo accIcon('out'); ?>
            </button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate, false);
