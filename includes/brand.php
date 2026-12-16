<?php

declare(strict_types=1);

/** Nome prodotto (white-label Core-One), distinto dal cliente. */
function accProductName(): string
{
    $name = trim(accCfg('APP_NAME', 'HostIQ'));
    return $name !== '' ? $name : 'HostIQ';
}

function accBrandDir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'brand';
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return $dir; // chiamante verifica is_dir / is_writable
        }
    }
    $deny = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (is_dir($dir) && !is_file($deny)) {
        @file_put_contents($deny, "Require all denied\n");
    }
    return $dir;
}

/** True se uploads/brand esiste ed è scrivibile (crea la cartella se manca). */
function accBrandDirReady(): bool
{
    $dir = accBrandDir();
    return is_dir($dir) && is_writable($dir);
}

function accProductLogoPath(): string
{
    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'hostiq-logo.png';
    return is_file($path) ? $path : '';
}

function accProductMarkPath(): string
{
    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'hostiq-mark.png';
    return is_file($path) ? $path : '';
}

/**
 * Nome file logo salvato per il tenant (companies.logo_file).
 * Con company_id esplicito: solo quel tenant (mai il logo di un altro cliente).
 * Senza contesto azienda: fallback settings.company_logo legacy (install mono-tenant).
 */
function accCompanyLogoStoredName(?PDO $pdo = null, ?int $companyId = null): string
{
    $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
    if (!$pdo instanceof PDO) {
        return '';
    }
    if (function_exists('hqEnsureTenantSchema')) {
        try {
            hqEnsureTenantSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }
    $cid = ($companyId !== null && $companyId > 0)
        ? (int) $companyId
        : (function_exists('accWorkingCompanyId') ? (int) accWorkingCompanyId() : 0);
    if ($cid > 0) {
        try {
            $st = $pdo->prepare('SELECT logo_file FROM companies WHERE id = ? LIMIT 1');
            $st->execute([$cid]);
            $stored = trim((string) ($st->fetchColumn() ?: ''));
            if ($stored !== '' && preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $stored)) {
                return $stored;
            }
        } catch (Throwable $e) {
            // colonna assente / ignore
        }
        // Tenant senza logo proprio → logo prodotto HostIQ, mai quello di un altro cliente.
        return '';
    }
    // Nessun tenant in contesto (es. Platform puro / legacy mono): settings globale.
    $legacy = trim(accSetting($pdo, 'company_logo', ''));
    if ($legacy !== '' && preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $legacy)) {
        return $legacy;
    }
    return '';
}

/**
 * Path filesystem del logo cliente (upload per tenant).
 */
function accCompanyLogoPath(?PDO $pdo = null, ?int $companyId = null): string
{
    $stored = accCompanyLogoStoredName($pdo, $companyId);
    if ($stored === '') {
        return '';
    }
    $path = accBrandDir() . DIRECTORY_SEPARATOR . $stored;
    return is_file($path) ? $path : '';
}

function accCompanyLogoUrl(?PDO $pdo = null, ?int $companyId = null): string
{
    $path = accCompanyLogoPath($pdo, $companyId);
    if ($path === '') {
        return '';
    }
    $cid = $companyId;
    if ($cid === null || $cid <= 0) {
        $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    }
    $v = rawurlencode(substr(hash_file('sha256', $path) ?: '1', 0, 12));
    if ($cid > 0) {
        return accAppUrl('logo.php?c=' . (int) $cid . '&v=' . $v);
    }
    return accAppUrl('logo.php?v=' . $v);
}

/** URL pubblico del logo da usare nelle email (Graph/Gmail/SMTP non supportano CID come Mailgun). */
function accMailLogoPublicUrl(?PDO $pdo = null, ?int $companyId = null): string
{
    $company = accCompanyLogoUrl($pdo, $companyId);
    if ($company !== '') {
        return $company;
    }
    if (accProductLogoPath() !== '') {
        return accAppUrl('img/hostiq-logo.png');
    }
    if (accProductMarkPath() !== '') {
        return accAppUrl('img/hostiq-mark.png');
    }
    return '';
}

