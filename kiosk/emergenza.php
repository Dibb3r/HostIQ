<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$branchId = (int) ($gate['sd_branch_id'] ?? 0);
$api = accAppUrl('api/emergency.php');
$jsV = (string) (@filemtime(dirname(__DIR__) . '/js/emergency-board.js') ?: time());

accKioskStart($pdo, $gate, __('kiosk.emergency'), true);
echo hqJsI18nScript(function_exists('hqEmergencyJsI18nKeys') ? hqEmergencyJsI18nKeys() : []);
?>
<div
    id="emergency-board"
    class="em-kiosk-board"
    data-api="<?php echo e($api); ?>"
    data-branch="<?php echo (int) $branchId; ?>"
    data-csrf="<?php echo e(accCsrf()); ?>"
    data-gate="<?php echo e((string) $gate['token']); ?>"
    data-operate="1"
>
    <p class="em-kicker"><?php echo e(__('js.em.loading')); ?></p>
    <h1><?php echo e(__('kiosk.emergency')); ?></h1>
</div>
<p class="no-print" style="margin-top:18px">
    <button type="button" class="btn" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . urlencode((string) $gate['token']))); ?>"><?php echo e(__('kiosk.back_gate')); ?></button>
</p>
<script src="<?php echo e(accAppUrl('js/emergency-board.js')); ?>?v=<?php echo e($jsV); ?>" defer></script>
<?php
accKioskEnd($gate, false);
