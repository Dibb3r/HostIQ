<?php

declare(strict_types=1);

/**
 * Listino HostIQ: piani catalogo (Start/Base/Plus/Scale), quote iniziale
 * (antenne outdoor IP65 + badge), rinnovo mensile solo utenti.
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
          install_cents INT UNSIGNED NOT NULL DEFAULT 0,
          tablet_cents INT UNSIGNED NOT NULL DEFAULT 0,
          accessories_cents INT UNSIGNED NOT NULL DEFAULT 0,
          accessories_note VARCHAR(500) NOT NULL DEFAULT '',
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

    hqBillingEnsureCatalogPlans($pdo);

    // Preventivi: stati requested/quoted + provenienza company|platform|partner
    try {
        $pdo->exec(
            "ALTER TABLE company_orders
             MODIFY COLUMN status ENUM('draft','requested','quoted','pending','paid','canceled')
             NOT NULL DEFAULT 'pending'"
        );
    } catch (Throwable $e) {
        // ignore (già migrato / engine diverso)
    }
    // Pagamenti: allinea 'canceled' (annullo ordine) all'ENUM reale
    try {
        $pdo->exec(
            "ALTER TABLE company_payments
             MODIFY COLUMN status ENUM('pending','paid','failed','refunded','canceled')
             NOT NULL DEFAULT 'pending'"
        );
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $exists = $pdo->query("SHOW COLUMNS FROM company_orders LIKE 'source'")->fetch();
        if (!$exists) {
            $pdo->exec(
                "ALTER TABLE company_orders
                 ADD COLUMN source ENUM('platform','company','partner') NOT NULL DEFAULT 'platform' AFTER note"
            );
        } else {
            $pdo->exec(
                "ALTER TABLE company_orders
                 MODIFY COLUMN source ENUM('platform','company','partner') NOT NULL DEFAULT 'platform'"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Prezzi duali canale: listino / Core-One→partner / partner→cliente
    foreach (
        [
            'list_total_cents' => "ALTER TABLE company_orders ADD COLUMN list_total_cents INT NOT NULL DEFAULT 0 AFTER total_cents",
            'channel_total_cents' => "ALTER TABLE company_orders ADD COLUMN channel_total_cents INT NOT NULL DEFAULT 0 AFTER list_total_cents",
            'customer_total_cents' => "ALTER TABLE company_orders ADD COLUMN customer_total_cents INT NOT NULL DEFAULT 0 AFTER channel_total_cents",
            'list_monthly_cents' => "ALTER TABLE company_orders ADD COLUMN list_monthly_cents INT NOT NULL DEFAULT 0 AFTER monthly_cents",
            'channel_monthly_cents' => "ALTER TABLE company_orders ADD COLUMN channel_monthly_cents INT NOT NULL DEFAULT 0 AFTER list_monthly_cents",
            'customer_monthly_cents' => "ALTER TABLE company_orders ADD COLUMN customer_monthly_cents INT NOT NULL DEFAULT 0 AFTER channel_monthly_cents",
            'hw_payment_mode' => "ALTER TABLE company_orders ADD COLUMN hw_payment_mode ENUM('upfront','lease') NOT NULL DEFAULT 'upfront' AFTER customer_monthly_cents",
            'hw_lease_months' => "ALTER TABLE company_orders ADD COLUMN hw_lease_months INT UNSIGNED NOT NULL DEFAULT 0 AFTER hw_payment_mode",
            'hw_lease_monthly_cents' => "ALTER TABLE company_orders ADD COLUMN hw_lease_monthly_cents INT NOT NULL DEFAULT 0 AFTER hw_lease_months",
            'install_qty' => "ALTER TABLE company_orders ADD COLUMN install_qty TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER badges_qty",
            'install_unit_cents' => "ALTER TABLE company_orders ADD COLUMN install_unit_cents INT UNSIGNED NOT NULL DEFAULT 0 AFTER badge_unit_cents",
            'install_amount_cents' => "ALTER TABLE company_orders ADD COLUMN install_amount_cents INT NOT NULL DEFAULT 0 AFTER badges_amount_cents",
            'install_note' => "ALTER TABLE company_orders ADD COLUMN install_note VARCHAR(255) NOT NULL DEFAULT '' AFTER note",
            'pdf_file' => "ALTER TABLE company_orders ADD COLUMN pdf_file VARCHAR(190) NOT NULL DEFAULT '' AFTER install_note",
            'pdf_rev' => "ALTER TABLE company_orders ADD COLUMN pdf_rev INT UNSIGNED NOT NULL DEFAULT 0 AFTER pdf_file",
            'branch_id' => "ALTER TABLE company_orders ADD COLUMN branch_id INT UNSIGNED NULL AFTER company_id",
            'tablets_qty' => "ALTER TABLE company_orders ADD COLUMN tablets_qty INT UNSIGNED NOT NULL DEFAULT 0 AFTER badges_qty",
            'tablet_unit_cents' => "ALTER TABLE company_orders ADD COLUMN tablet_unit_cents INT UNSIGNED NOT NULL DEFAULT 0 AFTER badge_unit_cents",
            'tablets_amount_cents' => "ALTER TABLE company_orders ADD COLUMN tablets_amount_cents INT NOT NULL DEFAULT 0 AFTER badges_amount_cents",
            'accessories_amount_cents' => "ALTER TABLE company_orders ADD COLUMN accessories_amount_cents INT NOT NULL DEFAULT 0 AFTER tablets_amount_cents",
            'accessories_note' => "ALTER TABLE company_orders ADD COLUMN accessories_note VARCHAR(500) NOT NULL DEFAULT '' AFTER install_note",
        ] as $col => $sql
    ) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM company_orders LIKE " . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    try {
        $exists = $pdo->query("SHOW COLUMNS FROM billing_plans LIKE 'install_cents'")->fetch();
        if (!$exists) {
            $pdo->exec('ALTER TABLE billing_plans ADD COLUMN install_cents INT UNSIGNED NOT NULL DEFAULT 0 AFTER badge_cents');
        }
    } catch (Throwable $e) {
        // ignore
    }
    foreach (
        [
            'tablet_cents' => "ALTER TABLE billing_plans ADD COLUMN tablet_cents INT UNSIGNED NOT NULL DEFAULT 0 AFTER install_cents",
            'accessories_cents' => "ALTER TABLE billing_plans ADD COLUMN accessories_cents INT UNSIGNED NOT NULL DEFAULT 0 AFTER tablet_cents",
            'accessories_note' => "ALTER TABLE billing_plans ADD COLUMN accessories_note VARCHAR(500) NOT NULL DEFAULT '' AFTER accessories_cents",
        ] as $col => $sql
    ) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM billing_plans LIKE " . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS company_order_events (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              order_id INT UNSIGNED NOT NULL,
              company_id INT UNSIGNED NOT NULL,
              actor_user_id INT UNSIGNED NULL,
              actor_label VARCHAR(160) NOT NULL DEFAULT '',
              action VARCHAR(40) NOT NULL,
              from_status VARCHAR(24) NOT NULL DEFAULT '',
              to_status VARCHAR(24) NOT NULL DEFAULT '',
              detail VARCHAR(500) NOT NULL DEFAULT '',
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              INDEX idx_coe_order (order_id, created_at),
              INDEX idx_coe_company (company_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // ignore
    }

    hqBillingBackfillChannelTotals($pdo);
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
    $base = hqBillingPlanByCode($pdo, 'base');
    if ($base && !empty($base['active'])) {
        return $base;
    }
    $plans = hqBillingPlans($pdo, true);
    return $plans[0] ?? null;
}

/** Nome del piano di listino del tenant. Vuoto se manca plan_id. */
function hqBillingCompanyPlanLabel(PDO $pdo, array $company): string
{
    $planId = (int) ($company['plan_id'] ?? 0);
    if ($planId <= 0) {
        return '—';
    }
    $plan = hqBillingPlanById($pdo, $planId);
    $name = trim((string) ($plan['name'] ?? ''));
    return $name !== '' ? $name : '—';
}

/**
 * Materiale già fornito: acquisto iniziale pagato, stock antenne/badge,
 * oppure un ordine pagato con HW. Evita il banner «offerta iniziale mancante».
 */
function hqBillingCompanyHasPaidMaterial(PDO $pdo, array $company): bool
{
    if ((int) ($company['antennas_qty'] ?? 0) > 0 || (int) ($company['badges_qty'] ?? 0) > 0) {
        return true;
    }
    $companyId = (int) ($company['id'] ?? 0);
    if ($companyId <= 0) {
        return false;
    }
    $st = $pdo->prepare(
        "SELECT 1 FROM company_orders
         WHERE company_id = ? AND status = 'paid'
           AND (kind = 'initial' OR antennas_qty > 0 OR badges_qty > 0)
         LIMIT 1"
    );
    $st->execute([$companyId]);
    return (bool) $st->fetchColumn();
}

/**
 * Listino ufficiale HostIQ (outdoor muster + SaaS aggressivo).
 * Antenna = kit reader IP65 PoE al punto raccolta; badge programmato.
 *
 * @return list<array{
 *   code:string,name:string,included_users:int,user_month_cents:int,
 *   antenna_cents:int,badge_cents:int,badge_extra_min:int,sort_order:int,notes:string
 * }>
 */
function hqBillingCatalogPlans(): array
{
    $hwNote = 'Antenna outdoor IP65 (kit PoE+staffa). Badge UHF programmato. Canone: display mensile, fattura annuale.';
    return [
        [
            'code' => 'start',
            'name' => 'Start',
            'included_users' => 25,
            'user_month_cents' => 49,
            'antenna_cents' => 54900,
            'badge_cents' => 120,
            'badge_extra_min' => 20,
            'sort_order' => 10,
            'notes' => 'Entry. Pavimento commerciale consigliato 29 EUR/mese. ' . $hwNote,
        ],
        [
            'code' => 'base',
            'name' => 'Base',
            'included_users' => 50,
            'user_month_cents' => 39,
            'antenna_cents' => 54900,
            'badge_cents' => 120,
            'badge_extra_min' => 20,
            'sort_order' => 20,
            'notes' => 'Default. Pavimento commerciale consigliato 39 EUR/mese. ' . $hwNote,
        ],
        [
            'code' => 'plus',
            'name' => 'Plus',
            'included_users' => 100,
            'user_month_cents' => 35,
            'antenna_cents' => 54900,
            'badge_cents' => 120,
            'badge_extra_min' => 20,
            'sort_order' => 30,
            'notes' => 'Pavimento commerciale consigliato 49 EUR/mese. ' . $hwNote,
        ],
        [
            'code' => 'scale',
            'name' => 'Scale',
            'included_users' => 250,
            'user_month_cents' => 29,
            'antenna_cents' => 54900,
            'badge_cents' => 100,
            'badge_extra_min' => 40,
            'sort_order' => 40,
            'notes' => 'Volume. ' . $hwNote,
        ],
    ];
}

/**
 * Seed piani catalogo mancanti (idempotente).
 * Non sovrascrive piani già presenti: modifiche/cancellazioni da Platform restano stabili.
 */
function hqBillingEnsureCatalogPlans(PDO $pdo): void
{
    static $synced = false;
    if ($synced) {
        return;
    }
    $synced = true;

    $sel = $pdo->prepare('SELECT id FROM billing_plans WHERE code = ? LIMIT 1');
    $ins = $pdo->prepare(
        'INSERT INTO billing_plans
         (code, name, included_users, user_month_cents, antenna_cents, badge_cents, badge_extra_min, active, sort_order, notes)
         VALUES (?,?,?,?,?,?,?,1,?,?)'
    );

    foreach (hqBillingCatalogPlans() as $p) {
        $sel->execute([(string) $p['code']]);
        $id = (int) ($sel->fetchColumn() ?: 0);
        if ($id > 0) {
            continue;
        }
        $ins->execute([
            (string) $p['code'],
            (string) $p['name'],
            (int) $p['included_users'],
            (int) $p['user_month_cents'],
            (int) $p['antenna_cents'],
            (int) $p['badge_cents'],
            (int) $p['badge_extra_min'],
            (int) $p['sort_order'],
            (string) $p['notes'],
        ]);
    }

    // Vecchi listini demo/prod non più in catalogo ufficiale.
    foreach (['standard', 'pro', 'piano-base'] as $legacyCode) {
        $pdo->prepare('UPDATE billing_plans SET active = 0 WHERE code = ?')->execute([$legacyCode]);
    }

    hqBillingUpgradeLegacyBasePlan($pdo);
}

/**
 * Il seed non sovrascrive i piani già presenti. Il vecchio «Piano base»
 * (antenna 150 €, badge 5 €) resta però fuori catalogo: lo allinea a Base
 * solo se ha ancora quei prezzi o quel nome. Un Base già ufficiale non si tocca.
 */
function hqBillingUpgradeLegacyBasePlan(PDO $pdo): void
{
    $st = $pdo->prepare('SELECT * FROM billing_plans WHERE code = ? LIMIT 1');
    $st->execute(['base']);
    $row = $st->fetch();
    if (!$row) {
        return;
    }
    $name = trim((string) ($row['name'] ?? ''));
    $legacyName = strcasecmp($name, 'Piano base') === 0;
    $legacyPrices = (int) ($row['antenna_cents'] ?? 0) === 15000
        && (int) ($row['badge_cents'] ?? 0) === 500;
    if (!$legacyName && !$legacyPrices) {
        return;
    }
    $official = null;
    foreach (hqBillingCatalogPlans() as $p) {
        if ((string) $p['code'] === 'base') {
            $official = $p;
            break;
        }
    }
    if (!$official) {
        return;
    }
    $pdo->prepare(
        'UPDATE billing_plans
         SET name = ?, included_users = ?, user_month_cents = ?, antenna_cents = ?,
             badge_cents = ?, badge_extra_min = ?, active = 1, sort_order = ?, notes = ?
         WHERE id = ?'
    )->execute([
        (string) $official['name'],
        (int) $official['included_users'],
        (int) $official['user_month_cents'],
        (int) $official['antenna_cents'],
        (int) $official['badge_cents'],
        (int) $official['badge_extra_min'],
        (int) $official['sort_order'],
        (string) $official['notes'],
        (int) $row['id'],
    ]);
}

/**
 * Elimina una voce di listino se non è collegata a tenant o ordini.
 *
 * @return array{ok:bool,error?:string}
 */