function accCompanyLogoMime(string $path): string
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return match ($ext) {
        'png' => 'image/png',
        'webp' => 'image/webp',
        'jpg', 'jpeg' => 'image/jpeg',
        default => 'application/octet-stream',
    };
}

/**
 * @param array<string,mixed> $file $_FILES['company_logo']
 * @return array{ok:bool,error?:string}
 */
function accUploadCompanyLogo(PDO $pdo, array $file, ?int $companyId = null): array
{
    $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Nessun file selezionato.'];
    }
    if ($code !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Caricamento non riuscito.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'File non valido.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 4 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Logo troppo grande (max 4 MB).'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) ($finfo->file($tmp) ?: '');
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($map[$mime])) {
        return ['ok' => false, 'error' => 'Formato non supportato. Usa PNG, JPG o WEBP.'];
    }
    $info = @getimagesize($tmp);
    if ($info === false) {
        return ['ok' => false, 'error' => 'Immagine non valida.'];
    }
    if (function_exists('hqEnsureTenantSchema')) {
        hqEnsureTenantSchema($pdo);
    }
    $cid = $companyId;
    if ($cid === null || $cid <= 0) {
        $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    }
    $prev = accCompanyLogoStoredName($pdo, $cid > 0 ? $cid : null);
    if (!accBrandDirReady()) {
        return ['ok' => false, 'error' => 'Cartella logo non disponibile (uploads/brand). Verificare permessi volume Docker.'];
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $map[$mime];
    $dest = accBrandDir() . DIRECTORY_SEPARATOR . $stored;
    if (!@move_uploaded_file($tmp, $dest) || !is_file($dest)) {
        return ['ok' => false, 'error' => 'Salvataggio logo non riuscito.'];
    }
    if ($cid > 0) {
        try {
            $pdo->prepare('UPDATE companies SET logo_file = ? WHERE id = ?')->execute([$stored, $cid]);
        } catch (Throwable $e) {
            @unlink($dest);
            return ['ok' => false, 'error' => 'Salvataggio logo sul tenant non riuscito.'];
        }
    } else {
        // Solo install senza tenant: settings globale.
        accSetSetting($pdo, 'company_logo', $stored);
    }
    if ($prev !== '' && $prev !== $stored && preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $prev)) {
        $stillUsed = false;
        try {
            $stUse = $pdo->prepare('SELECT COUNT(*) FROM companies WHERE logo_file = ?');
            $stUse->execute([$prev]);
            $stillUsed = (int) $stUse->fetchColumn() > 0;
        } catch (Throwable $e) {
            $stillUsed = false;
        }
        if (!$stillUsed) {
            $old = accBrandDir() . DIRECTORY_SEPARATOR . $prev;
            if (is_file($old)) {
                @unlink($old);
            }
        }
    }
    return ['ok' => true];
}

function accClearCompanyLogo(PDO $pdo, ?int $companyId = null): void
{
    if (function_exists('hqEnsureTenantSchema')) {
        hqEnsureTenantSchema($pdo);
    }
    $cid = $companyId;
    if ($cid === null || $cid <= 0) {
        $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    }
    $prev = accCompanyLogoStoredName($pdo, $cid > 0 ? $cid : null);
    if ($cid > 0) {
        try {
            $pdo->prepare('UPDATE companies SET logo_file = \'\' WHERE id = ?')->execute([$cid]);
        } catch (Throwable $e) {
            // ignore
        }
    } else {
        accSetSetting($pdo, 'company_logo', '');
    }
    if ($prev !== '' && preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $prev)) {
        // Non cancellare il file se un altro tenant lo condivide ancora (caso legacy raro).
        $inUse = false;
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM companies WHERE logo_file = ?');
            $st->execute([$prev]);
            $inUse = (int) $st->fetchColumn() > 0;
        } catch (Throwable $e) {
            $inUse = false;
        }
        if (!$inUse) {
            $old = accBrandDir() . DIRECTORY_SEPARATOR . $prev;
            if (is_file($old)) {
                @unlink($old);
            }
        }
    }
}

