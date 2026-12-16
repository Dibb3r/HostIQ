<?php

declare(strict_types=1);

/** Stato e gate del wizard primo accesso company_admin. */

function hqOnboardingCompleted(PDO $pdo, ?int $companyId = null): bool
{
    hqEnsureTenantSchema($pdo);
    $id = $companyId ?? accWorkingCompanyId();
    if ($id <= 0) {
        return true;
    }
    $co = hqCompanyById($pdo, $id);
    if (!$co) {
        return true;
    }
    return !empty($co['onboarding_completed']);
}

function hqOnboardingSetCompleted(PDO $pdo, int $companyId, bool $done = true): void
{
    if ($companyId <= 0) {
        return;
    }
    hqEnsureTenantSchema($pdo);
    $pdo->prepare('UPDATE companies SET onboarding_completed = ? WHERE id = ?')
        ->execute([$done ? 1 : 0, $companyId]);
}

/**
 * Checklist operativa del tenant corrente.
 *
 * @return array{
 *   brand_ok:bool,
 *   branch_ok:bool,
 *   gate_ok:bool,
 *   mail_ok:bool,
 *   branch_count:int,
 *   gate_count:int,
 *   can_complete:bool,
 *   company_id:int
 * }
 */
function hqOnboardingStatus(PDO $pdo): array
{
    hqEnsureTenantSchema($pdo);
    if (function_exists('hqEnsureRoomsSchema')) {
        hqEnsureRoomsSchema($pdo);
    }

    $companyId = accWorkingCompanyId();
    $brandName = trim(accSetting($pdo, 'company_name', ''));
    if ($brandName === '') {
        $co = accWorkingCompany($pdo);
        $brandName = trim((string) ($co['name'] ?? ''));
    }
    $brandOk = $brandName !== '' && strcasecmp($brandName, 'Azienda') !== 0;

    $branches = function_exists('hqLocalBranches') ? hqLocalBranches($pdo, false, $companyId > 0 ? $companyId : null) : [];
    $branchCount = count($branches);
    $branchOk = $branchCount >= 1;

    $gateCount = 0;
    try {
        if ($companyId > 0) {
            $stGates = $pdo->prepare(
                'SELECT COUNT(*) FROM gates g
                 INNER JOIN branches b ON b.id = g.sd_branch_id
                 WHERE b.company_id = ?'
            );
            $stGates->execute([$companyId]);
            $gateCount = (int) $stGates->fetchColumn();
        }
    } catch (Throwable $e) {
        $gateCount = 0;
    }
    $gateOk = $gateCount >= 1;

    $mailOk = function_exists('hqMailProvider') && hqMailProvider($pdo) !== '';

    return [
        'brand_ok' => $brandOk,
        'branch_ok' => $branchOk,
        'gate_ok' => $gateOk,
        'mail_ok' => $mailOk,
        'branch_count' => $branchCount,
        'gate_count' => $gateCount,
        'can_complete' => $brandOk && $branchOk && $gateOk,
        'company_id' => $companyId,
    ];
}

/**
 * Se identità + sede + ingresso sono già ok, marca onboarding completato
 * (posta resta opzionale). Evita il blocco «tutto ✓ ma console chiusa».
 */
function hqOnboardingSyncIfReady(PDO $pdo, ?int $companyId = null): bool
{
    $cid = $companyId ?? accWorkingCompanyId();
    if ($cid <= 0 || hqOnboardingCompleted($pdo, $cid)) {
        return false;
    }
    $status = hqOnboardingStatus($pdo);
    if (empty($status['can_complete'])) {
        return false;
    }
    // Status usa il working company: allinea solo se coincide.
    if ((int) ($status['company_id'] ?? 0) > 0 && (int) $status['company_id'] !== $cid) {
        return false;
    }
    hqOnboardingSetCompleted($pdo, $cid, true);
    return true;
}

/** company_admin (non platform) con tenant incompleto → obbligatorio. */
function hqOnboardingShouldForce(PDO $pdo): bool
{
    if (!accUser()) {
        return false;
    }
    if (accIsPlatform()) {
        return false;
    }
    // Partner in ambiente cliente: non forzare il wizard sul tenant.
    if (function_exists('accIsPartner') && accIsPartner() && function_exists('accInTenantConsole') && accInTenantConsole()) {
        return false;
    }
    $role = accNormalizeRole((string) (accUser()['role'] ?? ''));
    if ($role !== 'company_admin' && $role !== 'admin') {
        return false;
    }
    hqOnboardingSyncIfReady($pdo);
    return !hqOnboardingCompleted($pdo);
}

function hqOnboardingRedirectIfNeeded(PDO $pdo): void
{
    if (hqOnboardingShouldForce($pdo)) {
        accRedirect('admin/onboarding.php');
    }
}