function hqBillingPlanDelete(PDO $pdo, int $id): array
{
    hqBillingEnsureSchema($pdo);
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Piano non valido.'];
    }
    $plan = hqBillingPlanById($pdo, $id);
    if (!$plan) {
        return ['ok' => false, 'error' => 'Piano non trovato.'];
    }

    $companies = 0;
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM companies WHERE plan_id = ?');
        $st->execute([$id]);
        $companies = (int) $st->fetchColumn();
    } catch (Throwable $e) {
        $companies = 0;
    }
    if ($companies > 0) {
        return [
            'ok' => false,
            'error' => 'Impossibile eliminare: ' . $companies . ' aziend'
                . ($companies === 1 ? 'a usa' : 'e usano')
                . ' questo piano. Assegna un altro piano ai tenant, oppure disattivalo.',
        ];
    }

    $orders = 0;
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM company_orders WHERE plan_id = ?');
        $st->execute([$id]);
        $orders = (int) $st->fetchColumn();
    } catch (Throwable $e) {
        $orders = 0;
    }
    if ($orders > 0) {
        return [
            'ok' => false,
            'error' => 'Impossibile eliminare: ci sono ' . $orders . ' ordin'
                . ($orders === 1 ? 'e' : 'i')
                . ' collegati. Disattiva il piano invece di cancellarlo.',
        ];
    }

    $pdo->prepare('DELETE FROM billing_plans WHERE id = ?')->execute([$id]);
    return ['ok' => true];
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
    $installCents = max(0, (int) round((float) str_replace(',', '.', (string) ($in['install_eur'] ?? '0')) * 100));
    if (isset($in['install_cents'])) {
        $installCents = max(0, (int) $in['install_cents']);
    }
    $tabletCents = max(0, (int) round((float) str_replace(',', '.', (string) ($in['tablet_eur'] ?? '0')) * 100));
    if (isset($in['tablet_cents'])) {
        $tabletCents = max(0, (int) $in['tablet_cents']);
    }
    $accessoriesCents = max(0, (int) round((float) str_replace(',', '.', (string) ($in['accessories_eur'] ?? '0')) * 100));
    if (isset($in['accessories_cents'])) {
        $accessoriesCents = max(0, (int) $in['accessories_cents']);
    }
    $accessoriesNote = mb_substr(trim((string) ($in['accessories_note'] ?? '')), 0, 500);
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
                badge_cents=?, install_cents=?, tablet_cents=?, accessories_cents=?, accessories_note=?,
                badge_extra_min=?, active=?, sort_order=?, notes=? WHERE id=?'
        )->execute([
            $code, $name, $included, $userCents, $antennaCents, $badgeCents, $installCents,
            $tabletCents, $accessoriesCents, $accessoriesNote, $extraMin, $active, $sort, $notes, $id,
        ]);
        return ['ok' => true, 'id' => $id];
    }

    $pdo->prepare(
        'INSERT INTO billing_plans
         (code, name, included_users, user_month_cents, antenna_cents, badge_cents, install_cents,
          tablet_cents, accessories_cents, accessories_note, badge_extra_min, active, sort_order, notes)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $code, $name, $included, $userCents, $antennaCents, $badgeCents, $installCents,
        $tabletCents, $accessoriesCents, $accessoriesNote, $extraMin, $active, $sort, $notes,
    ]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function hqBillingFormatEur(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.') . ' EUR';
}

/** Valore per input decimali IT (es. 350,00). */
function hqBillingEurInputValue(int $cents): string
{
    return number_format(max(0, $cents) / 100, 2, ',', '');
}

/** Parse «350,00» / «350.00» → centesimi. */
function hqBillingParseEurToCents(string $value): int
{
    $value = trim(str_replace(["\xc2\xa0", ' '], '', $value));
    if ($value === '') {
        return 0;
    }
    // 1.234,56 → 1234.56 ; 1234.56 resta 1234.56
    if (str_contains($value, ',') && str_contains($value, '.')) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    } else {
        $value = str_replace(',', '.', $value);
    }
    if (!is_numeric($value)) {
        return 0;
    }
    return max(0, (int) round((float) $value * 100));
}

function hqBillingMinBadges(array $plan, int $employees): int
{
    $extra = (int) ($plan['badge_extra_min'] ?? 20);
    return max(0, $employees) + max(0, $extra);
}

/**
 * Opzioni pagamento HW da input / ordine esistente.
 *
 * @param array<string,mixed> $in
 * @param array<string,mixed>|null $fallback
 * @return array{hw_payment_mode:string,hw_lease_months:int,kind:string}
 */
function hqBillingHwPaymentOpts(array $in, ?array $fallback = null): array
{
    $mode = (string) ($in['hw_payment_mode'] ?? ($fallback['hw_payment_mode'] ?? 'upfront'));
    if ($mode !== 'lease') {
        $mode = 'upfront';
    }
    $months = (int) ($in['hw_lease_months'] ?? ($fallback['hw_lease_months'] ?? 0));
    $kind = (string) ($in['kind'] ?? ($fallback['kind'] ?? ''));
    if ($kind === 'renewal') {
        $mode = 'upfront';
        $months = 0;
    }
    return [
        'hw_payment_mode' => $mode,
        'hw_lease_months' => $months,
        'kind' => $kind,
    ];
}

/** Listino HW one-shot (o importo rinnovo) ricostruito se le colonne canale sono a zero. */
function hqBillingOrderListHwCents(array $order): int
{
    $list = (int) ($order['list_total_cents'] ?? 0);
    if ($list > 0) {
        return $list;
    }
    $kind = (string) ($order['kind'] ?? '');
    if ($kind === 'renewal') {
        $usersAmt = (int) ($order['users_amount_cents'] ?? 0);
        if ($usersAmt > 0) {
            return $usersAmt;
        }
        return max(0, (int) ($order['users_qty'] ?? 0) * (int) ($order['user_unit_cents'] ?? 0));
    }
    $fromQty = max(
        0,
        (int) ($order['antennas_qty'] ?? 0) * (int) ($order['antenna_unit_cents'] ?? 0)
        + (int) ($order['badges_qty'] ?? 0) * (int) ($order['badge_unit_cents'] ?? 0)
        + (int) ($order['install_amount_cents'] ?? 0)
        + (int) ($order['tablets_amount_cents'] ?? 0)
        + (int) ($order['accessories_amount_cents'] ?? 0)
    );
    if ($fromQty > 0) {
        return $fromQty;
    }
    return max(0, (int) ($order['total_cents'] ?? 0));
}

function hqBillingOrderListMonthlyCents(array $order): int
{
    $list = (int) ($order['list_monthly_cents'] ?? 0);
    if ($list > 0) {
        return $list;
    }
    $fromUsers = max(0, (int) ($order['users_qty'] ?? 0) * (int) ($order['user_unit_cents'] ?? 0));
    if ($fromUsers > 0) {
        return $fromUsers;
    }
    // Su noleggio monthly_cents include la rata HW: non è il canone SaaS di listino.
    if ((string) ($order['hw_payment_mode'] ?? '') === 'lease') {
        return 0;
    }
    return max(0, (int) ($order['monthly_cents'] ?? 0));
}

/** Importo salvato, anche se zero. Null/assente → fallback. */
function hqBillingStoredCents(array $order, string $key, int $fallback): int
{
    if (!array_key_exists($key, $order) || $order[$key] === null || $order[$key] === '') {
        return $fallback;
    }
    return (int) $order[$key];
}

/**
 * Totali listino / canale / cliente (ricalcola se ordine legacy senza colonne canale).
 *
 * @param array<string,mixed> $order
 * @return array<string,mixed>
 */
function hqBillingResolveOrderAmounts(PDO $pdo, array $order): array
{
    $listHw = hqBillingOrderListHwCents($order);
    $listMonthly = hqBillingOrderListMonthlyCents($order);
    $companyId = (int) ($order['company_id'] ?? 0);
    $company = $companyId > 0 && function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
    $partner = $company && function_exists('hqPartnerForCompany') ? hqPartnerForCompany($pdo, $company) : null;
    $opts = hqBillingHwPaymentOpts($order);
    $opts['kind'] = (string) ($order['kind'] ?? ($opts['kind'] ?? ''));
    $installAmt = max(0, (int) ($order['install_amount_cents'] ?? 0));
    $opts['install_cents'] = $installAmt;
    $computed = hqBillingChannelPrices(max(0, $listHw - $installAmt), $listMonthly, $partner, $opts);

    $storedList = (int) ($order['list_total_cents'] ?? 0);
    if ($storedList > 0) {
        $mode = (string) ($order['hw_payment_mode'] ?? 'upfront');
        $custStored = (int) ($order['customer_total_cents'] ?? 0);
        $chanStored = (int) ($order['channel_total_cents'] ?? 0);
        return [
            'list_total_cents' => $storedList,
            'channel_total_cents' => $chanStored > 0 ? $chanStored : (int) $computed['channel_total_cents'],
            'customer_total_cents' => ($mode === 'lease' || $custStored > 0)
                ? $custStored
                : (int) $computed['customer_total_cents'],
            'list_monthly_cents' => hqBillingStoredCents($order, 'list_monthly_cents', (int) $computed['list_monthly_cents']),
            'channel_monthly_cents' => hqBillingStoredCents($order, 'channel_monthly_cents', (int) $computed['channel_monthly_cents']),
            'customer_monthly_cents' => hqBillingStoredCents($order, 'customer_monthly_cents', (int) $computed['customer_monthly_cents']),
            'hw_payment_mode' => $mode !== 'lease' ? 'upfront' : 'lease',
            'hw_lease_months' => (int) ($order['hw_lease_months'] ?? 0),
            'hw_lease_monthly_cents' => (int) ($order['hw_lease_monthly_cents'] ?? 0),
            'customer_hw_cents' => (int) ($computed['customer_hw_cents'] ?? 0),
            'has_partner' => !empty($computed['has_partner']),
        ];
    }

    return $computed;
}

/** Etichetta totale verso il cliente finale (markup incluso; noleggio / canone se presenti). */
function hqBillingOrderCustomerFacingTotalLabel(PDO $pdo, array $order): string
{
    $a = hqBillingResolveOrderAmounts($pdo, $order);
    if (($a['hw_payment_mode'] ?? '') === 'lease'
        && (int) ($a['hw_lease_months'] ?? 0) > 0
        && (int) ($a['hw_lease_monthly_cents'] ?? 0) > 0
    ) {
        $parts = [];
        $upfront = (int) ($a['customer_total_cents'] ?? 0);
        if ($upfront > 0) {
            $parts[] = hqBillingFormatEur($upfront);
        }
        $parts[] = 'Noleggio ' . (int) $a['hw_lease_months'] . '× '
            . hqBillingFormatEur((int) $a['hw_lease_monthly_cents']);
        $saas = max(
            0,
            (int) ($a['customer_monthly_cents'] ?? 0) - (int) ($a['hw_lease_monthly_cents'] ?? 0)
        );
        if ($saas > 0) {
            $parts[] = hqBillingFormatEur($saas) . ' / mese';
        }
        return implode(' + ', $parts);
    }
    $hw = (int) ($a['customer_total_cents'] ?? 0);
    $monthly = (int) ($a['customer_monthly_cents'] ?? 0);
    if ($hw > 0 && $monthly > 0) {
        return hqBillingFormatEur($hw) . ' + ' . hqBillingFormatEur($monthly) . ' / mese';
    }
    if ($monthly > 0) {
        return hqBillingFormatEur($monthly) . ' / mese';
    }
    return hqBillingFormatEur($hw);
}

/**
 * Stima listino dopo richiesta cliente (HW one-shot + eventuale canone utenti).
 *
 * @param array<string,mixed> $quote
 */
function hqBillingQuoteListEstimateLabel(array $quote): string
{
    $hw = (int) ($quote['list_total_cents'] ?? 0);
    if ($hw <= 0 && (string) ($quote['kind'] ?? '') !== 'addon') {
        $hw = (int) ($quote['total_cents'] ?? 0);
    }
    if ($hw <= 0) {
        $hw = max(
            0,
            (int) ($quote['antennas'] ?? $quote['antennas_qty'] ?? 0)
            * (int) ($quote['antenna_unit_cents'] ?? 0)
            + (int) ($quote['badges'] ?? $quote['badges_qty'] ?? 0)
            * (int) ($quote['badge_unit_cents'] ?? 0)
            + (int) ($quote['install_amount_cents'] ?? 0)
            + (int) ($quote['tablets_amount_cents'] ?? 0)
            + (int) ($quote['accessories_amount_cents'] ?? 0)
        );
    }
    $monthly = (int) ($quote['list_monthly_cents'] ?? 0);
    if ($monthly <= 0) {
        $monthly = (int) ($quote['monthly_delta_cents'] ?? 0);
    }
    if ($monthly <= 0) {
        $monthly = (int) ($quote['monthly_cents'] ?? 0);
    }
    if ($monthly <= 0) {
        $monthly = max(
            0,
            (int) ($quote['users'] ?? $quote['users_qty'] ?? 0)
            * (int) ($quote['user_unit_cents'] ?? 0)
        );
    }
    if ($hw > 0 && $monthly > 0) {
        return hqBillingFormatEur($hw) . ' + ' . hqBillingFormatEur($monthly) . ' / mese';
    }
    if ($monthly > 0) {
        return hqBillingFormatEur($monthly) . ' / mese';
    }
    return hqBillingFormatEur($hw);
}

/**
 * Backfill colonne canale su ordini legacy (list/channel/customer a 0) per tenant con partner.
 */
function hqBillingBackfillChannelTotals(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $rows = $pdo->query(
            "SELECT o.* FROM company_orders o
             INNER JOIN companies c ON c.id = o.company_id
             WHERE c.partner_id IS NOT NULL AND c.partner_id > 0
               AND (o.list_total_cents IS NULL OR o.list_total_cents = 0)
               AND o.total_cents > 0
             LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return;
    }
    foreach ($rows as $order) {
        $a = hqBillingResolveOrderAmounts($pdo, $order);
        $displayTotal = (int) ($a['customer_total_cents'] ?? 0);
        $displayMonthly = (int) ($a['customer_monthly_cents'] ?? 0);
        try {
            $pdo->prepare(
                'UPDATE company_orders SET
                    list_total_cents = ?, channel_total_cents = ?, customer_total_cents = ?,
                    list_monthly_cents = ?, channel_monthly_cents = ?, customer_monthly_cents = ?,
                    total_cents = ?, monthly_cents = ?,
                    hw_payment_mode = ?, hw_lease_months = ?, hw_lease_monthly_cents = ?
                 WHERE id = ?'
            )->execute([
                (int) $a['list_total_cents'],
                (int) $a['channel_total_cents'],
                (int) $a['customer_total_cents'],
                (int) $a['list_monthly_cents'],
                (int) $a['channel_monthly_cents'],
                (int) $a['customer_monthly_cents'],
                $displayTotal,
                $displayMonthly,
                (string) ($a['hw_payment_mode'] ?? 'upfront'),
                (int) ($a['hw_lease_months'] ?? 0),
                (int) ($a['hw_lease_monthly_cents'] ?? 0),
                (int) $order['id'],
            ]);
        } catch (Throwable $e) {
            // ignore single row
        }
    }
}

