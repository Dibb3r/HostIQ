<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$out = (($_GET['mode'] ?? '') === 'out');
$token = urlencode((string) $gate['token']);
$cameraFacing = accGateCameraFacing($gate);
$back = $out
    ? accAppUrl('kiosk/index.php?g=' . $token)
    : accAppUrl('kiosk/menu.php?g=' . $token);

accKioskStart($pdo, $gate, 'Inquadra il QR', false, true);
$playlist = accKioskStageBegin($pdo, $out ? 'Uscita' : 'Check-in');
?>
        <div class="stage-panel stage-scan">
            <header class="stage-scan-head">
                <p class="stage-kicker"><?php echo $out ? 'Uscita' : 'Check-in'; ?></p>
                <h1 class="stage-title">Inquadra il QR</h1>
                <p class="stage-lead" id="scan-status">Tocca «Attiva fotocamera» per inquadrare il QR.</p>
            </header>

            <div class="reader stage-scan-reader">
                <div id="qr-reader"
                     data-gate="<?php echo e((string) $gate['token']); ?>"
                     data-mode="<?php echo $out ? 'out' : 'in'; ?>"
                     data-facing="<?php echo e($cameraFacing); ?>"></div>
            </div>
            <button type="button" class="btn btn-primary stage-scan-camera-btn" id="scan-camera-go">Attiva fotocamera</button>

            <div class="stage-scan-manual">
                <label class="stage-scan-manual-label" for="scan-manual">Oppure codice RFID / invito / link pass</label>
                <div class="stage-scan-manual-row">
                    <input id="scan-manual" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Es. DEMOE62879, H4K2M9QX o link pass">
                    <button type="button" class="btn" id="scan-manual-go">Usa</button>
                    <button type="button" class="btn" data-kiosk-nav="<?php echo e($back); ?>">Annulla</button>
                </div>
                <p class="hint" style="margin-top:8px">Digita il codice stampato sul badge RFID, il codice invito della mail, oppure il link del pass.</p>
            </div>
        </div>
<?php
accKioskStageEnd($playlist);
?>
<script src="<?php echo e(accAppUrl('js/vendor/html5-qrcode.min.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/vendor/html5-qrcode.min.js')); ?>" data-kiosk-page-script="1"></script>
<script src="<?php echo e(accAppUrl('js/scan.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/scan.js')); ?>" data-kiosk-page-script="1"></script>
<?php accKioskEnd($gate); ?>
