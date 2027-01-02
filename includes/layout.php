<?php

declare(strict_types=1);

function accLayoutStart(string $title, string $active): void
{
    global $pdo;
    $user = accUser();
    $product = accProductName();
    $theme = accBrandTheme($pdo);
    $flash = accFlash();
    $isPlatform = accIsPlatform($user);
    $isPartner = function_exists('accIsPartner') && accIsPartner($user);
    $inTenant = accInTenantConsole();
    $platformHome = $isPlatform && !$inTenant;
    $partnerHome = $isPartner && !$inTenant;

    $workingCo = function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null;
    $company = $platformHome
        ? 'Core-One'
        : ($partnerHome
            ? (string) ((hqPartnerById($pdo, accUserPartnerId($user))['firm_name'] ?? null) ?: 'Partner')
            : (($workingCo['name'] ?? null) ?: accCompany($pdo)));

    $brandHref = $platformHome ? 'platform/index.php' : ($partnerHome ? 'partner/index.php' : 'index.php');
    $brandSmall = $platformHome
        ? ($product . ' · Platform')
        : ($partnerHome
            ? ($product . ' · Partner')
            : (($isPlatform || $isPartner) && $inTenant ? ($product . ' · Ambiente cliente') : $product));

    // --- Nav primaria ---
    $nav = [];
    $settingsNav = [];
    $settingsLabel = __('nav.settings');

    if ($platformHome) {
        // Solo amministrazione tenant (tu)
        $nav = [
            'platform/index.php' => [__('nav.dashboard'), 'settings'],
            'platform/tenants.php' => [__('nav.tenants'), 'building'],
            'platform/partners.php' => [__('nav.partners'), 'users'],
            'platform/users.php' => [__('nav.users'), 'users'],
            'platform/plans.php' => [__('nav.plans'), 'settings'],
            'platform/billing.php' => [__('nav.billing'), 'clock'],
            'platform/edge_devices.php' => [__('nav.edge'), 'alert'],
            'platform/mail.php' => [__('nav.platform_mail'), 'settings'],
            'platform/email_logs.php' => [__('nav.email_logs'), 'clock'],
            'platform/system_logs.php' => [__('nav.system_logs'), 'clock'],
            'platform/impersonate.php' => [__('nav.impersonate'), 'eye'],
            'admin/git_pull.php' => [__('nav.git_pull'), 'in'],
        ];
    } elseif ($partnerHome) {
        $nav = [
            'partner/index.php' => [__('nav.clients'), 'building'],
            'partner/quotes.php' => [__('nav.quotes_channel'), 'tag'],
            'legal/index.php' => [__('nav.legal'), 'settings'],
        ];
        if (function_exists('hqCurrentPartnerId') && function_exists('hqPartnerById') && function_exists('hqPartnerIsOfficeRent')) {
            $pidNav = hqCurrentPartnerId();
            $pNav = $pidNav > 0 ? hqPartnerById($pdo, $pidNav) : null;
            if ($pNav && hqPartnerIsOfficeRent($pNav)) {
                $nav = [
                    'partner/index.php' => [__('nav.tenants_or'), 'building'],
                    'partner/spaces.php' => [__('nav.spaces'), 'warehouse'],
                    'partner/quotes.php' => [__('nav.quotes_channel'), 'tag'],
                    'legal/index.php' => [__('nav.legal'), 'settings'],
                ];
            }
        }
    } else {
        // Ambiente operativo (admin cliente, oppure platform dentro un tenant)
        $nav = [
            'index.php' => [__('nav.present'), 'users'],
            'desk.php' => [__('nav.desk'), 'plus'],
            'history.php' => [__('nav.history'), 'clock'],
        ];
        if (accIsAdmin($user) || accCan('meetings', $user)) {
            $nav['rooms/index.php'] = [__('nav.rooms'), 'building'];
            $nav['admin/events.php'] = [__('nav.events'), 'clock'];
        }
        if (accIsAdmin($user) || accCan('emergency', $user)) {
            $nav['emergenza.php'] = [__('nav.emergency'), 'alert'];
        }
        $settingsLabel = __('nav.company_setup');
        if (accIsAdmin($user) || accCan('meetings', $user) || accCan('company', $user) || accCan('gates', $user) || accCan('badges', $user) || accCan('media', $user) || accCan('emergency', $user)) {
            if (accIsAdmin($user)) {
                $settingsNav['admin/console.php'] = [__('nav.console'), 'settings'];
                if (function_exists('hqOnboardingCompleted') && !hqOnboardingCompleted($pdo)) {
                    $settingsNav['admin/onboarding.php'] = [__('nav.onboarding'), 'in'];
                }
                $settingsNav['admin/people.php'] = [__('nav.people'), 'users'];
                $settingsNav['admin/quotes.php'] = [__('nav.quotes_hw'), 'clock'];
                // Posta/WhatsApp e anagrafica sedi: solo responsabile azienda
                $settingsNav['admin/auth_mail.php'] = [__('nav.auth_mail'), 'settings'];
                $settingsNav['admin/branches.php'] = [__('nav.sites'), 'building'];
            } elseif (accCan('gates', $user) || accCan('badges', $user)) {
                $hubHref = accCan('gates', $user) ? 'admin/gates.php' : 'admin/rfid_badges.php';
                $settingsNav[$hubHref] = [__('nav.sites'), 'building'];
            }
            // meetings = prenotazione + catalogo sale (non posta né sedi)
            if (accIsAdmin($user) || accCan('meetings', $user)) {
                $settingsNav['admin/rooms.php'] = [__('nav.rooms_admin'), 'building'];
            }
            if (accIsAdmin($user) || accCan('media', $user)) {
                $settingsNav['admin/welcome.php'] = [__('nav.welcome'), 'in'];
            }
            if (accIsAdmin($user) || accCan('company', $user)) {
                $settingsNav['admin/settings.php'] = [__('nav.identity'), 'settings'];
            }
        }
    }

    require_once __DIR__ . '/sites_hub.php';
    $sitesHubPages = hqSitesHubPages();
    $settingsOpen = $settingsNav !== [] && (isset($settingsNav[$active]) || in_array($active, $sitesHubPages, true));
    $roleHint = $platformHome
        ? __('role.platform_hint')
        : ($partnerHome
            ? __('role.partner_hint')
            : (accIsPlatform($user) ? __('role.support') : ($isPartner && $inTenant ? __('role.partner_client') : accRoleLabel((string) ($user['role'] ?? '')))));
    if (function_exists('hqIsImpersonating') && hqIsImpersonating()) {
        $roleHint = __('role.simulated', ['role' => $roleHint]);
    }
    ?>
<!DOCTYPE html>
<html lang="<?php echo e(function_exists('hqHtmlLang') ? hqHtmlLang() : 'it'); ?>">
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
<?php
$impersonatingNow = function_exists('hqIsImpersonating') && hqIsImpersonating();
$impersonatingPartner = $impersonatingNow && function_exists('accIsPartner') && accIsPartner($user);
$workingIsOfficeRent = false;
if ($inTenant && is_array($workingCo) && function_exists('hqPartnerById') && function_exists('hqPartnerIsOfficeRent')) {
    $wPid = (int) ($workingCo['partner_id'] ?? 0);
    if ($wPid > 0) {
        $wPartner = hqPartnerById($pdo, $wPid);
        $workingIsOfficeRent = $wPartner ? hqPartnerIsOfficeRent($wPartner) : false;
    }
}
// Apri ambiente: barra tenant anche se stai simulando il partner (altrimenti sembra “il tuo” admin)
$tenantConsoleBar = $inTenant && ($isPlatform || $isPartner) && is_array($workingCo)
    && (!$impersonatingNow || $impersonatingPartner);
$tenantBarPartnerName = '';
if ($tenantConsoleBar || ($impersonatingPartner && $inTenant && is_array($workingCo))) {
    $tPid = (int) ($workingCo['partner_id'] ?? 0);
    if ($tPid > 0 && function_exists('hqPartnerById')) {
        $tPartner = hqPartnerById($pdo, $tPid);
        $tenantBarPartnerName = trim((string) ($tPartner['firm_name'] ?? ''));
    }
}
$bodyClasses = [];
if ($platformHome) {
    $bodyClasses[] = 'is-platform';
} elseif ($partnerHome) {
    $bodyClasses[] = 'is-partner';
} elseif ($inTenant) {
    $bodyClasses[] = 'is-tenant-console';
}
if ($impersonatingPartner) {
    $bodyClasses[] = 'is-impersonating-partner';
}
if ($tenantConsoleBar && !$impersonatingNow) {
    $bodyClasses[] = 'is-tenant-console-bar';
    $bodyClasses[] = $isPartner ? 'is-tenant-bar-partner' : 'is-tenant-bar-platform';
}
if ($impersonatingPartner && $inTenant) {
    $bodyClasses[] = 'is-impersonating-in-tenant';
}
?>
<body class="<?php echo e(implode(' ', $bodyClasses)); ?>"<?php
    if ($impersonatingNow) {
        echo ' data-impersonating="1"';
        echo $impersonatingPartner ? ' data-impersonate-role="partner"' : ' data-impersonate-role="user"';
    }
    if ($tenantConsoleBar) {
        echo ' data-tenant-console="1"';
        echo $isPartner ? ' data-tenant-console-role="partner"' : ' data-tenant-console-role="platform"';
    }
?>>
<a class="skip" href="#contenuto"><?php echo e(__('common.skip')); ?></a>
<?php if ($impersonatingNow):
    $impBannerName = (string) (($user['full_name'] ?? '') !== '' ? $user['full_name'] : ($user['username'] ?? ''));
    $impBannerUser = (string) ($user['username'] ?? '');
    $impFrom = hqGetImpersonator();
    $envLabel = $workingIsOfficeRent ? 'Ambiente affittuario' : 'Ambiente cliente';
    ?>
    <div class="hq-impersonate-banner<?php echo $impersonatingPartner ? ' is-partner' : ' is-user'; ?><?php echo ($impersonatingPartner && $inTenant) ? ' is-in-tenant' : ''; ?>" role="status">
        <div class="hq-impersonate-banner-text">
            <span><?php echo $impersonatingPartner ? 'Simulazione partner' : 'Simulazione utente'; ?>
                <strong><?php echo e($impBannerName); ?></strong> (@<?php echo e($impBannerUser); ?>)<?php
            if ($impFrom && ($impFrom['username'] ?? '') !== ''):
                ?> · da @<?php echo e((string) $impFrom['username']); ?><?php
            endif;
            if ($impersonatingPartner && $inTenant && is_array($workingCo)):
                ?> · <?php echo e($envLabel); ?> <strong><?php echo e((string) ($workingCo['name'] ?? '')); ?></strong><?php
            endif;
            ?></span>
        </div>
        <div class="hq-impersonate-banner-actions">
            <?php if ($impersonatingPartner && $inTenant): ?>
                <a class="hq-impersonate-exit-btn" href="<?php echo e(accAppUrl('platform/exit_tenant.php')); ?>"
                   title="Torna alla console partner (resta in simulazione)">
                    Esci → console partner
                </a>
            <?php endif; ?>
            <form method="post" action="<?php echo e(accAppUrl('platform/impersonate.php')); ?>" class="hq-impersonate-banner-exit">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="stop">
                <button type="submit" class="hq-impersonate-exit-btn" title="Torna a platform">
                    Torna a platform
                </button>
            </form>
        </div>
    </div>
<?php elseif ($tenantConsoleBar): ?>
    <div class="hq-tenant-console-banner<?php echo $isPartner ? ' is-partner' : ' is-platform'; ?>" role="status">
        <div class="hq-impersonate-banner-text">
            <span><?php
                if ($isPartner && $workingIsOfficeRent) {
                    echo 'Ambiente affittuario (landlord)';
                } elseif ($isPartner) {
                    echo 'Ambiente cliente (partner)';
                } else {
                    echo 'Ambiente cliente (supporto Core-One)';
                }
                ?> · <strong><?php echo e((string) ($workingCo['name'] ?? '')); ?></strong><?php
                if ($tenantBarPartnerName !== ''):
                    ?> · canale <?php echo e($tenantBarPartnerName); ?><?php
                endif;
            ?></span>
        </div>
        <a class="hq-impersonate-exit-btn" href="<?php echo e(accAppUrl('platform/exit_tenant.php')); ?>"
           title="<?php echo $isPartner ? 'Torna alla console partner' : 'Torna alla Platform'; ?>">
            <?php echo $isPartner ? 'Esci → console partner' : 'Esci → Platform'; ?>
        </a>
    </div>
<?php endif; ?>
<div class="shell">
    <aside class="side">
        <a class="brand" href="<?php echo e(accAppUrl($brandHref)); ?>">
            <?php echo accBrandMarkHtml($pdo); ?>
            <span>
                <strong><?php echo e($company); ?></strong>
                <small><?php echo e($brandSmall); ?></small>
            </span>
        </a>
        <nav aria-label="<?php echo e(__('nav.sections')); ?>">
            <?php if ($platformHome): ?>
                <p class="nav-section-label"><?php echo e(__('nav.section_saas')); ?></p>
            <?php elseif ($partnerHome): ?>
                <p class="nav-section-label"><?php echo e(__('nav.section_partner')); ?></p>
            <?php elseif ($inTenant): ?>
                <p class="nav-section-label"><?php echo e(!empty($workingIsOfficeRent) ? __('nav.section_or') : __('nav.section_tenant')); ?></p>
            <?php endif; ?>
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
                        <span><?php echo e($settingsLabel); ?></span>
                    </summary>
                    <div class="nav-sub">
                        <?php foreach ($settingsNav as $href => $item): ?>
                            <?php
                            $navOn = $active === $href
                                || (in_array($href, ['admin/branches.php', 'admin/gates.php', 'admin/rfid_badges.php', 'admin/zones.php', 'admin/edge_devices.php'], true)
                                    && in_array($active, $sitesHubPages, true));
                            ?>
                            <a class="<?php echo $navOn ? 'is-on' : ''; ?>" href="<?php echo e(accAppUrl($href)); ?>">
                                <?php echo accIcon($item[1]); ?>
                                <span><?php echo e($item[0]); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
            <?php if ($inTenant && $isPlatform): ?>
                <a class="nav-exit-platform" href="<?php echo e(accAppUrl('platform/exit_tenant.php')); ?>">
                    <?php echo accIcon('settings'); ?>
                    <span><?php echo e(__('nav.back_platform')); ?></span>
                </a>
            <?php elseif ($inTenant && $isPartner): ?>
                <a class="nav-exit-platform" href="<?php echo e(accAppUrl('platform/exit_tenant.php')); ?>">
                    <?php echo accIcon('settings'); ?>
                    <span><?php echo e(__('nav.back_partner')); ?></span>
                </a>
            <?php endif; ?>
        </nav>
        <script>
        (function () {
            var nav = document.querySelector('.side nav');
            if (!nav) return;
            var key = 'hqSideNavScroll';
            try {
                var saved = sessionStorage.getItem(key);
                if (saved !== null) nav.scrollTop = parseInt(saved, 10) || 0;
            } catch (e) {}
            function save() {
                try { sessionStorage.setItem(key, String(nav.scrollTop)); } catch (err) {}
            }
            nav.addEventListener('scroll', save, { passive: true });
            nav.addEventListener('click', function (e) {
                if (e.target.closest && e.target.closest('a')) save();
            });
        })();
        </script>
        <div class="side-user">
            <strong><?php echo e((string) ($user['full_name'] ?? '')); ?></strong>
            <span class="side-role"><?php echo e($roleHint); ?></span>
            <form class="hq-lang-form" method="get" action="">
                <?php
                foreach ($_GET as $gk => $gv) {
                    if ($gk === 'lang' || !is_scalar($gv)) {
                        continue;
                    }
                    echo '<input type="hidden" name="' . e((string) $gk) . '" value="' . e((string) $gv) . '">';
                }
                echo hqAppLangSelectHtml('lang');
                ?>
            </form>
            <a href="<?php echo e(accAppUrl('profile.php')); ?>"><?php echo e(__('common.profile')); ?></a>
            <a href="<?php echo e(accAppUrl('logout.php')); ?>"><?php echo e(__('common.logout')); ?></a>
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
    ?>
            </div>
            <footer class="app-footer" role="contentinfo">
                <?php
                if (!function_exists('legalPlaceholders')) {
                    $legalCommon = dirname(__DIR__) . '/legal/_common.php';
                    if (is_file($legalCommon)) {
                        require_once $legalCommon;
                    }
                }
                $legalCore = function_exists('legalPlaceholders') ? legalPlaceholders() : [
                    'legal_name' => 'Core-One Srl',
                    'vat' => '18443011004',
                    'address' => 'Via Umberto Calosso, 18 – 00155 Roma (RM)',
                    'pec_email' => 'coreone@legalmail.it',
                    'rea' => 'RM - 1784845',
                    'share_capital' => '€ 10.000,00 i.v.',
                    'privacy_email' => 'privacy@core-one.eu',
                ];
                ?>
                <p class="app-footer-company">
                    <?php echo e((string) $legalCore['legal_name']); ?>
                    — <?php echo e((string) $legalCore['address']); ?>
                    — P.IVA/C.F. <?php echo e((string) $legalCore['vat']); ?>
                    — REA <?php echo e((string) $legalCore['rea']); ?>
                    — Cap. soc. <?php echo e((string) $legalCore['share_capital']); ?>
                    — PEC <?php echo e((string) $legalCore['pec_email']); ?>
                    — <a href="mailto:<?php echo e((string) $legalCore['privacy_email']); ?>"><?php echo e((string) $legalCore['privacy_email']); ?></a>
                </p>
                <nav aria-label="<?php echo e(__('footer.legal_nav')); ?>">
                    <a href="<?php echo e(accAppUrl('legal/index.php')); ?>"><?php echo e(__('footer.legal_draft')); ?></a>
                    <span aria-hidden="true">·</span>
                    <a href="<?php echo e(accAppUrl('legal/privacy.php')); ?>"><?php echo e(__('footer.privacy')); ?></a>
                    <span aria-hidden="true">·</span>
                    <a href="<?php echo e(accAppUrl('legal/termini.php')); ?>"><?php echo e(__('footer.terms')); ?></a>
                    <span aria-hidden="true">·</span>
                    <a href="<?php echo e(accAppUrl('legal/dpa.php')); ?>"><?php echo e(__('footer.dpa')); ?></a>
                </nav>
            </footer>
        </div>
    </div>
<script src="<?php echo e(accAppUrl('js/hq-dialog.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/hq-dialog.js')); ?>" defer></script>
<script src="<?php echo e(accAppUrl('js/hq-help.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/hq-help.js')); ?>" defer></script>
<script src="<?php echo e(accAppUrl('js/hq-color.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/hq-color.js')); ?>" defer></script>
</body>
</html>
    <?php
}