/**
 * Prezzi canale:
 * - HW (initial/addon total): Core-One→partner = 100% listino (recupero materiale).
 *   Cliente = listino × (1 + markup%). Opzionale noleggio operativo → rate mensili.
 * - Canone (monthly): Core-One→partner = listino × commission_rate% (solo ricorrente).
 *   Cliente = listino × (1 + markup%).
 * - Rinnovo: tutto ricorrente → commission/markup sull’importo (niente 100% HW).
 *
 * @param array<string,mixed>|null $partner
 * @param array{hw_payment_mode?:string,hw_lease_months?:int,kind?:string} $opts
 * @return array<string,mixed>
 */
function hqBillingChannelPrices(int $listHwCents, int $listMonthlyCents, ?array $partner, array $opts = []): array
{
    $listHw = max(0, $listHwCents);
    $listMonthly = max(0, $listMonthlyCents);
    $kind = (string) ($opts['kind'] ?? '');
    $isRenewal = $kind === 'renewal';

    $mode = (string) ($opts['hw_payment_mode'] ?? 'upfront');
    if ($mode !== 'lease' || $isRenewal || $listHw <= 0) {
        $mode = 'upfront';
    }
    $leaseMonths = (int) ($opts['hw_lease_months'] ?? 0);
    if (!in_array($leaseMonths, [12, 24, 36], true)) {
        $leaseMonths = $mode === 'lease' ? 24 : 0;
    }
    if ($mode === 'upfront') {
        $leaseMonths = 0;
    }

    $hasPartner = is_array($partner) && (int) ($partner['id'] ?? 0) > 0
        && (string) ($partner['status'] ?? '') === 'active';

    $commission = 100.0;
    $markup = 0.0;
    if ($hasPartner) {
        $commission = (float) ($partner['commission_rate'] ?? 0);
        if ($commission < 0) {
            $commission = 0;
        }
        if ($commission > 100) {
            $commission = 100;
        }
        $markup = (float) ($partner['reseller_markup_rate'] ?? 0);
        $cap = (float) ($partner['reseller_markup_cap'] ?? 30);
        if ($cap < 0) {
            $cap = 0;
        }
        if ($cap > 100) {
            $cap = 100;
        }
        if ($markup < 0) {
            $markup = 0;
        }
        if ($markup > $cap) {
            $markup = $cap;
        }
    }

    if ($isRenewal) {
        // Rinnovo SaaS: commission/markup sull’importo (non HW)
        $channelTotal = $hasPartner
            ? (int) round($listHw * ($commission / 100))
            : $listHw;
        $customerTotal = $hasPartner
            ? (int) round($listHw * (1 + $markup / 100))
            : $listHw;
        return [
            'list_total_cents' => $listHw,
            'channel_total_cents' => $channelTotal,
            'customer_total_cents' => $customerTotal,
            'customer_hw_cents' => 0,
            'list_monthly_cents' => $listMonthly,
            'channel_monthly_cents' => $channelTotal,
            'customer_monthly_cents' => $customerTotal,
            'customer_monthly_saas_cents' => $customerTotal,
            'hw_payment_mode' => 'upfront',
            'hw_lease_months' => 0,
            'hw_lease_monthly_cents' => 0,
            'commission_rate' => $commission,
            'reseller_markup_rate' => $markup,
            'has_partner' => $hasPartner,
        ];
    }

    // HW: canale sempre 100% listino; cliente = listino + markup
    $channelHw = $listHw;
    $customerHw = $hasPartner
        ? (int) round($listHw * (1 + $markup / 100))
        : $listHw;

    // Canone: commission solo sul ricorrente
    $channelMonthlySaas = $hasPartner
        ? (int) round($listMonthly * ($commission / 100))
        : $listMonthly;
    $customerMonthlySaas = $hasPartner
        ? (int) round($listMonthly * (1 + $markup / 100))
        : $listMonthly;

    $leaseMonthly = 0;
    $customerUpfront = $customerHw;
    if ($mode === 'lease' && $customerHw > 0 && $leaseMonths > 0) {
        $leaseMonthly = (int) ceil($customerHw / $leaseMonths);
        $customerUpfront = 0; // HW in rate: niente one-shot al cliente
    }

    $customerMonthly = $customerMonthlySaas + $leaseMonthly;
    // Canale one-shot: Core-One rientra subito del 100% HW (anche con noleggio al cliente)
    $channelTotal = $channelHw;
    $channelMonthly = $channelMonthlySaas;

    // Intervento installazione: sempre one-shot, anche se l'HW è a noleggio.
    $installList = max(0, (int) ($opts['install_cents'] ?? 0));
    $installCustomer = $hasPartner
        ? (int) round($installList * (1 + $markup / 100))
        : $installList;
    $listHw += $installList;
    $channelTotal += $installList;
    $customerUpfront += $installCustomer;

    return [
        'list_total_cents' => $listHw,
        'channel_total_cents' => $channelTotal,
        'customer_total_cents' => $customerUpfront,
        'customer_hw_cents' => $customerHw,
        'list_monthly_cents' => $listMonthly,
        'channel_monthly_cents' => $channelMonthly,
        'customer_monthly_cents' => $customerMonthly,
        'customer_monthly_saas_cents' => $customerMonthlySaas,
        'hw_payment_mode' => $mode,
        'hw_lease_months' => $leaseMonths,
        'hw_lease_monthly_cents' => $leaseMonthly,
        'commission_rate' => $commission,
        'reseller_markup_rate' => $markup,
        'has_partner' => $hasPartner,
    ];
}

/**
 * Arricchisce un quote listino con totali canale / noleggio.
 *
 * @param array<string,mixed> $quote
 * @param array{hw_payment_mode?:string,hw_lease_months?:int,kind?:string} $opts
 * @return array<string,mixed>
 */
function hqBillingEnrichQuoteWithChannel(PDO $pdo, int $companyId, array $quote, array $opts = []): array
{
    $listTotal = (int) ($quote['total_cents'] ?? 0);
    $listMonthly = (int) ($quote['monthly_cents'] ?? 0);
    if ($listMonthly <= 0) {
        $listMonthly = (int) ($quote['monthly_delta_cents'] ?? 0);
    }
    if ($listMonthly <= 0) {
        $listMonthly = max(
            0,
            (int) ($quote['users'] ?? $quote['users_qty'] ?? 0)
            * (int) ($quote['user_unit_cents'] ?? 0)
        );
    }
    $company = $companyId > 0 && function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
    $partner = $company && function_exists('hqPartnerForCompany') ? hqPartnerForCompany($pdo, $company) : null;
    if ($opts === []) {
        $opts = hqBillingHwPaymentOpts($quote);
    } else {
        $opts = hqBillingHwPaymentOpts($opts, $quote);
    }
    if (($opts['kind'] ?? '') === '' && isset($quote['kind'])) {
        $opts['kind'] = (string) $quote['kind'];
    }
    $installAmt = (int) ($quote['install_amount_cents'] ?? 0);
    $opts['install_cents'] = $installAmt;
    // Il noleggio resta sull'HW: l'intervento si aggiunge dopo, sempre one-shot.
    $hwOnly = max(0, $listTotal - $installAmt);
    $ch = hqBillingChannelPrices($hwOnly, $listMonthly, $partner, $opts);
    return array_merge($quote, $ch);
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
    $install = hqBillingResolveInstall($plan, $in, $kind);
    $installQty = (int) $install['install_qty'];
    $installUnit = (int) $install['install_unit_cents'];
    $installAmt = (int) $install['install_amount_cents'];
    $kit = hqBillingResolveKit($plan, $in, $kind);
    $tablets = (int) $kit['tablets_qty'];
    $tabletUnit = (int) $kit['tablet_unit_cents'];
    $tabletAmt = (int) $kit['tablets_amount_cents'];
    $accessoriesAmt = (int) $kit['accessories_amount_cents'];
    $accessoriesNote = (string) $kit['accessories_note'];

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
            'install_qty' => $installQty,
            'install_unit_cents' => $installUnit,
            'install_amount_cents' => $installAmt,
            'install_note' => (string) $install['install_note'],
            'tablets_qty' => $tablets,
            'tablet_unit_cents' => $tabletUnit,
            'tablets_amount_cents' => $tabletAmt,
            'accessories_amount_cents' => $accessoriesAmt,
            'accessories_note' => $accessoriesNote,
            'antennas_amount_cents' => $antAmt,
            'badges_amount_cents' => $badAmt,
            'users_amount_cents' => 0,
            'total_cents' => $antAmt + $badAmt + $installAmt + $tabletAmt + $accessoriesAmt,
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
            'install_qty' => 0,
            'install_unit_cents' => $installUnit,
            'install_amount_cents' => 0,
            'install_note' => '',
            'tablets_qty' => 0,
            'tablet_unit_cents' => $tabletUnit,
            'tablets_amount_cents' => 0,
            'accessories_amount_cents' => 0,
            'accessories_note' => '',
            'antennas_amount_cents' => 0,
            'badges_amount_cents' => 0,
            'users_amount_cents' => $usersAmt,
            'total_cents' => $usersAmt,
            'monthly_cents' => $usersAmt,
        ];
    }

    // addon: incrementi
    if ($users === 0 && $antennas === 0 && $badges === 0 && $installQty < 1 && $tablets === 0 && $accessoriesAmt <= 0) {
        return ['ok' => false, 'error' => 'Indica almeno un incremento (utenti, antenne, badge, tablet, accessori o intervento).'];
    }
    $antAmt = $antennas * $antennaUnit;
    $badAmt = $badges * $badgeUnit;
    // Nuovi utenti: nessun one-shot, aggiornano solo il canone mensile futuro.
    // monthly_cents = delta (non 0): altrimenti ?? su enrich/placeOrder ignora monthly_delta_cents.
    $monthlyDelta = $users * $userUnit;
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
        'install_qty' => $installQty,
        'install_unit_cents' => $installUnit,
        'install_amount_cents' => $installAmt,
        'install_note' => (string) $install['install_note'],
        'tablets_qty' => $tablets,
        'tablet_unit_cents' => $tabletUnit,
        'tablets_amount_cents' => $tabletAmt,
        'accessories_amount_cents' => $accessoriesAmt,
        'accessories_note' => $accessoriesNote,
        'antennas_amount_cents' => $antAmt,
        'badges_amount_cents' => $badAmt,
        'users_amount_cents' => 0,
        'total_cents' => $antAmt + $badAmt + $installAmt + $tabletAmt + $accessoriesAmt,
        'monthly_delta_cents' => $monthlyDelta,
        'monthly_cents' => $monthlyDelta,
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

    $branch = hqBillingResolveOrderBranch($pdo, $companyId, $kind, $in);
    if (empty($branch['ok'])) {
        return ['ok' => false, 'error' => (string) ($branch['error'] ?? 'Sede non valida.')];
    }
    $branchId = (int) ($branch['branch_id'] ?? 0);

    // Addon = delta (utenti/antenne/badge). Il minimo badge del listino vale
    // sull’acquisto iniziale, non sulle richieste incrementali / preventivi.
    if ($kind === 'addon') {
        $in['employees_declared'] = (int) ($company['employees_declared'] ?? 0);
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
    $hwOpts = hqBillingHwPaymentOpts(array_merge($in, ['kind' => $kind]));
    $quote = hqBillingEnrichQuoteWithChannel($pdo, $companyId, $quote, $hwOpts);

    if (!in_array($status, ['draft', 'requested', 'quoted', 'pending', 'paid', 'canceled'], true)) {
        $status = 'pending';
    }
    if ($period === '') {
        $period = date('Y-m');
    }
    $source = (string) ($in['source'] ?? 'platform');
    if (!in_array($source, ['platform', 'company', 'partner'], true)) {
        $source = 'platform';
    }

    $listTotal = (int) ($quote['list_total_cents'] ?? $quote['total_cents']);
    $listMonthly = (int) ($quote['list_monthly_cents'] ?? 0);
    if ($listMonthly <= 0) {
        $listMonthly = (int) ($quote['monthly_cents'] ?? 0);
    }
    if ($listMonthly <= 0) {
        $listMonthly = (int) ($quote['monthly_delta_cents'] ?? 0);
    }
    $channelTotal = (int) ($quote['channel_total_cents'] ?? $listTotal);
    $customerTotal = (int) ($quote['customer_total_cents'] ?? $listTotal);
    $channelMonthly = (int) ($quote['channel_monthly_cents'] ?? 0);
    if ($channelMonthly <= 0) {
        $channelMonthly = $listMonthly;
    }
    $customerMonthly = (int) ($quote['customer_monthly_cents'] ?? 0);
    if ($customerMonthly <= 0) {
        $customerMonthly = $listMonthly;
    }
    $hwMode = (string) ($quote['hw_payment_mode'] ?? 'upfront');
    $hwLeaseMonths = (int) ($quote['hw_lease_months'] ?? 0);
    $hwLeaseMonthly = (int) ($quote['hw_lease_monthly_cents'] ?? 0);
    // total/monthly esposti: verso cliente se canale, altrimenti listino
    $displayTotal = hqBillingCustomerOneShotCents($quote, $listTotal, $customerTotal);
    if (empty($quote['has_partner']) && $hwMode === 'lease') {
        $displayMonthly = $listMonthly + $hwLeaseMonthly;
    } else {
        $displayMonthly = !empty($quote['has_partner']) ? $customerMonthly : $listMonthly;
    }
    // Pagamento Core-One: sempre HW listino (100% canale o vendita diretta)
    $payAmount = !empty($quote['has_partner']) ? $channelTotal : $listTotal;

    $pdo->prepare(
        'INSERT INTO company_orders (
            company_id, plan_id, kind, employees_declared, users_qty, antennas_qty, badges_qty,
            user_unit_cents, antenna_unit_cents, badge_unit_cents,
            users_amount_cents, antennas_amount_cents, badges_amount_cents,
            total_cents, list_total_cents, channel_total_cents, customer_total_cents,
            monthly_cents, list_monthly_cents, channel_monthly_cents, customer_monthly_cents,
            hw_payment_mode, hw_lease_months, hw_lease_monthly_cents,
            period_label, status, note, source, paid_at
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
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
        $displayTotal,
        $listTotal,
        $channelTotal,
        $customerTotal,
        $displayMonthly,
        $listMonthly,
        $channelMonthly,
        $customerMonthly,
        $hwMode,
        $hwLeaseMonths,
        $hwLeaseMonthly,
        $period,
        $status,
        mb_substr(trim($note), 0, 255),
        $source,
        $status === 'paid' ? date('Y-m-d H:i:s') : null,
    ]);
    $orderId = (int) $pdo->lastInsertId();
    hqBillingPersistInstall($pdo, $orderId, $quote);
    hqBillingPersistKit($pdo, $orderId, $quote);
    hqBillingPersistOrderBranch($pdo, $orderId, $branchId);
    hqBillingLogOrderEvent($pdo, $orderId, $companyId, 'created', '', $status, hqBillingOrderDetailBits($quote));
    if (in_array($status, ['quoted', 'paid'], true) && function_exists('hqQuotePdfStore')) {
        hqQuotePdfStore($pdo, $orderId);
    }

    if ($status === 'paid') {
        hqBillingApplyOrderToCompany($pdo, $companyId, $kind, $quote, (int) $plan['id'], $orderId);
    }

    $paymentId = 0;
    if ($payAmount > 0 && in_array($status, ['paid', 'pending', 'quoted'], true)) {
        $payStatus = $status === 'paid' ? 'paid' : 'pending';
        $payNote = $note !== '' ? $note : hqBillingOrderLabel($kind);
        if (!empty($quote['has_partner'])) {
            $payNote = 'Canale Core-One→partner: ' . $payNote;
        }
        $paymentId = hqAddPayment(
            $pdo,
            $companyId,
            $payAmount,
            $payStatus,
            $period,
            $payNote,
            $orderId,
            $kind
        );
    }

    $quote['total_cents'] = $displayTotal;
    $quote['monthly_cents'] = $displayMonthly;

    return [
        'ok' => true,
        'order_id' => $orderId,
        'payment_id' => $paymentId,
        'quote' => $quote,
    ];
}

