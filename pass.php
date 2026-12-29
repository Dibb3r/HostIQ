<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$visit = accVisitByToken($pdo, (string) ($_GET['t'] ?? ''));
if (!$visit) {
    http_response_code(404);
    exit(__('pass.not_found'));
}
if (function_exists('hqApplyVisitGuestLocale')) {
    hqApplyVisitGuestLocale($pdo, $visit);
}
$visit = accEnsureInviteCode($pdo, $visit);
$company = accCompany($pdo);
$when = accFormatWhen((string) ($visit['expected_from'] ?? ''));
$code = accNormalizeInviteCode((string) ($visit['invite_code'] ?? ''));
?>
<!DOCTYPE html>
<html lang="<?php echo e(function_exists('hqHtmlLang') ? hqHtmlLang() : 'it'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e(__('pass.title')); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>">
</head>
<body>
<main class="content" style="max-width:480px;margin:24px auto;">
    <p class="badge-kicker"><?php echo e($company); ?></p>
    <h1><?php echo e((string) $visit['visitor_name']); ?></h1>
    <?php if (($visit['status'] ?? '') === 'cancelled'): ?>
        <p class="banner is-err"><?php echo e(__('pass.cancelled')); ?></p>
    <?php else: ?>
        <img class="badge-qr" alt="<?php echo e(__('pass.qr_alt')); ?>" width="280" height="280"
             src="<?php echo e(accAppUrl('qr.php?t=' . urlencode((string) $visit['token']))); ?>">
        <?php if ($code !== ''): ?>
            <p style="text-align:center;margin:10px 0 4px;color:var(--muted);font-size:.9rem"><?php echo e(__('pass.code')); ?></p>
            <p style="text-align:center;margin:0 0 14px;font-size:1.6rem;font-weight:700;letter-spacing:.14em"><?php echo e($code); ?></p>
        <?php endif; ?>
        <p><?php echo e(__('pass.host')); ?> <strong><?php echo e((string) $visit['host_name']); ?></strong></p>
        <p><?php echo e(__('pass.where')); ?> <strong><?php echo e((string) $visit['place_label']); ?></strong></p>
        <?php if ($when !== '—'): ?><p><?php echo e(__('pass.when')); ?> <?php echo e($when); ?></p><?php endif; ?>
        <p class="hint"><?php echo e(__('pass.hint')); ?></p>
    <?php endif; ?>
</main>
</body>
</html>
