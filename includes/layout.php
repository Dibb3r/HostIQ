<?php

declare(strict_types=1);

function accLayoutStart(string $title, string $active): void
{
    global $pdo;
    $user = accUser();
    $company = accCompany($pdo);
    $product = accProductName();
    $theme = accBrandTheme($pdo);
    $flash = accFlash();
    $nav = [
        'index.php' => ['Presenti', 'users'],
        'desk.php' => ['Registra', 'plus'],
        'rooms/index.php' => ['Sale', 'building'],
        'history.php' => ['Storico', 'clock'],
        'emergenza.php' => ['Emergenza', 'alert'],
    ];
    $settingsNav = [];
    if (accIsPlatform($user)) {
        $settingsNav['platform/index.php'] = ['Platform Core-One', 'settings'];
        $settingsNav['platform/tenants.php'] = ['Tenant / aziende', 'building'];
        $settingsNav['platform/users.php'] = ['Utenti platform', 'users'];
        $settingsNav['platform/billing.php'] = ['Pagamenti', 'clock'];
    }
    if (accIsAdmin($user) || accCan('meetings', $user) || accCan('company', $user)) {
        if (accIsAdmin($user)) {
            $settingsNav['admin/console.php'] = ['Console azienda', 'settings'];
            $settingsNav['admin/people.php'] = ['Anagrafiche', 'users'];
        }
        if (accIsAdmin($user) || accCan('meetings', $user)) {
            $settingsNav['admin/o365.php'] = ['Office 365', 'settings'];
            $settingsNav['admin/branches.php'] = ['Sedi', 'building'];
            $settingsNav['admin/rooms.php'] = ['Sale riunioni', 'building'];
        }
        if (accIsAdmin($user)) {
            $settingsNav['admin/gates.php'] = ['Ingressi', 'in'];
            $settingsNav['admin/offices.php'] = ['Zone uffici', 'building'];
            $settingsNav['admin/zones.php'] = ['Zone magazzino', 'warehouse'];
            $settingsNav['admin/rfid_badges.php'] = ['Badge', 'qr'];
            $settingsNav['admin/welcome.php'] = ['Schermo welcome', 'in'];
            $settingsNav['admin/git_pull.php'] = ['Git pull', 'in'];
            $settingsNav['admin/settings.php'] = ['Identità cliente', 'settings'];
        } elseif (accCan('company', $user)) {
            $settingsNav['admin/settings.php'] = ['Identità cliente', 'settings'];
        }
    }
    $settingsOpen = $settingsNav !== [] && isset($settingsNav[$active]);
    ?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="<?php echo e($theme['primary']); ?>">
    <title><?php echo e($title . ' — ' . $company); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/css/app.css')); ?>">
    <?php echo accBrandThemeStyleHtml($pdo); ?>
    <?php echo accFaviconLinksHtml(); ?>
</head>
<body>
<a class="skip" href="#contenuto">Vai al contenuto</a>
<div class="shell">
    <aside class="side">
        <a class="brand" href="<?php echo e(accAppUrl('index.php')); ?>">
            <?php echo accBrandMarkHtml($pdo); ?>
            <span>
                <strong><?php echo e($company); ?></strong>
                <small><?php echo e($product); ?></small>
            </span>
        </a>
        <nav aria-label="Sezioni">
            <?php foreach ($nav as $href => $item): ?>
                <a class="<?php echo $active === $href ? 'is-on' : ''; ?>" href="<?php echo e(accAppUrl($href)); ?>">
                    <?php echo accIcon($item[1]); ?>
                    <span><?php echo e($item[0]); ?></span>
                </a>
            <?php endforeach; ?>
            <?php if ($settingsNav): ?>
                <details class="nav-group<?php echo $settingsOpen ? ' is-open' : ''; ?>" <?php echo $settingsOpen ? 'open' : ''; ?>>
                    <summary>
                        <?php echo accIcon('settings'); ?>
                        <span>Impostazioni</span>
                    </summary>
                    <div class="nav-sub">
                        <?php foreach ($settingsNav as $href => $item): ?>
                            <a class="<?php echo $active === $href ? 'is-on' : ''; ?>" href="<?php echo e(accAppUrl($href)); ?>">
                                <?php echo accIcon($item[1]); ?>
                                <span><?php echo e($item[0]); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </nav>
        <div class="side-user">
            <strong><?php echo e((string) ($user['full_name'] ?? '')); ?></strong>
            <a href="<?php echo e(accAppUrl('logout.php')); ?>">Esci</a>
        </div>
    </aside>
    <div class="main">
        <header class="top">
            <h1><?php echo e($title); ?></h1>
        </header>
        <div class="content" id="contenuto">
            <?php if ($flash): ?>
                <p class="banner <?php echo $flash['kind'] === 'err' ? 'is-err' : 'is-ok'; ?>" role="status"><?php echo e($flash['message']); ?></p>
            <?php endif; ?>
    <?php
}