/**
 * Platform: aggiorna un movimento ancora modificabile (draft / pending).
 * Può anche promuovere a paid (applica stock) o restare in bozza/attesa.
 *
 * @return array{ok:bool,error?:string,order_id?:int,quote?:array}
 */
function hqBillingUpdateOrder(
    PDO $pdo,
    int $orderId,
    string $kind,
    array $in,
    string $status = 'draft',
    string $period = '',
    string $note = ''
): array {
    hqBillingEnsureSchema($pdo);
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return ['ok' => false, 'error' => 'Ordine non trovato.'];
    }
    $fromStatus = (string) ($order['status'] ?? '');
    if (!in_array($fromStatus, ['draft', 'pending'], true)) {
        return [
            'ok' => false,
            'error' => 'Si possono modificare solo bozze o movimenti in attesa. Per un preventivo emesso usa «Invia/aggiorna offerta».',
        ];
    }

    $companyId = (int) $order['company_id'];
    $company = hqCompanyById($pdo, $companyId);
    if (!$company) {
        return ['ok' => false, 'error' => 'Azienda non valida.'];
    }

    $planId = (int) ($in['plan_id'] ?? ($order['plan_id'] ?? ($company['plan_id'] ?? 0)));
    $plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : null;
    if (!$plan) {
        $plan = hqBillingDefaultPlan($pdo);
    }
    if (!$plan) {
        return ['ok' => false, 'error' => 'Nessun piano listino configurato.'];
    }

    if (!in_array($kind, ['initial', 'addon', 'renewal'], true)) {
        $kind = (string) ($order['kind'] ?? 'initial');
    }
    if (!array_key_exists('branch_id', $in)) {
        $in['branch_id'] = (int) ($order['branch_id'] ?? 0);
    }
    $branch = hqBillingResolveOrderBranch($pdo, $companyId, $kind, $in);
    if (empty($branch['ok'])) {
        return ['ok' => false, 'error' => (string) ($branch['error'] ?? 'Sede non valida.')];
    }
    $branchId = (int) ($branch['branch_id'] ?? 0);
    if ($kind === 'addon') {
        $in['employees_declared'] = (int) ($company['employees_declared'] ?? 0);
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
    $hwOpts = hqBillingHwPaymentOpts(array_merge($in, ['kind' => $kind]), $order);
    $quote = hqBillingEnrichQuoteWithChannel($pdo, $companyId, $quote, $hwOpts);

    if (!in_array($status, ['draft', 'pending', 'paid'], true)) {
        $status = $fromStatus === 'pending' ? 'pending' : 'draft';
    }
    if ($period === '') {
        $period = (string) ($order['period_label'] ?: date('Y-m'));
    }

    $listTotal = (int) ($quote['list_total_cents'] ?? $quote['total_cents']);
    $listMonthly = (int) ($quote['list_monthly_cents'] ?? 0);
    if ($listMonthly <= 0) {
        $listMonthly = (int) ($quote['monthly_cents'] ?? 0);
    }
    if ($listMonthly <= 0) {
        $listMonthly = (int) ($quote['monthly_delta_cents'] ?? 0);
    }
    $channelTotal = (int) ($quote['channel_total_cents'] ?? $listTotal);
    $customerTotal = (int) ($quote['customer_total_cents'] ?? $listTotal);
    $channelMonthly = (int) ($quote['channel_monthly_cents'] ?? 0);
    if ($channelMonthly <= 0) {
        $channelMonthly = $listMonthly;
    }
    $customerMonthly = (int) ($quote['customer_monthly_cents'] ?? 0);
    if ($customerMonthly <= 0) {
        $customerMonthly = $listMonthly;
    }
    $hwMode = (string) ($quote['hw_payment_mode'] ?? 'upfront');
    $hwLeaseMonths = (int) ($quote['hw_lease_months'] ?? 0);
    $hwLeaseMonthly = (int) ($quote['hw_lease_monthly_cents'] ?? 0);
    $displayTotal = hqBillingCustomerOneShotCents($quote, $listTotal, $customerTotal);
    if (empty($quote['has_partner']) && $hwMode === 'lease') {
        $displayMonthly = $listMonthly + $hwLeaseMonthly;
    } else {
        $displayMonthly = !empty($quote['has_partner']) ? $customerMonthly : $listMonthly;
    }
    $payAmount = !empty($quote['has_partner']) ? $channelTotal : $listTotal;

    $pdo->prepare(
        'UPDATE company_orders SET
            plan_id = ?, kind = ?, employees_declared = ?, users_qty = ?, antennas_qty = ?, badges_qty = ?,
            user_unit_cents = ?, antenna_unit_cents = ?, badge_unit_cents = ?,
            users_amount_cents = ?, antennas_amount_cents = ?, badges_amount_cents = ?,
            total_cents = ?, list_total_cents = ?, channel_total_cents = ?, customer_total_cents = ?,
            monthly_cents = ?, list_monthly_cents = ?, channel_monthly_cents = ?, customer_monthly_cents = ?,
            hw_payment_mode = ?, hw_lease_months = ?, hw_lease_monthly_cents = ?,
            period_label = ?, status = ?, note = ?, paid_at = ?
         WHERE id = ?'
    )->execute([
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
        $displayTotal,
        $listTotal,
        $channelTotal,
        $customerTotal,
        $displayMonthly,
        $listMonthly,
        $channelMonthly,
        $customerMonthly,
        $hwMode,
        $hwLeaseMonths,
        $hwLeaseMonthly,
        $period,
        $status,
        mb_substr(trim($note), 0, 255),
        $status === 'paid' ? date('Y-m-d H:i:s') : null,
        $orderId,
    ]);
    hqBillingPersistInstall($pdo, $orderId, $quote);
    hqBillingPersistKit($pdo, $orderId, $quote);
    hqBillingPersistOrderBranch($pdo, $orderId, $branchId);
    hqBillingLogOrderEvent($pdo, $orderId, $companyId, 'updated', $fromStatus, $status, hqBillingOrderDetailBits($quote));
    if (in_array($status, ['quoted', 'paid', 'pending'], true) && function_exists('hqQuotePdfStore')) {
        hqQuotePdfStore($pdo, $orderId);
    }

    if ($status === 'paid') {
        hqBillingApplyOrderToCompany($pdo, $companyId, $kind, $quote, (int) $plan['id'], $orderId);
    }

    // Allinea pagamento collegato (importo canale se partner)
    try {
        $stPay = $pdo->prepare('SELECT id FROM company_payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
        $stPay->execute([$orderId]);
        $payId = (int) ($stPay->fetchColumn() ?: 0);
        if ($status === 'draft' || $payAmount <= 0) {
            if ($payId > 0) {
                $pdo->prepare('DELETE FROM company_payments WHERE id = ?')->execute([$payId]);
            }
        } elseif (in_array($status, ['pending', 'paid'], true)) {
            $payStatus = $status === 'paid' ? 'paid' : 'pending';
            $payNote = $note !== '' ? $note : hqBillingOrderLabel($kind);
            if (!empty($quote['has_partner'])) {
                $payNote = 'Canale Core-One→partner: ' . $payNote;
            }
            if ($payId > 0) {
                $pdo->prepare(
                    'UPDATE company_payments SET amount_cents = ?, status = ?, note = ?, paid_at = ? WHERE id = ?'
                )->execute([
                    $payAmount,
                    $payStatus,
                    $payNote,
                    $status === 'paid' ? date('Y-m-d H:i:s') : null,
                    $payId,
                ]);
            } else {
                hqAddPayment(
                    $pdo,
                    $companyId,
                    $payAmount,
                    $payStatus,
                    $period,
                    $payNote,
                    $orderId,
                    $kind
                );
            }
        }
    } catch (Throwable $e) {
        // soft-fail pagamento
    }

    $notify = ['ok' => true, 'skipped' => true];
    if ($status === 'paid' && $fromStatus !== 'paid') {
        $notify = hqBillingNotifyOrderStatusChange($pdo, $orderId, 'paid', $fromStatus);
    }

    $quote['total_cents'] = $displayTotal;
    $quote['monthly_cents'] = $displayMonthly;

    return [
        'ok' => true,
        'order_id' => $orderId,
        'quote' => $quote,
        'notify' => $notify,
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

function hqBillingStatusLabel(string $status): string
{
    return match ($status) {
        'draft' => 'Bozza',
        'requested' => 'Richiesta cliente',
        'quoted' => 'Preventivo emesso',
        'pending' => 'In attesa',
        'paid' => 'Pagato',
        'canceled' => 'Annullato',
        default => $status,
    };
}

function hqBillingOrderById(PDO $pdo, int $orderId): ?array
{
    hqBillingEnsureSchema($pdo);
    if ($orderId <= 0) {
        return null;
    }
    $st = $pdo->prepare(
        'SELECT o.*, c.name AS company_name, p.name AS plan_name, b.name AS branch_name
         FROM company_orders o
         INNER JOIN companies c ON c.id = o.company_id
         LEFT JOIN billing_plans p ON p.id = o.plan_id
         LEFT JOIN branches b ON b.id = o.branch_id
         WHERE o.id = ?'
    );
    $st->execute([$orderId]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Destinatari commerciali di un preventivo/ordine.
 * - sempre Core-One (Posta Core-One)
 * - cliente: billing_email + company_admin/admin attivi
 * - se vendita indiretta: anche partner (invoice_email → privacy_email → pec)
 *
 * @return list<array{email:string,name:string,role:string}>
 */
function hqBillingQuoteNotifyRecipients(PDO $pdo, array $company): array
{
    $out = [];
    $seen = [];

    $add = static function (string $email, string $name, string $role) use (&$out, &$seen): void {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
            return;
        }
        $seen[$email] = true;
        $out[] = [
            'email' => $email,
            'name' => $name !== '' ? $name : $email,
            'role' => $role,
        ];
    };

    if (function_exists('hqPlatformNotifyEmail')) {
        $add(hqPlatformNotifyEmail($pdo), function_exists('hqPlatformNotifyName') ? hqPlatformNotifyName($pdo) : 'Core-One', 'platform');
    }

    $cName = trim((string) ($company['name'] ?? 'Cliente'));
    $add((string) ($company['billing_email'] ?? ''), $cName, 'customer');

    $companyId = (int) ($company['id'] ?? 0);
    if ($companyId > 0) {
        try {
            $st = $pdo->prepare(
                "SELECT full_name, email, role FROM users
                 WHERE company_id = ?
                   AND status = 'active'
                   AND email IS NOT NULL AND email <> ''"
            );
            $st->execute([$companyId]);
            foreach ($st->fetchAll() ?: [] as $row) {
                $role = function_exists('accNormalizeRole')
                    ? accNormalizeRole((string) ($row['role'] ?? ''))
                    : (string) ($row['role'] ?? '');
                if ($role !== 'company_admin' && $role !== 'admin') {
                    continue;
                }
                $add((string) $row['email'], (string) ($row['full_name'] ?? $cName), 'customer');
            }
        } catch (Throwable $e) {
            // soft-fail anagrafica utenti
        }
    }

    $partner = function_exists('hqPartnerForCompany') ? hqPartnerForCompany($pdo, $company) : null;
    if ($partner && (string) ($partner['status'] ?? '') === 'active') {
        $pMail = trim((string) ($partner['invoice_email'] ?? ''));
        if ($pMail === '') {
            $pMail = trim((string) ($partner['privacy_email'] ?? ''));
        }
        if ($pMail === '') {
            $pMail = trim((string) ($partner['pec_email'] ?? ''));
        }
        $pName = trim((string) ($partner['firm_name'] ?? 'Partner'));
        $add($pMail, $pName, 'partner');
    }

    return $out;
}

/**
 * Avvisa Core-One, cliente (+ partner se vendita indiretta) al cambio stato preventivo/ordine.
 *
 * @return array{ok:bool,sent:int,errors:list<string>,channel:string,roles_sent:list<string>}
 */
function hqBillingNotifyOrderStatusChange(PDO $pdo, int $orderId, string $toStatus, string $fromStatus = ''): array
{
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return ['ok' => false, 'sent' => 0, 'errors' => ['Ordine non trovato.'], 'channel' => 'direct', 'roles_sent' => []];
    }
    $companyId = (int) ($order['company_id'] ?? 0);
    $company = $companyId > 0 && function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
    if (!$company) {
        return ['ok' => false, 'sent' => 0, 'errors' => ['Azienda non trovata.'], 'channel' => 'direct', 'roles_sent' => []];
    }

    $recipients = hqBillingQuoteNotifyRecipients($pdo, $company);
    $hasPartner = false;
    $hasCustomer = false;
    foreach ($recipients as $r) {
        if (($r['role'] ?? '') === 'partner') {
            $hasPartner = true;
        }
        if (($r['role'] ?? '') === 'customer') {
            $hasCustomer = true;
        }
    }
    $channel = $hasPartner ? 'partner' : 'direct';
    if ($recipients === []) {
        return [
            'ok' => false,
            'sent' => 0,
            'errors' => ['Nessun destinatario: configura Platform → Posta Core-One'
                . ', email fatturazione tenant'
                . ($hasPartner ? ' e/o email fatturazione partner.' : '.')],
            'channel' => $channel,
            'roles_sent' => [],
        ];
    }

    $cname = (string) ($company['name'] ?? $order['company_name'] ?? 'Cliente');
    $statusLabel = hqBillingStatusLabel($toStatus);
    $fromLabel = $fromStatus !== '' ? hqBillingStatusLabel($fromStatus) : '';
    $bits = [];
    if ((int) ($order['users_qty'] ?? 0) > 0) {
        $bits[] = (int) $order['users_qty'] . ' utenti';
    }
    if ((int) ($order['antennas_qty'] ?? 0) > 0) {
        $bits[] = (int) $order['antennas_qty'] . ' antenne';
    }
    if ((int) ($order['badges_qty'] ?? 0) > 0) {
        $bits[] = (int) $order['badges_qty'] . ' badge';
    }
    if ((int) ($order['install_qty'] ?? 0) > 0 || (int) ($order['install_amount_cents'] ?? 0) > 0) {
        $bits[] = 'intervento installazione';
    }
    $detail = $bits ? implode(', ', $bits) : hqBillingOrderLabel((string) ($order['kind'] ?? 'addon'));
    $amounts = hqBillingResolveOrderAmounts($pdo, $order);
    $listCents = (int) ($amounts['list_total_cents'] ?? 0);
    $channelCents = (int) ($amounts['channel_total_cents'] ?? 0);
    $customerCents = (int) ($amounts['customer_total_cents'] ?? 0);
    $listMonthly = (int) ($amounts['list_monthly_cents'] ?? 0);
    $channelMonthly = (int) ($amounts['channel_monthly_cents'] ?? 0);
    $custMonthly = (int) ($amounts['customer_monthly_cents'] ?? 0);
    $hwMode = (string) ($amounts['hw_payment_mode'] ?? 'upfront');
    $hwLeaseMonths = (int) ($amounts['hw_lease_months'] ?? 0);
    $hwLeaseMonthly = (int) ($amounts['hw_lease_monthly_cents'] ?? 0);
    $fmt = static function (int $cents): string {
        return function_exists('hqBillingFormatEur')
            ? hqBillingFormatEur($cents)
            : ($cents . ' cent');
    };
    $totalCustomer = $fmt($customerCents);
    $totalChannel = $fmt($channelCents);
    $totalList = $fmt($listCents);
    $leaseLine = '';
    $leaseLineHtml = '';
    if ($hwMode === 'lease' && $hwLeaseMonths > 0 && $hwLeaseMonthly > 0) {
        $saasAfterLease = max(0, $custMonthly - $hwLeaseMonthly);
        $leaseLine = "Noleggio operativo HW: {$hwLeaseMonths} rate da " . $fmt($hwLeaseMonthly) . "\n";
        $leaseLineHtml = '<p>Noleggio operativo HW: <strong>' . e((string) $hwLeaseMonths)
            . ' rate da ' . e($fmt($hwLeaseMonthly)) . '</strong></p>';
        if ($saasAfterLease > 0) {
            $leaseLine .= 'Canone SaaS cliente: ' . $fmt($saasAfterLease) . " / mese\n";
            $leaseLineHtml .= '<p>Canone SaaS cliente: <strong>' . e($fmt($saasAfterLease)) . ' / mese</strong></p>';
        }
        if ($customerCents <= 0) {
            $totalCustomer = 'noleggio ' . $hwLeaseMonths . '× ' . $fmt($hwLeaseMonthly);
        }
    }
    $saasLine = '';
    $saasLineHtml = '';
    // Canone SaaS (utenti): sempre se > 0 e non già coperto dalla riga noleggio-only.
    $saasCustMonthly = ($hwMode === 'lease' && $hwLeaseMonthly > 0)
        ? max(0, $custMonthly - $hwLeaseMonthly)
        : $custMonthly;
    $saasOnly = $hwMode !== 'lease' || $hwLeaseMonthly <= 0;
    if ($saasOnly && ($listMonthly > 0 || $saasCustMonthly > 0 || $channelMonthly > 0)) {
        if ($hasPartner) {
            $saasLine = 'Canone listino (SaaS): ' . $fmt($listMonthly) . " / mese\n"
                . 'Offerta cliente (canone): ' . $fmt($custMonthly) . " / mese\n"
                . 'Fattura Core-One→partner (canone): ' . $fmt($channelMonthly) . " / mese\n";
            $saasLineHtml = '<p>Canone listino (SaaS): <strong>' . e($fmt($listMonthly)) . ' / mese</strong><br>'
                . 'Offerta cliente (canone): <strong>' . e($fmt($custMonthly)) . ' / mese</strong><br>'
                . 'Fattura Core-One→partner (canone): <strong>' . e($fmt($channelMonthly)) . ' / mese</strong></p>';
        } else {
            $saasLine = 'Canone mensile in più: ' . $fmt($listMonthly > 0 ? $listMonthly : $custMonthly) . " / mese\n";
            $saasLineHtml = '<p>Canone mensile in più: <strong>'
                . e($fmt($listMonthly > 0 ? $listMonthly : $custMonthly)) . ' / mese</strong></p>';
        }
    }
    $note = trim((string) ($order['note'] ?? ''));
    $product = function_exists('accProductName') ? accProductName() : 'HostIQ';
    $when = function_exists('accNow') ? accNow() : date('Y-m-d H:i:s');
    $billingUrl = function_exists('accAppUrl') ? accAppUrl('platform/billing.php?company_id=' . $companyId) : '';
    $quotesUrl = function_exists('accAppUrl') ? accAppUrl('admin/quotes.php') : '';
    $partnerQuotesUrl = function_exists('accAppUrl') ? accAppUrl('partner/quotes.php') : '';

    $subject = $product . ' · ' . $statusLabel . ' — ' . $cname;
    $channelLine = $hasPartner
        ? 'Canale: vendita indiretta (Core-One + partner). HW a listino pieno; margine solo sul canone SaaS.'
        : 'Canale: vendita diretta Core-One.';
    $statusLine = $fromLabel !== ''
        ? "Stato: {$fromLabel} → {$statusLabel}."
        : "Stato: {$statusLabel}.";

    $opsAmounts = $hasPartner
        ? "Listino HW: {$totalList}\nOfferta cliente (one-shot): {$totalCustomer}\n"
            . "Fattura Core-One→partner (HW 100%): {$totalChannel}\n"
            . $leaseLine . $saasLine
        : "Importo: {$totalCustomer}\n" . $leaseLine . $saasLine;
    $opsAmountsHtml = $hasPartner
        ? '<p>Listino HW: <strong>' . e($totalList) . '</strong><br>'
            . 'Offerta cliente (one-shot): <strong>' . e($totalCustomer) . '</strong><br>'
            . 'Fattura Core-One→partner (HW 100%): <strong>' . e($totalChannel) . '</strong></p>'
            . $leaseLineHtml . $saasLineHtml
        : '<p>Importo: <strong>' . e($totalCustomer) . '</strong></p>' . $leaseLineHtml . $saasLineHtml;

    $opsText = "{$statusLine}\n{$channelLine}\n\n"
        . "Cliente: {$cname}\n"
        . "Dettaglio: {$detail}\n"
        . $opsAmounts
        . ($note !== '' ? "Nota: {$note}\n" : '')
        . "Quando: {$when}\n"
        . ($billingUrl !== '' ? "Platform: {$billingUrl}\n" : '')
        . ($hasPartner && $partnerQuotesUrl !== '' ? "Console partner: {$partnerQuotesUrl}\n" : '');

    $opsHtmlInner = '<p>' . e($statusLine) . '</p>'
        . '<p>' . e($channelLine) . '</p>'
        . '<p>Cliente: <strong>' . e($cname) . '</strong></p>'
        . '<p>Dettaglio: <strong>' . e($detail) . '</strong></p>'
        . $opsAmountsHtml
        . ($note !== '' ? '<p>Nota: ' . e($note) . '</p>' : '')
        . '<p class="muted">Aggiornato il ' . e($when) . '.</p>'
        . ($billingUrl !== ''
            ? '<p><a href="' . e($billingUrl) . '">Apri Pagamenti e rinnovi</a></p>'
            : '')
        . ($hasPartner && $partnerQuotesUrl !== ''
            ? '<p><a href="' . e($partnerQuotesUrl) . '">Apri Offerte canale</a></p>'
            : '');

    $customerLead = match ($toStatus) {
        'quoted' => $hasPartner
            ? 'Il tuo partner commerciale ha emesso il preventivo: è pronto per la revisione.'
            : 'Il preventivo è stato emesso ed è pronto per la tua revisione.',
        'paid' => 'Il pagamento è stato registrato: lo stock del tuo tenant verrà aggiornato di conseguenza.',
        'canceled' => 'La richiesta / il preventivo è stato annullato.',
        'requested' => $hasPartner
            ? 'Abbiamo ricevuto la tua richiesta: il partner di canale la prenderà in carico.'
            : 'Abbiamo ricevuto la tua richiesta di preventivo: Core-One la prenderà in carico.',
        default => 'Aggiornamento sul tuo preventivo / ordine HostIQ.',
    };
    $custAmountLine = "Importo one-shot: {$totalCustomer}\n";
    $custAmountHtml = ' · one-shot ' . e($totalCustomer);
    if ($saasOnly && $custMonthly > 0) {
        $custAmountLine .= 'Canone mensile in più: ' . $fmt($custMonthly) . " / mese\n";
        $custAmountHtml .= ' · canone +' . e($fmt($custMonthly)) . ' / mese';
    }
    $custText = "{$customerLead}\n\n"
        . "Azienda: {$cname}\n"
        . "{$statusLine}\n"
        . "Dettaglio: {$detail}\n"
        . $custAmountLine
        . $leaseLine
        . ($note !== '' ? "Nota: {$note}\n" : '')
        . "Quando: {$when}\n"
        . ($quotesUrl !== '' ? "Preventivi: {$quotesUrl}\n" : '');

    $custHtmlInner = '<p>' . e($customerLead) . '</p>'
        . '<p>Azienda: <strong>' . e($cname) . '</strong></p>'
        . '<p>' . e($statusLine) . '</p>'
        . '<p>Dettaglio: <strong>' . e($detail) . '</strong>' . $custAmountHtml . '</p>'
        . $leaseLineHtml
        . ($note !== '' ? '<p>Nota: ' . e($note) . '</p>' : '')
        . '<p class="muted">Aggiornato il ' . e($when) . '.</p>'
        . ($quotesUrl !== ''
            ? '<p><a href="' . e($quotesUrl) . '">Apri Preventivi hardware</a></p>'
            : '');

    $mailCid = $companyId > 0 ? $companyId : null;
    $opsHtml = function_exists('accMailBrandedHtml')
        ? accMailBrandedHtml($statusLabel, $opsHtmlInner, [], '', true, $mailCid)
        : $opsHtmlInner;
    $custHtml = function_exists('accMailBrandedHtml')
        ? accMailBrandedHtml($statusLabel, $custHtmlInner, [], '', true, $mailCid)
        : $custHtmlInner;

    $sent = 0;
    $errors = [];
    $rolesSent = [];
    $ctx = 'billing_' . preg_replace('/[^a-z0-9_]+/', '_', strtolower($toStatus));

    foreach ($recipients as $r) {
        $to = (string) $r['email'];
        $role = (string) ($r['role'] ?? 'platform');
        $isCustomer = $role === 'customer';
        $text = $isCustomer ? $custText : $opsText;
        $html = $isCustomer ? $custHtml : $opsHtml;

        if (function_exists('hqMailSend') && function_exists('hqMailIsReady') && hqMailIsReady($pdo, 0)) {
            $res = hqMailSend($pdo, $to, $subject, $text, $html, [], $ctx, 0);
        } elseif (function_exists('hqPlatformNotify') && $role === 'platform') {
            $res = hqPlatformNotify($pdo, $subject, $text, $html, $statusLabel);
        } elseif (function_exists('accSendMailRich')) {
            $res = accSendMailRich($to, $subject, $text, $html);
        } else {
            $res = ['ok' => false, 'error' => 'Nessun canale di invio'];
        }
        if (!empty($res['ok'])) {
            $sent++;
            if (!in_array($role, $rolesSent, true)) {
                $rolesSent[] = $role;
            }
        } else {
            $errors[] = $to . ': ' . (string) ($res['error'] ?? 'invio fallito');
        }
    }

    if (!$hasCustomer && $sent > 0) {
        $errors[] = 'Cliente senza email (billing_email / admin azienda): nessuna mail al tenant.';
    }

    return [
        'ok' => $sent > 0,
        'sent' => $sent,
        'errors' => $errors,
        'channel' => $channel,
        'roles_sent' => $rolesSent,
    ];
}

/**
 * Suffisso flash per esito notifiche billing.
 *
 * @param array{channel?:string,roles_sent?:list<string>,errors?:list<string>,sent?:int} $n
 */
function hqBillingNotifyFlashSuffix(array $n): string
{
    $labels = [
        'platform' => 'Core-One',
        'customer' => 'cliente',
        'partner' => 'partner',
    ];
    $parts = [];
    foreach (($n['roles_sent'] ?? []) as $role) {
        $parts[] = $labels[$role] ?? $role;
    }
    if ($parts === [] && (($n['channel'] ?? '') === 'partner')) {
        $parts = ['Core-One', 'partner'];
    } elseif ($parts === []) {
        $parts = ['Core-One'];
    }
    $sent = (int) ($n['sent'] ?? 0);
    $errs = array_values(array_filter((array) ($n['errors'] ?? [])));
    if ($sent <= 0 && $errs === []) {
        return '';
    }
    $msg = $sent > 0 ? (' Mail a ' . implode(' + ', $parts) . '.') : ' Nessuna mail inviata.';
    // Non riesporre SMTP grezzo (RCPT TO / policy) in UI: solo conteggio + rimando al log.
    if ($errs) {
        $nFail = count($errs);
        $msg .= ' Attenzione: ' . $nFail
            . ($nFail === 1 ? ' notifica non consegnata' : ' notifiche non consegnate')
            . ' (dettaglio in Platform → Log mail).';
    }
    return $msg;
}

/**
 * Richiesta preventivo add-on dal company_admin (utenti / antenne / badge).
 *
 * @return array{ok:bool,error?:string,order_id?:int,quote?:array,notify?:array}
 */
function hqBillingRequestHardware(
    PDO $pdo,
    int $companyId,
    int $antennas,
    int $badges,
    string $note = '',
    int $users = 0,
    int $installQty = 0,
    string $installNote = ''
): array {
    $antennas = max(0, $antennas);
    $badges = max(0, $badges);
    $users = max(0, $users);
    $installQty = $installQty > 0 ? 1 : 0;
    if ($antennas < 1 && $badges < 1 && $users < 1 && $installQty < 1) {
        return ['ok' => false, 'error' => 'Indica almeno 1 utente, 1 antenna, 1 badge o un intervento.'];
    }

    $result = hqBillingPlaceOrder(
        $pdo,
        $companyId,
        'addon',
        [
            'antennas_qty' => $antennas,
            'badges_qty' => $badges,
            'users_qty' => $users,
            'install_qty' => $installQty,
            'install_note' => $installNote,
            'source' => 'company',
        ],
        'requested',
        date('Y-m'),
        $note !== '' ? $note : 'Richiesta preventivo add-on'
    );
    if (!empty($result['ok']) && !empty($result['order_id'])) {
        $result['notify'] = hqBillingNotifyOrderStatusChange($pdo, (int) $result['order_id'], 'requested');
    }
    return $result;
}

/**
 * Platform: emette/aggiorna preventivo su una richiesta (requested → quoted).
 *
 * @param array{antennas_qty?:int,badges_qty?:int,antenna_unit_cents?:int,badge_unit_cents?:int,note?:string} $in
 * @return array{ok:bool,error?:string,order_id?:int,quote?:array}
 */
function hqBillingIssueQuote(PDO $pdo, int $orderId, array $in = []): array
{
    hqBillingEnsureSchema($pdo);
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return ['ok' => false, 'error' => 'Richiesta non trovata.'];
    }
    $status = (string) ($order['status'] ?? '');
    if (!in_array($status, ['requested', 'quoted', 'draft', 'pending'], true)) {
        return ['ok' => false, 'error' => 'Questa riga non è più modificabile come preventivo.'];
    }

    $companyId = (int) $order['company_id'];
    $planId = (int) ($order['plan_id'] ?? 0);
    $plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : hqBillingDefaultPlan($pdo);
    if (!$plan) {
        return ['ok' => false, 'error' => 'Piano listino assente.'];
    }

    $fromStatus = (string) ($order['status'] ?? '');
    $antennas = array_key_exists('antennas_qty', $in)
        ? max(0, (int) $in['antennas_qty'])
        : (int) $order['antennas_qty'];
    $badges = array_key_exists('badges_qty', $in)
        ? max(0, (int) $in['badges_qty'])
        : (int) $order['badges_qty'];
    $users = array_key_exists('users_qty', $in)
        ? max(0, (int) $in['users_qty'])
        : (int) ($order['users_qty'] ?? 0);
    $installIn = $in;
    if (!array_key_exists('install_qty', $installIn) && !array_key_exists('install_unit_cents', $installIn)
        && !array_key_exists('install_amount_cents', $installIn)) {
        $installIn['install_qty'] = (int) ($order['install_qty'] ?? 0);
        $installIn['install_unit_cents'] = (int) ($order['install_unit_cents'] ?? 0);
        $installIn['install_amount_cents'] = (int) ($order['install_amount_cents'] ?? 0);
        $installIn['install_note'] = (string) ($order['install_note'] ?? '');
    }
    $install = hqBillingResolveInstall($plan, $installIn, (string) ($order['kind'] ?? 'addon'));
    $installQty = (int) $install['install_qty'];
    $installUnit = (int) $install['install_unit_cents'];
    $installAmt = (int) $install['install_amount_cents'];

    $kitIn = $in;
    if (!array_key_exists('tablets_qty', $kitIn) && !array_key_exists('accessories_amount_cents', $kitIn)
        && !array_key_exists('accessories_eur', $kitIn)) {
        $kitIn['tablets_qty'] = (int) ($order['tablets_qty'] ?? 0);
        $kitIn['tablet_unit_cents'] = (int) ($order['tablet_unit_cents'] ?? 0);
        $kitIn['accessories_amount_cents'] = (int) ($order['accessories_amount_cents'] ?? 0);
        $kitIn['accessories_note'] = (string) ($order['accessories_note'] ?? '');
    }
    $kit = hqBillingResolveKit($plan, $kitIn, (string) ($order['kind'] ?? 'addon'));
    $tabletAmt = (int) $kit['tablets_amount_cents'];
    $accessoriesAmt = (int) $kit['accessories_amount_cents'];

    if ($antennas < 1 && $badges < 1 && $users < 1 && $installQty < 1 && (int) $kit['tablets_qty'] < 1 && $accessoriesAmt <= 0) {
        return ['ok' => false, 'error' => 'Serve almeno 1 utente, 1 antenna, 1 badge, un tablet, accessori o un intervento.'];
    }

    $antennaUnit = array_key_exists('antenna_unit_cents', $in)
        ? max(0, (int) $in['antenna_unit_cents'])
        : (int) $order['antenna_unit_cents'];
    $badgeUnit = array_key_exists('badge_unit_cents', $in)
        ? max(0, (int) $in['badge_unit_cents'])
        : (int) $order['badge_unit_cents'];
    $userUnit = (int) ($order['user_unit_cents'] ?? ($plan['user_month_cents'] ?? 0));

    $antAmt = $antennas * $antennaUnit;
    $badAmt = $badges * $badgeUnit;
    $listTotal = $antAmt + $badAmt + $installAmt + $tabletAmt + $accessoriesAmt;
    $listMonthly = $users * $userUnit;
    $note = array_key_exists('note', $in)
        ? mb_substr(trim((string) $in['note']), 0, 255)
        : (string) ($order['note'] ?? '');

    $hwOpts = hqBillingHwPaymentOpts(array_merge($in, [
        'kind' => (string) ($order['kind'] ?? 'addon'),
    ]), $order);
    $ch = hqBillingEnrichQuoteWithChannel($pdo, $companyId, [
        'ok' => true,
        'kind' => (string) ($order['kind'] ?? 'addon'),
        'total_cents' => $listTotal,
        'monthly_cents' => $listMonthly,
        'install_amount_cents' => $installAmt,
    ], $hwOpts);
    $channelTotal = (int) ($ch['channel_total_cents'] ?? $listTotal);
    $customerTotal = (int) ($ch['customer_total_cents'] ?? $listTotal);
    $channelMonthly = (int) ($ch['channel_monthly_cents'] ?? $listMonthly);
    $customerMonthly = (int) ($ch['customer_monthly_cents'] ?? $listMonthly);
    $hwMode = (string) ($ch['hw_payment_mode'] ?? 'upfront');
    $hwLeaseMonths = (int) ($ch['hw_lease_months'] ?? 0);
    $hwLeaseMonthly = (int) ($ch['hw_lease_monthly_cents'] ?? 0);
    $displayTotal = hqBillingCustomerOneShotCents(
        array_merge($ch, ['install_amount_cents' => $installAmt]),
        $listTotal,
        $customerTotal
    );
    if (empty($ch['has_partner']) && $hwMode === 'lease') {
        $displayMonthly = $listMonthly + $hwLeaseMonthly;
    } else {
        $displayMonthly = !empty($ch['has_partner']) ? $customerMonthly : $listMonthly;
    }
    $payAmount = !empty($ch['has_partner']) ? $channelTotal : $listTotal;

    $pdo->prepare(
        'UPDATE company_orders SET
            antennas_qty = ?, badges_qty = ?, users_qty = ?,
            antenna_unit_cents = ?, badge_unit_cents = ?,
            antennas_amount_cents = ?, badges_amount_cents = ?, users_amount_cents = 0,
            install_qty = ?, install_unit_cents = ?, install_amount_cents = ?, install_note = ?,
            total_cents = ?, list_total_cents = ?, channel_total_cents = ?, customer_total_cents = ?,
            monthly_cents = ?, list_monthly_cents = ?, channel_monthly_cents = ?, customer_monthly_cents = ?,
            hw_payment_mode = ?, hw_lease_months = ?, hw_lease_monthly_cents = ?,
            status = \'quoted\', note = ?
         WHERE id = ?'
    )->execute([
        $antennas,
        $badges,
        $users,
        $antennaUnit,
        $badgeUnit,
        $antAmt,
        $badAmt,
        $installQty,
        $installUnit,
        $installAmt,
        (string) $install['install_note'],
        $displayTotal,
        $listTotal,
        $channelTotal,
        $customerTotal,
        $displayMonthly,
        $listMonthly,
        $channelMonthly,
        $customerMonthly,
        $hwMode,
        $hwLeaseMonths,
        $hwLeaseMonthly,
        $note,
        $orderId,
    ]);
    hqBillingPersistKit($pdo, $orderId, $kit);
    hqBillingLogOrderEvent(
        $pdo,
        $orderId,
        $companyId,
        'quoted',
        $fromStatus,
        'quoted',
        hqBillingOrderDetailBits([
            'users' => $users,
            'antennas' => $antennas,
            'badges' => $badges,
            'install_qty' => $installQty,
            'install_amount_cents' => $installAmt,
            'total_cents' => $displayTotal,
        ])
    );
    if (function_exists('hqQuotePdfStore')) {
        hqQuotePdfStore($pdo, $orderId);
    }

    // Allinea/crea pagamento pending collegato (importo canale se partner)
    try {
        $stPay = $pdo->prepare('SELECT id FROM company_payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
        $stPay->execute([$orderId]);
        $payId = (int) ($stPay->fetchColumn() ?: 0);
        $payNote = $note !== '' ? $note : 'Preventivo hardware';
        if (!empty($ch['has_partner'])) {
            $payNote = 'Canale Core-One→partner: ' . $payNote;
        }
        if ($payId > 0) {
            $pdo->prepare(
                'UPDATE company_payments SET amount_cents = ?, status = \'pending\', note = ? WHERE id = ?'
            )->execute([$payAmount, $payNote, $payId]);
        } elseif ($payAmount > 0) {
            hqAddPayment(
                $pdo,
                $companyId,
                $payAmount,
                'pending',
                (string) ($order['period_label'] ?: date('Y-m')),
                $payNote,
                $orderId,
                (string) $order['kind']
            );
        }
    } catch (Throwable $e) {
        // soft-fail pagamento
    }

    $notify = hqBillingNotifyOrderStatusChange($pdo, $orderId, 'quoted', $fromStatus);

    return [
        'ok' => true,
        'order_id' => $orderId,
        'notify' => $notify,
        'quote' => [
            'users' => $users,
            'antennas' => $antennas,
            'badges' => $badges,
            'total_cents' => $displayTotal,
            'list_total_cents' => $listTotal,
            'channel_total_cents' => $channelTotal,
            'customer_total_cents' => $customerTotal,
            'monthly_delta_cents' => $displayMonthly,
            'customer_monthly_cents' => $customerMonthly,
            'hw_payment_mode' => $hwMode,
            'hw_lease_months' => $hwLeaseMonths,
            'hw_lease_monthly_cents' => $hwLeaseMonthly,
            'antenna_unit_cents' => $antennaUnit,
            'badge_unit_cents' => $badgeUnit,
            'install_qty' => $installQty,
            'install_unit_cents' => $installUnit,
            'install_amount_cents' => $installAmt,
            'has_partner' => !empty($ch['has_partner']),
        ],
    ];
}

/**
 * Partner: crea/emette offerta verso un proprio cliente (prezzi customer + costo canale).
 *
 * @param array{plan_id?:int,users_qty?:int,antennas_qty?:int,badges_qty?:int,employees_declared?:int,note?:string} $in
 * @return array{ok:bool,error?:string,order_id?:int,quote?:array,notify?:array}
 */
function hqBillingPartnerPlaceOffer(
    PDO $pdo,
    int $partnerId,
    int $companyId,
    string $kind,
    array $in,
    string $status = 'quoted'
): array {
    hqBillingEnsureSchema($pdo);
    if ($partnerId <= 0 || !function_exists('hqPartnerOwnsCompany') || !hqPartnerOwnsCompany($pdo, $partnerId, $companyId)) {
        return ['ok' => false, 'error' => 'Cliente non appartenente al tuo canale.'];
    }
    if (!in_array($kind, ['initial', 'addon', 'renewal'], true)) {
        $kind = 'addon';
    }
    if (!in_array($status, ['draft', 'quoted', 'pending'], true)) {
        $status = 'quoted';
    }
    $in['source'] = 'partner';
    $note = trim((string) ($in['note'] ?? ''));
    if ($note === '') {
        $note = 'Offerta partner canale';
    }
    $result = hqBillingPlaceOrder($pdo, $companyId, $kind, $in, $status, date('Y-m'), $note);
    if (empty($result['ok']) || empty($result['order_id'])) {
        return $result;
    }
    if ($status === 'quoted') {
        $result['notify'] = hqBillingNotifyOrderStatusChange($pdo, (int) $result['order_id'], 'quoted', 'draft');
    }
    return $result;
}

/**
 * Partner: aggiorna bozza/preventivo di un proprio cliente e può reinviarlo (quoted).
 *
 * @return array{ok:bool,error?:string,order_id?:int,quote?:array,notify?:array}
 */
function hqBillingPartnerUpdateOffer(
    PDO $pdo,
    int $partnerId,
    int $orderId,
    array $in,
    string $status = 'quoted'
): array {
    hqBillingEnsureSchema($pdo);
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return ['ok' => false, 'error' => 'Ordine non trovato.'];
    }
    $companyId = (int) $order['company_id'];
    if ($partnerId <= 0 || !function_exists('hqPartnerOwnsCompany') || !hqPartnerOwnsCompany($pdo, $partnerId, $companyId)) {
        return ['ok' => false, 'error' => 'Cliente non appartenente al tuo canale.'];
    }
    $fromStatus = (string) ($order['status'] ?? '');
    if (!in_array($fromStatus, ['draft', 'pending', 'quoted', 'requested'], true)) {
        return ['ok' => false, 'error' => 'Questo movimento non è più modificabile.'];
    }
    if (!in_array($status, ['draft', 'quoted', 'pending'], true)) {
        $status = 'quoted';
    }
    $kind = (string) ($in['kind'] ?? $order['kind'] ?? 'addon');
    // Per quoted/requested usiamo issueQuote; per draft/pending updateOrder poi eventualmente quote
    $leaseIn = [
        'plan_id' => (int) ($in['plan_id'] ?? $order['plan_id'] ?? 0),
        'employees_declared' => (int) ($in['employees_declared'] ?? $order['employees_declared'] ?? 0),
        'users_qty' => (int) ($in['users_qty'] ?? $order['users_qty'] ?? 0),
        'antennas_qty' => (int) ($in['antennas_qty'] ?? $order['antennas_qty'] ?? 0),
        'badges_qty' => (int) ($in['badges_qty'] ?? $order['badges_qty'] ?? 0),
        'install_qty' => array_key_exists('install_qty', $in) ? (int) $in['install_qty'] : (int) ($order['install_qty'] ?? 0),
        'install_unit_cents' => array_key_exists('install_unit_cents', $in)
            ? (int) $in['install_unit_cents']
            : (int) ($order['install_unit_cents'] ?? 0),
        'install_note' => (string) ($in['install_note'] ?? $order['install_note'] ?? ''),
        'hw_payment_mode' => (string) ($in['hw_payment_mode'] ?? $order['hw_payment_mode'] ?? 'upfront'),
        'hw_lease_months' => (int) ($in['hw_lease_months'] ?? $order['hw_lease_months'] ?? 0),
        'kind' => $kind,
    ];
    if (in_array($fromStatus, ['draft', 'pending'], true) && $status !== 'quoted') {
        $result = hqBillingUpdateOrder(
            $pdo,
            $orderId,
            $kind,
            $leaseIn,
            $status,
            (string) ($order['period_label'] ?? date('Y-m')),
            trim((string) ($in['note'] ?? $order['note'] ?? ''))
        );
        return $result;
    }
    $result = hqBillingIssueQuote($pdo, $orderId, [
        'users_qty' => (int) ($leaseIn['users_qty'] ?? 0),
        'antennas_qty' => (int) ($leaseIn['antennas_qty'] ?? 0),
        'badges_qty' => (int) ($leaseIn['badges_qty'] ?? 0),
        'install_qty' => (int) ($leaseIn['install_qty'] ?? 0),
        'install_unit_cents' => (int) ($leaseIn['install_unit_cents'] ?? 0),
        'install_note' => (string) ($leaseIn['install_note'] ?? ''),
        'hw_payment_mode' => (string) $leaseIn['hw_payment_mode'],
        'hw_lease_months' => (int) $leaseIn['hw_lease_months'],
        'note' => trim((string) ($in['note'] ?? $order['note'] ?? '')),
    ]);
    if (!empty($result['ok'])) {
        try {
            $pdo->prepare("UPDATE company_orders SET source = 'partner' WHERE id = ?")->execute([$orderId]);
        } catch (Throwable $e) {
            // ignore
        }
    }
    return $result;
}

/**
 * Platform: conferma pagamento su preventivo/ordine e applica stock azienda.
 *
 * @return array{ok:bool,error?:string}
 */
function hqBillingMarkOrderPaid(PDO $pdo, int $orderId): array
{
    hqBillingEnsureSchema($pdo);
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return ['ok' => false, 'error' => 'Ordine non trovato.'];
    }
    if ((string) ($order['status'] ?? '') === 'paid') {
        return ['ok' => true];
    }
    if ((string) ($order['status'] ?? '') === 'canceled') {
        return ['ok' => false, 'error' => 'Ordine annullato.'];
    }

    $fromStatus = (string) ($order['status'] ?? '');
    $quote = [
        'users' => (int) $order['users_qty'],
        'antennas' => (int) $order['antennas_qty'],
        'badges' => (int) $order['badges_qty'],
        'employees' => (int) $order['employees_declared'],
        'total_cents' => (int) $order['total_cents'],
    ];
    hqBillingApplyOrderToCompany(
        $pdo,
        (int) $order['company_id'],
        (string) $order['kind'],
        $quote,
        (int) ($order['plan_id'] ?? 0),
        $orderId
    );
    $paidAt = function_exists('accNow') ? accNow() : date('Y-m-d H:i:s');
    $pdo->prepare(
        'UPDATE company_orders SET status = \'paid\', paid_at = ? WHERE id = ?'
    )->execute([$paidAt, $orderId]);
    try {
        $pdo->prepare(
            'UPDATE company_payments SET status = \'paid\', paid_at = ? WHERE order_id = ?'
        )->execute([$paidAt, $orderId]);
    } catch (Throwable $e) {
        // ignore
    }
    hqBillingLogOrderEvent($pdo, $orderId, (int) $order['company_id'], 'paid', $fromStatus, 'paid', '');
    if (function_exists('hqQuotePdfStore')) {
        hqQuotePdfStore($pdo, $orderId);
    }
    $notify = hqBillingNotifyOrderStatusChange($pdo, $orderId, 'paid', $fromStatus);
    return ['ok' => true, 'notify' => $notify];
}

/**
 * @return array{ok:bool,error?:string}
 */
function hqBillingCancelOrder(PDO $pdo, int $orderId, ?int $companyId = null): array
{
    hqBillingEnsureSchema($pdo);
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return ['ok' => false, 'error' => 'Ordine non trovato.'];
    }
    if ($companyId !== null && (int) $order['company_id'] !== $companyId) {
        return ['ok' => false, 'error' => 'Ordine non appartenente all’azienda.'];
    }
    if ((string) ($order['status'] ?? '') === 'paid') {
        return ['ok' => false, 'error' => 'Un ordine pagato non si annulla da qui.'];
    }
    $fromStatus = (string) ($order['status'] ?? '');
    if ($fromStatus === 'canceled') {
        return ['ok' => true];
    }
    $pdo->prepare('UPDATE company_orders SET status = \'canceled\' WHERE id = ?')->execute([$orderId]);
    try {
        $pdo->prepare(
            'UPDATE company_payments SET status = \'canceled\' WHERE order_id = ? AND status = \'pending\''
        )->execute([$orderId]);
    } catch (Throwable $e) {
        // Fallback se ENUM non ancora migrato: marca failed invece di lasciare pending.
        try {
            $pdo->prepare(
                'UPDATE company_payments SET status = \'failed\', note = CONCAT(COALESCE(note, \'\'), \' [annullato]\')
                 WHERE order_id = ? AND status = \'pending\''
            )->execute([$orderId]);
        } catch (Throwable $e2) {
            // ignore
        }
    }
    hqBillingLogOrderEvent(
        $pdo,
        $orderId,
        (int) $order['company_id'],
        'canceled',
        $fromStatus,
        'canceled',
        hqBillingOrderDetailBits($order)
    );
    $notify = hqBillingNotifyOrderStatusChange($pdo, $orderId, 'canceled', $fromStatus);
    return ['ok' => true, 'notify' => $notify];
}

