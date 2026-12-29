<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$sd = accSdPdo();
if ($sd) {
    accSyncFromSd($pdo, $sd);
}

$token = urlencode((string) $gate['token']);

$buildingPartner = (function_exists('hqGateIsBuildingTotem') && hqGateIsBuildingTotem($gate) && function_exists('hqPartnerForGate'))
    ? hqPartnerForGate($pdo, $gate)
    : null;
$idleBrand = $buildingPartner && function_exists('hqOrPartnerDisplayName')
    ? hqOrPartnerDisplayName($buildingPartner)
    : '';
$liveEvent = function_exists('hqEventLiveForGate') ? hqEventLiveForGate($pdo, $gate) : null;
$eventTitle = $liveEvent ? trim((string) ($liveEvent['name'] ?? '')) : '';

accKioskStart($pdo, $gate, __('kiosk.welcome'), false, true);
$playlist = accKioskStageBegin($pdo, __('kiosk.welcome_aria'), $gate);
?>
        <?php if ($idleBrand !== ''): ?>
            <p class="stage-kicker welcome-or-brand"><?php echo e($idleBrand); ?></p>
        <?php endif; ?>
        <?php if ($eventTitle !== ''): ?>
            <p class="stage-kicker welcome-event-title"><?php echo e($eventTitle); ?></p>
        <?php endif; ?>
        <div class="welcome-cta-row">
            <button type="button" class="welcome-cta welcome-cta-in" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/menu.php?g=' . $token)); ?>">
                <?php echo accIcon('in'); ?>
                <span><?php echo e(__('kiosk.checkin')); ?></span>
            </button>
            <button type="button" class="welcome-cta welcome-cta-out" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/scan.php?g=' . $token . '&mode=out')); ?>">
                <span><?php echo e(__('kiosk.checkout')); ?></span>
                <?php echo accIcon('out'); ?>
            </button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
