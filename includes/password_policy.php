<?php

declare(strict_types=1);

/**
 * Policy password HostIQ:
 * - iniziale automatica casuale (accGenerateTemporaryPassword) + must_change=1
 * - must_change_password=1 al primo accesso / reset
 * - redirect forzato a profile.php fino al cambio
 * - email credenziali se c’è indirizzo
 */

function hqEnsurePasswordPolicySchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'must_change_password'")->fetch();
        if (!$col) {
            $pdo->exec(
                "ALTER TABLE users
                 ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'password_changed_at'")->fetch();
        if (!$col) {
            $pdo->exec(
                "ALTER TABLE users
                 ADD COLUMN password_changed_at DATETIME NULL AFTER must_change_password"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Password temporanea crittograficamente casuale (non derivata dallo username).
 * Usata a creazione utente / reset; must_change_password resta obbligatorio.
 */
function accGenerateTemporaryPassword(int $length = 14): string
{
    $length = max(12, min(64, $length));
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $max = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    // Garantisce almeno un carattere speciale richiesto dalle policy comuni.
    return $out . '!';
}

/**
 * @deprecated Preferire accGenerateTemporaryPassword(). Mantenuta per compatibilità chiamate.
 */
function accInitialPasswordForUsername(string $username): string
{
    $username = trim($username);
    if ($username === '') {
        throw new InvalidArgumentException('Username obbligatorio per la password iniziale.');
    }
    return accGenerateTemporaryPassword();
}

/** Pattern legacy prevedibile (bloccato in cambio password). */
function accLegacyPredictablePassword(string $username): string
{
    return 'Pwd.' . trim($username) . '1!';
}

function accMustForcePasswordChange(?array $user): bool
{
    return $user !== null && !empty($user['must_change_password']);
}

function accPasswordChangeRequiredUrl(): string
{
    return accAppUrl('profile.php?required=1');
}

/**
 * Credenziali per nuovo utente locale.
 * Se $passwordInput è vuoto → password iniziale automatica + must_change=1.
 *
 * @return array{password:string,hash:string,must_change:int}
 */
function accCredentialsForNewLocalUser(string $username, string $passwordInput = ''): array
{
    $plain = trim($passwordInput) !== '' ? $passwordInput : accInitialPasswordForUsername($username);
    // Sempre must_change=1: al primo accesso l’utente imposta la propria password.
    return [
        'password' => $plain,
        'hash' => password_hash($plain, PASSWORD_DEFAULT),
        'must_change' => 1,
    ];
}

/**
 * Credenziali per ripristino: nuova password temporanea casuale + must_change.
 *
 * @return array{password:string,hash:string,must_change:int}
 */
function accCredentialsForInitialReset(string $username): array
{
    $username = trim($username);
    if ($username === '') {
        throw new InvalidArgumentException('Username obbligatorio per il ripristino.');
    }
    $plain = accGenerateTemporaryPassword();
    return [
        'password' => $plain,
        'hash' => password_hash($plain, PASSWORD_DEFAULT),
        'must_change' => 1,
    ];
}

function accPasswordIsInitialForbidden(string $username, string $newPassword): bool
{
    try {
        // Blocca il vecchio schema prevedibile Pwd.{username}1! (account legacy).
        return hash_equals(accLegacyPredictablePassword($username), $newPassword);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Aggiorna password utente e spegne il flag must_change.
 */
function accSetUserPassword(PDO $pdo, int $userId, string $plainPassword, bool $clearMustChange = true): void
{
    hqEnsurePasswordPolicySchema($pdo);
    $pdo->prepare(
        'UPDATE users SET password = ?, must_change_password = ?, password_changed_at = ? WHERE id = ?'
    )->execute([
        password_hash($plainPassword, PASSWORD_DEFAULT),
        $clearMustChange ? 0 : 1,
        function_exists('accNow') ? accNow() : date('Y-m-d H:i:s'),
        $userId,
    ]);
}

/** Conta utenti locali assegnati a un tenant (company_id). */
function hqCompanyUserCount(PDO $pdo, int $companyId): int
{
    if ($companyId <= 0) {
        return 0;
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE company_id = ?');
    $st->execute([$companyId]);
    return (int) $st->fetchColumn();
}

/**
 * Email credenziali (welcome / reset).
 *
 * Per il primo utente di un tenant senza posta configurata (creazione o reinvio),
 * usa Posta Core-One (scope 0) se pronta. Gli altri utenti richiedono la posta del cliente.
 *
 * @return array{ok:bool,skipped?:bool,reason?:string,error?:string,via_platform_bootstrap?:bool}
 */
function hqNotifyNewAccountCredentials(
    PDO $pdo,
    string $toEmail,
    string $fullName,
    string $username,
    string $plainPassword,
    string $kind = 'welcome',
    ?int $companyId = null
): array {
    $toEmail = strtolower(trim($toEmail));
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'skipped' => true, 'reason' => 'no_email'];
    }
    $product = function_exists('accProductName') ? accProductName() : 'HostIQ';
    $tenantIdForUrl = ($companyId !== null && $companyId > 0) ? $companyId : 0;
    if ($tenantIdForUrl > 0 && function_exists('hqCompanyById') && function_exists('accDeployMode') && accDeployMode() !== 'onprem') {
        $coUrl = hqCompanyById($pdo, $tenantIdForUrl);
        if ($coUrl && (string) ($coUrl['deployment_mode'] ?? '') === 'onprem' && trim((string) ($coUrl['onprem_base_url'] ?? '')) === '') {
            return ['ok' => false, 'error' => 'Tenant on-prem senza URL HTTPS del server cliente: aggiorna il tenant prima di inviare le credenziali.'];
        }
    }
    $loginUrl = function_exists('hqMailAppUrl')
        ? hqMailAppUrl($pdo, 'login.php', $companyId)
        : accAppUrl('login.php');
    $isReset = $kind === 'reset';
    $subject = $isReset
        ? ($product . ': accesso ripristinato')
        : ($product . ': credenziali di accesso');
    $hello = trim($fullName) !== '' ? trim($fullName) : $username;
    $text = ($isReset
            ? "Ciao {$hello},\n\nL’accesso a {$product} è stato ripristinato.\n\n"
            : "Ciao {$hello},\n\nIl tuo account {$product} è pronto.\n\n")
        . "Utente: {$username}\n"
        . "Password temporanea: {$plainPassword}\n"
        . "Login: {$loginUrl}\n\n"
        . "Al primo accesso ti verrà chiesto di cambiare la password.\n";
    $intro = '<p style="margin:0 0 10px">Ciao <strong>' . htmlspecialchars($hello, ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
        . '<p style="margin:0 0 10px">'
        . ($isReset
            ? 'L’accesso è stato ripristinato. Usa queste credenziali temporanee:'
            : 'Il tuo account è pronto. Usa queste credenziali temporanee:')
        . '</p>';
    $details = [
        ['label' => 'Utente', 'value' => $username],
        ['label' => 'Password temporanea', 'value' => $plainPassword],
        ['label' => 'Login', 'value' => $loginUrl],
    ];
    $html = function_exists('accMailBrandedHtml')
        ? accMailBrandedHtml(
            $isReset ? 'Accesso ripristinato' : 'Credenziali di accesso',
            $intro,
            $details,
            'Al primo accesso dovrai impostare una nuova password.',
            true,
            ($companyId !== null && $companyId > 0) ? $companyId : null
        )
        : '<p>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>';

    // Scope invio:
    // 1) posta del tenant se pronta
    // 2) altrimenti, SOLO se è il primo utente dell’azienda → Posta Core-One (0)
    // 3) account senza company (platform) → Posta Core-One (0)
    $viaPlatformBootstrap = false;
    $mailScope = null;
    $tenantId = ($companyId !== null && $companyId > 0) ? $companyId : 0;

    if ($tenantId > 0 && function_exists('hqMailIsReady') && hqMailIsReady($pdo, $tenantId)) {
        $mailScope = $tenantId;
    } elseif ($tenantId > 0) {
        $userCount = hqCompanyUserCount($pdo, $tenantId);
        $isFirstCompanyUser = $userCount <= 1;
        if ($isFirstCompanyUser && function_exists('hqMailIsReady') && hqMailIsReady($pdo, 0)) {
            $mailScope = 0;
            $viaPlatformBootstrap = true;
        } else {
            $hint = $isFirstCompanyUser
                ? 'Posta Core-One non pronta: verifica Platform → Posta Core-One.'
                : (function_exists('hqMailNotReadyMessage')
                    ? hqMailNotReadyMessage($pdo, $tenantId)
                    : 'Posta del cliente non configurata.');
            return ['ok' => false, 'error' => $hint];
        }
    } else {
        // Utente platform / senza tenant: sempre Core-One.
        $mailScope = 0;
    }

    if (function_exists('hqMailSend')) {
        if ($mailScope === 0 && function_exists('hqMailIsReady') && !hqMailIsReady($pdo, 0)) {
            return ['ok' => false, 'error' => 'Posta non configurata: apri Platform → Posta Core-One.'];
        }
        $result = hqMailSend(
            $pdo,
            $toEmail,
            $subject,
            $text,
            $html,
            [],
            'credentials_' . $kind,
            $mailScope
        );
        if ($viaPlatformBootstrap && !empty($result['ok'])) {
            $result['via_platform_bootstrap'] = true;
        }
        return $result;
    }

    if (function_exists('accSendMailRich')) {
        return accSendMailRich($toEmail, $subject, $text, $html);
    }
    if (function_exists('accSendMail')) {
        return accSendMail($toEmail, $subject, $text, $html);
    }
    return ['ok' => false, 'error' => 'Invio mail non disponibile'];
}

/** Messaggio flash dopo create/reset con esito email. */
function hqAppendCredentialEmailNotice(string $base, array $mailResult, string $kind = 'welcome'): string
{
    if (!empty($mailResult['ok'])) {
        if (!empty($mailResult['via_platform_bootstrap'])) {
            return $base . ' ' . (function_exists('__') ? __('mail.cred_platform') : 'Email inviata da Posta Core-One (primo utente: configura poi Autenticazione aziendale del cliente).');
        }
        return $base . ' ' . (function_exists('__')
            ? ($kind === 'reset' ? __('mail.cred_reset') : __('mail.cred_welcome'))
            : ($kind === 'reset' ? 'Email con password iniziale inviata.' : 'Email con credenziali inviata.'));
    }
    if (!empty($mailResult['skipped'])) {
        return $base . ' ' . (function_exists('__') ? __('mail.cred_skipped') : '(nessuna email: indirizzo assente o non valido — comunica la password a voce).');
    }
    $err = trim((string) ($mailResult['error'] ?? ''));
    return $base . ' ' . (function_exists('__')
        ? __('mail.cred_fail', ['error' => $err !== '' ? (': ' . $err) : ''])
        : ('(email non inviata' . ($err !== '' ? ': ' . $err : '') . ').'));
}

/**
 * Ricarica utente in sessione da DB (flag must_change aggiornato).
 *
 * @return array<string,mixed>|null
 */
function accRefreshSessionUser(PDO $pdo): ?array
{
    $user = accUser();
    if (!$user || empty($user['id'])) {
        return null;
    }
    hqEnsurePasswordPolicySchema($pdo);
    $st = $pdo->prepare(
        "SELECT id, username, full_name, email, role, privileges, company_id, partner_id, status,
                must_change_password, password_changed_at, locale
         FROM users WHERE id = ? AND status = 'active' LIMIT 1"
    );
    $st->execute([(int) $user['id']]);
    $row = $st->fetch();
    if (!$row) {
        unset($_SESSION['acc_user']);
        return null;
    }
    $_SESSION['acc_user'] = [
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
        'locale' => (string) ($row['locale'] ?? 'it'),
    ];
    return $_SESSION['acc_user'];
}