function accLayoutEnd(): void
{
    echo '</div></div></div></body></html>';
}

function accKioskHeaders(): void
{
    if (!headers_sent()) {
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    }
}

function accKioskStart(PDO $pdo, array $gate, string $title, bool $emergency = false, bool $stage = false): void
{
    $company = accCompany($pdo);
    $theme = accBrandTheme($pdo);
    $bodyClass = 'kiosk';
    if ($emergency) {
        $bodyClass .= ' is-emergency';
    }
    if ($stage) {
        $bodyClass .= ' is-welcome is-stage';
    }
    ?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="<?php echo e($theme['primary']); ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?php echo e($company); ?>">
    <title><?php echo e($title); ?></title>
    <link rel="preload" href="<?php echo e(accAppUrl('fonts/MyriadPro-Regular.otf')); ?>" as="font" type="font/otf" crossorigin>
    <link rel="preload" href="<?php echo e(accAppUrl('fonts/MyriadPro-Bold.otf')); ?>" as="font" type="font/otf" crossorigin>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/css/app.css')); ?>">
    <?php echo accBrandThemeStyleHtml($pdo); ?>
    <?php echo accFaviconLinksHtml(); ?>
    <link rel="manifest" href="<?php echo e(accAppUrl('kiosk/manifest.php?g=' . urlencode((string) $gate['token']))); ?>">
</head>
<body class="<?php echo e($bodyClass); ?>">
<a class="skip" href="#contenuto">Vai al contenuto</a>
<?php if (!$stage): ?>
<header class="kiosk-top">
    <button type="button" class="brand" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . urlencode((string) $gate['token']))); ?>">
        <?php echo accBrandMarkHtml($pdo); ?>
        <span>
            <strong><?php echo e($company); ?></strong>
            <small><?php echo e((string) $gate['name']); ?></small>
        </span>
    </button>
    <time datetime="<?php echo e(date('c')); ?>"><?php echo e(date('H:i')); ?></time>
</header>
<main class="kiosk-main" id="contenuto">
<?php else: ?>
<main class="welcome-shell" id="contenuto">
<?php endif; ?>
    <?php
}

/**
 * Apre lo stage immersivo (media a pieno schermo + area contenuti).
 * @return array{mode:string,items:list<array<string,mixed>>}
 */
function accKioskStageBegin(PDO $pdo, string $ariaLabel = 'HostIQ'): array
{
    $playlist = accKioskWelcomePlaylist($pdo);
    ?>
<section class="welcome-stage" aria-label="<?php echo e($ariaLabel); ?>">
    <?php accKioskRenderMediaLayer($playlist); ?>
    <div class="welcome-center">
    <?php
    return $playlist;
}

/** @param array{mode:string,items:list<array<string,mixed>>} $playlist */
function accKioskStageEnd(array $playlist): void
{
    ?>
    </div>
</section>
    <?php
    accKioskRenderMediaScript($playlist);
}

function accKioskEnd(array $gate, bool $showEmergency = true): void
{
    ?>
</main>
<?php if ($showEmergency): ?>
<button type="button" class="emergency-fab" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/emergenza.php?g=' . urlencode((string) $gate['token']))); ?>" aria-label="Emergenza — persone in sede" title="Emergenza">
    <?php echo accIcon('alert'); ?>
</button>
<?php endif; ?>
<script src="<?php echo e(accAppUrl('js/kiosk-media.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/kiosk-media.js')); ?>"></script>
<script src="<?php echo e(accAppUrl('js/kiosk-nav.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/kiosk-nav.js')); ?>"></script>
<script>
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(<?php echo json_encode(accAppUrl('kiosk/sw.js')); ?>).catch(function () { /* ignore */ });
}
</script>
</body>
</html>
    <?php
}