/** Markup marca (logo cliente o mark HostIQ). */
function accBrandMarkHtml(?PDO $pdo = null, string $class = 'brand-mark', ?int $companyId = null): string
{
    $url = accCompanyLogoUrl($pdo, $companyId);
    if ($url !== '') {
        $company = $pdo instanceof PDO ? accCompany($pdo) : 'Logo';
        return '<span class="' . e($class) . ' is-logo"><img src="' . e($url) . '" alt="' . e($company) . '"></span>';
    }
    $mark = accProductMarkPath();
    if ($mark !== '') {
        return '<span class="' . e($class) . ' is-logo"><img src="' . e(accAppUrl('img/hostiq-mark.png')) . '" alt="' . e(accProductName()) . '"></span>';
    }
    return '<span class="' . e($class) . '" aria-hidden="true">H</span>';
}

function accFaviconLinksHtml(): string
{
    $base = dirname(__DIR__);
    $icoV = (string) (@filemtime($base . '/favicon.ico') ?: 1);
    $svgV = (string) (@filemtime($base . '/favicon.svg') ?: 1);
    $pngV = (string) (@filemtime($base . '/icons/icon-192.png') ?: 1);
    return '<link rel="icon" href="' . e(accAppUrl('favicon.ico')) . '?v=' . e($icoV) . '" sizes="any">'
        . '<link rel="icon" href="' . e(accAppUrl('favicon.svg')) . '?v=' . e($svgV) . '" type="image/svg+xml">'
        . '<link rel="apple-touch-icon" href="' . e(accAppUrl('icons/icon-192.png')) . '?v=' . e($pngV) . '">';
}

/** Normalizza #RGB / #RRGGBB → #rrggbb oppure stringa vuota. */
function accNormalizeHex(string $hex): string
{
    $hex = trim($hex);
    if ($hex === '') {
        return '';
    }
    if ($hex[0] !== '#') {
        $hex = '#' . $hex;
    }
    if (preg_match('/^#([0-9a-fA-F]{3})$/', $hex, $m)) {
        $h = $m[1];
        $hex = '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
        return '';
    }
    return strtolower($hex);
}

/**
 * @return array{0:int,1:int,2:int}|null
 */
function accHexToRgb(string $hex): ?array
{
    $hex = accNormalizeHex($hex);
    if ($hex === '') {
        return null;
    }
    return [
        hexdec(substr($hex, 1, 2)),
        hexdec(substr($hex, 3, 2)),
        hexdec(substr($hex, 5, 2)),
    ];
}

function accMixHex(string $hex, string $with, float $amount): string
{
    $a = accHexToRgb($hex);
    $b = accHexToRgb($with);
    if ($a === null || $b === null) {
        return accNormalizeHex($hex) ?: '#52ae32';
    }
    $t = max(0.0, min(1.0, $amount));
    $r = (int) round($a[0] + ($b[0] - $a[0]) * $t);
    $g = (int) round($a[1] + ($b[1] - $a[1]) * $t);
    $bl = (int) round($a[2] + ($b[2] - $a[2]) * $t);
    return sprintf('#%02x%02x%02x', $r, $g, $bl);
}

/**
 * Tema colore HostIQ di prodotto (console platform / partner, login).
 *
 * @return array{
 *   primary:string,secondary:string,primary_dark:string,primary_soft:string,
 *   primary_rgb:string,secondary_rgb:string,
 *   primary_pantone:string,secondary_pantone:string
 * }
 */
function accProductBrandTheme(): array
{
    $primary = '#52ae32';
    $secondary = '#545857';
    $pr = accHexToRgb($primary) ?? [82, 174, 50];
    $sr = accHexToRgb($secondary) ?? [84, 88, 87];
    return [
        'primary' => $primary,
        'secondary' => $secondary,
        'primary_dark' => accMixHex($primary, '#000000', 0.22),
        'primary_soft' => accMixHex($primary, '#ffffff', 0.28),
        'primary_rgb' => $pr[0] . ', ' . $pr[1] . ', ' . $pr[2],
        'secondary_rgb' => $sr[0] . ', ' . $sr[1] . ', ' . $sr[2],
        'primary_pantone' => 'Pantone 7488 C',
        'secondary_pantone' => 'Pantone Cool Gray 10 C',
    ];
}