/**
 * Platform: elimina un movimento (hard delete).
 * - Non pagato: rimuove ordine + pagamenti collegati.
 * - Pagato: solo «acquisto iniziale», e solo se non ci sono altri ordini pagati;
 *   riporta a zero utenti/antenne/badge fatturati sul tenant.
 *
 * @return array{ok:bool,error?:string,notify?:array}
 */
function hqBillingDeleteOrder(PDO $pdo, int $orderId): array
{
    hqBillingEnsureSchema($pdo);
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return ['ok' => false, 'error' => 'Ordine non trovato.'];
    }

    $status = (string) ($order['status'] ?? '');
    $kind = (string) ($order['kind'] ?? '');
    $companyId = (int) $order['company_id'];
    $notify = ['ok' => true, 'skipped' => true];

    if ($status === 'paid') {
        if ($kind !== 'initial') {
            return [
                'ok' => false,
                'error' => 'Un add-on/rinnovo pagato non si elimina da qui. Solo l’acquisto iniziale.',
            ];
        }
        $stOther = $pdo->prepare(
            "SELECT COUNT(*) FROM company_orders
             WHERE company_id = ? AND id <> ? AND status = 'paid'"
        );
        $stOther->execute([$companyId, $orderId]);
        if ((int) $stOther->fetchColumn() > 0) {
            return [
                'ok' => false,
                'error' => 'Ci sono altri ordini pagati su questo tenant: eliminali/stornali prima dell’iniziale.',
            ];
        }
        $pdo->prepare(
            "UPDATE companies SET
                billed_users = 0,
                antennas_qty = 0,
                badges_qty = 0,
                employees_declared = 0,
                max_users = GREATEST(1, max_users),
                billing_status = 'ok'
             WHERE id = ?"
        )->execute([$companyId]);
        $notify = hqBillingNotifyOrderStatusChange($pdo, $orderId, 'canceled', 'paid');
    } elseif (!in_array($status, ['draft', 'pending', 'quoted', 'requested', 'canceled'], true)) {
        return ['ok' => false, 'error' => 'Stato ordine non eliminabile.'];
    } elseif (!in_array($status, ['draft', 'canceled'], true)) {
        $notify = hqBillingNotifyOrderStatusChange($pdo, $orderId, 'canceled', $status);
    }

    hqBillingLogOrderEvent(
        $pdo,
        $orderId,
        $companyId,
        'deleted',
        $status,
        'deleted',
        hqBillingOrderDetailBits($order) . ' · totale ' . hqBillingFormatEur((int) ($order['total_cents'] ?? 0))
    );
    try {
        $pdo->prepare('DELETE FROM company_payments WHERE order_id = ?')->execute([$orderId]);
    } catch (Throwable $e) {
        // soft-fail
    }
    $pdo->prepare('DELETE FROM company_orders WHERE id = ?')->execute([$orderId]);

    return ['ok' => true, 'notify' => $notify];
}

