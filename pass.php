<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$visit = accVisitByToken($pdo, (string) ($_GET['t'] ?? ''));
if (!$visit) {
    http_response_code(404);
    exit('Pass non trovato.');
}
$visit = accEnsureInviteCode($pdo, $visit);
$company = accCompany($pdo);
$when = accFormatWhen((string) ($visit['expected_from'] ?? ''));
$code = accNormalizeInviteCode((string) ($visit['invite_code'] ?? ''));
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pass di ingresso</title>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>">
</head>
<body>
<main class="content" style="max-width:480px;margin:24px auto;">
    <p class="badge-kicker"><?php echo e($company); ?></p>
    <h1><?php echo e((string) $visit['visitor_name']); ?></h1>
    <?php if (($visit['status'] ?? '') === 'cancelled'): ?>
        <p class="banner is-err">Questo invito è stato annullato.</p>
    <?php else: ?>
        <img class="badge-qr" alt="QR da mostrare al totem" width="280" height="280"
             src="<?php echo e(accAppUrl('qr.php?t=' . urlencode((string) $visit['token']))); ?>">
        <?php if ($code !== ''): ?>
            <p style="text-align:center;margin:10px 0 4px;color:var(--muted);font-size:.9rem">Codice invito</p>
            <p style="text-align:center;margin:0 0 14px;font-size:1.6rem;font-weight:700;letter-spacing:.14em"><?php echo e($code); ?></p>
        <?php endif; ?>
        <p>Referente: <strong><?php echo e((string) $visit['host_name']); ?></strong></p>
        <p>Dove: <strong><?php echo e((string) $visit['place_label']); ?></strong></p>
        <?php if ($when !== '—'): ?><p>Quando: <?php echo e($when); ?></p><?php endif; ?>
        <p class="hint">All'ingresso: alza la luminosità e mostra il QR a tutto schermo. Se la fotocamera del totem non legge, digita il codice invito nel campo sotto lo scanner. Non inoltrare questo pass.</p>
    <?php endif; ?>
</main>
</body>
</html>
