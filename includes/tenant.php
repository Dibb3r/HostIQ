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

function hqSaveCompany(PDO $pdo, array $in, ?int $id = null): int
{
    hqEnsureTenantSchema($pdo);
    $name = trim((string) ($in['name'] ?? ''));
    $slug = strtolower(trim((string) ($in['slug'] ?? '')));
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
    $slug = strtolower(str_replace('_', '-', $slug));
    $slug = preg_replace('/[^a-z0-9\-]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?: 'azienda';
        $slug = trim((string) $slug, '-') ?: 'azienda';
    }
    if (!preg_match('/^[a-z0-9\-]+$/', $slug)) {
        throw new InvalidArgumentException('Slug non valido (solo a-z, 0-9, -).');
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
    if (!preg_match('/^[A-Z]{2}$/', $legalCountry)) {
        $legalCountry = 'IT';
    }
    $fiscal = [
        $legalName, $vatNumber, $taxCode, $legalAddress, $legalCity, $legalPostal,
        $legalCountry, $pecEmail, $sdiCode, $deployment,
    ];
    if ($id) {
        $pdo->prepare(
            'UPDATE companies SET slug=?, name=?, plan=?, plan_id=?, status=?, billing_status=?, billing_email=?,
                legal_name=?, vat_number=?, tax_code=?, legal_address=?, legal_city=?, legal_postal=?,
                legal_country=?, pec_email=?, sdi_code=?, deployment_mode=?,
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
            legal_country, pec_email, sdi_code, deployment_mode,
            max_users, billed_users, notes, onboarding_completed
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
    )->execute(array_merge(
        [$partnerId > 0 ? $partnerId : null, $slug, $name, $plan, $planId > 0 ? $planId : null, $status, $billing, $email],
        $fiscal,
        [$maxUsers, $billedUsers, $notes !== '' ? $notes : null]
    ));
    return (int) $pdo->lastInsertId();
}

function accUserCompanyId(?array $user = null): int
{
    $user = $user ?? accUser();
    return (int) ($user['company_id'] ?? 0);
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

function hqSavePerson(PDO $pdo, array $in, ?int $id = null): int
{
    $companyId = (int) ($in['company_id'] ?? accWorkingCompanyId());
    $name = trim((string) ($in['full_name'] ?? ''));
    $company = trim((string) ($in['company'] ?? ''));
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $phone = trim((string) ($in['phone'] ?? ''));
    $cat = (string) ($in['category'] ?? 'visitor');
    if ($name === '') {
        throw new InvalidArgumentException('Nome obbligatorio.');
    }
    if (!in_array($cat, ['visitor', 'consultant', 'employee', 'supplier', 'client'], true)) {
        $cat = 'visitor';
    }
    if ($id) {
        $pdo->prepare(
            'UPDATE people SET company_id=?, full_name=?, company=?, email=?, phone=?, category=? WHERE id=?'
        )->execute([$companyId ?: null, $name, $company, $email, $phone, $cat, $id]);
        $savedId = $id;
    } else {
        $pdo->prepare(
            'INSERT INTO people (company_id, full_name, company, email, phone, category) VALUES (?,?,?,?,?,?)'
        )->execute([$companyId ?: null, $name, $company, $email, $phone, $cat]);
        $savedId = (int) $pdo->lastInsertId();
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
        'employee' => 'Dipendente',
        'supplier' => 'Fornitore',
        'client' => 'Cliente',
        'consultant' => 'Consulente',
        'visitor' => 'Visitatore',
        default => $cat,
    };
}
