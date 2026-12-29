<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$out = (($_GET['mode'] ?? '') === 'out');
$token = urlencode((string) $gate['token']);
$cameraFacing = accGateCameraFacing($gate);
$back = $out
    ? accAppUrl('kiosk/index.php?g=' . $token)
    : accAppUrl('kiosk/menu.php?g=' . $token);

accKioskStart($pdo, $gate, __('kiosk.scan_title'), false, true);
$playlist = accKioskStageBegin($pdo, $out ? __('kiosk.checkout_title') : __('kiosk.checkin_title'));
?>
        <div class="stage-panel stage-scan">
            <header class="stage-scan-head">
                <p class="stage-kicker"><?php echo e($out ? __('kiosk.checkout_title') : __('kiosk.checkin_title')); ?></p>
                <h1 class="stage-title"><?php echo e(__('kiosk.scan_title')); ?></h1>
                <p class="stage-lead" id="scan-status"><?php echo e(__('kiosk.scan_starting')); ?></p>
            </header>

            <div class="reader stage-scan-reader">
                <div id="qr-reader"
                     data-gate="<?php echo e((string) $gate['token']); ?>"
                     data-mode="<?php echo $out ? 'out' : 'in'; ?>"
                     data-facing="<?php echo e($cameraFacing); ?>"></div>
            </div>

            <div class="stage-scan-manual">
                <label class="stage-scan-manual-label" for="scan-manual"><?php echo e(__('kiosk.scan_manual')); ?></label>
                <div class="stage-scan-manual-row">
                    <input id="scan-manual" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="<?php echo e(__('kiosk.scan_manual_ph')); ?>">
                    <button type="button" class="btn" id="scan-manual-go"><?php echo e(__('kiosk.scan_use')); ?></button>
                    <button type="button" class="btn" data-kiosk-nav="<?php echo e($back); ?>"><?php echo e(__('common.cancel')); ?></button>
                </div>
                <p class="hint" style="margin-top:8px"><?php echo e(__('kiosk.scan_hint')); ?></p>
            </div>
        </div>
<?php
accKioskStageEnd($playlist);
?>
<script src="<?php echo e(accAppUrl('js/vendor/html5-qrcode.min.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/vendor/html5-qrcode.min.js')); ?>" data-kiosk-page-script="1"></script>
<script src="<?php echo e(accAppUrl('js/scan.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/scan.js')); ?>" data-kiosk-page-script="1"></script>
<?php accKioskEnd($gate); ?>
