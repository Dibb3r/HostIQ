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
// Totem Office Rent: check-in invito sempre ok (sede dall’invito); walk-in solo con sede tecnica.
$ready = $isBuilding || $branchReady;
$allowWalkIn = $branchReady;

$welcomeLead = accKioskWelcomeLead($branchId);
if ($isBuilding && function_exists('hqPartnerForGate')) {
    $bp = hqPartnerForGate($pdo, $gate);
    if ($bp) {
        $orName = function_exists('hqOrPartnerDisplayName')
            ? hqOrPartnerDisplayName($bp)
            : (string) ($bp['firm_name'] ?? 'building');
        $welcomeLead = 'Benvenuto in ' . $orName;
    }
}

accKioskStart($pdo, $gate, 'Check in', false, true);
$playlist = accKioskStageBegin($pdo, 'Check in', $gate);
?>
        <div class="stage-chip">
            <p class="stage-kicker">Check-in</p>
            <?php if ($ready): ?>
                <p class="stage-lead"><?php echo e($welcomeLead); ?></p>
                <p class="stage-sub">Seleziona una modalità di ingresso</p>
            <?php endif; ?>
        </div>
        <?php if (!$ready): ?>
            <p class="stage-banner is-err">Questo ingresso non ha una sede. Un amministratore deve assegnarla in Accoglienza → Ingressi.</p>
        <?php else: ?>
            <div class="welcome-cta-row stage-choice-row">
                <button type="button" class="welcome-cta welcome-cta-in stage-choice" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/scan.php?g=' . $token)); ?>">
                    <?php echo accIcon('qr'); ?>
                    <span class="stage-choice-copy">
                        <strong>Ho un invito</strong>
                        <small>Inquadra il QR ricevuto per email</small>
                    </span>
                </button>
                <?php if ($allowWalkIn): ?>
                <button type="button" class="welcome-cta welcome-cta-out stage-choice" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/walkin.php?g=' . $token)); ?>">
                    <span class="stage-choice-copy">
                        <strong>Non ho un invito</strong>
                        <small>Registrati e prendi un badge RFID</small>
                    </span>
                    <?php echo accIcon('in'); ?>
                </button>
                <?php endif; ?>
            </div>
            <?php if ($isBuilding && !$allowWalkIn): ?>
                <p class="hint" style="margin-top:12px;text-align:center">Sul totem building serve un invito QR dell’affittuario.</p>
            <?php endif; ?>
        <?php endif; ?>
        <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $token)); ?>">Torna allo schermo welcome</button>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
