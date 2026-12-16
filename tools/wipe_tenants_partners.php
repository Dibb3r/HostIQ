<?php

declare(strict_types=1);

/**
 * Cancella tenant (aziende clienti) e partner, con dati operativi collegati.
 * Conserva: utenti platform, listino (billing_plans), settings globali / posta Core-One.
 *
 * Uso:
 *   php tools/wipe_tenants_partners.php --confirm=WIPE
 *   php tools/wipe_tenants_partners.php --confirm=WIPE --dry-run
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Solo CLI.\n");
    exit(1);
}

require dirname(__DIR__) . '/db_connect.php';

$confirm = '';
$dryRun = false;
foreach ($argv as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif (str_starts_with($arg, '--confirm=')) {
        $confirm = substr($arg, strlen('--confirm='));
    }
}

if ($confirm !== 'WIPE') {
    fwrite(STDERR, "Rifiutato: passa --confirm=WIPE (opzionale --dry-run).\n");
    exit(2);
}

hqEnsureTenantSchema($pdo);
if (function_exists('hqPartnersEnsureSchema')) {
    hqPartnersEnsureSchema($pdo);
}
if (function_exists('hqBillingEnsureSchema')) {
    hqBillingEnsureSchema($pdo);
}
if (function_exists('hqEnsureRoomsSchema')) {
    hqEnsureRoomsSchema($pdo);
}
if (function_exists('hqEdgeDevicesEnsureSchema')) {
    hqEdgeDevicesEnsureSchema($pdo);
}

/**
 * @return list<string>
 */
function wipeTables(PDO $pdo): array
{
    $st = $pdo->query('SHOW TABLES');
    $rows = $st ? ($st->fetchAll(PDO::FETCH_NUM) ?: []) : [];
    $out = [];
    foreach ($rows as $r) {
        $out[] = (string) $r[0];
    }
    return $out;
}

function wipeCount(PDO $pdo, string $sql): int
{
    try {
        return (int) $pdo->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        return -1;
    }
}

function wipeTableExists(array $tables, string $name): bool
{
    return in_array($name, $tables, true);
}

/**
 * @param list<string> $sqls
 */
function wipeExec(PDO $pdo, array $sqls, bool $dryRun): void
{
    foreach ($sqls as $sql) {
        echo ($dryRun ? '[dry-run] ' : '') . $sql . "\n";
        if (!$dryRun) {
            $pdo->exec($sql);
        }
    }
}

$tables = wipeTables($pdo);

$before = [
    'companies' => wipeCount($pdo, 'SELECT COUNT(*) FROM companies'),
    'partners' => wipeTableExists($tables, 'partners') ? wipeCount($pdo, 'SELECT COUNT(*) FROM partners') : 0,
    'users_platform' => wipeCount(
        $pdo,
        "SELECT COUNT(*) FROM users WHERE role IN ('platform','admin')
         AND (company_id IS NULL OR company_id = 0)
         AND (partner_id IS NULL OR partner_id = 0)"
    ),
    'users_other' => wipeCount(
        $pdo,
        "SELECT COUNT(*) FROM users WHERE NOT (
            role IN ('platform','admin')
            AND (company_id IS NULL OR company_id = 0)
            AND (partner_id IS NULL OR partner_id = 0)
         )"
    ),
    'orders' => wipeTableExists($tables, 'company_orders') ? wipeCount($pdo, 'SELECT COUNT(*) FROM company_orders') : 0,
    'people' => wipeCount($pdo, 'SELECT COUNT(*) FROM people'),
    'branches' => wipeCount($pdo, 'SELECT COUNT(*) FROM branches'),
    'visits' => wipeCount($pdo, 'SELECT COUNT(*) FROM visits'),
    'billing_plans' => wipeTableExists($tables, 'billing_plans') ? wipeCount($pdo, 'SELECT COUNT(*) FROM billing_plans') : 0,
];

echo "=== Prima ===\n";
foreach ($before as $k => $v) {
    echo "{$k}: {$v}\n";
}

if ($before['users_platform'] < 1) {
    fwrite(STDERR, "Abort: nessun utente platform trovato — non cancello nulla.\n");
    exit(3);
}

$sqls = [];

// Disabilita FK per ordine di wipe indipendente dalle constraint.
$sqls[] = 'SET FOREIGN_KEY_CHECKS=0';

// Dati operativi (tenant / globali legacy)
$operational = [
    'meeting_booking_attendees',
    'meeting_bookings',
    'meeting_rooms',
    'emergency_people',
    'emergency_events',
    'visits',
    'badges',
    'rfid_badges',
    'privacy_acks',
    'kiosk_media',
    'gates',
    'zones',
    'people',
    'branches',
    'edge_devices',
    'company_settings',
    'company_payments',
    'company_orders',
];
foreach ($operational as $t) {
    if (wipeTableExists($tables, $t)) {
        $sqls[] = 'DELETE FROM `' . $t . '`';
    }
}

