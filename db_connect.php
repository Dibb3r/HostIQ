<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/security/bootstrap.php';
hqSecurityHeaders();
hqSecureSession('HOSTIQSESSID', '/');

require_once __DIR__ . '/includes/config_load.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/i18n.php';
require_once __DIR__ . '/includes/list_filters.php';
require_once __DIR__ . '/includes/brand.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/directory.php';
require_once __DIR__ . '/includes/rooms_schema.php';
require_once __DIR__ . '/includes/o365.php';
require_once __DIR__ . '/includes/google_mail.php';
require_once __DIR__ . '/includes/google_calendar.php';
require_once __DIR__ . '/includes/smtp_mail.php';
require_once __DIR__ . '/includes/mail_providers.php';
require_once __DIR__ . '/includes/whatsapp.php';
require_once __DIR__ . '/includes/mail_log.php';
require_once __DIR__ . '/includes/rooms.php';
require_once __DIR__ . '/includes/assembly_points.php';
require_once __DIR__ . '/includes/tenant_schema.php';
require_once __DIR__ . '/includes/billing.php';
require_once __DIR__ . '/includes/quote_pdf.php';
require_once __DIR__ . '/includes/tenant.php';
require_once __DIR__ . '/includes/partners.php';
require_once __DIR__ . '/includes/office_rent.php';
require_once __DIR__ . '/includes/stats.php';
require_once __DIR__ . '/includes/platform_mail.php';
require_once __DIR__ . '/includes/password_policy.php';
require_once __DIR__ . '/includes/usage_alerts.php';
require_once __DIR__ . '/includes/onboarding.php';
require_once __DIR__ . '/includes/qr.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/mail_brand.php';
require_once __DIR__ . '/includes/visits.php';
require_once __DIR__ . '/includes/events.php';
require_once __DIR__ . '/includes/privacy.php';
require_once __DIR__ . '/includes/legal_accept.php';
require_once __DIR__ . '/includes/rfid_badges.php';
require_once __DIR__ . '/includes/presenze.php';
require_once __DIR__ . '/includes/emergency.php';
require_once __DIR__ . '/includes/edge_devices.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/impersonate.php';
require_once __DIR__ . '/includes/kiosk_media.php';

date_default_timezone_set(accCfg('APP_TIMEZONE', 'Europe/Rome'));