/**
 * Tema colore cliente (Pantone etichetta + hex applicativi), per tenant.
 * Platform/partner fuori da «ambiente cliente» → sempre tema prodotto HostIQ.
 *
 * @return array{
 *   primary:string,secondary:string,primary_dark:string,primary_soft:string,
 *   primary_rgb:string,secondary_rgb:string,
 *   primary_pantone:string,secondary_pantone:string
 * }
 */
function accBrandTheme(?PDO $pdo = null, ?int $companyId = null): array
{
    $defaults = accProductBrandTheme();
    $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
    if (!$pdo instanceof PDO) {
        return $defaults;
    }

    $cid = $companyId;
    if ($cid === null) {
        $user = function_exists('accUser') ? accUser() : null;
        $inTenant = function_exists('accInTenantConsole') && accInTenantConsole();
        $isPlatform = $user && function_exists('accIsPlatform') && accIsPlatform($user);
        $isPartner = $user && function_exists('accIsPartner') && accIsPartner($user);
        // Console platform / partner: non ereditare i Pantone dell’ultimo cliente.
        if (($isPlatform || $isPartner) && !$inTenant) {
            return $defaults;
        }
        $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    }
    $cid = (int) $cid;
    if ($cid <= 0) {
        return $defaults;
    }

    if (function_exists('hqEnsureTenantSchema')) {
        try {
            hqEnsureTenantSchema($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }

    $primary = accNormalizeHex(accCompanySetting($pdo, $cid, 'brand_primary_hex', '')) ?: '';
    $secondary = accNormalizeHex(accCompanySetting($pdo, $cid, 'brand_secondary_hex', '')) ?: '';
    $pp = trim(accCompanySetting($pdo, $cid, 'brand_primary_pantone', ''));
    $sp = trim(accCompanySetting($pdo, $cid, 'brand_secondary_pantone', ''));

    // Legacy: un solo settings globale (pre multi-tenant) → importa sul tenant alla prima lettura.
    if ($primary === '' || $secondary === '') {
        $gPrimary = accNormalizeHex(accSetting($pdo, 'brand_primary_hex', '')) ?: '';
        $gSecondary = accNormalizeHex(accSetting($pdo, 'brand_secondary_hex', '')) ?: '';
        if ($primary === '' && $gPrimary !== '' && strcasecmp($gPrimary, $defaults['primary']) !== 0) {
            $primary = $gPrimary;
            if (function_exists('accSetCompanySetting')) {
                accSetCompanySetting($pdo, $cid, 'brand_primary_hex', $primary);
            }
        }
        if ($secondary === '' && $gSecondary !== '' && strcasecmp($gSecondary, $defaults['secondary']) !== 0) {
            $secondary = $gSecondary;
            if (function_exists('accSetCompanySetting')) {
                accSetCompanySetting($pdo, $cid, 'brand_secondary_hex', $secondary);
            }
        }
        if ($pp === '') {
            $gpp = trim(accSetting($pdo, 'brand_primary_pantone', ''));
            if ($gpp !== '') {
                $pp = $gpp;
                if (function_exists('accSetCompanySetting')) {
                    accSetCompanySetting($pdo, $cid, 'brand_primary_pantone', mb_substr($pp, 0, 80));
                }
            }
        }
        if ($sp === '') {
            $gsp = trim(accSetting($pdo, 'brand_secondary_pantone', ''));
            if ($gsp !== '') {
                $sp = $gsp;
                if (function_exists('accSetCompanySetting')) {
                    accSetCompanySetting($pdo, $cid, 'brand_secondary_pantone', mb_substr($sp, 0, 80));
                }
            }
        }
    }

    if ($primary === '') {
        $primary = $defaults['primary'];
    }
    if ($secondary === '') {
        $secondary = $defaults['secondary'];
    }
    $pPantone = $pp !== '' ? mb_substr($pp, 0, 80) : $defaults['primary_pantone'];
    $sPantone = $sp !== '' ? mb_substr($sp, 0, 80) : $defaults['secondary_pantone'];

    $pr = accHexToRgb($primary) ?? [82, 174, 50];
    $sr = accHexToRgb($secondary) ?? [84, 88, 87];
    return [
        'primary' => $primary,
        'secondary' => $secondary,
        'primary_dark' => accMixHex($primary, '#000000', 0.22),
        'primary_soft' => accMixHex($primary, '#ffffff', 0.28),
        'primary_rgb' => $pr[0] . ', ' . $pr[1] . ', ' . $pr[2],
        'secondary_rgb' => $sr[0] . ', ' . $sr[1] . ', ' . $sr[2],
        'primary_pantone' => $pPantone,
        'secondary_pantone' => $sPantone,
    ];
}

/** Override CSS :root con i Pantone/hex del cliente (o tema prodotto). */
function accBrandThemeStyleHtml(?PDO $pdo = null, ?int $companyId = null): string
{
    $t = accBrandTheme($pdo, $companyId);
    return '<style id="hostiq-brand-theme">:root{'
        . '--brand-green:' . $t['primary'] . ';'
        . '--brand-gray:' . $t['secondary'] . ';'
        . '--brand-green-rgb:' . $t['primary_rgb'] . ';'
        . '--brand-gray-rgb:' . $t['secondary_rgb'] . ';'
        . '--muted:' . $t['secondary'] . ';'
        . '--teal:' . $t['primary'] . ';'
        . '--teal-dark:' . $t['primary_dark'] . ';'
        . '--ok:' . $t['primary_dark'] . ';'
        . '--focus:' . $t['primary'] . ';'
        . '--brand-green-soft:' . $t['primary_soft'] . ';'
        . '}</style>';
}

/**
 * Salva etichette Pantone + hex sul tenant corrente (mai settings globale condiviso).
 *
 * @return array{ok:bool,error?:string}
 */
function accSaveBrandColors(PDO $pdo, array $in, ?int $companyId = null): array
{
    $primary = accNormalizeHex((string) ($in['brand_primary_hex'] ?? ''));
    $secondary = accNormalizeHex((string) ($in['brand_secondary_hex'] ?? ''));
    if ($primary === '' || $secondary === '') {
        return ['ok' => false, 'error' => 'Inserisci due colori hex validi (es. #52ae32).'];
    }
    $cid = $companyId !== null ? (int) $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $pp = mb_substr(trim((string) ($in['brand_primary_pantone'] ?? '')), 0, 80);
    $sp = mb_substr(trim((string) ($in['brand_secondary_pantone'] ?? '')), 0, 80);
    if ($cid > 0 && function_exists('accSetCompanySetting')) {
        accSetCompanySetting($pdo, $cid, 'brand_primary_hex', $primary);
        accSetCompanySetting($pdo, $cid, 'brand_secondary_hex', $secondary);
        accSetCompanySetting($pdo, $cid, 'brand_primary_pantone', $pp);
        accSetCompanySetting($pdo, $cid, 'brand_secondary_pantone', $sp);
        return ['ok' => true];
    }
    // Fallback mono-tenant legacy
    accSetSetting($pdo, 'brand_primary_hex', $primary);
    accSetSetting($pdo, 'brand_secondary_hex', $secondary);
    accSetSetting($pdo, 'brand_primary_pantone', $pp);
    accSetSetting($pdo, 'brand_secondary_pantone', $sp);
    return ['ok' => true];
}

function accMailLogoCidName(?string $path = null): string
{
    $path = $path ?? accMailLogoPath();
    if ($path === '') {
        return 'hostiq-logo.png';
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'png');
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
        $ext = 'png';
    }
    return 'hostiq-logo.' . ($ext === 'jpeg' ? 'jpg' : $ext);
}
