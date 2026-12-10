<?php

declare(strict_types=1);

/**
 * Listino HostIQ: piani, quote iniziale (antenne RFID + badge), rinnovo mensile solo utenti.
 */

function hqBillingEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    // Solo migrate tenant (niente hqEnsureTenantSchema: evita ricorsione con billing).
    if (function_exists('migrateHostIqTenantSchema')) {
        migrateHostIqTenantSchema($pdo);
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS billing_plans (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          code VARCHAR(32) NOT NULL,
          name VARCHAR(120) NOT NULL,
          included_users INT UNSIGNED NOT NULL DEFAULT 100,
          user_month_cents INT UNSIGNED NOT NULL DEFAULT 50,
          antenna_cents INT UNSIGNED NOT NULL DEFAULT 0,
          badge_cents INT UNSIGNED NOT NULL DEFAULT 0,
          badge_extra_min INT UNSIGNED NOT NULL DEFAULT 20,
          active TINYINT(1) NOT NULL DEFAULT 1,
          sort_order INT NOT NULL DEFAULT 0,
          notes VARCHAR(500) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_billing_plan_code (code),
          INDEX idx_billing_plan_active (active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS company_orders (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          company_id INT UNSIGNED NOT NULL,
          plan_id INT UNSIGNED NULL,
          kind ENUM('initial','addon','renewal') NOT NULL,
          employees_declared INT UNSIGNED NOT NULL DEFAULT 0,
          users_qty INT UNSIGNED NOT NULL DEFAULT 0,
          antennas_qty INT UNSIGNED NOT NULL DEFAULT 0,
          badges_qty INT UNSIGNED NOT NULL DEFAULT 0,
          user_unit_cents INT UNSIGNED NOT NULL DEFAULT 0,
          antenna_unit_cents INT UNSIGNED NOT NULL DEFAULT 0,
          badge_unit_cents INT UNSIGNED NOT NULL DEFAULT 0,
          users_amount_cents INT NOT NULL DEFAULT 0,
          antennas_amount_cents INT NOT NULL DEFAULT 0,
          badges_amount_cents INT NOT NULL DEFAULT 0,
          total_cents INT NOT NULL DEFAULT 0,
          monthly_cents INT NOT NULL DEFAULT 0,
          period_label VARCHAR(64) NOT NULL DEFAULT '',
          status ENUM('draft','pending','paid','canceled') NOT NULL DEFAULT 'pending',
          note VARCHAR(255) NOT NULL DEFAULT '',
          paid_at DATETIME NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_orders_company (company_id, created_at),
          INDEX idx_orders_kind (kind, status),
          CONSTRAINT fk_hq_order_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $companyCols = [
        'plan_id' => "ALTER TABLE companies ADD COLUMN plan_id INT UNSIGNED NULL AFTER plan",
        'billed_users' => "ALTER TABLE companies ADD COLUMN billed_users INT UNSIGNED NOT NULL DEFAULT 100 AFTER max_users",
        'antennas_qty' => "ALTER TABLE companies ADD COLUMN antennas_qty INT UNSIGNED NOT NULL DEFAULT 0 AFTER billed_users",
        'badges_qty' => "ALTER TABLE companies ADD COLUMN badges_qty INT UNSIGNED NOT NULL DEFAULT 0 AFTER antennas_qty",
        'employees_declared' => "ALTER TABLE companies ADD COLUMN employees_declared INT UNSIGNED NOT NULL DEFAULT 0 AFTER badges_qty",
    ];
    foreach ($companyCols as $col => $sql) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM companies LIKE " . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    try {
        $exists = $pdo->query("SHOW COLUMNS FROM company_payments LIKE 'order_id'")->fetch();
        if (!$exists) {
            $pdo->exec('ALTER TABLE company_payments ADD COLUMN order_id INT UNSIGNED NULL AFTER company_id');
            $pdo->exec('ALTER TABLE company_payments ADD COLUMN kind VARCHAR(32) NOT NULL DEFAULT \'manual\' AFTER order_id');
        }
    } catch (Throwable $e) {
        // ignore
    }

    $n = (int) $pdo->query('SELECT COUNT(*) FROM billing_plans')->fetchColumn();
    if ($n === 0) {
        $pdo->prepare(
            "INSERT INTO billing_plans
             (code, name, included_users, user_month_cents, antenna_cents, badge_cents, badge_extra_min, active, sort_order, notes)
             VALUES ('base', 'Piano base', 100, 50, 0, 0, 20, 1, 10,
                     'Canone mensile = utenti × 0,50 EUR. Costo iniziale = antenne RFID + badge.')"
        )->execute();
    }
}

/** @return list<array<string,mixed>> */
function hqBillingPlans(PDO $pdo, bool $activeOnly = false): array
{
    hqBillingEnsureSchema($pdo);
    $sql = 'SELECT * FROM billing_plans';
    if ($activeOnly) {
        $sql .= ' WHERE active = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, name ASC';
    return $pdo->query($sql)->fetchAll() ?: [];
}

function hqBillingPlanById(PDO $pdo, int $id): ?array
{
    hqBillingEnsureSchema($pdo);
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM billing_plans WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function hqBillingPlanByCode(PDO $pdo, string $code): ?array
{
    hqBillingEnsureSchema($pdo);
    $code = strtolower(trim($code));
    if ($code === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM billing_plans WHERE code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

function hqBillingDefaultPlan(PDO $pdo): ?array
{
    $plans = hqBillingPlans($pdo, true);
    return $plans[0] ?? null;
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,id?:int}
 */
function hqBillingPlanSave(PDO $pdo, array $in, int $id = 0): array
{
    hqBillingEnsureSchema($pdo);
    $code = strtolower(trim((string) ($in['code'] ?? '')));
    $name = trim((string) ($in['name'] ?? ''));
    $included = max(1, (int) ($in['included_users'] ?? 100));
    $userCents = max(0, (int) round((float) str_replace(',', '.', (string) ($in['user_month_eur'] ?? '0')) * 100));
    if (isset($in['user_month_cents'])) {
        $userCents = max(0, (int) $in['user_month_cents']);
    }
    $antennaCents = max(0, (int) round((float) str_replace(',', '.', (string) ($in['antenna_eur'] ?? '0')) * 100));
    if (isset($in['antenna_cents'])) {
        $antennaCents = max(0, (int) $in['antenna_cents']);
    }
    $badgeCents = max(0, (int) round((float) str_replace(',', '.', (string) ($in['badge_eur'] ?? '0')) * 100));
    if (isset($in['badge_cents'])) {
        $badgeCents = max(0, (int) $in['badge_cents']);
    }
    $extraMin = max(0, (int) ($in['badge_extra_min'] ?? 20));
    $active = !empty($in['active']) ? 1 : 0;
    $sort = (int) ($in['sort_order'] ?? 0);
    $notes = mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500);

    if ($name === '') {
        return ['ok' => false, 'error' => 'Nome piano obbligatorio.'];
    }
    if ($code === '' || !preg_match('/^[a-z0-9_\-]{2,32}$/', $code)) {
        return ['ok' => false, 'error' => 'Codice piano non valido (a-z, 0-9, _-, 2–32).'];
    }

    $dup = $pdo->prepare('SELECT id FROM billing_plans WHERE code = ? AND id <> ? LIMIT 1');
    $dup->execute([$code, $id]);
    if ($dup->fetch()) {
        return ['ok' => false, 'error' => 'Codice piano già in uso.'];
    }

    if ($id > 0) {
        if (!hqBillingPlanById($pdo, $id)) {
            return ['ok' => false, 'error' => 'Piano non trovato.'];
        }
        $pdo->prepare(
            'UPDATE billing_plans SET code=?, name=?, included_users=?, user_month_cents=?, antenna_cents=?,
                badge_cents=?, badge_extra_min=?, active=?, sort_order=?, notes=? WHERE id=?'
        )->execute([
            $code, $name, $included, $userCents, $antennaCents, $badgeCents, $extraMin, $active, $sort, $notes, $id,
        ]);
        return ['ok' => true, 'id' => $id];
    }

    $pdo->prepare(
        'INSERT INTO billing_plans
         (code, name, included_users, user_month_cents, antenna_cents, badge_cents, badge_extra_min, active, sort_order, notes)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $code, $name, $included, $userCents, $antennaCents, $badgeCents, $extraMin, $active, $sort, $notes,
    ]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function hqBillingFormatEur(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.') . ' EUR';
}

function hqBillingMinBadges(array $plan, int $employees): int
{
    $extra = (int) ($plan['badge_extra_min'] ?? 20);
    return max(0, $employees) + max(0, $extra);
}

/**
 * Calcolo preventivo (non persiste).
 *
 * @return array{
 *   ok:bool,error?:string,
 *   plan?:array,kind?:string,
 *   employees?:int,users?:int,antennas?:int,badges?:int,min_badges?:int,
 *   antennas_amount_cents?:int,badges_amount_cents?:int,users_amount_cents?:int,
 *   total_cents?:int,monthly_cents?:int
 * }
 */
function hqBillingQuote(PDO $pdo, array $plan, string $kind, array $in): array
{
    if (!in_array($kind, ['initial', 'addon', 'renewal'], true)) {
        return ['ok' => false, 'error' => 'Tipo ordine non valido.'];
    }

    $employees = max(0, (int) ($in['employees_declared'] ?? 0));
    $users = max(0, (int) ($in['users_qty'] ?? 0));
    $antennas = max(0, (int) ($in['antennas_qty'] ?? 0));
    $badges = max(0, (int) ($in['badges_qty'] ?? 0));
    $minBadges = hqBillingMinBadges($plan, $employees);

    $userUnit = (int) ($plan['user_month_cents'] ?? 0);
    $antennaUnit = (int) ($plan['antenna_cents'] ?? 0);
    $badgeUnit = (int) ($plan['badge_cents'] ?? 0);

    if ($kind === 'initial') {
        if ($users <= 0) {
            $users = (int) ($plan['included_users'] ?? 100);
        }
        if ($badges < $minBadges) {
            return [
                'ok' => false,
                'error' => 'Badge minimi: dipendenti (' . $employees . ') + ' . (int) ($plan['badge_extra_min'] ?? 20)
                    . ' = ' . $minBadges . '.',
            ];
        }
        if ($antennas < 1) {
            return ['ok' => false, 'error' => 'Indica almeno 1 antenna RFID (punto di raccolta).'];
        }
        // Costo iniziale = solo hardware (antenne + badge). Canone mensile separato.
        $antAmt = $antennas * $antennaUnit;
        $badAmt = $badges * $badgeUnit;
        $monthly = $users * $userUnit;
        return [
            'ok' => true,
            'plan' => $plan,
            'kind' => $kind,
            'employees' => $employees,
            'users' => $users,
            'antennas' => $antennas,
            'badges' => $badges,
            'min_badges' => $minBadges,
            'user_unit_cents' => $userUnit,
            'antenna_unit_cents' => $antennaUnit,
            'badge_unit_cents' => $badgeUnit,
            'antennas_amount_cents' => $antAmt,
            'badges_amount_cents' => $badAmt,
            'users_amount_cents' => 0,
            'total_cents' => $antAmt + $badAmt,
            'monthly_cents' => $monthly,
        ];
    }

    if ($kind === 'renewal') {
        if ($users <= 0) {
            return ['ok' => false, 'error' => 'Indica il numero di utenti fatturati.'];
        }
        $usersAmt = $users * $userUnit;
        return [
            'ok' => true,
            'plan' => $plan,
            'kind' => $kind,
            'employees' => $employees,
            'users' => $users,
            'antennas' => 0,
            'badges' => 0,
            'min_badges' => $minBadges,
            'user_unit_cents' => $userUnit,
            'antenna_unit_cents' => $antennaUnit,
            'badge_unit_cents' => $badgeUnit,
            'antennas_amount_cents' => 0,
            'badges_amount_cents' => 0,
            'users_amount_cents' => $usersAmt,
            'total_cents' => $usersAmt,
            'monthly_cents' => $usersAmt,
        ];
    }

    // addon: incrementi
    if ($users === 0 && $antennas === 0 && $badges === 0) {
        return ['ok' => false, 'error' => 'Indica almeno un incremento (utenti, antenne o badge).'];
    }
    $antAmt = $antennas * $antennaUnit;
    $badAmt = $badges * $badgeUnit;
    // Nuovi utenti: nessun one-shot, aggiornano solo il canone mensile futuro
    return [
        'ok' => true,
        'plan' => $plan,
        'kind' => $kind,
        'employees' => $employees,
        'users' => $users,
        'antennas' => $antennas,
        'badges' => $badges,
        'min_badges' => $minBadges,
        'user_unit_cents' => $userUnit,
        'antenna_unit_cents' => $antennaUnit,
        'badge_unit_cents' => $badgeUnit,
        'antennas_amount_cents' => $antAmt,
        'badges_amount_cents' => $badAmt,
        'users_amount_cents' => 0,
        'total_cents' => $antAmt + $badAmt,
        'monthly_delta_cents' => $users * $userUnit,
        'monthly_cents' => 0,
    ];
}

/**
 * @return array{ok:bool,error?:string,order_id?:int,payment_id?:int,quote?:array}
 */
function hqBillingPlaceOrder(
    PDO $pdo,
    int $companyId,
    string $kind,
    array $in,
    string $status = 'paid',
    string $period = '',
    string $note = ''
): array {
    hqBillingEnsureSchema($pdo);
    $company = hqCompanyById($pdo, $companyId);
    if (!$company) {
        return ['ok' => false, 'error' => 'Azienda non valida.'];
    }

    $planId = (int) ($in['plan_id'] ?? ($company['plan_id'] ?? 0));
    $plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : null;
    if (!$plan) {
        $plan = hqBillingDefaultPlan($pdo);
    }
    if (!$plan) {
        return ['ok' => false, 'error' => 'Nessun piano listino configurato.'];
    }

    // Per addon: employees = dichiarati azienda (per info); utenti/antenne/badge = delta
    if ($kind === 'addon') {
        $in['employees_declared'] = (int) ($company['employees_declared'] ?? 0);
        $currentBadges = (int) ($company['badges_qty'] ?? 0);
        $addBadges = max(0, (int) ($in['badges_qty'] ?? 0));
        if ($addBadges > 0) {
            $min = hqBillingMinBadges($plan, (int) ($company['employees_declared'] ?? 0));
            if ($currentBadges + $addBadges < $min) {
                return [
                    'ok' => false,
                    'error' => 'Dopo l’acquisto i badge devono restare almeno ' . $min
                        . ' (dipendenti + ' . (int) ($plan['badge_extra_min'] ?? 20) . ').',
                ];
            }
        }
    }
    if ($kind === 'renewal') {
        if (empty($in['users_qty'])) {
            $in['users_qty'] = (int) ($company['billed_users'] ?? ($plan['included_users'] ?? 100));
        }
        $in['employees_declared'] = (int) ($company['employees_declared'] ?? 0);
    }

    $quote = hqBillingQuote($pdo, $plan, $kind, $in);
    if (empty($quote['ok'])) {
        return ['ok' => false, 'error' => (string) ($quote['error'] ?? 'Preventivo non valido.')];
    }

    if (!in_array($status, ['draft', 'pending', 'paid', 'canceled'], true)) {
        $status = 'pending';
    }
    if ($period === '') {
        $period = date('Y-m');
    }

    $pdo->prepare(
        'INSERT INTO company_orders (
            company_id, plan_id, kind, employees_declared, users_qty, antennas_qty, badges_qty,
            user_unit_cents, antenna_unit_cents, badge_unit_cents,
            users_amount_cents, antennas_amount_cents, badges_amount_cents,
            total_cents, monthly_cents, period_label, status, note, paid_at
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $companyId,
        (int) $plan['id'],
        $kind,
        (int) $quote['employees'],
        (int) $quote['users'],
        (int) $quote['antennas'],
        (int) $quote['badges'],
        (int) $quote['user_unit_cents'],
        (int) $quote['antenna_unit_cents'],
        (int) $quote['badge_unit_cents'],
        (int) $quote['users_amount_cents'],
        (int) $quote['antennas_amount_cents'],
        (int) $quote['badges_amount_cents'],
        (int) $quote['total_cents'],
        (int) ($quote['monthly_cents'] ?? ($quote['monthly_delta_cents'] ?? 0)),
        $period,
        $status,
        mb_substr(trim($note), 0, 255),
        $status === 'paid' ? date('Y-m-d H:i:s') : null,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    if ($status === 'paid') {
        hqBillingApplyOrderToCompany($pdo, $companyId, $kind, $quote, (int) $plan['id']);
    }

    $paymentId = 0;
    if ((int) $quote['total_cents'] > 0 && in_array($status, ['paid', 'pending'], true)) {
        $payStatus = $status === 'paid' ? 'paid' : 'pending';
        $paymentId = hqAddPayment(
            $pdo,
            $companyId,
            (int) $quote['total_cents'],
            $payStatus,
            $period,
            $note !== '' ? $note : hqBillingOrderLabel($kind),
            $orderId,
            $kind
        );
    }

    return [
        'ok' => true,
        'order_id' => $orderId,
        'payment_id' => $paymentId,
        'quote' => $quote,
    ];
}

function hqBillingOrderLabel(string $kind): string
{
    return match ($kind) {
        'initial' => 'Acquisto iniziale (antenne + badge)',
        'addon' => 'Add-on (utenti / antenne / badge)',
        'renewal' => 'Rinnovo mensile utenti',
        default => $kind,
    };
}

/**
 * @param array<string,mixed> $quote
 */
function hqBillingApplyOrderToCompany(PDO $pdo, int $companyId, string $kind, array $quote, int $planId): void
{
    $company = hqCompanyById($pdo, $companyId);
    if (!$company) {
        return;
    }
    $plan = hqBillingPlanById($pdo, $planId);
    $planCode = $plan ? (string) $plan['code'] : (string) ($company['plan'] ?? 'trial');
    // Mantieni ENUM legacy companies.plan se il codice non è in lista
    if (!in_array($planCode, ['trial', 'starter', 'business', 'enterprise'], true)) {
        $planCode = match (true) {
            $planCode === 'base' => 'starter',
            default => 'business',
        };
    }

    if ($kind === 'initial') {
        $pdo->prepare(
            'UPDATE companies SET plan_id=?, plan=?, billed_users=?, antennas_qty=?, badges_qty=?,
                employees_declared=?, max_users=?, billing_status=\'ok\' WHERE id=?'
        )->execute([
            $planId,
            $planCode,
            (int) $quote['users'],
            (int) $quote['antennas'],
            (int) $quote['badges'],
            (int) $quote['employees'],
            max(1, (int) $quote['users']),
            $companyId,
        ]);
        return;
    }

    if ($kind === 'addon') {
        $pdo->prepare(
            'UPDATE companies SET
                plan_id = COALESCE(?, plan_id),
                billed_users = billed_users + ?,
                antennas_qty = antennas_qty + ?,
                badges_qty = badges_qty + ?,
                max_users = GREATEST(max_users, billed_users + ?)
             WHERE id = ?'
        )->execute([
            $planId > 0 ? $planId : null,
            (int) $quote['users'],
            (int) $quote['antennas'],
            (int) $quote['badges'],
            (int) $quote['users'],
            $companyId,
        ]);
        return;
    }

    if ($kind === 'renewal') {
        $pdo->prepare(
            'UPDATE companies SET billed_users = ?, max_users = GREATEST(max_users, ?), billing_status = \'ok\', plan_id = COALESCE(?, plan_id) WHERE id = ?'
        )->execute([
            (int) $quote['users'],
            (int) $quote['users'],
            $planId > 0 ? $planId : null,
            $companyId,
        ]);
    }
}

/** @return list<array<string,mixed>> */
function hqBillingOrders(PDO $pdo, int $companyId = 0): array
{
    hqBillingEnsureSchema($pdo);
    if ($companyId > 0) {
        $st = $pdo->prepare(
            'SELECT o.*, c.name AS company_name, p.name AS plan_name
             FROM company_orders o
             INNER JOIN companies c ON c.id = o.company_id
             LEFT JOIN billing_plans p ON p.id = o.plan_id
             WHERE o.company_id = ?
             ORDER BY o.created_at DESC LIMIT 100'
        );
        $st->execute([$companyId]);
        return $st->fetchAll() ?: [];
    }
    return $pdo->query(
        'SELECT o.*, c.name AS company_name, p.name AS plan_name
         FROM company_orders o
         INNER JOIN companies c ON c.id = o.company_id
         LEFT JOIN billing_plans p ON p.id = o.plan_id
         ORDER BY o.created_at DESC LIMIT 100'
    )->fetchAll() ?: [];
}

function hqBillingCompanyMonthlyCents(PDO $pdo, array $company): int
{
    hqBillingEnsureSchema($pdo);
    $plan = null;
    $planId = (int) ($company['plan_id'] ?? 0);
    if ($planId > 0) {
        $plan = hqBillingPlanById($pdo, $planId);
    }
    if (!$plan) {
        $plan = hqBillingDefaultPlan($pdo);
    }
    $unit = (int) ($plan['user_month_cents'] ?? 50);
    $users = (int) ($company['billed_users'] ?? ($plan['included_users'] ?? 100));
    return $users * $unit;
}