function accKioskHeaders(): void
{
    if (!headers_sent()) {
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    }
}

function accKioskStart(PDO $pdo, array $gate, string $title, bool $emergency = false, bool $stage = false, ?int $tenantCompanyId = null): void
{
    $buildingPartner = null;
    if (function_exists('hqGateIsBuildingTotem') && hqGateIsBuildingTotem($gate) && function_exists('hqPartnerForGate')) {
        $buildingPartner = hqPartnerForGate($pdo, $gate);
    }
    $tenantCid = $tenantCompanyId !== null ? (int) $tenantCompanyId : 0;
    if ($tenantCid <= 0 && !empty($GLOBALS['hq_kiosk_tenant_company_id'])) {
        $tenantCid = (int) $GLOBALS['hq_kiosk_tenant_company_id'];
    }
    $GLOBALS['hq_kiosk_building_partner'] = $buildingPartner;
    $GLOBALS['hq_kiosk_tenant_company_id'] = $tenantCid;

    if ($tenantCid > 0) {
        $co = function_exists('hqCompanyById') ? hqCompanyById($pdo, $tenantCid) : null;
        $company = $co ? (string) ($co['name'] ?? 'Azienda') : accCompany($pdo);
    } elseif ($buildingPartner) {
        $company = function_exists('hqOrPartnerDisplayName')
            ? hqOrPartnerDisplayName($buildingPartner)
            : (string) ($buildingPartner['firm_name'] ?? 'Office Rent');
    } else {
        $company = accCompany($pdo);
    }
    $theme = accBrandTheme($pdo, $tenantCid > 0 ? $tenantCid : null);
    $siteLex = function_exists('hqSiteLexiconForGate') ? hqSiteLexiconForGate($pdo, $gate) : hqSiteLexicon('office');
    $GLOBALS['hq_kiosk_site_lex'] = $siteLex;
    $bodyClass = 'kiosk';
    $siteKind = (string) ($siteLex['kind'] ?? 'office');
    if ($siteKind === 'cantiere') {
        $bodyClass .= ' is-site-cantiere';
    } elseif ($siteKind === 'warehouse') {
        $bodyClass .= ' is-site-warehouse';
    } else {
        $bodyClass .= ' is-site-office';
    }
    if ($buildingPartner) {
        $bodyClass .= ' is-building-or';
        if ($tenantCid > 0) {
            $bodyClass .= ' is-tenant-brand';
        }
    }
    if ($emergency) {
        $bodyClass .= ' is-emergency';
    }
    if ($stage) {
        $bodyClass .= ' is-welcome is-stage';
    }
    ?>
<!DOCTYPE html>
<html lang="<?php echo e(function_exists('hqHtmlLang') ? hqHtmlLang() : 'it'); ?>">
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
    <link rel="preload" href="<?php echo e(accAppUrl('fonts/SourceSans3-Regular.woff2')); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?php echo e(accAppUrl('fonts/SourceSans3-Bold.woff2')); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/css/app.css')); ?>">
    <?php echo accBrandThemeStyleHtml($pdo, $tenantCid > 0 ? $tenantCid : null); ?>
    <?php echo accFaviconLinksHtml(); ?>
    <link rel="manifest" href="<?php echo e(accAppUrl('kiosk/manifest.php?g=' . urlencode((string) $gate['token']))); ?>">
</head>
<body class="<?php echo e($bodyClass); ?>">
<a class="skip" href="#contenuto"><?php echo e(__('common.skip')); ?></a>
<?php echo function_exists('hqJsI18nScript') && function_exists('hqKioskJsI18nKeys') ? hqJsI18nScript(hqKioskJsI18nKeys()) : ''; ?>
<?php echo function_exists('hqKioskLangPickerHtml') ? hqKioskLangPickerHtml() : ''; ?>
<?php if (!$stage): ?>
<header class="kiosk-top">
    <button type="button" class="brand" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . urlencode((string) $gate['token']))); ?>">
        <?php
        if ($tenantCid > 0) {
            echo accBrandMarkHtml($pdo, 'brand-mark', $tenantCid);
        } elseif ($buildingPartner) {
            echo '<span class="brand-mark" aria-hidden="true">OR</span>';
        } else {
            echo accBrandMarkHtml($pdo);
        }
        ?>
        <span>
            <strong><?php echo e($company); ?></strong>
            <small><?php echo e((string) $gate['name']); ?><?php
                if ($buildingPartner && $tenantCid <= 0) {
                    echo ' · ' . __('kiosk.building');
                } elseif (($siteLex['kind'] ?? '') === 'cantiere') {
                    echo ' · ' . __('kiosk.cantiere');
                } elseif (($siteLex['kind'] ?? '') === 'warehouse') {
                    echo ' · ' . __('kiosk.warehouse');
                }
            ?></small>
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
function accKioskStageBegin(PDO $pdo, string $ariaLabel = 'HostIQ', ?array $gate = null): array
{
    $gate = $gate ?? ($GLOBALS['hq_kiosk_gate'] ?? null);
    if (is_array($gate) && function_exists('hqOrKioskWelcomePlaylist')) {
        $playlist = hqOrKioskWelcomePlaylist($pdo, $gate);
    } else {
        $playlist = accKioskWelcomePlaylist($pdo);
    }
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
    $siteLex = $GLOBALS['hq_kiosk_site_lex'] ?? (function_exists('hqSiteLexicon') ? hqSiteLexicon('office') : [
        'emergency_aria' => __('site.office.emergency_aria'),
    ]);
    ?>
</main>
<p class="kiosk-legal-foot">
    <a href="<?php echo e(accAppUrl('legal/privacy.php')); ?>" target="_blank" rel="noopener"><?php echo e(__('kiosk.privacy')); ?></a>
</p>
<p class="kiosk-powered">Powered by Core-One Srl</p>
<?php if ($showEmergency): ?>
<button
    type="button"
    class="emergency-fab"
    data-emergency-hold="3000"
    data-emergency-url="<?php echo e(accAppUrl('kiosk/emergenza.php?g=' . urlencode((string) $gate['token']))); ?>"
    aria-label="<?php echo e(__('kiosk.emergency_hold_aria', ['detail' => (string) $siteLex['emergency_aria']])); ?>"
    title="<?php echo e(__('kiosk.emergency_hold')); ?>"
>
    <span class="emergency-fab-progress" aria-hidden="true"></span>
    <span class="emergency-fab-icon"><?php echo accIcon('alert'); ?></span>
</button>
<?php endif; ?>
<script src="<?php echo e(accAppUrl('js/kiosk-media.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/kiosk-media.js')); ?>"></script>
<script src="<?php echo e(accAppUrl('js/kiosk-nav.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/kiosk-nav.js')); ?>"></script>
<script src="<?php echo e(accAppUrl('js/kiosk-emergency-fab.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/kiosk-emergency-fab.js')); ?>"></script>
<script src="<?php echo e(accAppUrl('js/hq-help.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/hq-help.js')); ?>" defer></script>
<script>
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(<?php echo json_encode(accAppUrl('kiosk/sw.js')); ?>).catch(function () { /* ignore */ });
}
</script>
</body>
</html>
    <?php
}