/** @return list<array<string,mixed>> */
function hqBillingOpenRequests(PDO $pdo, int $companyId = 0): array
{
    hqBillingEnsureSchema($pdo);
    $sql = "SELECT o.*, c.name AS company_name, p.name AS plan_name
            FROM company_orders o
            INNER JOIN companies c ON c.id = o.company_id
            LEFT JOIN billing_plans p ON p.id = o.plan_id
            WHERE o.status IN ('requested','quoted')";
    if ($companyId > 0) {
        $sql .= ' AND o.company_id = ?';
        $st = $pdo->prepare($sql . ' ORDER BY o.created_at DESC LIMIT 100');
        $st->execute([$companyId]);
        return $st->fetchAll() ?: [];
    }
    return $pdo->query($sql . ' ORDER BY FIELD(o.status,\'requested\',\'quoted\'), o.created_at DESC LIMIT 100')->fetchAll() ?: [];
}

/**
 * @param array<string,mixed> $quote
 */
function hqBillingApplyOrderToCompany(PDO $pdo, int $companyId, string $kind, array $quote, int $planId, int $orderId = 0): void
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
        $otherInitial = 0;
        if ($orderId > 0) {
            $stPrev = $pdo->prepare(
                "SELECT COUNT(*) FROM company_orders
                 WHERE company_id = ? AND id <> ? AND kind = 'initial' AND status = 'paid'"
            );
            $stPrev->execute([$companyId, $orderId]);
            $otherInitial = (int) $stPrev->fetchColumn();
        }
        // Nuova sede: somma antenne e badge, senza sostituire il canone già attivo.
        if ($otherInitial > 0) {
            $pdo->prepare(
                'UPDATE companies SET
                    antennas_qty = antennas_qty + ?,
                    badges_qty = badges_qty + ?,
                    billing_status = \'ok\'
                 WHERE id = ?'
            )->execute([
                (int) $quote['antennas'],
                (int) $quote['badges'],
                $companyId,
            ]);
            return;
        }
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
            'SELECT o.*, c.name AS company_name, p.name AS plan_name, b.name AS branch_name
             FROM company_orders o
             INNER JOIN companies c ON c.id = o.company_id
             LEFT JOIN billing_plans p ON p.id = o.plan_id
             LEFT JOIN branches b ON b.id = o.branch_id
             WHERE o.company_id = ?
             ORDER BY o.created_at DESC LIMIT 100'
        );
        $st->execute([$companyId]);
        return $st->fetchAll() ?: [];
    }
    return $pdo->query(
        'SELECT o.*, c.name AS company_name, p.name AS plan_name, b.name AS branch_name
         FROM company_orders o
         INNER JOIN companies c ON c.id = o.company_id
         LEFT JOIN billing_plans p ON p.id = o.plan_id
         LEFT JOIN branches b ON b.id = o.branch_id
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

/**
 * Intervento installazione/configurazione: listino default, sovrascrivibile in offerta.
 * Quantità 0/1. L'importo può essere impostato a mano (anche diverso da qty × unitario).
 *
 * @param array<string,mixed> $plan
 * @param array<string,mixed> $in
 * @return array{install_qty:int,install_unit_cents:int,install_amount_cents:int,install_note:string}
 */
function hqBillingResolveInstall(array $plan, array $in, string $kind = ''): array
{
    $note = mb_substr(trim((string) ($in['install_note'] ?? '')), 0, 255);
    $planUnit = max(0, (int) ($plan['install_cents'] ?? 0));
    if ($kind === 'renewal') {
        return [
            'install_qty' => 0,
            'install_unit_cents' => $planUnit,
            'install_amount_cents' => 0,
            'install_note' => '',
        ];
    }

    if (array_key_exists('install_qty', $in)) {
        $qty = ((int) $in['install_qty']) > 0 ? 1 : 0;
    } elseif (!empty($in['install'])) {
        $qty = 1;
    } elseif ($kind === 'initial') {
        $qty = 1;
    } else {
        $qty = 0;
    }

    $unit = $planUnit;
    if (array_key_exists('install_unit_cents', $in)) {
        $unit = max(0, (int) $in['install_unit_cents']);
    } elseif (isset($in['install_eur']) && trim((string) $in['install_eur']) !== '') {
        $unit = function_exists('hqBillingParseEurToCents')
            ? hqBillingParseEurToCents((string) $in['install_eur'])
            : max(0, (int) round((float) str_replace(',', '.', (string) $in['install_eur']) * 100));
    }

    $amount = $qty * $unit;
    if (array_key_exists('install_amount_cents', $in)) {
        $amount = max(0, (int) $in['install_amount_cents']);
        if ($amount > 0) {
            $qty = 1;
            if ($unit <= 0) {
                $unit = $amount;
            }
        } elseif ($qty < 1) {
            $amount = 0;
        }
    }
    if ($qty < 1) {
        $amount = 0;
        $note = '';
    }

    return [
        'install_qty' => $qty,
        'install_unit_cents' => $unit,
        'install_amount_cents' => $amount,
        'install_note' => $note,
    ];
}

/** One-shot verso il cliente: in noleggio HW resta solo l'intervento. */
function hqBillingCustomerOneShotCents(array $quote, int $listTotal, int $customerTotal): int
{
    if (!empty($quote['has_partner'])) {
        return max(0, $customerTotal);
    }
    if ((string) ($quote['hw_payment_mode'] ?? '') === 'lease') {
        return max(0, (int) ($quote['install_amount_cents'] ?? 0));
    }
    return max(0, $listTotal);
}

/** @param array<string,mixed> $row */
function hqBillingOrderDetailBits(array $row): string
{
    $bits = [];
    $users = (int) ($row['users'] ?? $row['users_qty'] ?? 0);
    $antennas = (int) ($row['antennas'] ?? $row['antennas_qty'] ?? 0);
    $badges = (int) ($row['badges'] ?? $row['badges_qty'] ?? 0);
    if ($users > 0) {
        $bits[] = $users . ' utenti';
    }
    if ($antennas > 0) {
        $bits[] = $antennas . ' antenne';
    }
    if ($badges > 0) {
        $bits[] = $badges . ' badge';
    }
    if ((int) ($row['install_qty'] ?? 0) > 0 || (int) ($row['install_amount_cents'] ?? 0) > 0) {
        $label = 'intervento';
        if ((int) ($row['install_amount_cents'] ?? 0) > 0) {
            $label .= ' ' . hqBillingFormatEur((int) $row['install_amount_cents']);
        }
        $bits[] = $label;
    }
    $tablets = (int) ($row['tablets'] ?? $row['tablets_qty'] ?? 0);
    if ($tablets > 0) {
        $bits[] = $tablets . ' tablet';
    }
    if ((int) ($row['accessories_amount_cents'] ?? 0) > 0) {
        $bits[] = 'accessori ' . hqBillingFormatEur((int) $row['accessories_amount_cents']);
    }
    $branchName = trim((string) ($row['branch_name'] ?? ''));
    if ($branchName !== '') {
        $bits[] = 'sede ' . $branchName;
    }
    return $bits ? implode(' · ', $bits) : '—';
}

/**
 * Sede dell'ordine. Con più sedi attive, l'acquisto iniziale da platform la richiede.
 *
 * @param array<string,mixed> $in
 * @return array{ok:bool,branch_id?:int,error?:string}
 */
function hqBillingResolveOrderBranch(PDO $pdo, int $companyId, string $kind, array $in): array
{
    $branches = function_exists('hqLocalBranches') ? hqLocalBranches($pdo, true, $companyId) : [];
    $branchId = (int) ($in['branch_id'] ?? 0);
    $source = (string) ($in['source'] ?? 'platform');
    if ($branchId > 0) {
        foreach ($branches as $branch) {
            if ((int) ($branch['id'] ?? 0) === $branchId) {
                return ['ok' => true, 'branch_id' => $branchId];
            }
        }
        return ['ok' => false, 'error' => 'La sede selezionata non appartiene a questo cliente.'];
    }
    if (count($branches) === 1) {
        return ['ok' => true, 'branch_id' => (int) $branches[0]['id']];
    }
    if ($kind === 'initial' && $source === 'platform' && count($branches) > 1) {
        return ['ok' => false, 'error' => 'Seleziona la sede per cui stai facendo l’acquisto iniziale.'];
    }
    return ['ok' => true, 'branch_id' => 0];
}

function hqBillingPersistOrderBranch(PDO $pdo, int $orderId, int $branchId): void
{
    if ($orderId <= 0) {
        return;
    }
    try {
        $pdo->prepare('UPDATE company_orders SET branch_id = ? WHERE id = ?')
            ->execute([$branchId > 0 ? $branchId : null, $orderId]);
    } catch (Throwable $e) {
        // colonna non ancora migrata
    }
}

/**
 * Tablet e accessori di listino. In acquisto iniziale, se il form non li indica,
 * si prendono dal piano (1 tablet). In add-on restano a zero finché non richiesti.
 *
 * @param array<string,mixed> $plan
 * @param array<string,mixed> $in
 * @return array{tablets_qty:int,tablet_unit_cents:int,tablets_amount_cents:int,accessories_amount_cents:int,accessories_note:string}
 */
function hqBillingResolveKit(array $plan, array $in, string $kind = ''): array
{
    $planTablet = max(0, (int) ($plan['tablet_cents'] ?? 0));
    $planAcc = max(0, (int) ($plan['accessories_cents'] ?? 0));
    $planNote = mb_substr(trim((string) ($plan['accessories_note'] ?? '')), 0, 500);
    if ($kind === 'renewal') {
        return [
            'tablets_qty' => 0,
            'tablet_unit_cents' => $planTablet,
            'tablets_amount_cents' => 0,
            'accessories_amount_cents' => 0,
            'accessories_note' => '',
        ];
    }

    if (array_key_exists('tablets_qty', $in)) {
        $tablets = max(0, (int) $in['tablets_qty']);
    } elseif ($kind === 'initial') {
        $tablets = 1;
    } else {
        $tablets = 0;
    }

    $tabletUnit = $planTablet;
    if (array_key_exists('tablet_unit_cents', $in)) {
        $tabletUnit = max(0, (int) $in['tablet_unit_cents']);
    }

    if (array_key_exists('accessories_amount_cents', $in)) {
        $accessoriesAmt = max(0, (int) $in['accessories_amount_cents']);
    } elseif (isset($in['accessories_eur']) && trim((string) $in['accessories_eur']) !== '') {
        $accessoriesAmt = function_exists('hqBillingParseEurToCents')
            ? hqBillingParseEurToCents((string) $in['accessories_eur'])
            : max(0, (int) round((float) str_replace(',', '.', (string) $in['accessories_eur']) * 100));
    } elseif ($kind === 'initial') {
        $accessoriesAmt = $planAcc;
    } else {
        $accessoriesAmt = 0;
    }

    if (array_key_exists('accessories_note', $in)) {
        $note = mb_substr(trim((string) $in['accessories_note']), 0, 500);
    } elseif ($kind === 'initial' || $accessoriesAmt > 0) {
        $note = $planNote;
    } else {
        $note = '';
    }
    if ($accessoriesAmt <= 0 && $note === '' && $kind !== 'initial') {
        $note = '';
    }

    return [
        'tablets_qty' => $tablets,
        'tablet_unit_cents' => $tabletUnit,
        'tablets_amount_cents' => $tablets * $tabletUnit,
        'accessories_amount_cents' => $accessoriesAmt,
        'accessories_note' => $note,
    ];
}

/** @param array<string,mixed> $quote */
function hqBillingPersistKit(PDO $pdo, int $orderId, array $quote): void
{
    if ($orderId <= 0) {
        return;
    }
    try {
        $pdo->prepare(
            'UPDATE company_orders
             SET tablets_qty = ?, tablet_unit_cents = ?, tablets_amount_cents = ?,
                 accessories_amount_cents = ?, accessories_note = ?
             WHERE id = ?'
        )->execute([
            (int) ($quote['tablets_qty'] ?? 0),
            (int) ($quote['tablet_unit_cents'] ?? 0),
            (int) ($quote['tablets_amount_cents'] ?? 0),
            (int) ($quote['accessories_amount_cents'] ?? 0),
            mb_substr(trim((string) ($quote['accessories_note'] ?? '')), 0, 500),
            $orderId,
        ]);
    } catch (Throwable $e) {
        // colonne non ancora migrate
    }
}

/** @param array<string,mixed> $quote */
function hqBillingPersistInstall(PDO $pdo, int $orderId, array $quote): void
{
    if ($orderId <= 0) {
        return;
    }
    try {
        $pdo->prepare(
            'UPDATE company_orders
             SET install_qty = ?, install_unit_cents = ?, install_amount_cents = ?, install_note = ?
             WHERE id = ?'
        )->execute([
            (int) ($quote['install_qty'] ?? 0),
            (int) ($quote['install_unit_cents'] ?? 0),
            (int) ($quote['install_amount_cents'] ?? 0),
            mb_substr(trim((string) ($quote['install_note'] ?? '')), 0, 255),
            $orderId,
        ]);
    } catch (Throwable $e) {
        // colonne non ancora migrate
    }
}

function hqBillingLogOrderEvent(
    PDO $pdo,
    int $orderId,
    int $companyId,
    string $action,
    string $fromStatus = '',
    string $toStatus = '',
    string $detail = ''
): void {
    if ($orderId <= 0 || $companyId <= 0) {
        return;
    }
    $user = function_exists('accUser') ? accUser() : null;
    $actorId = is_array($user) ? (int) ($user['id'] ?? 0) : 0;
    $label = '';
    if (is_array($user)) {
        $label = trim((string) ($user['name'] ?? ''));
        if ($label === '') {
            $label = trim((string) ($user['email'] ?? ''));
        }
        $role = trim((string) ($user['role'] ?? ''));
        if ($role !== '') {
            $label = trim($label . ' (' . $role . ')');
        }
    }
    try {
        $pdo->prepare(
            'INSERT INTO company_order_events
                (order_id, company_id, actor_user_id, actor_label, action, from_status, to_status, detail)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $orderId,
            $companyId,
            $actorId > 0 ? $actorId : null,
            mb_substr($label, 0, 160),
            mb_substr($action, 0, 40),
            mb_substr($fromStatus, 0, 24),
            mb_substr($toStatus, 0, 24),
            mb_substr($detail, 0, 500),
        ]);
    } catch (Throwable $e) {
        // ignore
    }
}

