<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$branchId = accWorkingBranchId(isset($_GET['branch']) ? (int) $_GET['branch'] : null);
$state = accEmergencyState($pdo, $branchId);
$api = accAppUrl('api/emergency.php');
$jsV = (string) (@filemtime(__DIR__ . '/js/emergency-board.js') ?: time());
$cssV = (string) (@filemtime(__DIR__ . '/css/app.css') ?: time());
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1c1917">
    <title>Emergenza — punto di raccolta</title>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>?v=<?php echo e($cssV); ?>">
</head>
<body class="kiosk is-emergency em-app">
<main class="kiosk-main em-shell" id="contenuto">
    <p class="no-print em-back"><a href="<?php echo e(accAppUrl('index.php')); ?>">← Registro</a></p>
    <div
        id="emergency-board"
        data-api="<?php echo e($api); ?>"
        data-branch="<?php echo (int) $branchId; ?>"
        data-csrf="<?php echo e(accCsrf()); ?>"
        data-operate="1"
        data-export="<?php echo e(accAppUrl('admin/export_emergenza.php?branch=' . (int) $branchId)); ?>"
        data-initial="<?php echo e((string) ($state['counts']['missing'] ?? 0)); ?>"
    >
        <p class="em-kicker">Caricamento…</p>
        <h1>Emergenza</h1>
        <p><?php echo e((string) ($state['branch_name'] ?? '')); ?></p>
    </div>
</main>
<script src="<?php echo e(accAppUrl('js/emergency-board.js')); ?>?v=<?php echo e($jsV); ?>" defer></script>
</body>
</html>
