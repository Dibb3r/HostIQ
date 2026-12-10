<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$sd = accSdPdo();
if ($sd) {
    accSyncFromSd($pdo, $sd);
}

$token = urlencode((string) $gate['token']);

accKioskStart($pdo, $gate, 'Benvenuto', false, true);
$playlist = accKioskStageBegin($pdo, 'Schermo di benvenuto');
?>
        <div class="welcome-cta-row">
            <button type="button" class="welcome-cta welcome-cta-in" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/menu.php?g=' . $token)); ?>">
                <?php echo accIcon('in'); ?>
                <span>Fai il check in</span>
            </button>
            <button type="button" class="welcome-cta welcome-cta-out" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/scan.php?g=' . $token . '&mode=out')); ?>">
                <span>Fai il check out</span>
                <?php echo accIcon('out'); ?>
            </button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
