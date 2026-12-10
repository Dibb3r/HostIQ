<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$visit = null;
if (!empty($_GET['id']) && accUser()) {
    $visit = accVisitById($pdo, (int) $_GET['id']);
} elseif (!empty($_GET['t'])) {
    $gate = accGateByToken($pdo, (string) ($_GET['g'] ?? ''));
    if (!$gate && !accUser()) {
        http_response_code(403);
        exit('Ingresso non riconosciuto.');
    }
    $visit = accVisitByToken($pdo, (string) $_GET['t']);
}
if (!$visit) {
    http_response_code(404);
    exit('Badge non trovato.');
}
$qrTarget = 't=' . urlencode((string) $visit['token']);
if (($visit['category'] ?? '') === 'consultant' && !empty($visit['badge_id'])) {
    $badgeSt = $pdo->prepare("SELECT token FROM badges WHERE id = ? AND category = 'consultant' AND status = 'issued'");
    $badgeSt->execute([(int) $visit['badge_id']]);
    $badgeToken = $badgeSt->fetchColumn();
    if ($badgeToken) {
        $qrTarget = 'b=' . urlencode((string) $badgeToken);
    }
}
$qr = accAppUrl('qr.php?' . $qrTarget);
$back = accUser()
    ? accAppUrl('index.php')
    : accAppUrl('kiosk/index.php?g=' . urlencode((string) ($_GET['g'] ?? '')));
$company = accCompany($pdo);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Badge <?php echo e((string) $visit['visitor_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@500;700&family=Source+Sans+3:wght@400;600&display=swap" rel="stylesheet">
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
    <p class="badge-kicker"><?php echo e(accCategoryLabel((string) $visit['category'])); ?></p>
    <h2><?php echo e((string) $visit['visitor_name']); ?></h2>
    <?php if (!empty($visit['company'])): ?><p><?php echo e((string) $visit['company']); ?></p><?php endif; ?>
    <p>Referente<br><strong><?php echo e((string) $visit['host_name']); ?></strong></p>
    <p><?php echo e(accAreaLabel((string) $visit['area'])); ?><br><strong><?php echo e((string) $visit['place_label']); ?></strong></p>
    <img class="badge-qr" alt="QR di ingresso e uscita" src="<?php echo e($qr); ?>">
    <p>Badge <?php echo e((string) $visit['badge_code']); ?> · <?php echo e(accFormatWhen((string) ($visit['checked_in_at'] ?: $visit['expected_from']))); ?></p>
    <p><?php echo ($visit['category'] ?? '') === 'visitor' ? 'Da riconsegnare all\'uscita.' : 'Badge personale del consulente.'; ?></p>
</article>
<?php if (($_GET['print'] ?? '') === '1'): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
