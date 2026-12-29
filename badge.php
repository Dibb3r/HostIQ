<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$visit = null;
$permanent = null;
$badgeToken = strtolower(trim((string) ($_GET['b'] ?? '')));

if ($badgeToken !== '') {
    $permanent = accBadgeByToken($pdo, $badgeToken);
    if (!$permanent) {
        http_response_code(404);
        exit(__('badge.not_found'));
    }
} elseif (!empty($_GET['id']) && accUser()) {
    $visit = accVisitById($pdo, (int) $_GET['id']);
} elseif (!empty($_GET['t'])) {
    $gate = accGateByToken($pdo, (string) ($_GET['g'] ?? ''));
    if (!$gate && !accUser()) {
        http_response_code(403);
        exit(__('badge.gate_unknown'));
    }
    $visit = accVisitByToken($pdo, (string) $_GET['t']);
}

if (!$visit && !$permanent) {
    http_response_code(404);
    exit(__('badge.not_found'));
}

if ($visit && function_exists('hqApplyVisitGuestLocale')) {
    hqApplyVisitGuestLocale($pdo, $visit);
} elseif ($permanent && function_exists('hqKioskApplyBadgeLocale') && function_exists('hqI18nForceLocale')) {
    $loc = hqPersonLocale($pdo, (int) ($permanent['person_id'] ?? 0));
    if ($loc !== '') {
        hqI18nForceLocale($loc);
    }
}

if ($permanent) {
    $qrTarget = 'b=' . urlencode((string) ($permanent['token'] ?? $badgeToken));
    $titleName = trim((string) ($permanent['full_name'] ?? ''));
    if ($titleName === '') {
        $titleName = trim((string) ($permanent['code'] ?? 'Badge'));
    }
    $category = (string) ($permanent['person_category'] ?? $permanent['category'] ?? 'consultant');
    $hostName = (string) ($permanent['host_name'] ?? '');
    $companyName = (string) ($permanent['company'] ?? '');
    $badgeCode = (string) ($permanent['code'] ?? '');
    $footer = '';
    $qr = accAppUrl('qr.php?' . $qrTarget);
    $back = accUser()
        ? accAppUrl('admin/rfid_badges.php')
        : accAppUrl('index.php');
} else {
    $qrTarget = 't=' . urlencode((string) $visit['token']);
    if (($visit['category'] ?? '') === 'consultant' && !empty($visit['badge_id'])) {
        $badgeSt = $pdo->prepare("SELECT token FROM badges WHERE id = ? AND category = 'consultant' AND status = 'issued'");
        $badgeSt->execute([(int) $visit['badge_id']]);
        $bt = $badgeSt->fetchColumn();
        if ($bt) {
            $qrTarget = 'b=' . urlencode((string) $bt);
        }
    }
    $qr = accAppUrl('qr.php?' . $qrTarget);
    $back = accUser()
        ? accAppUrl('index.php')
        : accAppUrl('kiosk/index.php?g=' . urlencode((string) ($_GET['g'] ?? '')));
    $titleName = (string) $visit['visitor_name'];
    $category = (string) $visit['category'];
    $hostName = (string) $visit['host_name'];
    $companyName = (string) ($visit['company'] ?? '');
    $badgeCode = (string) $visit['badge_code'];
    $footer = ($visit['category'] ?? '') === 'visitor'
        ? __('badge.return')
        : '';
}

$company = accCompany($pdo);
$categoryLabel = '';
if (!$permanent && ($category === 'visitor' || $category === 'consultant')) {
    $categoryLabel = function_exists('accCategoryLabel')
        ? accCategoryLabel($category)
        : $category;
}
?>
<!DOCTYPE html>
<html lang="<?php echo e(function_exists('hqHtmlLang') ? hqHtmlLang() : 'it'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e(__('badge.title', ['name' => $titleName])); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>">
</head>
<body>
<main class="content no-print">
    <p class="btn-row">
        <button class="btn btn-primary" type="button" onclick="window.print()"><?php echo e(__('badge.print')); ?></button>
        <a class="btn" href="<?php echo e($back); ?>"><?php echo e(__('badge.done')); ?></a>
    </p>
    <p class="hint"><?php echo e(__('badge.print_hint')); ?></p>
</main>
<article class="badge-sheet">
    <p class="badge-kicker"><?php echo e($company); ?></p>
    <?php if ($categoryLabel !== ''): ?>
        <p class="badge-kicker"><?php echo e($categoryLabel); ?></p>
    <?php endif; ?>
    <h2><?php echo e($titleName); ?></h2>
    <?php if ($companyName !== ''): ?><p><?php echo e($companyName); ?></p><?php endif; ?>
    <?php if ($hostName !== ''): ?>
        <p><?php echo e(__('badge.host')); ?><br><strong><?php echo e($hostName); ?></strong></p>
    <?php endif; ?>
    <?php if ($visit): ?>
        <p><?php echo e(accAreaLabel((string) $visit['area'])); ?><br><strong><?php echo e((string) $visit['place_label']); ?></strong></p>
    <?php endif; ?>
    <img class="badge-qr" alt="<?php echo e(__('badge.qr_alt')); ?>" src="<?php echo e($qr); ?>">
    <p><?php echo e(__('badge.code', ['code' => $badgeCode])); ?><?php
        if ($visit) {
            echo ' · ' . e(accFormatWhen((string) ($visit['checked_in_at'] ?: $visit['expected_from'])));
        }
    ?></p>
    <?php if ($footer !== ''): ?>
        <p><?php echo e($footer); ?></p>
    <?php endif; ?>
</article>
<?php if (($_GET['print'] ?? '') === '1'): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
