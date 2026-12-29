<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$visit = accVisitByToken($pdo, (string) ($_REQUEST['t'] ?? ''));
if (!$visit) {
    http_response_code(404);
    exit(__('kiosk.invite_missing'));
}
if (function_exists('hqKioskApplyVisitLocale')) {
    hqKioskApplyVisitLocale($pdo, $visit);
}
$tenantCid = function_exists('hqTenantCompanyIdFromVisit') ? hqTenantCompanyIdFromVisit($pdo, $visit) : 0;
if ($tenantCid > 0) {
    $GLOBALS['hq_kiosk_tenant_company_id'] = $tenantCid;
}
$error = '';
$warning = accVisitWindowWarning($visit);
$invitoGateId = (int) ($gate['id'] ?? 0);
$invitoBranchId = (int) ($gate['sd_branch_id'] ?? $visit['sd_branch_id'] ?? 0);
$nextBadge = accRfidNextAvailable($pdo, $tenantCid, $invitoGateId, $invitoBranchId);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = accCheckInInvite($pdo, $visit, $gate, $_POST);
    if (!empty($result['ok']) && !empty($result['visit'])) {
        header('Location: ' . accAppUrl(
            'kiosk/taken.php?g=' . urlencode((string) $gate['token'])
            . '&t=' . urlencode((string) $result['visit']['token'])
        ));
        exit;
    }
    $error = (string) ($result['error'] ?? __('kiosk.checkin_failed'));
    $nextBadge = accRfidNextAvailable($pdo, $tenantCid, $invitoGateId, $invitoBranchId);
}
$g = urlencode((string) $gate['token']);
$cta = $nextBadge
    ? __('kiosk.confirm_badge', ['n' => (string) (int) $nextBadge['badge_number']])
    : __('kiosk.confirm_no_badge');
$displayName = accVisitorDisplayName($visit, '');
$nameValue = $displayName;
if ($nameValue === '' && !empty($_POST['visitor_name']) && !accLooksLikeEmail((string) $_POST['visitor_name'])) {
    $nameValue = trim((string) $_POST['visitor_name']);
}
$tenantName = '';
if ($tenantCid > 0 && function_exists('hqCompanyById')) {
    $tenantName = (string) (hqCompanyById($pdo, $tenantCid)['name'] ?? '');
}

accKioskStart($pdo, $gate, __('kiosk.invite'), false, true, $tenantCid > 0 ? $tenantCid : null);
$playlist = accKioskStageBegin($pdo, __('kiosk.invite'), $gate);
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
            <p class="stage-kicker"><?php echo e(__('kiosk.invite')); ?></p>
            <h1 class="stage-title"><?php echo e($displayName !== '' ? $displayName : __('kiosk.guest_checkin')); ?></h1>
            <p class="stage-lead"><?php echo e((string) ($visit['title'] !== '' ? $visit['title'] : __('kiosk.appointment'))); ?></p>
            <?php if ($error): ?><p class="stage-banner is-err" role="alert"><?php echo e($error); ?></p><?php endif; ?>
            <?php if ($warning): ?><p class="hint is-warn"><?php echo e($warning); ?></p><?php endif; ?>
            <?php if (($visit['status'] ?? '') === 'expected'): ?>
            <form class="stack" method="post">
                <input type="hidden" name="g" value="<?php echo e((string) $gate['token']); ?>">
                <input type="hidden" name="t" value="<?php echo e((string) $visit['token']); ?>">
                <p class="stage-meta"><?php echo e(__('kiosk.host')); ?>: <strong><?php echo e((string) $visit['host_name']); ?></strong></p>
                <p class="stage-meta"><?php echo e(__('kiosk.room')); ?>: <strong><?php echo e((string) $visit['place_label']); ?></strong></p>
                <p class="stage-meta"><?php echo e(__('kiosk.when')); ?>: <?php echo e(accFormatWhen((string) $visit['expected_from'])); ?></p>
                <label><?php echo e(__('kiosk.full_name')); ?><?php echo hqFieldHelp(__('kiosk.full_name_help')); ?>
                    <input name="visitor_name" required maxlength="160" value="<?php echo e($nameValue); ?>" placeholder="<?php echo e(__('kiosk.full_name')); ?>" autocomplete="name">
                </label>
                <label><?php echo e(__('kiosk.company')); ?><?php echo hqFieldHelp(__('kiosk.company_help')); ?>
                    <input name="company" maxlength="160" value="<?php echo e((string) $visit['company']); ?>">
                </label>
                <label><?php echo e(__('kiosk.phone')); ?><?php echo hqFieldHelp(__('kiosk.phone_help')); ?>
                    <input name="visitor_phone" type="tel" maxlength="60" value="<?php echo e((string) $visit['visitor_phone']); ?>">
                </label>
                <?php
                $privacyChecked = !empty($_POST['privacy_ack']) && (string) $_POST['privacy_ack'] === '1';
                accRenderPrivacyAck($pdo, $privacyChecked);
                ?>
                <button class="btn btn-primary" type="submit" <?php echo $nextBadge ? '' : 'disabled'; ?>><?php echo e($cta); ?></button>
            </form>
            <?php else: ?>
                <p class="stage-banner is-err"><?php echo e(accStatusLabel((string) $visit['status'])); ?></p>
            <?php endif; ?>
            <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $g)); ?>"><?php echo e(__('common.cancel')); ?></button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
