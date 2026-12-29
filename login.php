<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

if (accUser()) {
    accRedirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $st = $pdo->prepare('SELECT attempts, last_attempt FROM login_attempts WHERE ip_address = ?');
    $st->execute([$ip]);
    $attempt = $st->fetch();
    if ($attempt && (int) $attempt['attempts'] >= 5 && time() - strtotime((string) $attempt['last_attempt']) < 900) {
        $error = __('login.too_many');
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $userSt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND status = 'active'");
        $userSt->execute([$username]);
        $row = $userSt->fetch();
        if ($row && password_verify($password, (string) $row['password'])) {
            $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ?')->execute([$ip]);
            session_regenerate_id(true);
            if (function_exists('hqEnsurePasswordPolicySchema')) {
                hqEnsurePasswordPolicySchema($pdo);
            }
            $_SESSION['acc_user'] = [
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'full_name' => (string) $row['full_name'],
                'email' => (string) ($row['email'] ?? ''),
                'role' => (string) $row['role'],
                'privileges' => (string) ($row['privileges'] ?? ''),
                'company_id' => isset($row['company_id']) ? (int) $row['company_id'] : 0,
                'partner_id' => isset($row['partner_id']) ? (int) $row['partner_id'] : 0,
                'must_change_password' => (int) ($row['must_change_password'] ?? 0),
                'password_changed_at' => $row['password_changed_at'] ?? null,
                'locale' => (string) ($row['locale'] ?? 'it'),
            ];
            if (function_exists('hqI18nSetAppLocale')) {
                hqI18nSetAppLocale((string) ($row['locale'] ?? 'it'));
            }
            unset($_SESSION['acc_tenant_console']);
            if (!empty($row['company_id'])) {
                $_SESSION['acc_company_id'] = (int) $row['company_id'];
            }
            if (!empty($row['partner_id'])) {
                $_SESSION['acc_partner_id'] = (int) $row['partner_id'];
            }
            accAudit($pdo, 'auth.login', 'user', (int) $row['id'], [
                'username' => (string) $row['username'],
            ]);
            // Prima il cambio password obbligatorio
            if (function_exists('accMustForcePasswordChange') && accMustForcePasswordChange($_SESSION['acc_user'])) {
                accRedirect('profile.php?required=1');
            }
            $next = (string) ($_SESSION['acc_next'] ?? '');
            unset($_SESSION['acc_next']);
            $basePath = parse_url(accAppUrl(''), PHP_URL_PATH) ?: '/';
            if ($next !== '' && (str_starts_with($next, $basePath) || str_starts_with($next, '/'))) {
                // Evita open redirect: solo path relativo stesso host
                if (!preg_match('#^https?://#i', $next)) {
                    header('Location: ' . $next);
                    exit;
                }
            }
            if (accIsPlatform($_SESSION['acc_user'])) {
                accRedirect('platform/index.php');
            }
            if (function_exists('accIsPartner') && accIsPartner($_SESSION['acc_user'])) {
                accRedirect('partner/index.php');
            }
            if (function_exists('hqLegalAcceptShouldForce') && hqLegalAcceptShouldForce($pdo)) {
                accRedirect('legal/accept.php');
            }
            if (function_exists('hqOnboardingShouldForce') && hqOnboardingShouldForce($pdo)) {
                accRedirect('admin/onboarding.php');
            }
            accRedirect('index.php');
        }
        $pdo->prepare(
            'INSERT INTO login_attempts (ip_address, attempts) VALUES (?, 1)
             ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt = NOW()'
        )->execute([$ip]);
        $error = __('login.invalid');
    }
}

// Login è sempre brand prodotto HostIQ (mai company_name / logo tenant globali).
$product = accProductName();
$theme = accBrandTheme($pdo, 0);
$productLogo = function_exists('accProductLogoPath') ? accProductLogoPath() : '';
$productLogoUrl = $productLogo !== '' ? accAppUrl('img/hostiq-logo.png') : '';
?>
<!DOCTYPE html>
<html lang="<?php echo e(function_exists('hqHtmlLang') ? hqHtmlLang() : 'it'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?php echo e($theme['primary']); ?>">
    <title><?php echo e(__('login.title')); ?> — <?php echo e($product); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>?v=<?php echo e((string) @filemtime(__DIR__ . '/css/app.css')); ?>">
    <?php echo accBrandThemeStyleHtml($pdo, 0); ?>
    <?php echo accFaviconLinksHtml(); ?>
</head>
<body>
<main class="content login-panel">
    <div class="login-brand">
        <?php if ($productLogoUrl !== ''): ?>
            <img class="login-logo" src="<?php echo e($productLogoUrl); ?>" alt="<?php echo e($product); ?>">
        <?php elseif (function_exists('accProductMarkPath') && accProductMarkPath() !== ''): ?>
            <span class="brand-mark is-logo"><img src="<?php echo e(accAppUrl('img/hostiq-mark.png')); ?>" alt="<?php echo e($product); ?>"></span>
        <?php else: ?>
            <span class="brand-mark" aria-hidden="true">H</span>
        <?php endif; ?>
        <p class="login-product"><?php echo e($product); ?></p>
        <h1><?php echo e($product); ?></h1>
        <p class="lead"><?php echo e(__('login.lead')); ?></p>
    </div>
    <form class="login-lang" method="get" action="">
        <?php echo hqAppLangSelectHtml('lang'); ?>
    </form>
    <?php if ($error): ?><p class="banner is-err" role="alert"><?php echo e($error); ?></p><?php endif; ?>
    <form class="stack" method="post">
        <label><?php echo e(__('login.username')); ?>
            <input name="username" required autocomplete="username">
        </label>
        <label><?php echo e(__('login.password')); ?>
            <input name="password" type="password" required autocomplete="current-password">
        </label>
        <button class="btn btn-primary" type="submit"><?php echo e(__('login.submit')); ?></button>
    </form>
    <footer class="login-legal" role="contentinfo">
        <?php
        if (!function_exists('legalPlaceholders')) {
            $legalCommon = __DIR__ . '/legal/_common.php';
            if (is_file($legalCommon)) {
                require_once $legalCommon;
            }
        }
        $legalCore = function_exists('legalPlaceholders') ? legalPlaceholders() : null;
        ?>
        <?php if ($legalCore): ?>
            <p class="login-legal-company">
                <?php echo e((string) $legalCore['legal_name']); ?>
                — P.IVA <?php echo e((string) $legalCore['vat']); ?>
                — <?php echo e((string) $legalCore['address']); ?>
                — PEC <?php echo e((string) $legalCore['pec_email']); ?>
            </p>
        <?php endif; ?>
        <a href="<?php echo e(accAppUrl('legal/privacy.php')); ?>"><?php echo e(__('login.privacy')); ?></a>
        <span aria-hidden="true">·</span>
        <a href="<?php echo e(accAppUrl('legal/termini.php')); ?>"><?php echo e(__('login.terms')); ?></a>
        <span aria-hidden="true">·</span>
        <a href="<?php echo e(accAppUrl('legal/dpa.php')); ?>"><?php echo e(__('login.dpa')); ?></a>
    </footer>
</main>
</body>
</html>
