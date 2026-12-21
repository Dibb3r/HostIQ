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
        exit('Badge non trovato.');
    }
} elseif (!empty($_GET['id']) && accUser()) {
    $visit = accVisitById($pdo, (int) $_GET['id']);
} elseif (!empty($_GET['t'])) {
    $gate = accGateByToken($pdo, (string) ($_GET['g'] ?? ''));
    if (!$gate && !accUser()) {
        http_response_code(403);
        exit('Ingresso non riconosciuto.');
    }
    $visit = accVisitByToken($pdo, (string) $_GET['t']);
}

if (!$visit && !$permanent) {
    http_response_code(404);
    exit('Badge non trovato.');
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
        ? 'Da riconsegnare all\'uscita.'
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
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Badge <?php echo e($titleName); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>">
</head>
<body>
<main class="content no-print">
    <p class="btn-row">
        <button class="btn btn-primary" type="button" onclick="window.print()">Stampa badge</button>
        <a class="btn" href="<?php echo e($back); ?>">Fatto</a>
    </p>
    <p class="hint">Nella finestra di stampa scegli la stampante termica e un foglio da 80 mm.</p>
</main>
<article class="badge-sheet">
    <p class="badge-kicker"><?php echo e($company); ?></p>
    <?php if ($categoryLabel !== ''): ?>
        <p class="badge-kicker"><?php echo e($categoryLabel); ?></p>
    <?php endif; ?>
    <h2><?php echo e($titleName); ?></h2>
    <?php if ($companyName !== ''): ?><p><?php echo e($companyName); ?></p><?php endif; ?>
    <?php if ($hostName !== ''): ?>
        <p>Referente<br><strong><?php echo e($hostName); ?></strong></p>
    <?php endif; ?>
    <?php if ($visit): ?>
        <p><?php echo e(accAreaLabel((string) $visit['area'])); ?><br><strong><?php echo e((string) $visit['place_label']); ?></strong></p>
    <?php endif; ?>
    <img class="badge-qr" alt="QR di ingresso e uscita" src="<?php echo e($qr); ?>">
    <p>Badge <?php echo e($badgeCode); ?><?php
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