/** @return list<array<string,mixed>> */
function hqBillingOrderEvents(PDO $pdo, int $companyId, int $limit = 80): array
{
    hqBillingEnsureSchema($pdo);
    if ($companyId <= 0) {
        return [];
    }
    $limit = max(1, min(200, $limit));
    try {
        $st = $pdo->prepare(
            'SELECT * FROM company_order_events WHERE company_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . $limit
        );
        $st->execute([$companyId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hqBillingOrderEventLabel(string $action): string
{
    return match ($action) {
        'created' => 'Creato',
        'updated' => 'Aggiornato',
        'quoted' => 'Offerta emessa',
        'paid' => 'Pagato',
        'canceled' => 'Annullato',
        'deleted' => 'Eliminato',
        'pdf' => 'PDF archiviato',
        default => $action,
    };
}

function hqBillingOrderHasPdf(array $order): bool
{
    $file = basename((string) ($order['pdf_file'] ?? ''));
    if ($file === '' || !preg_match('/^order-\d+-r\d+\.pdf$/', $file)) {
        return false;
    }
    $companyId = (int) ($order['company_id'] ?? 0);
    $path = dirname(__DIR__) . '/uploads/quotes/' . $companyId . '/' . $file;
    return is_file($path);
}

function hqBillingPdfButton(array $order): string
{
    $status = (string) ($order['status'] ?? '');
    $id = (int) ($order['id'] ?? 0);
    if ($id <= 0) {
        return '';
    }
    if (!hqBillingOrderHasPdf($order) && !in_array($status, ['quoted', 'paid', 'canceled'], true)) {
        return '';
    }
    $url = function_exists('accAppUrl') ? accAppUrl('quote_pdf.php?id=' . $id) : ('quote_pdf.php?id=' . $id);
    return '<a class="btn" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">PDF</a>';
}

function hqBillingRenderOrderHistory(PDO $pdo, int $companyId): void
{
    $events = hqBillingOrderEvents($pdo, $companyId);
    echo '<section class="hq-panel"><header class="hq-panel-head"><div><h2>Storico preventivi</h2>';
    echo '<p>Ogni richiesta, offerta, PDF e cambio stato resta qui, anche se il movimento viene eliminato.</p></div></header>';
    if (!$events) {
        echo '<p class="note">Nessun evento ancora.</p></section>';
        return;
    }
    echo '<div class="hq-table-wrap"><table class="hq-table"><thead><tr>';
    echo '<th>Quando</th><th>Movimento</th><th>Evento</th><th>Dettaglio</th><th>Chi</th>';
    echo '</tr></thead><tbody>';
    foreach ($events as $ev) {
        $from = (string) ($ev['from_status'] ?? '');
        $to = (string) ($ev['to_status'] ?? '');
        $state = $from !== '' && $to !== '' && $from !== $to
            ? (hqBillingStatusLabel($from) . ' → ' . hqBillingStatusLabel($to))
            : ($to !== '' ? hqBillingStatusLabel($to) : '');
        echo '<tr>';
        echo '<td>' . htmlspecialchars(
            function_exists('accFormatWhen') ? accFormatWhen((string) $ev['created_at']) : (string) $ev['created_at'],
            ENT_QUOTES,
            'UTF-8'
        ) . '</td>';
        echo '<td>#' . (int) $ev['order_id'] . '</td>';
        echo '<td>' . htmlspecialchars(hqBillingOrderEventLabel((string) $ev['action']), ENT_QUOTES, 'UTF-8');
        if ($state !== '') {
            echo '<div class="hq-muted">' . htmlspecialchars($state, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        echo '</td>';
        echo '<td class="hq-muted">' . htmlspecialchars((string) (($ev['detail'] ?? '') !== '' ? $ev['detail'] : '—'), ENT_QUOTES, 'UTF-8') . '</td>';
        echo '<td class="hq-muted">' . htmlspecialchars((string) (($ev['actor_label'] ?? '') !== '' ? $ev['actor_label'] : '—'), ENT_QUOTES, 'UTF-8') . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div></section>';
}
