<?php

declare(strict_types=1);

/**
 * Simulazione utente (solo platform Core-One) per supporto e test permessi/UI.
 */

function hqIsImpersonating(): bool
{
    return !empty($_SESSION['hq_impersonator']['id']);
}

/**
 * @return array{id:int,username:string,full_name:string}|null
 */
function hqGetImpersonator(): ?array
{
    if (!hqIsImpersonating()) {
        return null;
    }
    return [
        'id' => (int) $_SESSION['hq_impersonator']['id'],
        'username' => (string) ($_SESSION['hq_impersonator']['username'] ?? ''),
        'full_name' => (string) ($_SESSION['hq_impersonator']['full_name'] ?? ''),
    ];
}

function hqCanStartImpersonation(?array $user): bool
{
    return $user
        && function_exists('accIsPlatform')
        && accIsPlatform($user)
        && !hqIsImpersonating();
}

/**
 * @return array<string,mixed>|null
 */
function hqLoadActiveUserById(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    if (function_exists('hqEnsurePasswordPolicySchema')) {
        hqEnsurePasswordPolicySchema($pdo);
    }
    $st = $pdo->prepare(
        "SELECT id, username, full_name, email, role, privileges, company_id, partner_id, status,
                must_change_password, password_changed_at
         FROM users WHERE id = ? AND status = 'active' LIMIT 1"
    );
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function hqSessionUserFromRow(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'full_name' => (string) $row['full_name'],
        'email' => (string) ($row['email'] ?? ''),
        'role' => (string) $row['role'],
        'privileges' => (string) ($row['privileges'] ?? ''),
        'company_id' => isset($row['company_id']) ? (int) $row['company_id'] : 0,
        'partner_id' => isset($row['partner_id']) ? (int) $row['partner_id'] : 0,
        'must_change_password' => (int) ($row['must_change_password'] ?? 0),
        'password_changed_at' => $row['password_changed_at'] ?? null,
    ];
}

/**
 * Applica sessione come dopo un login (senza regenerate).
 *
 * @param array<string,mixed> $sessionUser
 */
function hqApplySessionUser(array $sessionUser): void
{
    $_SESSION['acc_user'] = $sessionUser;
    unset($_SESSION['acc_tenant_console']);
    if (!empty($sessionUser['company_id'])) {
        $_SESSION['acc_company_id'] = (int) $sessionUser['company_id'];
    } else {
        unset($_SESSION['acc_company_id']);
    }
    if (!empty($sessionUser['partner_id'])) {
        $_SESSION['acc_partner_id'] = (int) $sessionUser['partner_id'];
    } else {
        unset($_SESSION['acc_partner_id']);
    }
}

function hqImpersonationHomePath(array $sessionUser): string
{
    if (function_exists('accIsPlatform') && accIsPlatform($sessionUser)) {
        return 'platform/index.php';
    }
    if (function_exists('accIsPartner') && accIsPartner($sessionUser)) {
        return 'partner/index.php';
    }
    return 'index.php';
}

/**
 * @return array{ok:bool,error?:string,user?:array}
 */
function hqStartImpersonation(PDO $pdo, array $adminUser, int $targetId): array
{
    if (!hqCanStartImpersonation($adminUser)) {
        return ['ok' => false, 'error' => 'Solo un account platform può avviare la simulazione.'];
    }
    if ($targetId <= 0) {
        return ['ok' => false, 'error' => 'Seleziona un utente.'];
    }
    if ($targetId === (int) ($adminUser['id'] ?? 0)) {
        return ['ok' => false, 'error' => 'Non puoi simulare te stesso.'];
    }

    $target = hqLoadActiveUserById($pdo, $targetId);
    if (!$target) {
        return ['ok' => false, 'error' => 'Utente non trovato o non attivo.'];
    }

    $_SESSION['hq_impersonator'] = [
        'id' => (int) $adminUser['id'],
        'username' => (string) ($adminUser['username'] ?? ''),
        'full_name' => (string) ($adminUser['full_name'] ?? ''),
    ];

    $sessionUser = hqSessionUserFromRow($target);
    hqApplySessionUser($sessionUser);

    if (function_exists('accAudit')) {
        accAudit($pdo, 'impersonate.start', 'user', $targetId, [
            'from' => (string) ($adminUser['username'] ?? ''),
            'to' => (string) ($target['username'] ?? ''),
            'to_role' => (string) ($target['role'] ?? ''),
            'to_company_id' => (int) ($target['company_id'] ?? 0),
        ]);
    }

    return ['ok' => true, 'user' => $sessionUser];
}

/**
 * @return array{ok:bool,error?:string}
 */
function hqStopImpersonation(PDO $pdo): array
{
    $imp = hqGetImpersonator();
    if (!$imp) {
        return ['ok' => false, 'error' => 'Nessuna simulazione attiva.'];
    }

    $simulated = (string) (($_SESSION['acc_user']['username'] ?? '') ?: '');
    $admin = hqLoadActiveUserById($pdo, (int) $imp['id']);
    if (!$admin) {
        unset($_SESSION['hq_impersonator'], $_SESSION['acc_user'], $_SESSION['acc_tenant_console']);
        return ['ok' => false, 'error' => 'Account platform non disponibile: effettua di nuovo il login.'];
    }

    unset($_SESSION['hq_impersonator']);
    $sessionUser = hqSessionUserFromRow($admin);
    hqApplySessionUser($sessionUser);

    if (function_exists('accAudit')) {
        accAudit($pdo, 'impersonate.stop', 'user', (int) $admin['id'], [
            'from_simulated' => $simulated,
            'to' => (string) ($admin['username'] ?? ''),
        ]);
    }

    return ['ok' => true];
}