// Quote / richieste se presenti
foreach (['company_quote_requests', 'quote_requests', 'hardware_quotes'] as $t) {
    if (wipeTableExists($tables, $t)) {
        $sqls[] = 'DELETE FROM `' . $t . '`';
    }
}

// Mail log legate a company (se colonna esiste → delete all tenant noise; keep platform logs optional)
if (wipeTableExists($tables, 'email_logs')) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM email_logs')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (in_array('company_id', $cols, true)) {
            $sqls[] = 'DELETE FROM email_logs WHERE company_id IS NOT NULL AND company_id > 0';
        }
    } catch (Throwable $e) {
        // ignore
    }
}

// Audit tenant-scoped
if (wipeTableExists($tables, 'audit_log')) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM audit_log')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (in_array('company_id', $cols, true)) {
            $sqls[] = 'DELETE FROM audit_log WHERE company_id IS NOT NULL AND company_id > 0';
        }
    } catch (Throwable $e) {
        // ignore
    }
}

// Utenti non platform (clienti + partner)
$sqls[] = "DELETE FROM users WHERE NOT (
    role IN ('platform','admin')
    AND (company_id IS NULL OR company_id = 0)
    AND (partner_id IS NULL OR partner_id = 0)
)";

// Tenant e partner
if (wipeTableExists($tables, 'companies')) {
    $sqls[] = 'DELETE FROM companies';
}
if (wipeTableExists($tables, 'partners')) {
    $sqls[] = 'DELETE FROM partners';
}

// Login attempts residuali
if (wipeTableExists($tables, 'login_attempts')) {
    $sqls[] = 'DELETE FROM login_attempts';
}

// Log email (anche con company_id NULL: i preventivi legacy non sempre scrivevano lo scope)
if (wipeTableExists($tables, 'email_logs')) {
    $sqls[] = 'DELETE FROM email_logs';
}

// Audit operativo (resta solo eventuale riga di wipe)
if (wipeTableExists($tables, 'audit_log')) {
    $sqls[] = 'DELETE FROM audit_log';
}

// Identità globale legacy (non deve ricreare un tenant fantasma / sporcare Pagamenti)
$sqls[] = "DELETE FROM settings WHERE skey IN (
    'company_name','company_logo',
    'brand_primary_hex','brand_primary_pantone',
    'brand_secondary_hex','brand_secondary_pantone'
)";
$sqls[] = "INSERT INTO settings (skey, svalue) VALUES ('company_name', 'Core-One')
           ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)";

$sqls[] = 'SET FOREIGN_KEY_CHECKS=1';

wipeExec($pdo, $sqls, $dryRun);

if (!$dryRun && function_exists('accAudit')) {
    try {
        accAudit($pdo, 'platform.wipe_tenants_partners', 'system', null, [
            'before' => $before,
        ]);
    } catch (Throwable $e) {
        // ignore
    }
}

$after = [
    'companies' => wipeCount($pdo, 'SELECT COUNT(*) FROM companies'),
    'partners' => wipeTableExists($tables, 'partners') ? wipeCount($pdo, 'SELECT COUNT(*) FROM partners') : 0,
    'users_platform' => wipeCount(
        $pdo,
        "SELECT COUNT(*) FROM users WHERE role IN ('platform','admin')
         AND (company_id IS NULL OR company_id = 0)
         AND (partner_id IS NULL OR partner_id = 0)"
    ),
    'users_other' => wipeCount(
        $pdo,
        "SELECT COUNT(*) FROM users WHERE NOT (
            role IN ('platform','admin')
            AND (company_id IS NULL OR company_id = 0)
            AND (partner_id IS NULL OR partner_id = 0)
         )"
    ),
    'orders' => wipeTableExists($tables, 'company_orders') ? wipeCount($pdo, 'SELECT COUNT(*) FROM company_orders') : 0,
    'people' => wipeCount($pdo, 'SELECT COUNT(*) FROM people'),
    'branches' => wipeCount($pdo, 'SELECT COUNT(*) FROM branches'),
    'visits' => wipeCount($pdo, 'SELECT COUNT(*) FROM visits'),
    'billing_plans' => wipeTableExists($tables, 'billing_plans') ? wipeCount($pdo, 'SELECT COUNT(*) FROM billing_plans') : 0,
];

echo "=== Dopo ===\n";
foreach ($after as $k => $v) {
    echo "{$k}: {$v}\n";
}

if (!$dryRun) {
    echo "OK: tenant/partner cancellati. Listino e account platform conservati.\n";
} else {
    echo "Dry-run completato (nessuna modifica).\n";
}