try {
    $pdo = new PDO(
        'mysql:host=' . accCfg('DB_HOST', 'db') . ';dbname=' . accCfg('DB_NAME', 'hostiq') . ';charset=utf8mb4',
        accCfg('DB_USER', 'hostiq'),
        accCfg('DB_PASS', accCfg('DB_PASSWORD', '')),
        accPdoOptions()
    );
    // Allinea CURRENT_TIMESTAMP / NOW() MySQL al fuso app (es. Europe/Rome),
    // altrimenti i log restano 1h indietro rispetto a accNow() (container spesso in UTC).
    try {
        $offset = (new DateTimeImmutable('now', accTimezone()))->format('P');
        $pdo->exec('SET time_zone = ' . $pdo->quote($offset));
    } catch (Throwable $e) {
        // ignore
    }
    migrateHostIqSchema($pdo);
    if (function_exists('hqAssemblyEnsureSchema')) {
        try {
            hqAssemblyEnsureSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    if (function_exists('hqI18nEnsureSchema')) {
        try {
            hqI18nEnsureSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    if (function_exists('hqPartnersEnsureSchema')) {
        try {
            hqPartnersEnsureSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    if (function_exists('hqOfficeRentEnsureSchema')) {
        try {
            hqOfficeRentEnsureSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    if (function_exists('hqEventsEnsureSchema')) {
        try {
            hqEventsEnsureSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    if (function_exists('hqMailLogEnsureSchema')) {
        try {
            hqMailLogEnsureSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    if (function_exists('hqEdgeDevicesEnsureSchema')) {
        try {
            hqEdgeDevicesEnsureSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    try {
        // Non riassegnare i totem building Office Rent (partner_id valorizzato).
        $hasPartnerCol = (bool) $pdo->query("SHOW COLUMNS FROM gates LIKE 'partner_id'")->fetch();
        $orphanSql = $hasPartnerCol
            ? 'SELECT COUNT(*) FROM gates WHERE sd_branch_id = 0 AND (partner_id IS NULL OR partner_id = 0)'
            : 'SELECT COUNT(*) FROM gates WHERE sd_branch_id = 0';
        $orphan = (int) $pdo->query($orphanSql)->fetchColumn();
        if ($orphan > 0) {
            $branchId = accDefaultBranchId();
            if ($branchId > 0) {
                $upd = $hasPartnerCol
                    ? 'UPDATE gates SET sd_branch_id = ? WHERE sd_branch_id = 0 AND (partner_id IS NULL OR partner_id = 0)'
                    : 'UPDATE gates SET sd_branch_id = ? WHERE sd_branch_id = 0';
                $pdo->prepare($upd)->execute([$branchId]);
            }
        }
    } catch (Throwable $e) {
        // ignore
    }
} catch (Throwable $e) {
    if (PHP_SAPI === 'cli' || (function_exists('hqIsLoopback') && hqIsLoopback())) {
        http_response_code(503);
        exit('Database HostIQ non pronto. Apri install.php da questo PC oppure avvia docker compose.');
    }
    hqSafeDbError();
}

$script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$public = in_array($script, ['login.php', 'qr.php', 'pass.php', 'badge.php', 'media.php', 'logo.php', 'muster.php', 't.php', 'referents.php', 'shift.php'], true)
    || $dir === 'kiosk'
    || $dir === 'api'
    || $dir === 'legal';

if (PHP_SAPI !== 'cli' && $public && function_exists('hqPublicRateLimitOrExit')) {
    hqPublicRateLimitOrExit($script, $dir);
}

if (PHP_SAPI !== 'cli' && isset($pdo) && $pdo instanceof PDO && function_exists('hqEnsurePasswordPolicySchema')) {
    try {
        hqEnsurePasswordPolicySchema($pdo);
    } catch (Throwable $e) {
        // ignore
    }
}

if (PHP_SAPI !== 'cli' && !$public && !accUser()) {
    $next = $_SERVER['REQUEST_URI'] ?? '';
    $_SESSION['acc_next'] = $next;
    header('Location: ' . accAppUrl('login.php'));
    exit;
}

// Ricarica utente e forza cambio password se richiesto.
if (
    PHP_SAPI !== 'cli'
    && !$public
    && isset($pdo)
    && $pdo instanceof PDO
    && accUser()
    && function_exists('accRefreshSessionUser')
) {
    $fresh = accRefreshSessionUser($pdo);
    if (!$fresh) {
        header('Location: ' . accAppUrl('login.php'));
        exit;
    }
    if (
        function_exists('accMustForcePasswordChange')
        && accMustForcePasswordChange($fresh)
        && !(function_exists('hqIsImpersonating') && hqIsImpersonating())
        && !in_array($script, ['profile.php', 'logout.php'], true)
    ) {
        header('Location: ' . accPasswordChangeRequiredUrl());
        exit;
    }
    if (
        function_exists('hqLegalAcceptShouldForce')
        && hqLegalAcceptShouldForce($pdo)
        && !(function_exists('hqIsImpersonating') && hqIsImpersonating())
        && !in_array($script, ['profile.php', 'logout.php'], true)
        && $dir !== 'legal'
    ) {
        header('Location: ' . accAppUrl('legal/accept.php'));
        exit;
    }
}

if (PHP_SAPI !== 'cli' && function_exists('hqI18nBoot')) {
    hqI18nBoot(isset($pdo) && $pdo instanceof PDO ? $pdo : null);
}
