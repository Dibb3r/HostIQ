<?php

declare(strict_types=1);

/**
 * Icona «?» con descrizione al passaggio del mouse (form inserimento/modifica).
 * Uso: <label>Ordine<?php echo hqFieldHelp('Posizione nel listino…'); ?>
 */
function hqMaskEmail(string $email): string
{
    $email = trim($email);
    if ($email === '') {
        return '';
    }
    $at = strpos($email, '@');
    if ($at === false) {
        return '•••';
    }
    $local = substr($email, 0, $at);
    $domain = substr($email, $at + 1);
    $localMask = ($local !== '' ? $local[0] : '') . '•••';
    $dot = strpos($domain, '.');
    if ($dot === false) {
        $domainMask = ($domain !== '' ? $domain[0] : '') . '•••';
    } else {
        $domainMask = ($domain !== '' ? $domain[0] : '') . '•••' . substr($domain, $dot);
    }
    return $localMask . '@' . $domainMask;
}

function hqMaskPhone(string $phone): string
{
    $phone = trim($phone);
    if ($phone === '') {
        return '';
    }
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($digits === '') {
        return '•••';
    }
    $keep = min(3, strlen($digits));
    $hidden = max(3, strlen($digits) - $keep);
    return str_repeat('•', $hidden) . substr($digits, -$keep);
}

function hqFieldHelp(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }
    return '<button type="button" class="hq-help" tabindex="-1" data-hq-help="' . e($text) . '"'
        . ' aria-label="' . e($text) . '">'
        . '<span aria-hidden="true">?</span>'
        . '</button>';
}

function accFormatWhen(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    try {
        $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');
        // Datetime “naive” dal DB = già nel fuso app (dopo SET time_zone / accNow).
        $when = new DateTimeImmutable(trim($dt), $tz);
        return $when->format('d/m/Y H:i');
    } catch (Throwable $e) {
        $ts = strtotime($dt);
        return $ts ? date('d/m/Y H:i', $ts) : '—';
    }
}

function accFormatTime(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    try {
        $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');
        $when = new DateTimeImmutable(trim($dt), $tz);
        return $when->format('H:i');
    } catch (Throwable $e) {
        $ts = strtotime($dt);
        return $ts ? date('H:i', $ts) : '—';
    }
}

function accCategoryLabel(string $category): string
{
    if ($category === 'consultant') {
        return function_exists('__') ? __('cat.consultant') : 'Consulente';
    }
    if ($category === 'employee') {
        return function_exists('__') ? __('cat.employee') : 'Dipendente';
    }
    if ($category === 'supplier') {
        return function_exists('__') ? __('cat.supplier') : 'Fornitore';
    }
    if ($category === 'client') {
        return function_exists('__') ? __('cat.client') : 'Cliente';
    }
    return function_exists('__') ? __('cat.visitor') : 'Visitatore';
}

function accLooksLikeEmail(string $value): bool
{
    $value = trim($value);
    return $value !== '' && (bool) filter_var($value, FILTER_VALIDATE_EMAIL);
}

/** Nome da mostrare (mai l’email al posto del cognome). */
function accVisitorDisplayName(array $visit, string $fallback = ''): string
{
    $name = trim((string) ($visit['visitor_name'] ?? ''));
    if ($name !== '' && !accLooksLikeEmail($name)) {
        return $name;
    }
    if ($fallback === '') {
        $fallback = function_exists('__') ? __('cat.visitor_guest') : 'Ospite';
    }
    return $fallback;
}

function accAreaLabel(string $area): string
{
    return match ($area) {
        'warehouse' => function_exists('__') ? __('zone.warehouse') : 'Magazzino',
        'cantiere' => function_exists('__') ? __('zone.cantiere') : 'Cantiere',
        default => function_exists('__') ? __('form.offices') : 'Uffici / sale',
    };
}

/** Etichetta tipo zona (ufficio / magazzino / cantiere). */
function hqZoneKindLabel(string $kind): string
{
    return match ($kind) {
        'warehouse' => function_exists('__') ? __('zone.warehouse') : 'Magazzino',
        'cantiere' => function_exists('__') ? __('zone.cantiere') : 'Cantiere',
        default => function_exists('__') ? __('zone.office') : 'Ufficio',
    };
}

function accStatusLabel(string $status): string
{
    $map = [
        'expected' => function_exists('__') ? __('status.expected') : 'Atteso',
        'in' => function_exists('__') ? __('status.in') : 'In sede',
        'out' => function_exists('__') ? __('status.out') : 'Uscito',
        'cancelled' => function_exists('__') ? __('status.cancelled') : 'Annullato',
    ];
    return $map[$status] ?? $status;
}

