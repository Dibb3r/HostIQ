<?php

declare(strict_types=1);

require_once __DIR__ . '/tenant_schema.php';

function hqEnsureTenantSchema(PDO $pdo): void
{
    migrateHostIqTenantSchema($pdo);
    if (function_exists('hqBillingEnsureSchema')) {
        hqBillingEnsureSchema($pdo);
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
    $maxUsers = max(1, (int) ($in['max_users'] ?? 10));
    $billedUsers = max(1, (int) ($in['billed_users'] ?? $maxUsers));
    $notes = trim((string) ($in['notes'] ?? ''));
    if ($name === '') {
        throw new InvalidArgumentException('Nome azienda obbligatorio.');
    }
    if ($slug === '') {
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?: 'azienda';
        $slug = trim($slug, '-') ?: 'azienda';
    }
    if (!preg_match('/^[a-z0-9\-]+$/', $slug)) {
        throw new InvalidArgumentException('Slug non valido (solo a-z, 0-9, -).');
    }
    if ($planId > 0 && function_exists('hqBillingPlanById')) {
        $bp = hqBillingPlanById($pdo, $planId);
        if ($bp) {
            $code = (string) $bp['code'];
            $plan = in_array($code, ['trial', 'starter', 'business', 'enterprise'], true)
                ? $code
                : ($code === 'base' ? 'starter' : 'business');
            if (empty($in['billed_users'])) {
                $billedUsers = max(1, (int) ($bp['included_users'] ?? $billedUsers));
            }
            if (empty($in['max_users'])) {
                $maxUsers = $billedUsers;
            }
        } else {
            $planId = 0;
        }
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
    if ($id) {
        $pdo->prepare(
            'UPDATE companies SET slug=?, name=?, plan=?, plan_id=?, status=?, billing_status=?, billing_email=?,
                max_users=?, billed_users=?, notes=? WHERE id=?'
        )->execute([
            $slug, $name, $plan, $planId > 0 ? $planId : null, $status, $billing, $email,
            $maxUsers, $billedUsers, $notes !== '' ? $notes : null, $id,
        ]);
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO companies (slug, name, plan, plan_id, status, billing_status, billing_email, max_users, billed_users, notes, onboarding_completed)
         VALUES (?,?,?,?,?,?,?,?,?,?,0)'
    )->execute([
        $slug, $name, $plan, $planId > 0 ? $planId : null, $status, $billing, $email,
        $maxUsers, $billedUsers, $notes !== '' ? $notes : null,
    ]);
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

/** Platform sta lavorando dentro l’ambiente di un cliente (non sulla home tenant). */
function accInTenantConsole(): bool
{
    if (!accIsPlatform()) {
        return false;
    }
    return !empty($_SESSION['acc_tenant_console']) && accWorkingCompanyId() > 0;
}

function accEnterTenantConsole(int $companyId): void
{
    if (!accIsPlatform() || $companyId <= 0) {
        return;
    }
    global $pdo;
    if (!$pdo instanceof PDO || !hqCompanyById($pdo, $companyId)) {
        return;
    }
    $_SESSION['acc_company_id'] = $companyId;
    $_SESSION['acc_tenant_console'] = 1;
}

function accExitTenantConsole(): void
{
    unset($_SESSION['acc_tenant_console']);
}

/** Solo configurazione operativa azienda (non la platform Core-One). */
function hqRequireTenantOps(): void
{
    if (accIsPlatform() && !accInTenantConsole()) {
        accFlash('Scegli un tenant e apri il suo ambiente per configurare sedi, sale ed Entra.', 'err');
        accRedirect('platform/tenants.php');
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
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO people (company_id, full_name, company, email, phone, category) VALUES (?,?,?,?,?,?)'
    )->execute([$companyId ?: null, $name, $company, $email, $phone, $cat]);
    return (int) $pdo->lastInsertId();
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
