<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$branchId = (int) ($gate['sd_branch_id'] ?? 0);
$token = urlencode((string) $gate['token']);
$isBuilding = function_exists('hqGateIsBuildingTotem') && hqGateIsBuildingTotem($gate);
if ($isBuilding && $branchId <= 0 && function_exists('hqOrSyncBuildingGateBranches')) {
    $pid = (int) ($gate['partner_id'] ?? 0);
    if ($pid > 0) {
        hqOrSyncBuildingGateBranches($pdo, $pid);
        $gate = accGateByToken($pdo, (string) $gate['token']) ?: $gate;
        $GLOBALS['hq_kiosk_gate'] = $gate;
        $branchId = (int) ($gate['sd_branch_id'] ?? 0);
    }
}
$branchReady = $branchId > 0 && accIsKnownBranch($branchId);
$liveEvent = function_exists('hqEventLiveForGate') ? hqEventLiveForGate($pdo, $gate) : null;
$eventTitle = $liveEvent ? trim((string) ($liveEvent['name'] ?? '')) : '';
$ready = $isBuilding || $branchReady || $liveEvent !== null;
$allowWalkIn = !$isBuilding && $branchReady && $liveEvent === null;

$welcomeLead = accKioskWelcomeLead($branchId);
if ($isBuilding && function_exists('hqPartnerForGate')) {
    $bp = hqPartnerForGate($pdo, $gate);
    if ($bp) {
        $orName = function_exists('hqOrPartnerDisplayName')
            ? hqOrPartnerDisplayName($bp)
            : (string) ($bp['firm_name'] ?? 'building');
        $welcomeLead = __('kiosk.welcome_in', ['company' => $orName]);
    }
}
if ($eventTitle !== '') {
    $welcomeLead = $eventTitle;
}

accKioskStart($pdo, $gate, __('kiosk.checkin_title'), false, true);
$playlist = accKioskStageBegin($pdo, __('kiosk.checkin_title'), $gate);
?>
        <div class="stage-chip">
            <p class="stage-kicker"><?php echo e($liveEvent ? __('kiosk.event') : __('kiosk.checkin_title')); ?></p>
            <?php if ($ready): ?>
                <p class="stage-lead"><?php echo e($welcomeLead); ?></p>
                <p class="stage-sub"><?php echo e($liveEvent ? __('kiosk.event_invite_only') : __('kiosk.choose_mode')); ?></p>
            <?php endif; ?>
        </div>
        <?php if (!$ready): ?>
            <p class="stage-banner is-err"><?php echo e(__('kiosk.gate_no_site')); ?></p>
        <?php else: ?>
            <div class="welcome-cta-row stage-choice-row">
                <button type="button" class="welcome-cta welcome-cta-in stage-choice" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/scan.php?g=' . $token)); ?>">
                    <?php echo accIcon('qr'); ?>
                    <span class="stage-choice-copy">
                        <strong><?php echo e(__('kiosk.have_invite')); ?></strong>
                        <small><?php echo e($liveEvent ? __('kiosk.have_invite_event') : __('kiosk.have_invite_hint')); ?></small>
                    </span>
                </button>
                <?php if ($allowWalkIn): ?>
                <button type="button" class="welcome-cta welcome-cta-out stage-choice" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/walkin.php?g=' . $token)); ?>">
                    <span class="stage-choice-copy">
                        <strong><?php echo e(__('kiosk.no_invite')); ?></strong>
                        <small><?php echo e(__('kiosk.no_invite_hint')); ?></small>
                    </span>
                    <?php echo accIcon('in'); ?>
                </button>
                <?php elseif ($liveEvent): ?>
                <p class="hint" style="margin-top:4px;text-align:center;max-width:28rem"><?php echo e(__('kiosk.event_only_invite')); ?></p>
                <?php elseif ($isBuilding): ?>
                <p class="hint" style="margin-top:4px;text-align:center;max-width:28rem"><?php echo e(__('kiosk.or_reception')); ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $token)); ?>"><?php echo e(__('kiosk.back_welcome')); ?></button>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
