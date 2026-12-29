<?php

declare(strict_types=1);

require_once __DIR__ . '/tenant_schema.php';

function hqEnsureTenantSchema(PDO $pdo): void
{
    migrateHostIqTenantSchema($pdo);
    if (function_exists('hqBillingEnsureSchema')) {
        hqBillingEnsureSchema($pdo);
    }
    if (function_exists('hqPartnersEnsureSchema')) {
        hqPartnersEnsureSchema($pdo);
    }
    if (function_exists('hqReconcilePersonUserLinks')) {
        hqReconcilePersonUserLinks($pdo);
    }
}

/** @return list<array<string,mixed>> */
function hqCompanies(PDO $pdo, bool $activeOnly = false): array
{
    hqEnsureTenantSchema($pdo);
    $sql = 'SELECT * FROM companies';
    if ($activeOnly) {
        $sql .= " WHERE status = 'active'";
    }
    $sql .= ' ORDER BY name ASC';
    return $pdo->query($sql)->fetchAll() ?: [];
}

function hqCompanyById(PDO $pdo, int $id): ?array
{
    hqEnsureTenantSchema($pdo);
    $st = $pdo->prepare('SELECT * FROM companies WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function hqCompanyBySlug(PDO $pdo, string $slug): ?array
{
    hqEnsureTenantSchema($pdo);
    $st = $pdo->prepare('SELECT * FROM companies WHERE slug = ?');
    $st->execute([$slug]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Anagrafica fiscale/legale del tenant (per fatture e future bozze ToS/DPA).
 * Campi vuoti = non ancora compilati; legal_name cade sul name commerciale se assente.
 *
 * @param array<string,mixed> $co
 * @return array{
 *   legal_name:string,vat_number:string,tax_code:string,legal_address:string,
 *   legal_city:string,legal_postal:string,legal_country:string,pec_email:string,
 *   sdi_code:string,billing_email:string,deployment_mode:string,complete:bool
 * }
 */
function hqCompanyFiscalParty(array $co): array
{
    $legalName = trim((string) ($co['legal_name'] ?? ''));
    if ($legalName === '') {
        $legalName = trim((string) ($co['name'] ?? ''));
    }
    $vat = strtoupper(preg_replace('/\s+/', '', (string) ($co['vat_number'] ?? '')) ?: '');
    $address = trim((string) ($co['legal_address'] ?? ''));
    $city = trim((string) ($co['legal_city'] ?? ''));
    $mode = (string) ($co['deployment_mode'] ?? 'cloud');
    if (!in_array($mode, ['cloud', 'onprem'], true)) {
        $mode = 'cloud';
    }
    $party = [
        'legal_name' => $legalName,
        'vat_number' => $vat,
        'tax_code' => strtoupper(preg_replace('/\s+/', '', (string) ($co['tax_code'] ?? '')) ?: ''),
        'legal_address' => $address,
        'legal_city' => $city,
        'legal_postal' => trim((string) ($co['legal_postal'] ?? '')),
        'legal_country' => strtoupper(substr(trim((string) ($co['legal_country'] ?? 'IT')) ?: 'IT', 0, 2)),
        'pec_email' => strtolower(trim((string) ($co['pec_email'] ?? ''))),
        'sdi_code' => strtoupper(trim((string) ($co['sdi_code'] ?? ''))),
        'billing_email' => strtolower(trim((string) ($co['billing_email'] ?? ''))),
        'deployment_mode' => $mode,
        'complete' => false,
    ];
    $party['complete'] = $party['legal_name'] !== ''
        && $party['vat_number'] !== ''
        && $party['legal_address'] !== ''
        && $party['legal_city'] !== '';
    return $party;
}

/**
 * URL pubblico del server on-prem (origine HTTPS, senza slash finale).
 * Stringa vuota se assente. Lancia se valorizzato ma non valido.
 */
function hqNormalizeOnpremBaseUrl(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (!preg_match('#^https?://#i', $raw)) {
        $raw = 'https://' . ltrim($raw, '/');
    }
    $raw = rtrim($raw, '/');
    $parts = parse_url($raw);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        throw new InvalidArgumentException('URL on-prem non valido. Usa https://dominio.cliente');
    }
    if (!empty($parts['user']) || !empty($parts['pass']) || !empty($parts['query']) || !empty($parts['fragment'])) {
        throw new InvalidArgumentException('L’URL on-prem deve contenere solo schema, dominio ed eventuale porta.');
    }
    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);
    $isLocal = in_array($host, ['localhost', '127.0.0.1'], true);
    if ($scheme !== 'https' && !($scheme === 'http' && $isLocal)) {
        throw new InvalidArgumentException('L’URL on-prem deve essere HTTPS (http solo per localhost di prova).');
    }
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    $path = isset($parts['path']) ? rtrim((string) $parts['path'], '/') : '';
    if ($path === '/') {
        $path = '';
    }
    return $scheme . '://' . $host . $port . $path;
}

/**
 * Base URL da usare nei link inviati al cliente (mail, pass, kiosk).
 * Sul cloud, un tenant on-prem usa il dominio salvato sul tenant.
 * Sull’istanza on-prem resta APP_BASE_URL del server.
 */
function hqCompanyPublicBaseUrl(?array $co): string
{
    $fallback = rtrim((string) accCfg('APP_BASE_URL', ''), '/');
    if (function_exists('accDeployMode') && accDeployMode() === 'onprem') {
        return $fallback;
    }
    if (!$co) {
        return $fallback;
    }
    $mode = (string) ($co['deployment_mode'] ?? 'cloud');
    $onprem = rtrim(trim((string) ($co['onprem_base_url'] ?? '')), '/');
    if ($mode === 'onprem' && $onprem !== '') {
        return $onprem;
    }
    return $fallback;
}

function hqMailAppUrl(PDO $pdo, string $path = '', ?int $companyId = null): string
{
    if ($companyId === null || $companyId <= 0) {
        $companyId = function_exists('hqScopeCompanyId') ? hqScopeCompanyId() : 0;
    }
    $co = ($companyId > 0 && function_exists('hqCompanyById')) ? hqCompanyById($pdo, $companyId) : null;
    $base = hqCompanyPublicBaseUrl($co);
    $path = ltrim($path, '/');
    if ($base === '') {
        return $path === '' ? '/' : '/' . $path;
    }
    return $path === '' ? $base : $base . '/' . $path;
}

/**
 * Normalizza uno slug azienda (a-z, 0-9, -).
 */
function hqNormalizeCompanySlug(string $raw): string
{
    $slug = strtolower(trim($raw));
    $slug = str_replace('_', '-', $slug);
    $slug = preg_replace('/[^a-z0-9\-]+/', '-', $slug) ?? '';
    return trim($slug, '-');
}

/**
 * Trova uno slug libero (aggiunge -2, -3… se già usato).
 */
function hqAllocateCompanySlug(PDO $pdo, string $base, int $excludeId = 0): string
{
    hqEnsureTenantSchema($pdo);
    $base = hqNormalizeCompanySlug($base);
    if ($base === '') {
        $base = 'azienda';
    }
    $candidate = $base;
    for ($i = 2; $i <= 200; $i++) {
        $st = $pdo->prepare('SELECT id FROM companies WHERE slug = ? LIMIT 1');
        $st->execute([$candidate]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($excludeId > 0 && (int) ($row['id'] ?? 0) === $excludeId)) {
            return $candidate;
        }
        $candidate = $base . '-' . $i;
    }
    throw new InvalidArgumentException('Slug già in uso: scegline un altro.');
}

function hqSaveCompany(PDO $pdo, array $in, ?int $id = null): int
{
    hqEnsureTenantSchema($pdo);
    $name = trim((string) ($in['name'] ?? ''));
    $slugIn = trim((string) ($in['slug'] ?? ''));
    $slugExplicit = $slugIn !== '';
    $slug = strtolower($slugIn);
    $plan = (string) ($in['plan'] ?? 'trial');
    $planId = (int) ($in['plan_id'] ?? 0);
    $status = (string) ($in['status'] ?? 'active');
    $billing = (string) ($in['billing_status'] ?? 'trialing');
    $email = strtolower(trim((string) ($in['billing_email'] ?? '')));
    $legalName = trim((string) ($in['legal_name'] ?? ''));
    $vatNumber = strtoupper(preg_replace('/\s+/', '', (string) ($in['vat_number'] ?? '')) ?: '');
    $taxCode = strtoupper(preg_replace('/\s+/', '', (string) ($in['tax_code'] ?? '')) ?: '');
    $legalAddress = trim((string) ($in['legal_address'] ?? ''));
    $legalCity = trim((string) ($in['legal_city'] ?? ''));
    $legalPostal = trim((string) ($in['legal_postal'] ?? ''));
    $legalCountry = strtoupper(substr(trim((string) ($in['legal_country'] ?? 'IT')) ?: 'IT', 0, 2));
    $pecEmail = strtolower(trim((string) ($in['pec_email'] ?? '')));
    $sdiCode = strtoupper(trim((string) ($in['sdi_code'] ?? '')));
    $deployment = (string) ($in['deployment_mode'] ?? 'cloud');
    $onpremUrl = hqNormalizeOnpremBaseUrl((string) ($in['onprem_base_url'] ?? ''));
    $maxUsers = max(1, (int) ($in['max_users'] ?? 10));
    $billedUsers = max(1, (int) ($in['billed_users'] ?? $maxUsers));
    $notes = trim((string) ($in['notes'] ?? ''));
    $partnerId = (int) ($in['partner_id'] ?? 0);
    if ($partnerId > 0 && function_exists('hqPartnerById') && !hqPartnerById($pdo, $partnerId)) {
        throw new InvalidArgumentException('Partner di canale non valido.');
    }
    if ($partnerId <= 0) {
        $partnerId = 0;
    }
    if ($name === '') {
        throw new InvalidArgumentException('Nome azienda obbligatorio.');
    }
    $slug = hqNormalizeCompanySlug($slug);
    if ($slug === '') {
        $slug = hqNormalizeCompanySlug(preg_replace('/[^a-z0-9]+/i', '-', strtolower($name)) ?: 'azienda');
        if ($slug === '') {
            $slug = 'azienda';
        }
        $slugExplicit = false;
    }
    if (!preg_match('/^[a-z0-9\-]+$/', $slug)) {
        throw new InvalidArgumentException('Slug non valido (solo a-z, 0-9, -).');
    }
    $excludeId = $id ? (int) $id : 0;
    $taken = hqCompanyBySlug($pdo, $slug);
    if ($taken && (int) ($taken['id'] ?? 0) !== $excludeId) {
        if ($slugExplicit) {
            throw new InvalidArgumentException(
                'Slug «' . $slug . '» già usato da un’altra azienda. Scegline un altro oppure lascia vuoto: lo genera HostIQ.'
            );
        }
        $slug = hqAllocateCompanySlug($pdo, $slug, $excludeId);
    }
    if ($pecEmail !== '' && !filter_var($pecEmail, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('PEC non valida.');
    }
    if ($sdiCode !== '' && !preg_match('/^[A-Z0-9]{6,7}$/', $sdiCode)) {
        throw new InvalidArgumentException('Codice SDI non valido (6–7 caratteri alfanumerici).');
    }
    if ($planId > 0 && function_exists('hqBillingPlanById')) {
        $bp = hqBillingPlanById($pdo, $planId);
        if ($bp) {
            $code = (string) $bp['code'];
            $plan = in_array($code, ['trial', 'starter', 'business', 'enterprise'], true)
                ? $code
                : ($code === 'base' ? 'starter' : 'business');
            $included = max(1, (int) ($bp['included_users'] ?? 1));
            $billedPosted = array_key_exists('billed_users', $in) && (string) $in['billed_users'] !== '';
            $maxPosted = array_key_exists('max_users', $in) && (string) $in['max_users'] !== '';
            // Nuovo tenant: default = utenti del piano (non i legacy 100/10).
            if (!$id) {
                if (!$billedPosted || $billedUsers < $included) {
                    $billedUsers = $included;
                }
                if (!$maxPosted || $maxUsers < $included) {
                    $maxUsers = $included;
                }
            } else {
                if (!$billedPosted) {
                    $billedUsers = $included;
                }
                if (!$maxPosted) {
                    $maxUsers = $billedUsers;
                }
            }
            // Posti attivati = posti fatturati: si paga il massimo tra i due campi.
            // Es. max 25 e fatturati 20 → canone su 25 (come in attivazione).
            $seats = max($billedUsers, $maxUsers);
            if (!$id) {
                $seats = max($seats, $included);
            }
            $billedUsers = $seats;
            $maxUsers = $seats;
        } else {
            $planId = 0;
        }
    }
    // Senza piano listino: allinea comunque i due campi al maggiore.
    if ($planId <= 0) {
        $seats = max($billedUsers, $maxUsers);
        $billedUsers = $seats;
        $maxUsers = $seats;
    }
    if (!in_array($plan, ['trial', 'starter', 'business', 'enterprise'], true)) {
        $plan = 'trial';
    }
    if (!in_array($status, ['active', 'suspended', 'churned'], true)) {
        $status = 'active';
    }
    if (!in_array($billing, ['trialing', 'ok', 'past_due', 'canceled'], true)) {
        $billing = 'trialing';
    }
    if (!in_array($deployment, ['cloud', 'onprem'], true)) {
        $deployment = 'cloud';
    }
    if ($deployment === 'onprem') {
        if ($onpremUrl === '' && function_exists('accDeployMode') && accDeployMode() === 'onprem') {
            $onpremUrl = hqNormalizeOnpremBaseUrl((string) accCfg('APP_BASE_URL', ''));
        }
        if ($onpremUrl === '') {
            throw new InvalidArgumentException('Per un tenant on-premises indica l’URL HTTPS del server cliente (es. https://hostiq.cliente.it).');
        }
        if (function_exists('accDeployMode') && accDeployMode() !== 'onprem') {
            $saasHost = strtolower((string) (parse_url((string) accCfg('APP_BASE_URL', ''), PHP_URL_HOST) ?: ''));
            $onpremHost = strtolower((string) (parse_url($onpremUrl, PHP_URL_HOST) ?: ''));
            if ($saasHost !== '' && $onpremHost !== '' && $saasHost === $onpremHost) {
                throw new InvalidArgumentException('L’URL on-prem deve essere il dominio del server cliente, non quello della piattaforma SaaS.');
            }
        }
    } else {
        $onpremUrl = '';
    }
    if (!preg_match('/^[A-Z]{2}$/', $legalCountry)) {
        $legalCountry = 'IT';
    }
    $fiscal = [
        $legalName, $vatNumber, $taxCode, $legalAddress, $legalCity, $legalPostal,
        $legalCountry, $pecEmail, $sdiCode, $deployment, $onpremUrl,
    ];
    try {
        if ($id) {
            $pdo->prepare(
                'UPDATE companies SET slug=?, name=?, plan=?, plan_id=?, status=?, billing_status=?, billing_email=?,
                    legal_name=?, vat_number=?, tax_code=?, legal_address=?, legal_city=?, legal_postal=?,
                    legal_country=?, pec_email=?, sdi_code=?, deployment_mode=?, onprem_base_url=?,
                    max_users=?, billed_users=?, notes=?, partner_id=? WHERE id=?'
            )->execute(array_merge(
                [$slug, $name, $plan, $planId > 0 ? $planId : null, $status, $billing, $email],
                $fiscal,
                [$maxUsers, $billedUsers, $notes !== '' ? $notes : null, $partnerId > 0 ? $partnerId : null, $id]
            ));
            return $id;
        }
        $pdo->prepare(
            'INSERT INTO companies (
                partner_id, slug, name, plan, plan_id, status, billing_status, billing_email,
                legal_name, vat_number, tax_code, legal_address, legal_city, legal_postal,
                legal_country, pec_email, sdi_code, deployment_mode, onprem_base_url,
                max_users, billed_users, notes, onboarding_completed
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
        )->execute(array_merge(
            [$partnerId > 0 ? $partnerId : null, $slug, $name, $plan, $planId > 0 ? $planId : null, $status, $billing, $email],
            $fiscal,
            [$maxUsers, $billedUsers, $notes !== '' ? $notes : null]
        ));
        return (int) $pdo->lastInsertId();
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062 || str_contains($e->getMessage(), 'uq_companies_slug')) {
            throw new InvalidArgumentException(
                'Slug «' . $slug . '» già in uso. Non dipende dal nome della sala: ogni azienda deve avere uno slug univoco. Lascia lo slug vuoto o cambialo.'
            );
        }
        throw $e;
    }
}

function accUserCompanyId(?array $user = null): int
{
    $user = $user ?? accUser();
    return (int) ($user['company_id'] ?? 0);
}

/**
 * Azienda dello scope corrente. Sul totem vale il varco, non la sessione di un admin già collegato.
 */
function hqScopeCompanyId(): int
{
    if (!empty($GLOBALS['hq_kiosk_gate']) && !empty($GLOBALS['hq_kiosk_tenant_company_id'])) {
        return (int) $GLOBALS['hq_kiosk_tenant_company_id'];
    }
    return function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
}

/**
 * Azienda attiva in sessione.
 * Platform può switchare; company_admin resta sulla propria.
 */
function accWorkingCompanyId(?int $requested = null): int
{
    global $pdo;
    if (!$pdo instanceof PDO) {
        return 0;
    }
    hqEnsureTenantSchema($pdo);
    $user = accUser();
    if (!$user) {
        return 0;
    }
    if (function_exists('accIsPartner') && accIsPartner($user)) {
        $pid = accUserPartnerId($user);
        if ($requested !== null && $requested > 0 && hqPartnerOwnsCompany($pdo, $pid, $requested)) {
            $_SESSION['acc_company_id'] = $requested;
            return $requested;
        }
        $fromSession = (int) ($_SESSION['acc_company_id'] ?? 0);
        if ($fromSession > 0 && hqPartnerOwnsCompany($pdo, $pid, $fromSession)) {
            return $fromSession;
        }
        if (!empty($_SESSION['acc_tenant_console'])) {
            $owned = hqPartnerCompanies($pdo, $pid);
            if ($owned) {
                $_SESSION['acc_company_id'] = (int) $owned[0]['id'];
                return (int) $owned[0]['id'];
            }
        }
        return 0;
    }
    if (!accIsPlatform($user)) {
        $own = accUserCompanyId($user);
        if ($own > 0) {
            $_SESSION['acc_company_id'] = $own;
        }
        return $own;
    }
    if ($requested !== null && $requested > 0 && hqCompanyById($pdo, $requested)) {
        $_SESSION['acc_company_id'] = $requested;
        return $requested;
    }
    $fromSession = (int) ($_SESSION['acc_company_id'] ?? 0);
    if ($fromSession > 0 && hqCompanyById($pdo, $fromSession)) {
        return $fromSession;
    }
    $first = hqCompanies($pdo, true);
    if ($first) {
        $_SESSION['acc_company_id'] = (int) $first[0]['id'];
        return (int) $first[0]['id'];
    }
    return 0;
}

function accWorkingCompany(PDO $pdo): ?array
{
    $id = accWorkingCompanyId();
    return $id > 0 ? hqCompanyById($pdo, $id) : null;
}

function hqRequirePlatform(): void
{
    if (!accIsPlatform()) {
        http_response_code(403);
        exit('Solo l’amministratore platform Core-One può aprire questa area.');
    }
}

function hqRequireCompanyAdmin(): void
{
    if (!accIsCompanyAdmin()) {
        http_response_code(403);
        exit('Serve un responsabile aziendale o platform.');
    }
}

/** Platform o partner sta lavorando dentro l’ambiente di un cliente. */
function accInTenantConsole(): bool
{
    if (!accIsPlatform() && !(function_exists('accIsPartner') && accIsPartner())) {
        return false;
    }
    return !empty($_SESSION['acc_tenant_console']) && accWorkingCompanyId() > 0;
}

function accEnterTenantConsole(int $companyId): void
{
    if ($companyId <= 0) {
        return;
    }
    global $pdo;
    if (!$pdo instanceof PDO || !hqCompanyById($pdo, $companyId)) {
        return;
    }
    if (accIsPlatform()) {
        $_SESSION['acc_company_id'] = $companyId;
        $_SESSION['acc_tenant_console'] = 1;
        return;
    }
    if (function_exists('accIsPartner') && accIsPartner()) {
        $pid = accUserPartnerId();
        if (!hqPartnerOwnsCompany($pdo, $pid, $companyId)) {
            return;
        }
        $_SESSION['acc_company_id'] = $companyId;
        $_SESSION['acc_tenant_console'] = 1;
    }
}

function accExitTenantConsole(): void
{
    unset($_SESSION['acc_tenant_console']);
    // Platform/partner: non tenere il tenant in sessione (brand/UI della console prodotto).
    $user = accUser();
    if ($user && (accIsPlatform($user) || (function_exists('accIsPartner') && accIsPartner($user)))) {
        unset($_SESSION['acc_company_id']);
    }
}

/** Solo configurazione operativa azienda (non la home platform/partner). */
function hqRequireTenantOps(): void
{
    if (accIsPlatform() && !accInTenantConsole()) {
        accFlash('Scegli un tenant e apri il suo ambiente per configurare sedi, sale ed Entra.', 'err');
        accRedirect('platform/tenants.php');
    }
    if (function_exists('accIsPartner') && accIsPartner() && !accInTenantConsole()) {
        accFlash('Apri un cliente dalla console partner per configurarlo.', 'err');
        accRedirect('partner/index.php');
    }
    if (!accIsCompanyAdmin() && !accCan('meetings') && !accCan('company') && !accCan('gates') && !accCan('badges') && !accCan('media') && !accCan('emergency')) {
        http_response_code(403);
        exit('Permesso insufficiente.');
    }
}

/** @return list<array<string,mixed>> */
function hqCompanyPayments(PDO $pdo, int $companyId = 0): array
{
    hqEnsureTenantSchema($pdo);
    if ($companyId > 0) {
        $st = $pdo->prepare(
            'SELECT p.*, c.name AS company_name FROM company_payments p
             INNER JOIN companies c ON c.id = p.company_id
             WHERE p.company_id = ? ORDER BY p.created_at DESC LIMIT 100'
        );
        $st->execute([$companyId]);
        return $st->fetchAll() ?: [];
    }
    return $pdo->query(
        'SELECT p.*, c.name AS company_name FROM company_payments p
         INNER JOIN companies c ON c.id = p.company_id
         ORDER BY p.created_at DESC LIMIT 100'
    )->fetchAll() ?: [];
}

function hqAddPayment(
    PDO $pdo,
    int $companyId,
    int $amountCents,
    string $status,
    string $period,
    string $note = '',
    ?int $orderId = null,
    string $kind = 'manual'
): int {
    hqEnsureTenantSchema($pdo);
    if (function_exists('hqBillingEnsureSchema')) {
        hqBillingEnsureSchema($pdo);
    }
    $paidAt = $status === 'paid' ? date('Y-m-d H:i:s') : null;
    $kind = trim($kind) !== '' ? mb_substr(trim($kind), 0, 32) : 'manual';
    try {
        $pdo->prepare(
            'INSERT INTO company_payments (company_id, order_id, kind, amount_cents, status, period_label, paid_at, note)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([$companyId, $orderId, $kind, $amountCents, $status, $period, $paidAt, $note]);
    } catch (Throwable $e) {
        // Retrocompat senza colonne order_id/kind
        $pdo->prepare(
            'INSERT INTO company_payments (company_id, amount_cents, status, period_label, paid_at, note)
             VALUES (?,?,?,?,?,?)'
        )->execute([$companyId, $amountCents, $status, $period, $paidAt, $note]);
    }
    if ($status === 'paid') {
        $pdo->prepare("UPDATE companies SET billing_status = 'ok' WHERE id = ?")->execute([$companyId]);
    } elseif ($status === 'failed') {
        $pdo->prepare("UPDATE companies SET billing_status = 'past_due' WHERE id = ?")->execute([$companyId]);
    }
    return (int) $pdo->lastInsertId();
}

/** @return list<array<string,mixed>> */
function hqPeople(PDO $pdo, int $companyId = 0, string $category = ''): array
{
    $sql = 'SELECT * FROM people WHERE 1=1';
    $args = [];
    if ($companyId > 0) {
        $sql .= ' AND company_id = ?';
        $args[] = $companyId;
    }
    if ($category !== '') {
        $sql .= ' AND category = ?';
        $args[] = $category;
    }
    $sql .= ' ORDER BY category, full_name';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

/**
 * Ricerca anagrafiche per autocomplete (badge, referenti, …).
 *
 * @param list<string>|string $categories una categoria o lista (es. employee, oppure referent → employee)
 * @return list<array{id:int,name:string,email:string,phone:string,company:string,category:string,hint:string}>
 */
function hqSearchPeople(PDO $pdo, string $query, int $companyId = 0, $categories = '', int $limit = 20): array
{
    $query = trim($query);
    if (mb_strlen($query) < 1) {
        return [];
    }
    $companyId = $companyId > 0 ? $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $cats = [];
    if (is_array($categories)) {
        $cats = $categories;
    } elseif (is_string($categories) && $categories !== '') {
        if ($categories === 'referent') {
            $cats = ['employee'];
        } else {
            $cats = array_filter(array_map('trim', explode(',', $categories)));
        }
    }
    $allowed = ['visitor', 'consultant', 'employee', 'supplier', 'client'];
    $cats = array_values(array_intersect($cats, $allowed));

    $like = '%' . addcslashes($query, '%_\\') . '%';
    $sql = "SELECT id, full_name, email, phone, company, category
            FROM people
            WHERE (status IS NULL OR status = '' OR status = 'active')
              AND (full_name LIKE ? OR email LIKE ? OR company LIKE ? OR phone LIKE ?)";
    $args = [$like, $like, $like, $like];
    if ($companyId > 0) {
        $sql .= ' AND company_id = ?';
        $args[] = $companyId;
    }
    if ($cats) {
        $ph = implode(',', array_fill(0, count($cats), '?'));
        $sql .= " AND category IN ($ph)";
        foreach ($cats as $c) {
            $args[] = $c;
        }
    }
    $sql .= ' ORDER BY full_name ASC LIMIT ' . max(1, min(50, $limit));
    try {
        $st = $pdo->prepare($sql);
        $st->execute($args);
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($st->fetchAll() ?: [] as $row) {
        $cat = (string) ($row['category'] ?? '');
        $hint = match ($cat) {
            'employee' => 'Dipendente',
            'consultant' => 'Consulente',
            'supplier' => 'Fornitore',
            'client' => 'Cliente',
            'visitor' => 'Ospite',
            default => $cat,
        };
        $out[] = [
            'id' => (int) $row['id'],
            'name' => (string) ($row['full_name'] ?? ''),
            'email' => strtolower(trim((string) ($row['email'] ?? ''))),
            'phone' => trim((string) ($row['phone'] ?? '')),
            'company' => trim((string) ($row['company'] ?? '')),
            'category' => $cat,
            'hint' => $hint,
        ];
    }
    return $out;
}

function hqSavePerson(PDO $pdo, array $in, ?int $id = null): int
{
    hqEnsureTenantSchema($pdo);
    $companyId = (int) ($in['company_id'] ?? accWorkingCompanyId());
    $name = trim((string) ($in['full_name'] ?? ''));
    $company = trim((string) ($in['company'] ?? ''));
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $phone = trim((string) ($in['phone'] ?? ''));
    $cat = (string) ($in['category'] ?? 'visitor');
    $locale = function_exists('hqNormalizeLocale')
        ? hqNormalizeLocale((string) ($in['locale'] ?? 'it'), true)
        : 'it';
    $safetyCsv = hqSafetyRolesToCsv($in['safety_roles'] ?? ($in['safety'] ?? []));
    if ($name === '') {
        throw new InvalidArgumentException(function_exists('__') ? __('people.name_required') : 'Nome obbligatorio.');
    }
    if (!in_array($cat, ['visitor', 'consultant', 'employee', 'supplier', 'client'], true)) {
        $cat = 'visitor';
    }
    if ($cat === 'employee') {
        $tenantName = '';
        if ($companyId > 0) {
            $tenant = hqCompanyById($pdo, $companyId);
            $tenantName = trim((string) ($tenant['name'] ?? ''));
        }
        if ($tenantName === '' && function_exists('accCompany')) {
            $tenantName = trim(accCompany($pdo));
        }
        if ($tenantName !== '') {
            $company = $tenantName;
        }
    }
    if ($id) {
        $pdo->prepare(
            'UPDATE people SET company_id=?, full_name=?, company=?, email=?, phone=?, locale=?, category=?, safety_roles=? WHERE id=?'
        )->execute([$companyId ?: null, $name, $company, $email, $phone, $locale, $cat, $safetyCsv, $id]);
        $savedId = $id;
    } else {
        $pdo->prepare(
            'INSERT INTO people (company_id, full_name, company, email, phone, locale, category, safety_roles) VALUES (?,?,?,?,?,?,?,?)'
        )->execute([$companyId ?: null, $name, $company, $email, $phone, $locale, $cat, $safetyCsv]);
        $savedId = (int) $pdo->lastInsertId();
    }
    hqSyncUserFromPerson($pdo, $savedId);
    if (function_exists('hqAppLocales') && in_array($locale, hqAppLocales(), true)) {
        try {
            $stU = $pdo->prepare('SELECT user_id FROM people WHERE id = ? LIMIT 1');
            $stU->execute([$savedId]);
            $uid = (int) ($stU->fetchColumn() ?: 0);
            if ($uid > 0) {
                $pdo->prepare('UPDATE users SET locale = ? WHERE id = ?')->execute([$locale, $uid]);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    if ($companyId > 0 && function_exists('hqNotifyUsersOverageIfNeeded')) {
        try {
            hqNotifyUsersOverageIfNeeded($pdo, $companyId);
        } catch (Throwable $e) {
            // soft alert: non fallire il salvataggio
        }
    }
    return $savedId;
}

/**
 * Elimina un’anagrafica. Blocca se ha una visita ancora aperta.
 * Scollega visite/badge (person_id → NULL) poi cancella il record.
 *
 * @return array{ok:bool,error?:string,name?:string,company_id?:int}
 */
function hqDeletePerson(PDO $pdo, int $personId, int $companyId = 0): array
{
    hqEnsureTenantSchema($pdo);
    if ($personId <= 0) {
        return ['ok' => false, 'error' => 'Persona non valida.'];
    }
    $st = $pdo->prepare('SELECT id, full_name, company_id FROM people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'Anagrafica non trovata.'];
    }
    $ownerId = (int) ($person['company_id'] ?? 0);
    if ($companyId > 0 && $ownerId > 0 && $ownerId !== $companyId) {
        return ['ok' => false, 'error' => 'Anagrafica non appartenente a questa azienda.'];
    }

    $open = $pdo->prepare("SELECT id FROM visits WHERE person_id = ? AND status = 'in' LIMIT 1");
    $open->execute([$personId]);
    if ($open->fetch()) {
        return ['ok' => false, 'error' => 'La persona risulta ancora in sede: chiudi la visita prima di eliminare.'];
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE visits SET person_id = NULL WHERE person_id = ?')->execute([$personId]);
        $pdo->prepare('UPDATE badges SET person_id = NULL WHERE person_id = ?')->execute([$personId]);
        try {
            $pdo->prepare('UPDATE privacy_acks SET person_id = NULL WHERE person_id = ?')->execute([$personId]);
        } catch (Throwable $e) {
            // tabella opzionale / colonna assente in installazioni vecchie
        }
        $pdo->prepare('DELETE FROM people WHERE id = ?')->execute([$personId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Eliminazione non riuscita: ' . $e->getMessage()];
    }

    $cid = $ownerId > 0 ? $ownerId : $companyId;
    if ($cid > 0 && function_exists('hqNotifyUsersOverageIfNeeded')) {
        try {
            hqNotifyUsersOverageIfNeeded($pdo, $cid);
        } catch (Throwable $e) {
            // soft
        }
    }

    return [
        'ok' => true,
        'name' => (string) ($person['full_name'] ?? ''),
        'company_id' => $cid,
    ];
}

function hqPersonCategoryLabel(string $cat): string
{
    return match ($cat) {
        'employee' => function_exists('__') ? __('cat.employee') : 'Dipendente',
        'supplier' => function_exists('__') ? __('cat.supplier') : 'Fornitore',
        'client' => function_exists('__') ? __('cat.client') : 'Cliente',
        'consultant' => function_exists('__') ? __('cat.consultant') : 'Consulente',
        'visitor' => function_exists('__') ? __('cat.visitor') : 'Visitatore',
        default => $cat,
    };
}

/** Ruoli sicurezza / responsabilità sull’anagrafica (non sono login). */
function hqSafetyRoleList(): array
{
    return [
        'rspp' => 'RSPP',
        'aspp' => 'ASPP',
        'rls' => 'RLS',
        'preposto' => function_exists('__') ? __('safety.preposto') : 'Preposto',
        'antincendio' => function_exists('__') ? __('safety.antincendio') : 'Addetto antincendio',
        'primo_soccorso' => function_exists('__') ? __('safety.primo_soccorso') : 'Addetto primo soccorso',
        'evacuazione' => function_exists('__') ? __('safety.evacuazione') : 'Addetto evacuazione',
    ];
}

/**
 * @return list<string>
 */
function hqParseSafetyRoles(string $raw): array
{
    $parts = preg_split('/[\s,;]+/', strtolower(trim($raw))) ?: [];
    $allowed = array_keys(hqSafetyRoleList());
    $out = [];
    foreach ($parts as $p) {
        $p = trim((string) $p);
        if ($p !== '' && in_array($p, $allowed, true)) {
            $out[] = $p;
        }
    }
    return array_values(array_unique($out));
}

/**
 * @param mixed $raw CSV string, list, or checkbox map
 */
function hqSafetyRolesToCsv(mixed $raw): string
{
    if (is_array($raw)) {
        $keys = [];
        $isMap = false;
        foreach ($raw as $k => $v) {
            if (!is_int($k)) {
                $isMap = true;
                break;
            }
        }
        if ($isMap) {
            foreach ($raw as $k => $v) {
                if ($v) {
                    $keys[] = (string) $k;
                }
            }
        } else {
            foreach ($raw as $v) {
                $keys[] = (string) $v;
            }
        }
        return implode(',', hqParseSafetyRoles(implode(',', $keys)));
    }
    return implode(',', hqParseSafetyRoles((string) $raw));
}

/**
 * Ruoli accesso HostIQ sull’anagrafica (allineati a Console azienda).
 * I privilegi granulari (sale, emergenza, …) si scelgono a parte.
 *
 * @return array<string,string>
 */
function hqPersonAppAccessList(): array
{
    return [
        '' => function_exists('__') ? __('people.access_none') : 'Nessun accesso app',
        'company_admin' => function_exists('__') ? __('role.company_admin') : 'Amministratore azienda',
        'reception' => function_exists('__') ? __('role.reception') : 'Receptionist',
    ];
}

/**
 * @param list<string>|string $extraPrivs privilegi spuntati (meetings, emergency, …)
 * @return array{role:string,privileges:string}
 */
function hqPersonAppAccessResolve(string $profile, array|string $extraPrivs = []): array
{
    $profile = strtolower(trim($profile));
    // Compat: vecchi profili radio «security» / «meetings»
    if ($profile === 'security') {
        $profile = 'reception';
        $extraPrivs = array_merge(
            is_array($extraPrivs) ? $extraPrivs : [],
            ['emergency']
        );
    } elseif ($profile === 'meetings') {
        $profile = 'reception';
        $extraPrivs = array_merge(
            is_array($extraPrivs) ? $extraPrivs : [],
            ['meetings']
        );
    }
    $allPriv = implode(',', array_keys(function_exists('accPrivilegeList') ? accPrivilegeList() : []));
    if ($profile === 'company_admin' || $profile === 'admin') {
        return ['role' => 'company_admin', 'privileges' => $allPriv];
    }
    if ($profile === 'reception') {
        $csv = is_array($extraPrivs)
            ? implode(',', $extraPrivs)
            : (string) $extraPrivs;
        $privs = function_exists('accParsePrivileges') ? accParsePrivileges($csv) : [];
        return ['role' => 'reception', 'privileges' => implode(',', $privs)];
    }
    return ['role' => '', 'privileges' => ''];
}

/** Ruolo accesso ricavato dall’utente login collegato (stessa email + company). */
function hqPersonAppAccessFromUser(?array $user): string
{
    if (!$user) {
        return '';
    }
    $role = function_exists('accNormalizeRole')
        ? accNormalizeRole((string) ($user['role'] ?? ''))
        : (string) ($user['role'] ?? '');
    if ($role === 'company_admin') {
        return 'company_admin';
    }
    if ($role === 'reception') {
        return 'reception';
    }
    return '';
}

function hqPersonIsCompanyLoginRole(string $role): bool
{
    $role = function_exists('accNormalizeRole') ? accNormalizeRole($role) : strtolower(trim($role));
    return in_array($role, ['company_admin', 'admin', 'reception'], true);
}

/**
 * @return array<string,mixed>|null
 */
function hqLoadCompanyLoginUser(PDO $pdo, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }
    $st = $pdo->prepare(
        "SELECT id, username, full_name, email, role, privileges, status, company_id
         FROM users WHERE id = ? LIMIT 1"
    );
    $st->execute([$userId]);
    $row = $st->fetch();
    if (!$row || !hqPersonIsCompanyLoginRole((string) ($row['role'] ?? ''))) {
        return null;
    }
    return $row;
}

function hqPersonIdLinkedToUser(PDO $pdo, int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }
    try {
        $st = $pdo->prepare('SELECT id FROM people WHERE user_id = ? LIMIT 1');
        $st->execute([$userId]);
        return (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function hqLinkPersonToUser(PDO $pdo, int $personId, int $userId): void
{
    if ($personId <= 0 || $userId <= 0) {
        return;
    }
    $other = hqPersonIdLinkedToUser($pdo, $userId);
    if ($other > 0 && $other !== $personId) {
        return;
    }
    try {
        $pdo->prepare('UPDATE people SET user_id = ? WHERE id = ?')->execute([$userId, $personId]);
    } catch (Throwable $e) {
        // colonna assente su installazioni non ancora migrate
    }
}

function hqUnlinkPersonFromUser(PDO $pdo, int $userId): void
{
    if ($userId <= 0) {
        return;
    }
    try {
        $pdo->prepare('UPDATE people SET user_id = NULL WHERE user_id = ?')->execute([$userId]);
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Utente login collegato all’anagrafica: prima per user_id, poi per email.
 *
 * @return array<string,mixed>|null
 */
function hqPersonLinkedUser(PDO $pdo, int $companyId, string $email, int $personId = 0): ?array
{
    if ($personId > 0) {
        try {
            $st = $pdo->prepare('SELECT user_id, company_id, email FROM people WHERE id = ? LIMIT 1');
            $st->execute([$personId]);
            $person = $st->fetch() ?: null;
        } catch (Throwable $e) {
            $person = null;
        }
        if ($person) {
            $linkedId = (int) ($person['user_id'] ?? 0);
            $user = $linkedId > 0 ? hqLoadCompanyLoginUser($pdo, $linkedId) : null;
            if ($user) {
                $userCompany = (int) ($user['company_id'] ?? 0);
                if ($companyId <= 0 || $userCompany === $companyId || $userCompany === 0) {
                    return $user;
                }
            }
            if ($companyId <= 0) {
                $companyId = (int) ($person['company_id'] ?? 0);
            }
            if ($email === '') {
                $email = (string) ($person['email'] ?? '');
            }
        }
    }

    $email = strtolower(trim($email));
    if ($companyId <= 0 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $st = $pdo->prepare(
        "SELECT id, username, full_name, email, role, privileges, status, company_id
         FROM users
         WHERE company_id = ? AND LOWER(email) = ? AND role IN ('company_admin','admin','reception')
         ORDER BY id ASC LIMIT 1"
    );
    $st->execute([$companyId, $email]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    if ($personId > 0) {
        hqLinkPersonToUser($pdo, $personId, (int) $row['id']);
    }
    return $row;
}

/** Copia nome ed email dell’anagrafica sull’account login collegato. */
function hqSyncUserFromPerson(PDO $pdo, int $personId): void
{
    if ($personId <= 0) {
        return;
    }
    try {
        $st = $pdo->prepare('SELECT id, user_id, company_id, full_name, email FROM people WHERE id = ? LIMIT 1');
        $st->execute([$personId]);
        $person = $st->fetch();
    } catch (Throwable $e) {
        return;
    }
    if (!$person) {
        return;
    }
    $name = trim((string) ($person['full_name'] ?? ''));
    if ($name === '' || str_starts_with($name, 'Anonimizzato #')) {
        return;
    }
    $companyId = (int) ($person['company_id'] ?? 0);
    $email = strtolower(trim((string) ($person['email'] ?? '')));
    $user = hqPersonLinkedUser($pdo, $companyId, $email, $personId);
    if (!$user) {
        return;
    }
    $userId = (int) $user['id'];
    hqLinkPersonToUser($pdo, $personId, $userId);
    $pdo->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([
        $name,
        $email !== '' ? $email : null,
        $userId,
    ]);
}

/** Copia nome, email e azienda dell’account login sull’anagrafica collegata. */
function hqSyncPersonFromUser(PDO $pdo, int $userId): void
{
    $user = hqLoadCompanyLoginUser($pdo, $userId);
    if (!$user) {
        return;
    }
    $companyId = (int) ($user['company_id'] ?? 0);
    $name = trim((string) ($user['full_name'] ?? ''));
    $email = strtolower(trim((string) ($user['email'] ?? '')));
    if ($name === '') {
        $name = (string) ($user['username'] ?? '');
    }
    $personId = hqPersonIdLinkedToUser($pdo, $userId);
    if ($personId <= 0 && $companyId > 0 && $email !== '') {
        $st = $pdo->prepare(
            'SELECT id FROM people
             WHERE company_id = ? AND LOWER(email) = ? AND (user_id IS NULL OR user_id = 0)
             ORDER BY id ASC LIMIT 1'
        );
        $st->execute([$companyId, $email]);
        $personId = (int) ($st->fetchColumn() ?: 0);
    }
    if ($personId <= 0) {
        return;
    }
    hqLinkPersonToUser($pdo, $personId, $userId);
    $pdo->prepare(
        'UPDATE people SET full_name = ?, email = ?, company_id = COALESCE(?, company_id) WHERE id = ?'
    )->execute([
        $name,
        $email,
        $companyId > 0 ? $companyId : null,
        $personId,
    ]);
}

/**
 * Ricollega login e anagrafiche già esistenti e riallinea nome/email.
 * Il nome salvato sull’account login è quello mostrato ovunque.
 */
function hqReconcilePersonUserLinks(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $col = $pdo->query("SHOW COLUMNS FROM people LIKE 'user_id'")->fetch();
        if (!$col) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }
    $done = true;

    try {
        $pdo->exec(
            'UPDATE people p
             LEFT JOIN users u ON u.id = p.user_id
             SET p.user_id = NULL
             WHERE p.user_id IS NOT NULL AND u.id IS NULL'
        );
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $people = $pdo->query(
            "SELECT id, company_id, email FROM people
             WHERE (user_id IS NULL OR user_id = 0)
               AND company_id IS NOT NULL AND company_id > 0
               AND email <> ''
               AND full_name NOT LIKE 'Anonimizzato #%'"
        )->fetchAll() ?: [];
        foreach ($people as $person) {
            $companyId = (int) ($person['company_id'] ?? 0);
            $email = strtolower(trim((string) ($person['email'] ?? '')));
            if ($companyId <= 0 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $st = $pdo->prepare(
                "SELECT id FROM users
                 WHERE company_id = ? AND LOWER(email) = ? AND role IN ('company_admin','admin','reception')
                 ORDER BY id ASC LIMIT 1"
            );
            $st->execute([$companyId, $email]);
            $userId = (int) ($st->fetchColumn() ?: 0);
            if ($userId > 0) {
                hqLinkPersonToUser($pdo, (int) $person['id'], $userId);
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $rows = $pdo->query(
            "SELECT entity_id, meta_json FROM audit_log
             WHERE action = 'user.create' AND entity = 'user' AND meta_json LIKE '%person_id%'"
        )->fetchAll() ?: [];
        foreach ($rows as $row) {
            $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
            if (!is_array($meta)) {
                continue;
            }
            $personId = (int) ($meta['person_id'] ?? 0);
            $userId = (int) ($row['entity_id'] ?? 0);
            if ($personId <= 0 || $userId <= 0) {
                continue;
            }
            $pst = $pdo->prepare('SELECT id, user_id, full_name FROM people WHERE id = ? LIMIT 1');
            $pst->execute([$personId]);
            $person = $pst->fetch();
            if (!$person || str_starts_with((string) ($person['full_name'] ?? ''), 'Anonimizzato #')) {
                continue;
            }
            if ((int) ($person['user_id'] ?? 0) > 0) {
                continue;
            }
            if (!hqLoadCompanyLoginUser($pdo, $userId)) {
                continue;
            }
            hqLinkPersonToUser($pdo, $personId, $userId);
        }
    } catch (Throwable $e) {
        // audit assente
    }

    try {
        $linked = $pdo->query(
            'SELECT p.id AS person_id, u.id AS user_id
             FROM people p
             INNER JOIN users u ON u.id = p.user_id'
        )->fetchAll() ?: [];
        foreach ($linked as $row) {
            hqSyncPersonFromUser($pdo, (int) $row['user_id']);
        }
    } catch (Throwable $e) {
        // ignore
    }
}

function hqSuggestUsernameFromEmail(PDO $pdo, string $email): string
{
    $local = strtolower((string) (explode('@', strtolower(trim($email)))[0] ?? 'user'));
    $local = preg_replace('/[^a-z0-9._-]+/', '', $local) ?: 'user';
    $base = substr($local, 0, 60);
    $candidate = $base;
    $n = 1;
    while (true) {
        $st = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $st->execute([$candidate]);
        if (!$st->fetch()) {
            return $candidate;
        }
        $candidate = substr($base, 0, 55) . $n;
        $n++;
        if ($n > 999) {
            return $base . substr((string) time(), -4);
        }
    }
}

/**
 * Crea o aggiorna l’utente login in base al profilo accesso scelto sull’anagrafica.
 *
 * @param list<string>|array<string,mixed>|string $extraPrivs
 * @return array{ok:bool,skipped?:bool,created?:bool,updated?:bool,message?:string,error?:string,username?:string,password?:string}
 */
function hqPersonSyncAppAccess(PDO $pdo, int $personId, string $appAccess, int $companyId, array|string $extraPrivs = []): array
{
    $appAccess = strtolower(trim($appAccess));
    if ($appAccess === '' || $appAccess === 'none') {
        return ['ok' => true, 'skipped' => true];
    }
    $known = hqPersonAppAccessList();
    // Accetta anche i vecchi valori radio meetings/security
    if (!isset($known[$appAccess]) && !in_array($appAccess, ['meetings', 'security'], true)) {
        return ['ok' => false, 'error' => 'Profilo accesso non valido.'];
    }
    if ($companyId <= 0) {
        return ['ok' => false, 'error' => 'Azienda non valida per l’accesso app.'];
    }
    $st = $pdo->prepare('SELECT id, user_id, full_name, email, company_id FROM people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'Anagrafica non trovata.'];
    }
    $email = strtolower(trim((string) ($person['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Per l’accesso app serve un’email valida sull’anagrafica.'];
    }
    if (is_array($extraPrivs)) {
        $keys = [];
        $isMap = false;
        foreach ($extraPrivs as $k => $v) {
            if (!is_int($k)) {
                $isMap = true;
                break;
            }
        }
        if ($isMap) {
            foreach ($extraPrivs as $k => $v) {
                if ($v) {
                    $keys[] = (string) $k;
                }
            }
            $extraPrivs = $keys;
        }
    }
    $resolved = hqPersonAppAccessResolve($appAccess, $extraPrivs);
    $role = $resolved['role'];
    $privCsv = $resolved['privileges'];
    $name = trim((string) ($person['full_name'] ?? ''));
    if ($name === '') {
        $name = $email;
    }

    $existing = hqPersonLinkedUser($pdo, $companyId, $email, $personId);
    if ($existing) {
        $pdo->prepare(
            'UPDATE users SET full_name = ?, email = ?, role = ?, privileges = ?, status = \'active\' WHERE id = ?'
        )->execute([$name, $email, $role, $privCsv, (int) $existing['id']]);
        hqLinkPersonToUser($pdo, $personId, (int) $existing['id']);
        if (function_exists('accAudit')) {
            accAudit($pdo, 'user.update', 'user', (int) $existing['id'], [
                'source' => 'people',
                'person_id' => $personId,
                'role' => $role,
                'app_access' => $appAccess,
            ]);
        }
        $label = function_exists('accRoleLabel') ? accRoleLabel($role) : $role;
        if ($privCsv !== '' && $role === 'reception') {
            $label .= ' · ' . $privCsv;
        }
        return [
            'ok' => true,
            'updated' => true,
            'username' => (string) $existing['username'],
            'message' => 'Accesso app aggiornato (' . $label . ') per ' . (string) $existing['username'] . '.',
        ];
    }

    if (!function_exists('accCredentialsForNewLocalUser')) {
        return ['ok' => false, 'error' => 'Modulo password non disponibile.'];
    }
    if (function_exists('hqEnsurePasswordPolicySchema')) {
        hqEnsurePasswordPolicySchema($pdo);
    }
    $username = hqSuggestUsernameFromEmail($pdo, $email);
    $creds = accCredentialsForNewLocalUser($username, '');
    try {
        $pdo->prepare(
            'INSERT INTO users (username, password, must_change_password, full_name, email, role, privileges, company_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'active\')'
        )->execute([
            $username,
            $creds['hash'],
            $creds['must_change'],
            $name,
            $email,
            $role,
            $privCsv,
            $companyId,
        ]);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Impossibile creare l’utente login (username già usato?).'];
    }
    $newId = (int) $pdo->lastInsertId();
    hqLinkPersonToUser($pdo, $personId, $newId);
    if (function_exists('accAudit')) {
        accAudit($pdo, 'user.create', 'user', $newId, [
            'username' => $username,
            'role' => $role,
            'source' => 'people',
            'person_id' => $personId,
            'app_access' => $appAccess,
        ]);
    }
    $mailMsg = '';
    if (function_exists('hqNotifyNewAccountCredentials')) {
        $mail = hqNotifyNewAccountCredentials(
            $pdo,
            $email,
            $name,
            $username,
            (string) $creds['password'],
            'welcome',
            $companyId
        );
        if (function_exists('hqAppendCredentialEmailNotice')) {
            $mailMsg = hqAppendCredentialEmailNotice('', $mail, 'welcome');
        }
    }
    $label = function_exists('accRoleLabel') ? accRoleLabel($role) : $role;
    if ($privCsv !== '' && $role === 'reception') {
        $label .= ' · ' . $privCsv;
    }
    return [
        'ok' => true,
        'created' => true,
        'username' => $username,
        'password' => (string) $creds['password'],
        'message' => 'Accesso app creato (' . $label . '): utente '
            . $username . ', password temporanea ' . $creds['password'] . '.'
            . $mailMsg,
    ];
}
