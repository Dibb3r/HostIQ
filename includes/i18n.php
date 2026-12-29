<?php

declare(strict_types=1);

/**
 * i18n HostIQ — stesso schema di PrascoSD (lang/*.php + __()).
 * App: it, en, fr, de, es.
 * Kiosk: le stesse + zh (cinese semplificato).
 */

function hqAppLocales(): array
{
    return ['it', 'en', 'fr', 'de', 'es'];
}

function hqKioskLocales(): array
{
    return ['it', 'en', 'fr', 'de', 'es', 'zh'];
}

function hqI18nIsKiosk(): bool
{
    if (PHP_SAPI === 'cli') {
        return false;
    }
    $dir = basename(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    return $dir === 'kiosk';
}

function hqNormalizeLocale(string $locale, bool $kiosk = false): string
{
    $locale = strtolower(trim($locale));
    if ($locale === 'zh-cn' || $locale === 'zh_cn' || $locale === 'cn') {
        $locale = 'zh';
    }
    $allowed = $kiosk ? hqKioskLocales() : hqAppLocales();
    return in_array($locale, $allowed, true) ? $locale : 'it';
}

function hqHtmlLang(?string $locale = null): string
{
    $locale = $locale ?? currentLocale();
    return $locale === 'zh' ? 'zh-CN' : $locale;
}

function hqLocaleNativeName(string $locale): string
{
    return match (hqNormalizeLocale($locale, true)) {
        'en' => 'English',
        'fr' => 'Français',
        'de' => 'Deutsch',
        'es' => 'Español',
        'zh' => '中文',
        default => 'Italiano',
    };
}

function hqI18nForceLocale(string $locale): void
{
    $GLOBALS['hq_force_locale'] = hqNormalizeLocale($locale, true);
}

/**
 * @param array<string,mixed> $visit
 */
function hqApplyVisitGuestLocale(PDO $pdo, array $visit): void
{
    $personId = (int) ($visit['person_id'] ?? 0);
    if ($personId <= 0) {
        $email = (string) ($visit['visitor_email'] ?? '');
        $companyId = 0;
        if (function_exists('hqTenantCompanyIdFromVisit')) {
            $companyId = (int) hqTenantCompanyIdFromVisit($pdo, $visit);
        }
        $personId = hqFindPersonIdByEmail($pdo, $email, $companyId);
    }
    $loc = hqPersonLocale($pdo, $personId);
    if ($loc !== '') {
        hqI18nForceLocale($loc);
    }
}

function currentLocale(): string
{
    if (!empty($GLOBALS['hq_force_locale'])) {
        return hqNormalizeLocale((string) $GLOBALS['hq_force_locale'], true);
    }
    if (hqI18nIsKiosk()) {
        $loc = (string) ($_SESSION['hq_kiosk_locale'] ?? 'it');
        return hqNormalizeLocale($loc, true);
    }
    $user = function_exists('accUser') ? accUser() : null;
    if (is_array($user) && isset($user['locale']) && (string) $user['locale'] !== '') {
        return hqNormalizeLocale((string) $user['locale'], false);
    }
    $loc = (string) ($_SESSION['hq_app_locale'] ?? 'it');
    return hqNormalizeLocale($loc, false);
}

function hqLoadTranslations(string $locale): array
{
    static $cache = [];
    $locale = hqNormalizeLocale($locale, true);
    if (isset($cache[$locale])) {
        return $cache[$locale];
    }
    $file = dirname(__DIR__) . '/lang/' . $locale . '.php';
    $cache[$locale] = is_readable($file) ? (require $file) : [];
    if (!is_array($cache[$locale])) {
        $cache[$locale] = [];
    }
    return $cache[$locale];
}

function __(string $key, array $replace = []): string
{
    $locale = currentLocale();
    $dict = hqLoadTranslations($locale);
    $fallback = hqLoadTranslations('it');
    $text = $dict[$key] ?? $fallback[$key] ?? $key;
    foreach ($replace as $k => $v) {
        $text = str_replace(':' . $k, (string) $v, $text);
    }
    return $text;
}

function translateForLocale(string $key, string $locale, array $replace = []): string
{
    $locale = hqNormalizeLocale($locale, true);
    $dict = hqLoadTranslations($locale);
    $fallback = hqLoadTranslations('it');
    $text = $dict[$key] ?? $fallback[$key] ?? $key;
    foreach ($replace as $k => $v) {
        $text = str_replace(':' . $k, (string) $v, $text);
    }
    return $text;
}

function hqI18nEnsureSchema(PDO $pdo): void
{
    try {
        $col = $pdo->query("SHOW COLUMNS FROM people LIKE 'locale'")->fetch();
        if (!$col) {
            $pdo->exec(
                "ALTER TABLE people
                 ADD COLUMN locale VARCHAR(8) NOT NULL DEFAULT 'it' AFTER phone"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'locale'")->fetch();
        if (!$col) {
            $pdo->exec(
                "ALTER TABLE users
                 ADD COLUMN locale VARCHAR(8) NOT NULL DEFAULT 'it' AFTER email"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
}

function hqI18nSetKioskLocale(string $locale): void
{
    $_SESSION['hq_kiosk_locale'] = hqNormalizeLocale($locale, true);
}

function hqI18nSetAppLocale(string $locale): void
{
    $locale = hqNormalizeLocale($locale, false);
    $_SESSION['hq_app_locale'] = $locale;
    if (!empty($_SESSION['acc_user']) && is_array($_SESSION['acc_user'])) {
        $_SESSION['acc_user']['locale'] = $locale;
    }
}

function hqI18nCurrentUrlWithLang(string $locale): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $parts = parse_url($uri);
    $path = (string) ($parts['path'] ?? '/');
    $query = [];
    if (!empty($parts['query'])) {
        parse_str((string) $parts['query'], $query);
    }
    $query['lang'] = $locale;
    $qs = http_build_query($query);
    return $path . ($qs !== '' ? ('?' . $qs) : '');
}

/**
 * Applica ?lang= e, sul welcome kiosk, ripristina l’italiano per il visitatore successivo.
 */
function hqI18nBoot(?PDO $pdo = null): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $requested = strtolower(trim((string) ($_GET['lang'] ?? $_POST['lang'] ?? '')));
    $kiosk = hqI18nIsKiosk();

    if ($requested !== '') {
        if ($kiosk) {
            hqI18nSetKioskLocale($requested);
        } else {
            $appLoc = hqNormalizeLocale($requested, false);
            hqI18nSetAppLocale($appLoc);
            if ($pdo instanceof PDO && function_exists('accUser')) {
                $user = accUser();
                if (is_array($user) && !empty($user['id'])) {
                    try {
                        $pdo->prepare('UPDATE users SET locale = ? WHERE id = ?')
                            ->execute([$appLoc, (int) $user['id']]);
                    } catch (Throwable $e) {
                        // ignore
                    }
                }
            }
        }
    }

    if ($kiosk) {
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($script === 'index.php' && $requested === '') {
            hqI18nSetKioskLocale('it');
        }
        if (empty($_SESSION['hq_kiosk_locale'])) {
            hqI18nSetKioskLocale('it');
        }
    } elseif (empty($_SESSION['hq_app_locale'])) {
        $user = function_exists('accUser') ? accUser() : null;
        if (is_array($user) && !empty($user['locale'])) {
            $_SESSION['hq_app_locale'] = hqNormalizeLocale((string) $user['locale'], false);
        } else {
            $_SESSION['hq_app_locale'] = 'it';
        }
    }
}

function hqPersonLocale(PDO $pdo, int $personId): string
{
    if ($personId <= 0) {
        return '';
    }
    try {
        $st = $pdo->prepare('SELECT locale FROM people WHERE id = ? LIMIT 1');
        $st->execute([$personId]);
        $loc = strtolower(trim((string) ($st->fetchColumn() ?: '')));
        return $loc !== '' ? hqNormalizeLocale($loc, true) : '';
    } catch (Throwable $e) {
        return '';
    }
}

function hqFindPersonIdByEmail(PDO $pdo, string $email, int $companyId = 0): int
{
    $email = strtolower(trim($email));
    if ($email === '' || !str_contains($email, '@')) {
        return 0;
    }
    try {
        if ($companyId > 0) {
            $st = $pdo->prepare(
                'SELECT id FROM people WHERE email = ? AND company_id = ? ORDER BY id DESC LIMIT 1'
            );
            $st->execute([$email, $companyId]);
        } else {
            $st = $pdo->prepare('SELECT id FROM people WHERE email = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$email]);
        }
        return (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function hqKioskApplyPersonLocale(PDO $pdo, int $personId): void
{
    $loc = hqPersonLocale($pdo, $personId);
    if ($loc !== '') {
        hqI18nSetKioskLocale($loc);
    }
}

/**
 * @param array<string,mixed> $visit
 */
function hqKioskApplyVisitLocale(PDO $pdo, array $visit): void
{
    $personId = (int) ($visit['person_id'] ?? 0);
    if ($personId <= 0) {
        $email = (string) ($visit['visitor_email'] ?? '');
        $companyId = 0;
        if (function_exists('hqTenantCompanyIdFromVisit')) {
            $companyId = (int) hqTenantCompanyIdFromVisit($pdo, $visit);
        }
        $personId = hqFindPersonIdByEmail($pdo, $email, $companyId);
    }
    hqKioskApplyPersonLocale($pdo, $personId);
}

/**
 * @param array<string,mixed> $badge
 */
function hqKioskApplyBadgeLocale(PDO $pdo, array $badge): void
{
    hqKioskApplyPersonLocale($pdo, (int) ($badge['person_id'] ?? 0));
}

function hqLangFlagSvg(string $locale): string
{
    $locale = hqNormalizeLocale($locale, true);
    $inner = match ($locale) {
        'en' => '<rect width="60" height="60" fill="#012169"/>'
            . '<path d="M0 0 L60 60 M60 0 L0 60" stroke="#fff" stroke-width="10"/>'
            . '<path d="M0 0 L60 60 M60 0 L0 60" stroke="#C8102E" stroke-width="6"/>'
            . '<path d="M30 0 V60 M0 30 H60" stroke="#fff" stroke-width="16"/>'
            . '<path d="M30 0 V60 M0 30 H60" stroke="#C8102E" stroke-width="9"/>',
        'fr' => '<rect width="20" height="60" fill="#002395"/>'
            . '<rect x="20" width="20" height="60" fill="#fff"/>'
            . '<rect x="40" width="20" height="60" fill="#ED2939"/>',
        'de' => '<rect width="60" height="20" fill="#000"/>'
            . '<rect y="20" width="60" height="20" fill="#D00"/>'
            . '<rect y="40" width="60" height="20" fill="#FFCE00"/>',
        'es' => '<rect width="60" height="60" fill="#AA151B"/>'
            . '<rect y="15" width="60" height="30" fill="#F1BF00"/>',
        'zh' => '<rect width="60" height="60" fill="#DE2910"/>'
            . '<polygon fill="#FFDE00" points="14,10 16.2,16.6 23.2,16.6 17.5,20.7 19.7,27.3 14,23.2 8.3,27.3 10.5,20.7 4.8,16.6 11.8,16.6"/>'
            . '<polygon fill="#FFDE00" points="28,8 28.8,10.4 31.3,10.4 29.3,11.9 30.1,14.3 28,12.8 25.9,14.3 26.7,11.9 24.7,10.4 27.2,10.4"/>'
            . '<polygon fill="#FFDE00" points="33,14 33.8,16.4 36.3,16.4 34.3,17.9 35.1,20.3 33,18.8 30.9,20.3 31.7,17.9 29.7,16.4 32.2,16.4"/>'
            . '<polygon fill="#FFDE00" points="33,23 33.8,25.4 36.3,25.4 34.3,26.9 35.1,29.3 33,27.8 30.9,29.3 31.7,26.9 29.7,25.4 32.2,25.4"/>'
            . '<polygon fill="#FFDE00" points="28,29 28.8,31.4 31.3,31.4 29.3,32.9 30.1,35.3 28,33.8 25.9,35.3 26.7,32.9 24.7,31.4 27.2,31.4"/>',
        default => '<rect width="20" height="60" fill="#009246"/>'
            . '<rect x="20" width="20" height="60" fill="#fff"/>'
            . '<rect x="40" width="20" height="60" fill="#CE2B37"/>',
    };
    return '<svg class="kiosk-lang-flag" viewBox="0 0 60 60" width="60" height="60" aria-hidden="true" focusable="false">'
        . $inner
        . '</svg>';
}

function hqKioskLangPickerHtml(): string
{
    $current = currentLocale();
    $html = '<nav class="kiosk-lang" aria-label="' . e(__('kiosk.lang.choose')) . '">';
    foreach (hqKioskLocales() as $loc) {
        $name = hqLocaleNativeName($loc);
        $on = $loc === $current ? ' is-on' : '';
        $html .= '<a class="kiosk-lang-btn' . $on . '" href="' . e(hqI18nCurrentUrlWithLang($loc)) . '"'
            . ' hreflang="' . e(hqHtmlLang($loc)) . '"'
            . ' lang="' . e(hqHtmlLang($loc)) . '"'
            . ' title="' . e($name) . '"'
            . ' aria-label="' . e($name) . '"'
            . ($loc === $current ? ' aria-current="true"' : '')
            . '>' . hqLangFlagSvg($loc) . '</a>';
    }
    $html .= '</nav>';
    return $html;
}

function hqAppLangSelectHtml(string $name = 'locale'): string
{
    $current = currentLocale();
    $html = '<label class="hq-lang-select">' . e(__('common.language'))
        . '<select name="' . e($name) . '" onchange="this.form.submit()">';
    foreach (hqAppLocales() as $loc) {
        $html .= '<option value="' . e($loc) . '"' . ($loc === $current ? ' selected' : '') . '>'
            . e(hqLocaleNativeName($loc)) . '</option>';
    }
    $html .= '</select></label>';
    return $html;
}

function hqPersonLocalePickerHtml(string $current = 'it'): string
{
    $current = hqNormalizeLocale($current, true);
    $html = '<fieldset class="hq-priv hq-locale-picks">'
        . '<legend>' . e(__('people.locale'))
        . (function_exists('hqFieldHelp') ? hqFieldHelp(__('people.locale_help')) : '')
        . '</legend><div class="hq-locale-row">';
    foreach (hqKioskLocales() as $loc) {
        $name = hqLocaleNativeName($loc);
        $on = $loc === $current;
        $html .= '<label class="hq-locale-pick' . ($on ? ' is-on' : '') . '">'
            . '<input type="radio" name="locale" value="' . e($loc) . '"' . ($on ? ' checked' : '') . '>'
            . '<span class="hq-locale-flag" aria-hidden="true">' . hqLangFlagSvg($loc) . '</span>'
            . '<span>' . e($name) . '</span>'
            . '</label>';
    }
    $html .= '</div></fieldset>';
    return $html;
}

/** @return array<string,string> */
function hqKioskJsI18nKeys(): array
{
    return [
        'camTouch' => 'js.scan.cam_touch',
        'camDesktop' => 'js.scan.cam_desktop',
        'starting' => 'js.scan.starting',
        'active' => 'js.scan.active',
        'front' => 'js.scan.front',
        'rear' => 'js.scan.rear',
        'needCode' => 'js.scan.need_code',
        'noReader' => 'js.scan.no_reader',
        'paused' => 'js.scan.paused',
        'emCancel' => 'common.cancel',
        'emKicker' => 'kiosk.emergency',
        'emTitle' => 'js.em.fab_title',
        'emText' => 'js.em.fab_text',
        'emGo' => 'js.em.fab_go',
    ];
}

/** @return array<string,string> */
function hqEmergencyJsI18nKeys(): array
{
    return [
        'guest' => 'js.em.guest',
        'consultant' => 'js.em.consultant',
        'employee' => 'js.em.employee',
        'supplier' => 'js.em.supplier',
        'other' => 'js.em.other',
        'manual' => 'js.em.manual',
        'rfid' => 'js.em.rfid',
        'both' => 'js.em.both',
        'offline' => 'js.em.offline',
        'updated' => 'js.em.updated',
        'badgeN' => 'js.em.badge_n',
        'host' => 'js.em.host',
        'warehouse' => 'js.em.warehouse',
        'assembly' => 'js.em.assembly',
        'emergency' => 'js.em.emergency',
        'search' => 'js.em.search',
        'emptySafe' => 'js.em.empty_safe',
        'emptyMissing' => 'js.em.empty_missing',
        'name' => 'js.em.name',
        'companyOpt' => 'js.em.company_opt',
        'waMissing' => 'js.em.wa_missing',
        'waHint' => 'js.em.wa_hint',
        'confirmStart' => 'js.em.confirm_start',
        'confirmClose' => 'js.em.confirm_close',
        'confirmMail' => 'js.em.confirm_mail',
        'confirmWa' => 'js.em.confirm_wa',
        'addedSafe' => 'js.em.added_safe',
        'inside' => 'js.em.inside',
        'presenze' => 'js.em.presenze',
        'loading' => 'js.em.loading',
        'cancel' => 'js.em.cancel',
        'safe' => 'js.em.safe',
        'offices' => 'js.em.offices',
        'cantiere' => 'js.em.cantiere',
        'missing' => 'js.em.missing',
        'listed' => 'js.em.listed',
        'start' => 'js.em.start',
        'close' => 'js.em.close',
        'notify' => 'js.em.notify',
        'notifyWa' => 'js.em.notify_wa',
        'download' => 'js.em.download',
        'extra' => 'js.em.extra',
        'markSafe' => 'js.em.mark_safe',
        'idle' => 'js.em.idle',
        'swMissing' => 'js.em.sw_missing',
        'swCount' => 'js.em.sw_count',
        'preview' => 'js.em.preview',
        'previewBreak' => 'js.em.preview_break',
        'started' => 'js.em.started',
        'site' => 'js.em.site',
        'missingCount' => 'js.em.missing_count',
        'safeCount' => 'js.em.safe_count',
    ];
}

/** @return array<string,string> */
function hqJsI18nMap(array $keys): array
{
    $out = [];
    foreach ($keys as $jsKey => $i18nKey) {
        $out[$jsKey] = __($i18nKey);
    }
    return $out;
}

function hqJsI18nScript(array $keys): string
{
    $json = json_encode(hqJsI18nMap($keys), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        $json = '{}';
    }
    return '<script>window.HQ_I18N = Object.assign(window.HQ_I18N || {}, ' . $json . ');</script>';
}
