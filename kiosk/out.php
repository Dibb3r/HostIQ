<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$visit = accVisitByToken($pdo, (string) ($_REQUEST['t'] ?? ''));
if (!$visit) {
    http_response_code(404);
    exit(__('kiosk.badge_missing'));
}
if (function_exists('hqKioskApplyVisitLocale')) {
    hqKioskApplyVisitLocale($pdo, $visit);
}
if (($visit['category'] ?? '') === 'visitor' && ($visit['status'] ?? '') === 'in'
    && function_exists('accRfidGuestVisitAllowsGate')
    && !accRfidGuestVisitAllowsGate($visit, $gate)) {
    http_response_code(403);
    exit(__('kiosk.guest_exit_gate'));
}
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = accCheckOut($pdo, (int) $visit['id']);
    if (!empty($result['ok'])) {
        $message = ($visit['category'] ?? '') === 'visitor'
            ? __('kiosk.exit_ok_visitor')
            : __('kiosk.exit_ok_consultant');
    } else {
        $message = (string) ($result['error'] ?? __('kiosk.exit_failed'));
    }
}
$g = urlencode((string) $gate['token']);

accKioskStart($pdo, $gate, __('kiosk.checkout_title'), false, true);
$playlist = accKioskStageBegin($pdo, __('kiosk.checkout_title'));
?>
        <div class="stage-panel">
            <p class="stage-kicker"><?php echo e(__('kiosk.checkout_title')); ?></p>
            <h1 class="stage-title"><?php echo e((string) $visit['visitor_name']); ?></h1>
            <p class="stage-lead"><?php echo e(accAreaLabel((string) $visit['area'])); ?> — <?php echo e((string) $visit['place_label']); ?></p>
            <?php if ($message): ?>
                <p class="stage-banner is-ok" role="status"><?php echo e($message); ?></p>
                <button type="button" class="welcome-cta welcome-cta-out stage-cta-single" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $g)); ?>">
                    <span><?php echo e(__('common.close')); ?></span>
                    <?php echo accIcon('out'); ?>
                </button>
            <?php elseif (($visit['status'] ?? '') === 'in'): ?>
                <p class="stage-meta"><?php echo e(__('kiosk.host')); ?>: <strong><?php echo e((string) $visit['host_name']); ?></strong></p>
                <form method="post" class="stage-actions">
                    <input type="hidden" name="g" value="<?php echo e((string) $gate['token']); ?>">
                    <input type="hidden" name="t" value="<?php echo e((string) $visit['token']); ?>">
                    <button class="welcome-cta welcome-cta-out stage-cta-single" type="submit">
                        <span><?php echo e(__('kiosk.confirm_exit')); ?></span>
                        <?php echo accIcon('out'); ?>
                    </button>
                </form>
            <?php else: ?>
                <?php $siteLexOut = function_exists('hqSiteLexiconForGate') ? hqSiteLexiconForGate($pdo, $gate) : hqSiteLexicon('office'); ?>
                <p class="stage-banner is-err"><?php echo e(ucfirst($siteLexOut['not_in'])); ?>.</p>
                <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $g)); ?>"><?php echo e(__('kiosk.back_welcome')); ?></button>
            <?php endif; ?>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
