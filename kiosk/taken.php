<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$visit = accVisitByToken($pdo, (string) ($_GET['t'] ?? ''));
if (!$visit || ($visit['status'] ?? '') !== 'in') {
    http_response_code(404);
    exit(__('kiosk.entry_missing'));
}
if (function_exists('hqKioskApplyVisitLocale')) {
    hqKioskApplyVisitLocale($pdo, $visit);
}
$tenantCid = function_exists('hqTenantCompanyIdFromVisit') ? hqTenantCompanyIdFromVisit($pdo, $visit) : 0;
if ($tenantCid > 0) {
    $GLOBALS['hq_kiosk_tenant_company_id'] = $tenantCid;
}
$number = trim((string) ($visit['badge_code'] ?? ''));
if ($number === '' && !empty($visit['rfid_badge_id'])) {
    $rfid = accRfidBadgeById($pdo, (int) $visit['rfid_badge_id']);
    $number = $rfid ? (string) (int) $rfid['badge_number'] : '';
}
$g = urlencode((string) $gate['token']);
$tenantName = '';
if ($tenantCid > 0 && function_exists('hqCompanyById')) {
    $tenantName = (string) (hqCompanyById($pdo, $tenantCid)['name'] ?? '');
}

accKioskStart($pdo, $gate, __('kiosk.badge_assigned'), false, true, $tenantCid > 0 ? $tenantCid : null);
$playlist = accKioskStageBegin($pdo, __('kiosk.badge_assigned'), $gate);
?>
        <div class="stage-panel">
            <?php if ($tenantCid > 0): ?>
                <div class="stage-tenant-brand" aria-label="<?php echo e(__('kiosk.host_company')); ?>">
                    <?php echo accBrandMarkHtml($pdo, 'brand-mark stage-tenant-mark', $tenantCid); ?>
                    <?php if ($tenantName !== ''): ?>
                        <p class="stage-kicker"><?php echo e($tenantName); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <p class="stage-kicker"><?php echo e(__('kiosk.entry_ok')); ?></p>
            <h1 class="stage-title"><?php echo e((string) $visit['visitor_name']); ?></h1>
            <p class="stage-lead"><?php echo e(__('kiosk.wait_host')); ?></p>
            <?php if ($number !== ''): ?>
                <p class="stage-lead"><?php echo e(__('kiosk.take_badge')); ?></p>
                <p style="font-size:clamp(3.5rem,12vw,6rem);font-weight:700;margin:8px 0 18px;letter-spacing:.04em">
                    <?php echo e(__('kiosk.badge_n', ['n' => $number])); ?>
                </p>
                <p class="hint"><?php echo e(__('kiosk.return_badge')); ?></p>
            <?php else: ?>
                <p class="hint"><?php echo e(__('kiosk.ask_reception_badge')); ?></p>
            <?php endif; ?>
            <button type="button" class="welcome-cta welcome-cta-in stage-cta-single" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $g)); ?>">
                <?php echo accIcon('in'); ?><span><?php echo e(__('kiosk.done')); ?></span>
            </button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
