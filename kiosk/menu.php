<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$branchId = (int) ($gate['sd_branch_id'] ?? 0);
$token = urlencode((string) $gate['token']);
$ready = $branchId > 0 && accIsKnownBranch($branchId);

accKioskStart($pdo, $gate, 'Check in', false, true);
$playlist = accKioskStageBegin($pdo, 'Check in');
?>
        <div class="stage-chip">
            <p class="stage-kicker">Check-in</p>
            <?php if ($ready): ?>
                <p class="stage-lead"><?php echo e(accKioskWelcomeLead($branchId)); ?></p>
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
                <button type="button" class="welcome-cta welcome-cta-out stage-choice" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/walkin.php?g=' . $token)); ?>">
                    <span class="stage-choice-copy">
                        <strong>Non ho un invito</strong>
                        <small>Registrati e prendi un badge RFID</small>
                    </span>
                    <?php echo accIcon('in'); ?>
                </button>
            </div>
        <?php endif; ?>
        <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $token)); ?>">Torna allo schermo welcome</button>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