function accCsrf(): string
{
    if (empty($_SESSION['acc_csrf'])) {
        $_SESSION['acc_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['acc_csrf'];
}

function accVerifyCsrf(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['acc_csrf'])
        && hash_equals((string) $_SESSION['acc_csrf'], $token);
}

function accUser(): ?array
{
    $user = $_SESSION['acc_user'] ?? null;
    return is_array($user) ? $user : null;
}

function accNormalizeRole(string $role): string
{
    $role = strtolower(trim($role));
    if ($role === 'admin') {
        return 'company_admin';
    }
    return $role;
}

function accIsPlatform(?array $user = null): bool
{
    $user = $user ?? accUser();
    return accNormalizeRole((string) ($user['role'] ?? '')) === 'platform';
}

function accIsCompanyAdmin(?array $user = null): bool
{
    $user = $user ?? accUser();
    $role = accNormalizeRole((string) ($user['role'] ?? ''));
    if ($role === 'company_admin' || accIsPlatform($user)) {
        return true;
    }
    // Partner in ambiente cliente: operatività come responsabile (scoped ai suoi tenant)
    if (function_exists('accIsPartner') && function_exists('accInTenantConsole')
        && accIsPartner($user) && accInTenantConsole()) {
        return true;
    }
    return false;
}

/** Responsabile azienda o platform (compat: role admin legacy). */
function accIsAdmin(?array $user = null): bool
{
    return accIsCompanyAdmin($user);
}

function accRoleLabel(string $role): string
{
    return match (accNormalizeRole($role)) {
        'platform' => function_exists('__') ? __('role.platform') : 'Platform (Core-One)',
        'partner' => function_exists('__') ? __('role.partner') : 'Partner di canale',
        'company_admin' => function_exists('__') ? __('role.company_admin') : 'Amministratore azienda',
        'reception' => function_exists('__') ? __('role.reception') : 'Receptionist',
        default => $role,
    };
}

/** Privilegi granulari (CSV): meetings,badges,company,gates,media,emergency */
function accPrivilegeList(): array
{
    return [
        'meetings' => function_exists('__') ? __('priv.meetings') : 'Prenotazione sale riunioni',
        'badges' => function_exists('__') ? __('priv.badges') : 'Badge RFID e stock',
        'company' => function_exists('__') ? __('priv.company') : 'Identità aziendale (logo, Pantone)',
        'gates' => function_exists('__') ? __('priv.gates') : 'Ingressi / totem',
        'media' => function_exists('__') ? __('priv.media') : 'Schermo welcome',
        'emergency' => function_exists('__') ? __('priv.emergency') : 'Assistente sicurezza / punto di raccolta',
    ];
}

/**
 * @return list<string>
 */
function accParsePrivileges(string $raw): array
{
    $parts = preg_split('/[\s,;]+/', strtolower(trim($raw))) ?: [];
    $allowed = array_keys(accPrivilegeList());
    $out = [];
    foreach ($parts as $p) {
        $p = trim((string) $p);
        if ($p !== '' && in_array($p, $allowed, true)) {
            $out[] = $p;
        }
    }
    return array_values(array_unique($out));
}

function accCan(string $privilege, ?array $user = null): bool
{
    $user = $user ?? accUser();
    if (!$user) {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    $privs = accParsePrivileges((string) ($user['privileges'] ?? ''));
    return in_array($privilege, $privs, true);
}

function accFlash(?string $message = null, string $kind = 'ok'): ?array
{
    if ($message !== null) {
        $_SESSION['acc_flash'] = ['message' => $message, 'kind' => $kind];
        return null;
    }
    if (empty($_SESSION['acc_flash']) || !is_array($_SESSION['acc_flash'])) {
        return null;
    }
    $flash = $_SESSION['acc_flash'];
    unset($_SESSION['acc_flash']);
    return $flash;
}

function accRedirect(string $path): void
{
    header('Location: ' . accAppUrl($path));
    exit;
}

function accSetting(PDO $pdo, string $key, string $default = ''): string
{
    $st = $pdo->prepare('SELECT svalue FROM settings WHERE skey = ?');
    $st->execute([$key]);
    $value = $st->fetchColumn();
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    return (string) $value;
}

function accSetSetting(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare(
        'INSERT INTO settings (skey, svalue) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    )->execute([$key, $value]);
}

function accCompanySetting(PDO $pdo, int $companyId, string $key, string $default = ''): string
{
    if ($companyId <= 0) {
        return $default;
    }
    try {
        $st = $pdo->prepare('SELECT svalue FROM company_settings WHERE company_id = ? AND skey = ? LIMIT 1');
        $st->execute([$companyId, $key]);
        $value = $st->fetchColumn();
    } catch (Throwable $e) {
        return $default;
    }
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    return (string) $value;
}

function accSetCompanySetting(PDO $pdo, int $companyId, string $key, string $value): void
{
    if ($companyId <= 0) {
        return;
    }
    $pdo->prepare(
        'INSERT INTO company_settings (company_id, skey, svalue) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    )->execute([$companyId, $key, $value]);
}

function accCompany(PDO $pdo): string
{
    if (function_exists('accWorkingCompany')) {
        $co = accWorkingCompany($pdo);
        if ($co && trim((string) ($co['name'] ?? '')) !== '') {
            return (string) $co['name'];
        }
    }
    return accSetting($pdo, 'company_name', 'Azienda');
}

function accAssemblyPoint(PDO $pdo): string
{
    return accSetting($pdo, 'assembly_point', '');
}

function accIcon(string $name): string
{
    $paths = [
        'in' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
        'out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'qr' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z"/><path d="M14 14h2v2h-2zM18 14h2v2h-2zM14 18h2v2h-2zM18 18h2v2h-2z"/>',
        'alert' => '<path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 4.3 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.3a2 2 0 0 0-3.4 0z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="3"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'building' => '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16"/><path d="M16 21V9h4v12"/><path d="M2 21h20"/><path d="M8 7h2M8 11h2M8 15h2"/>',
        'warehouse' => '<path d="M3 10 12 3l9 7"/><path d="M5 10v10h14V10"/><path d="M9 20v-6h6v6"/>',
        'printer' => '<path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/>',
        'plus' => '<path d="M12 5v14"/><path d="M5 12h14"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6l4 2"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.6.9 1 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
    ];
    $body = $paths[$name] ?? $paths['users'];
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $body . '</svg>';
}
