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
<html lang="<?php echo e(function_exists('hqHtmlLang') ? hqHtmlLang() : 'it'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1c1917">
    <title><?php echo e(__('emergency.page_title')); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>?v=<?php echo e($cssV); ?>">
</head>
<body class="kiosk is-emergency em-app">
<main class="kiosk-main em-shell" id="contenuto">
    <p class="no-print em-back"><a href="<?php echo e(accAppUrl('index.php')); ?>"><?php echo e(__('emergency.back')); ?></a></p>
    <?php echo function_exists('hqJsI18nScript') && function_exists('hqEmergencyJsI18nKeys') ? hqJsI18nScript(hqEmergencyJsI18nKeys()) : ''; ?>
    <div
        id="emergency-board"
        data-api="<?php echo e($api); ?>"
        data-branch="<?php echo (int) $branchId; ?>"
        data-csrf="<?php echo e(accCsrf()); ?>"
        data-operate="1"
        data-export="<?php echo e(accAppUrl('admin/export_emergenza.php?branch=' . (int) $branchId)); ?>"
        data-initial="<?php echo e((string) ($state['counts']['missing'] ?? 0)); ?>"
    >
        <p class="em-kicker"><?php echo e(__('js.em.loading')); ?></p>
        <h1><?php echo e(__('js.em.emergency')); ?></h1>
        <p><?php echo e((string) ($state['branch_name'] ?? '')); ?></p>
    </div>
</main>
<script src="<?php echo e(accAppUrl('js/emergency-board.js')); ?>?v=<?php echo e($jsV); ?>" defer></script>
</body>
</html>
