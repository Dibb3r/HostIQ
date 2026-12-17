<?php

declare(strict_types=1);

/**
 * Canale vendite indirette (partner / rivenditori), stile Core-Ledger partners.
 */

function hqPartnersEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (function_exists('migrateHostIqTenantSchema')) {
        migrateHostIqTenantSchema($pdo);
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS partners (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          firm_name VARCHAR(160) NOT NULL,
          legal_name VARCHAR(190) NOT NULL DEFAULT '',
          vat_number VARCHAR(32) NOT NULL DEFAULT '',
          tax_code VARCHAR(32) NOT NULL DEFAULT '',
          legal_address VARCHAR(255) NOT NULL DEFAULT '',
          legal_city VARCHAR(120) NOT NULL DEFAULT '',
          legal_postal VARCHAR(16) NOT NULL DEFAULT '',
          legal_country CHAR(2) NOT NULL DEFAULT 'IT',
          pec_email VARCHAR(190) NOT NULL DEFAULT '',
          invoice_email VARCHAR(190) NOT NULL DEFAULT '',
          privacy_email VARCHAR(190) NOT NULL DEFAULT '',
          phone VARCHAR(64) NOT NULL DEFAULT '',
          iban VARCHAR(64) NOT NULL DEFAULT '',
          bank_name VARCHAR(120) NOT NULL DEFAULT '',
          referral_code VARCHAR(32) NOT NULL DEFAULT '',
          commission_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
          brand_label VARCHAR(120) NOT NULL DEFAULT '',
          status ENUM('active','pending','inactive') NOT NULL DEFAULT 'active',
          notes VARCHAR(500) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_partners_referral (referral_code),
          INDEX idx_partners_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $exists = $pdo->query("SHOW COLUMNS FROM companies LIKE 'partner_id'")->fetch();
        if (!$exists) {
            $pdo->exec('ALTER TABLE companies ADD COLUMN partner_id INT UNSIGNED NULL AFTER id');
            $pdo->exec('ALTER TABLE companies ADD INDEX idx_companies_partner (partner_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $exists = $pdo->query("SHOW COLUMNS FROM users LIKE 'partner_id'")->fetch();
        if (!$exists) {
            $pdo->exec('ALTER TABLE users ADD COLUMN partner_id INT UNSIGNED NULL AFTER company_id');
            $pdo->exec('ALTER TABLE users ADD INDEX idx_users_partner (partner_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec(
            "ALTER TABLE users
             MODIFY role ENUM('platform','partner','company_admin','admin','reception')
             NOT NULL DEFAULT 'reception'"
        );
    } catch (Throwable $e) {
        // ignore
    }

    // Markup partner sui listini Core-One + tetto impostato da Platform
    foreach (
        [
            'reseller_markup_rate' => "ALTER TABLE partners ADD COLUMN reseller_markup_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER commission_rate",
            'reseller_markup_cap' => "ALTER TABLE partners ADD COLUMN reseller_markup_cap DECIMAL(5,2) NOT NULL DEFAULT 30.00 AFTER reseller_markup_rate",
        ] as $col => $sql
    ) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM partners LIKE " . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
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
}

/** @return list<array<string,mixed>> */
function hqPartners(PDO $pdo, bool $activeOnly = false): array
{
    hqPartnersEnsureSchema($pdo);
    $sql = 'SELECT * FROM partners';
    if ($activeOnly) {
        $sql .= " WHERE status = 'active'";
    }
    $sql .= ' ORDER BY firm_name ASC';
    return $pdo->query($sql)->fetchAll() ?: [];
}

function hqPartnerById(PDO $pdo, int $id): ?array
{
    hqPartnersEnsureSchema($pdo);
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM partners WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,id?:int}
 */
function hqPartnerSave(PDO $pdo, array $in, int $id = 0): array
{
    hqPartnersEnsureSchema($pdo);
    $firm = trim((string) ($in['firm_name'] ?? ''));
    if ($firm === '') {
        return ['ok' => false, 'error' => 'Ragione sociale / nome partner obbligatorio.'];
    }
    $legal = trim((string) ($in['legal_name'] ?? ''));
    if ($legal === '') {
        $legal = $firm;
    }
    $vat = strtoupper(preg_replace('/\s+/', '', (string) ($in['vat_number'] ?? '')) ?: '');
    $tax = strtoupper(preg_replace('/\s+/', '', (string) ($in['tax_code'] ?? '')) ?: '');
    $addr = trim((string) ($in['legal_address'] ?? ''));
    $city = trim((string) ($in['legal_city'] ?? ''));
    $postal = trim((string) ($in['legal_postal'] ?? ''));
    $country = strtoupper(substr(trim((string) ($in['legal_country'] ?? 'IT')) ?: 'IT', 0, 2));
    $pec = strtolower(trim((string) ($in['pec_email'] ?? '')));
    $inv = strtolower(trim((string) ($in['invoice_email'] ?? '')));
    $priv = strtolower(trim((string) ($in['privacy_email'] ?? '')));
    $phone = trim((string) ($in['phone'] ?? ''));
    $iban = strtoupper(preg_replace('/\s+/', '', (string) ($in['iban'] ?? '')) ?: '');
    $bank = trim((string) ($in['bank_name'] ?? ''));
    $code = strtolower(trim((string) ($in['referral_code'] ?? '')));
    if ($code === '') {
        $code = preg_replace('/[^a-z0-9]+/', '', strtolower($firm)) ?: ('p' . time());
        $code = substr($code, 0, 16);
    }
    if (!preg_match('/^[a-z0-9\-]{2,32}$/', $code)) {
        return ['ok' => false, 'error' => 'Codice partner non valido (a-z, 0-9, -).'];
    }
    $rate = (float) ($in['commission_rate'] ?? 0);
    if ($rate < 0) {
        $rate = 0;
    }
    if ($rate > 100) {
        $rate = 100;
    }
    $markupCap = (float) ($in['reseller_markup_cap'] ?? 30);
    if ($markupCap < 0) {
        $markupCap = 0;
    }
    if ($markupCap > 100) {
        $markupCap = 100;
    }
    $markup = (float) ($in['reseller_markup_rate'] ?? 0);
    if ($markup < 0) {
        $markup = 0;
    }
    if ($markup > $markupCap) {
        $markup = $markupCap;
    }
    $brand = trim((string) ($in['brand_label'] ?? ''));
    $status = (string) ($in['status'] ?? 'active');
    if (!in_array($status, ['active', 'pending', 'inactive'], true)) {
        $status = 'active';
    }
    $kind = (($in['kind'] ?? '') === 'office_rent') ? 'office_rent' : 'reseller';
    $notes = mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500);

    foreach ([$pec, $inv, $priv] as $em) {
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Email non valida.'];
        }
    }

    $fields = [
        $firm, $legal, $vat, $tax, $addr, $city, $postal, $country,
        $pec, $inv, $priv, $phone, $iban, $bank, $code, $rate, $markup, $markupCap, $brand, $status, $kind, $notes,
    ];

    try {
        if ($id > 0) {
            if (!hqPartnerById($pdo, $id)) {
                return ['ok' => false, 'error' => 'Partner non trovato.'];
            }
            $pdo->prepare(
                'UPDATE partners SET
                    firm_name=?, legal_name=?, vat_number=?, tax_code=?, legal_address=?, legal_city=?,
                    legal_postal=?, legal_country=?, pec_email=?, invoice_email=?, privacy_email=?,
                    phone=?, iban=?, bank_name=?, referral_code=?, commission_rate=?,
                    reseller_markup_rate=?, reseller_markup_cap=?, brand_label=?,
                    status=?, kind=?, notes=?
                 WHERE id=?'
            )->execute([...$fields, $id]);
            return ['ok' => true, 'id' => $id];
        }
        $pdo->prepare(
            'INSERT INTO partners (
                firm_name, legal_name, vat_number, tax_code, legal_address, legal_city,
                legal_postal, legal_country, pec_email, invoice_email, privacy_email,
                phone, iban, bank_name, referral_code, commission_rate,
                reseller_markup_rate, reseller_markup_cap, brand_label,
                status, kind, notes
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute($fields);
        return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Salvataggio partner non riuscito (codice duplicato?).'];
    }
}

/** @return list<array<string,mixed>> */
function hqPartnerCompanies(PDO $pdo, int $partnerId): array
{
    hqPartnersEnsureSchema($pdo);
    if ($partnerId <= 0) {
        return [];
    }
    $st = $pdo->prepare('SELECT * FROM companies WHERE partner_id = ? ORDER BY name ASC');
    $st->execute([$partnerId]);
    return $st->fetchAll() ?: [];
}

function hqPartnerOwnsCompany(PDO $pdo, int $partnerId, int $companyId): bool
{
    if ($partnerId <= 0 || $companyId <= 0) {
        return false;
    }
    $st = $pdo->prepare('SELECT id FROM companies WHERE id = ? AND partner_id = ?');
    $st->execute([$companyId, $partnerId]);
    return (bool) $st->fetch();
}

function hqPartnerForCompany(PDO $pdo, ?array $company): ?array
{
    if (!$company) {
        return null;
    }
    $pid = (int) ($company['partner_id'] ?? 0);
    return $pid > 0 ? hqPartnerById($pdo, $pid) : null;
}

function accUserPartnerId(?array $user = null): int
{
    $user = $user ?? accUser();
    return (int) ($user['partner_id'] ?? 0);
}

function accIsPartner(?array $user = null): bool
{
    $user = $user ?? accUser();
    return accNormalizeRole((string) ($user['role'] ?? '')) === 'partner'
        && accUserPartnerId($user) > 0;
}

function hqRequirePartner(): void
{
    if (!accIsPartner() && !accIsPlatform()) {
        http_response_code(403);
        exit('Area riservata ai partner di canale o alla platform.');
    }
}

function hqCurrentPartnerId(): int
{
    global $pdo;
    $user = accUser();
    if (accIsPartner($user)) {
        return accUserPartnerId($user);
    }
    return 0;
}

/**
 * Party commerciale verso il cliente finale (partner canale oppure Core-One).
 *
 * @return array{
 *   mode:string, brand:string, legal_name:string, vat:string, address:string,
 *   privacy_email:string, pec_email:string, phone:string, partner_id:int
 * }
 */
function hqLegalCommercialParty(PDO $pdo, ?array $company = null): array
{
    $core = function_exists('legalPlaceholders') ? legalPlaceholders() : [
        'product' => 'HostIQ',
        'licensor_brand' => 'Core-One',
        'legal_name' => 'Core-One Srl',
        'vat' => '',
        'address' => '',
        'privacy_email' => '',
        'pec_email' => '',
        'phone' => '',
    ];
    $company = $company ?? (function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null);
    $partner = hqPartnerForCompany($pdo, $company);
    if ($partner && ($partner['status'] ?? '') === 'active') {
        $legal = trim((string) ($partner['legal_name'] ?? ''));
        if ($legal === '') {
            $legal = trim((string) ($partner['firm_name'] ?? 'Partner'));
        }
        $parts = array_filter([
            trim((string) ($partner['legal_address'] ?? '')),
            trim(trim((string) ($partner['legal_postal'] ?? '')) . ' ' . trim((string) ($partner['legal_city'] ?? ''))),
            strtoupper(trim((string) ($partner['legal_country'] ?? 'IT'))),
        ], static fn ($x) => is_string($x) && trim($x) !== '');
        $brand = trim((string) ($partner['brand_label'] ?? ''));
        if ($brand === '') {
            $brand = trim((string) ($partner['firm_name'] ?? $legal));
        }
        $priv = trim((string) ($partner['privacy_email'] ?? ''));
        if ($priv === '') {
            $priv = trim((string) ($partner['invoice_email'] ?? ''));
        }
        return [
            'mode' => 'partner',
            'brand' => $brand,
            'legal_name' => $legal,
            'vat' => strtoupper(trim((string) ($partner['vat_number'] ?? ''))),
            'address' => implode(', ', $parts),
            'privacy_email' => $priv,
            'pec_email' => trim((string) ($partner['pec_email'] ?? '')),
            'phone' => trim((string) ($partner['phone'] ?? '')),
            'partner_id' => (int) $partner['id'],
            'firm_name' => trim((string) ($partner['firm_name'] ?? '')),
            'product' => (string) ($core['product'] ?? 'HostIQ'),
        ];
    }
    return [
        'mode' => 'direct',
        'brand' => (string) ($core['licensor_brand'] ?? 'Core-One'),
        'legal_name' => (string) ($core['legal_name'] ?? 'Core-One Srl'),
        'vat' => (string) ($core['vat'] ?? ''),
        'address' => (string) ($core['address'] ?? ''),
        'privacy_email' => (string) ($core['privacy_email'] ?? ''),
        'pec_email' => (string) ($core['pec_email'] ?? ''),
        'phone' => (string) ($core['phone'] ?? ''),
        'partner_id' => 0,
        'firm_name' => (string) ($core['licensor_brand'] ?? 'Core-One'),
        'product' => (string) ($core['product'] ?? 'HostIQ'),
    ];
}

/** Core-One come sub-responsabile infrastruttura (sempre, in canale). */
function hqLegalInfrastructureParty(): array
{
    $core = function_exists('legalPlaceholders') ? legalPlaceholders() : [];
    return [
        'legal_name' => (string) ($core['legal_name'] ?? 'Core-One Srl'),
        'brand' => (string) ($core['licensor_brand'] ?? 'Core-One'),
        'vat' => (string) ($core['vat'] ?? ''),
        'address' => (string) ($core['address'] ?? ''),
        'privacy_email' => (string) ($core['privacy_email'] ?? ''),
        'hosting_provider' => (string) ($core['hosting_provider'] ?? 'Hetzner'),
        'hosting_region' => (string) ($core['hosting_region'] ?? 'UE'),
        'product' => (string) ($core['product'] ?? 'HostIQ'),
    ];
}

/**
 * Aggiornamento anagrafica legale/privacy da console partner (self-service).
 * Non modifica: referral_code, commission_rate, reseller_markup_cap, status, notes.
 * Può aggiornare reseller_markup_rate entro il tetto Platform.
 *
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,id?:int}
 */
function hqPartnerSaveProfile(PDO $pdo, int $partnerId, array $in): array
{
    hqPartnersEnsureSchema($pdo);
    $row = hqPartnerById($pdo, $partnerId);
    if (!$row) {
        return ['ok' => false, 'error' => 'Partner non trovato.'];
    }
    $firm = trim((string) ($in['firm_name'] ?? $row['firm_name'] ?? ''));
    if ($firm === '') {
        return ['ok' => false, 'error' => 'Nome commerciale obbligatorio.'];
    }
    $legal = trim((string) ($in['legal_name'] ?? ''));
    if ($legal === '') {
        $legal = $firm;
    }
    $vat = strtoupper(preg_replace('/\s+/', '', (string) ($in['vat_number'] ?? '')) ?: '');
    $tax = strtoupper(preg_replace('/\s+/', '', (string) ($in['tax_code'] ?? '')) ?: '');
    $addr = trim((string) ($in['legal_address'] ?? ''));
    $city = trim((string) ($in['legal_city'] ?? ''));
    $postal = trim((string) ($in['legal_postal'] ?? ''));
    $country = strtoupper(substr(trim((string) ($in['legal_country'] ?? 'IT')) ?: 'IT', 0, 2));
    $pec = strtolower(trim((string) ($in['pec_email'] ?? '')));
    $inv = strtolower(trim((string) ($in['invoice_email'] ?? '')));
    $priv = strtolower(trim((string) ($in['privacy_email'] ?? '')));
    $phone = trim((string) ($in['phone'] ?? ''));
    $iban = strtoupper(preg_replace('/\s+/', '', (string) ($in['iban'] ?? '')) ?: '');
    $bank = trim((string) ($in['bank_name'] ?? ''));
    $brand = trim((string) ($in['brand_label'] ?? ''));
    $cap = (float) ($row['reseller_markup_cap'] ?? 30);
    if ($cap < 0) {
        $cap = 0;
    }
    if ($cap > 100) {
        $cap = 100;
    }
    $markup = array_key_exists('reseller_markup_rate', $in)
        ? (float) $in['reseller_markup_rate']
        : (float) ($row['reseller_markup_rate'] ?? 0);
    if ($markup < 0) {
        $markup = 0;
    }
    if ($markup > $cap) {
        return [
            'ok' => false,
            'error' => 'Markup partner oltre il tetto concordato (' . number_format($cap, 1, ',', '.') . '%).',
        ];
    }
    foreach ([$pec, $inv, $priv] as $em) {
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Email non valida.'];
        }
    }
    try {
        $pdo->prepare(
            'UPDATE partners SET
                firm_name=?, legal_name=?, vat_number=?, tax_code=?, legal_address=?, legal_city=?,
                legal_postal=?, legal_country=?, pec_email=?, invoice_email=?, privacy_email=?,
                phone=?, iban=?, bank_name=?, brand_label=?, reseller_markup_rate=?
             WHERE id=?'
        )->execute([
            $firm, $legal, $vat, $tax, $addr, $city, $postal, $country,
            $pec, $inv, $priv, $phone, $iban, $bank, $brand, $markup, $partnerId,
        ]);
        return ['ok' => true, 'id' => $partnerId];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Salvataggio anagrafica non riuscito.'];
    }
}

/**
 * Collega un tenant al partner (Platform). partnerId=0 → vendita diretta.
 *
 * @return array{ok:bool,error?:string}
 */
function hqPartnerSetCompany(PDO $pdo, int $companyId, int $partnerId): array
{
    hqPartnersEnsureSchema($pdo);
    if ($companyId <= 0) {
        return ['ok' => false, 'error' => 'Cliente non valido.'];
    }
    $co = function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
    if (!$co) {
        return ['ok' => false, 'error' => 'Cliente non trovato.'];
    }
    if ($partnerId > 0 && !hqPartnerById($pdo, $partnerId)) {
        return ['ok' => false, 'error' => 'Partner non trovato.'];
    }
    $pdo->prepare('UPDATE companies SET partner_id = ? WHERE id = ?')
        ->execute([$partnerId > 0 ? $partnerId : null, $companyId]);
    return ['ok' => true];
}

/** Tenant senza partner (vendita diretta) per select Platform. */
function hqCompaniesWithoutPartner(PDO $pdo): array
{
    hqPartnersEnsureSchema($pdo);
    return $pdo->query(
        'SELECT id, name, slug, status, billing_status FROM companies
         WHERE partner_id IS NULL OR partner_id = 0
         ORDER BY name ASC'
    )->fetchAll() ?: [];
}

/**
 * Soft-anonymize partner: rimuove PII, status inactive, login partner disabilitati.
 * I tenant restano collegati (storico canale) ma il nome partner diventa «Anonimizzato #id».
 *
 * @return array{ok:bool,error?:string,id?:int,users_disabled?:int}
 */
function hqPartnerAnonymize(PDO $pdo, int $partnerId): array
{
    hqPartnersEnsureSchema($pdo);
    if ($partnerId <= 0 || !hqPartnerById($pdo, $partnerId)) {
        return ['ok' => false, 'error' => 'Partner non trovato.'];
    }
    $label = 'Anonimizzato #' . $partnerId;
    $code = 'anon-' . $partnerId . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    try {
        $pdo->prepare(
            "UPDATE partners SET
                firm_name = ?, legal_name = ?, brand_label = '',
                vat_number = '', tax_code = '',
                legal_address = '', legal_city = '', legal_postal = '',
                pec_email = '', invoice_email = '', privacy_email = '',
                phone = '', iban = '', bank_name = '',
                referral_code = ?, notes = '',
                status = 'inactive'
             WHERE id = ?"
        )->execute([$label, $label, $code, $partnerId]);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Anonimizzazione non riuscita (codice?).'];
    }
    $disabled = 0;
    try {
        $st = $pdo->prepare(
            "UPDATE users SET status = 'inactive', email = NULL, full_name = ?
             WHERE partner_id = ? AND role = 'partner'"
        );
        $st->execute([$label, $partnerId]);
        $disabled = $st->rowCount();
    } catch (Throwable $e) {
        // ignore soft
    }
    return ['ok' => true, 'id' => $partnerId, 'users_disabled' => $disabled];
}

/**
 * Elimina partner. Se ha clienti collegati e $forceUnassign=false → errore.
 * Con $forceUnassign=true scollega i tenant (diventano vendita diretta) poi cancella.
 *
 * @return array{ok:bool,error?:string,unassigned?:int}
 */
function hqPartnerDelete(PDO $pdo, int $partnerId, bool $forceUnassign = false): array
{
    hqPartnersEnsureSchema($pdo);
    if ($partnerId <= 0 || !hqPartnerById($pdo, $partnerId)) {
        return ['ok' => false, 'error' => 'Partner non trovato.'];
    }
    $companies = hqPartnerCompanies($pdo, $partnerId);
    $unassigned = 0;
    if ($companies) {
        if (!$forceUnassign) {
            return [
                'ok' => false,
                'error' => 'Il partner ha ancora ' . count($companies)
                    . ' cliente/i collegati. Scollegali prima, oppure conferma eliminazione con scollegamento automatico.',
            ];
        }
        foreach ($companies as $c) {
            hqPartnerSetCompany($pdo, (int) $c['id'], 0);
            $unassigned++;
        }
    }
    try {
        $pdo->prepare("DELETE FROM users WHERE partner_id = ? AND role = 'partner'")->execute([$partnerId]);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Impossibile eliminare gli utenti login del partner.'];
    }
    try {
        $pdo->prepare('DELETE FROM partners WHERE id = ?')->execute([$partnerId]);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Eliminazione partner non riuscita.'];
    }
    return ['ok' => true, 'unassigned' => $unassigned];
}

/**
 * Pagamenti dei clienti del partner (canoni / HW fatturati sul tenant).
 *
 * @return list<array<string,mixed>>
 */
function hqPartnerPayments(PDO $pdo, int $partnerId, int $limit = 100): array
{
    hqPartnersEnsureSchema($pdo);
    if ($partnerId <= 0) {
        return [];
    }
    if (function_exists('hqEnsureTenantSchema')) {
        hqEnsureTenantSchema($pdo);
    }
    $limit = max(1, min(200, $limit));
    try {
        $st = $pdo->prepare(
            "SELECT p.*, c.name AS company_name
             FROM company_payments p
             INNER JOIN companies c ON c.id = p.company_id
             WHERE c.partner_id = ?
             ORDER BY p.created_at DESC
             LIMIT {$limit}"
        );
        $st->execute([$partnerId]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Ordini/preventivi dei clienti del partner.
 *
 * @return list<array<string,mixed>>
 */
function hqPartnerOrders(PDO $pdo, int $partnerId, int $limit = 100): array
{
    hqPartnersEnsureSchema($pdo);
    if ($partnerId <= 0) {
        return [];
    }
    if (function_exists('hqBillingEnsureSchema')) {
        hqBillingEnsureSchema($pdo);
    }
    $limit = max(1, min(200, $limit));
    try {
        $st = $pdo->prepare(
            "SELECT o.*, c.name AS company_name, pl.name AS plan_name
             FROM company_orders o
             INNER JOIN companies c ON c.id = o.company_id
             LEFT JOIN billing_plans pl ON pl.id = o.plan_id
             WHERE c.partner_id = ?
             ORDER BY o.created_at DESC
             LIMIT {$limit}"
        );
        $st->execute([$partnerId]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Crea (o aggiorna) utente login partner.
 *
 * @return array{ok:bool,error?:string,user_id?:int}
 */
function hqPartnerEnsureUser(
    PDO $pdo,
    int $partnerId,
    string $username,
    string $fullName,
    string $email,
    string $password
): array {
    hqPartnersEnsureSchema($pdo);
    if (!hqPartnerById($pdo, $partnerId)) {
        return ['ok' => false, 'error' => 'Partner non valido.'];
    }
    $username = trim($username);
    $fullName = trim($fullName);
    if ($username === '' || $fullName === '') {
        return ['ok' => false, 'error' => 'Utente e nome obbligatori.'];
    }
    if ($password !== '' && strlen($password) < 8) {
        return ['ok' => false, 'error' => 'Password minimo 8 caratteri (oppure lascia vuota per quella iniziale).'];
    }
    if (function_exists('hqEnsurePasswordPolicySchema')) {
        hqEnsurePasswordPolicySchema($pdo);
    }
    $st = $pdo->prepare('SELECT id FROM users WHERE partner_id = ? AND role = \'partner\' LIMIT 1');
    $st->execute([$partnerId]);
    $uid = (int) ($st->fetchColumn() ?: 0);
    try {
        if ($uid > 0) {
            if ($password !== '') {
                $pdo->prepare(
                    'UPDATE users SET username=?, full_name=?, email=?, password=?, must_change_password=1,
                        password_changed_at=NULL, role=\'partner\', partner_id=?, company_id=NULL, status=\'active\' WHERE id=?'
                )->execute([
                    $username,
                    $fullName,
                    $email !== '' ? $email : null,
                    password_hash($password, PASSWORD_DEFAULT),
                    $partnerId,
                    $uid,
                ]);
            } else {
                $pdo->prepare(
                    'UPDATE users SET username=?, full_name=?, email=?, role=\'partner\', partner_id=?, company_id=NULL, status=\'active\' WHERE id=?'
                )->execute([
                    $username,
                    $fullName,
                    $email !== '' ? $email : null,
                    $partnerId,
                    $uid,
                ]);
            }
            return ['ok' => true, 'user_id' => $uid];
        }
        $creds = function_exists('accCredentialsForNewLocalUser')
            ? accCredentialsForNewLocalUser($username, $password)
            : (static function () use ($username, $password): array {
                $plain = $password !== ''
                    ? $password
                    : (function_exists('accGenerateTemporaryPassword')
                        ? accGenerateTemporaryPassword()
                        : bin2hex(random_bytes(8)) . '!');
                return [
                    'hash' => password_hash($plain, PASSWORD_DEFAULT),
                    'must_change' => 1,
                    'password' => $plain,
                ];
            })();
        $pdo->prepare(
            'INSERT INTO users (username, password, must_change_password, full_name, email, role, privileges, company_id, partner_id, status)
             VALUES (?, ?, ?, ?, ?, \'partner\', \'\', NULL, ?, \'active\')'
        )->execute([
            $username,
            $creds['hash'],
            $creds['must_change'],
            $fullName,
            $email !== '' ? $email : null,
            $partnerId,
        ]);
        $newId = (int) $pdo->lastInsertId();
        if (function_exists('hqNotifyNewAccountCredentials')) {
            hqNotifyNewAccountCredentials($pdo, $email, $fullName, $username, (string) $creds['password'], 'welcome');
        }
        return ['ok' => true, 'user_id' => $newId, 'temp_password' => (string) $creds['password']];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Utente partner non creato (username già in uso?).'];
    }
}
