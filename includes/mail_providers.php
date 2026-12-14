<?php

declare(strict_types=1);

/**
 * Provider posta / autenticazione aziendale: microsoft | google | smtp.
 * Uno solo attivo per installazione (tenant).
 */

/** @return list<string> */
function hqMailProviderIds(): array
{
    return ['microsoft', 'google', 'smtp'];
}

function hqMailProviderLabel(string $id): string
{
    return match ($id) {
        'microsoft' => 'Microsoft 365 / Entra',
        'google' => 'Google Workspace',
        'smtp' => 'SMTP generico',
        default => $id,
    };
}

/**
 * Provider attivo (con fallback legacy: O365 enabled → microsoft).
 */
function hqMailProvider(PDO $pdo): string
{
    $p = strtolower(trim(accSetting($pdo, 'mail_provider', '')));
    if (in_array($p, hqMailProviderIds(), true)) {
        return $p;
    }
    if (function_exists('hqO365Config')) {
        $o365 = hqO365Config($pdo);
        if ($o365['enabled'] && $o365['configured']) {
            return 'microsoft';
        }
    }
    return '';
}

/**
 * @return array{provider:string,label:string,ready:bool,status:string,detail:string}
 */
function hqMailProviderStatus(PDO $pdo): array
{
    $provider = hqMailProvider($pdo);
    if ($provider === '') {
        return [
            'provider' => '',
            'label' => 'Nessuno',
            'ready' => false,
            'status' => 'Da collegare',
            'detail' => 'Scegli Microsoft 365, Google Workspace o SMTP.',
        ];
    }
    $label = hqMailProviderLabel($provider);
    if ($provider === 'microsoft') {
        $cfg = hqO365Config($pdo);
        $ready = $cfg['enabled'] && $cfg['configured'];
        return [
            'provider' => $provider,
            'label' => $label,
            'ready' => $ready,
            'status' => $ready ? 'Attivo' : ($cfg['configured'] ? 'Configurato' : 'Incompleto'),
            'detail' => $cfg['mail_from'] !== '' ? $cfg['mail_from'] : 'Casella non impostata',
        ];
    }
    if ($provider === 'google') {
        $cfg = hqGoogleMailConfig($pdo);
        $ready = $cfg['enabled'] && $cfg['configured'];
        return [
            'provider' => $provider,
            'label' => $label,
            'ready' => $ready,
            'status' => $ready ? 'Attivo' : ($cfg['configured'] ? 'Configurato' : 'Incompleto'),
            'detail' => $cfg['mail_from'] !== '' ? $cfg['mail_from'] : 'Casella non impostata',
        ];
    }
    $cfg = hqSmtpMailConfig($pdo);
    $ready = $cfg['enabled'] && $cfg['configured'];
    return [
        'provider' => $provider,
        'label' => $label,
        'ready' => $ready,
        'status' => $ready ? 'Attivo' : ($cfg['configured'] ? 'Configurato' : 'Incompleto'),
        'detail' => $cfg['mail_from'] !== '' ? ($cfg['host'] . ' · ' . $cfg['mail_from']) : ($cfg['host'] ?: 'Host non impostato'),
    ];
}

function hqMailIsReady(PDO $pdo): bool
{
    return hqMailProviderStatus($pdo)['ready'];
}

/**
 * Ultimo errore del provider attivo (visibile anche in Autenticazione aziendale).
 */
function hqMailLastError(PDO $pdo): string
{
    $provider = hqMailProvider($pdo);
    if ($provider === 'microsoft' && function_exists('hqO365Config')) {
        return trim((string) (hqO365Config($pdo)['last_error'] ?? ''));
    }
    if ($provider === 'google' && function_exists('hqGoogleMailConfig')) {
        return trim((string) (hqGoogleMailConfig($pdo)['last_error'] ?? ''));
    }
    if ($provider === 'smtp' && function_exists('hqSmtpMailConfig')) {
        return trim((string) (hqSmtpMailConfig($pdo)['last_error'] ?? ''));
    }
    return '';
}

/**
 * Messaggio chiaro se il provider non è pronto (emergenza, test, ecc.).
 */
function hqMailNotReadyMessage(PDO $pdo): string
{
    $st = hqMailProviderStatus($pdo);
    if ($st['provider'] === '') {
        return 'Posta non configurata: apri Console → Autenticazione aziendale '
            . '(Microsoft 365, Google Workspace o SMTP).';
    }
    $detail = trim((string) ($st['detail'] ?? ''));
    $msg = 'Provider posta «' . $st['label'] . '» non pronto (' . $st['status'] . ').';
    if ($detail !== '') {
        $msg .= ' ' . $detail . '.';
    }
    $msg .= ' Completa Console → Autenticazione aziendale.';
    $last = hqMailLastError($pdo);
    if ($last !== '') {
        $msg .= ' Ultimo errore: ' . $last;
    }
    return $msg;
}

/**
 * Attiva un provider e spegne gli altri flag enabled.
 */
function hqMailActivateProvider(PDO $pdo, string $provider): void
{
    if (!in_array($provider, hqMailProviderIds(), true)) {
        return;
    }
    accSetSetting($pdo, 'mail_provider', $provider);
    accSetSetting($pdo, 'o365_enabled', $provider === 'microsoft' ? '1' : '0');
    accSetSetting($pdo, 'google_mail_enabled', $provider === 'google' ? '1' : '0');
    accSetSetting($pdo, 'smtp_mail_enabled', $provider === 'smtp' ? '1' : '0');
}

function hqMailDeactivateAll(PDO $pdo): void
{
    accSetSetting($pdo, 'mail_provider', '');
    accSetSetting($pdo, 'o365_enabled', '0');
    accSetSetting($pdo, 'google_mail_enabled', '0');
    accSetSetting($pdo, 'smtp_mail_enabled', '0');
}

/**
 * Invio unificato via provider aziendale attivo (Microsoft / Google / SMTP).
 *
 * @param list<array{path:string,name:string,mime:string}> $attachments
 * @return array{ok:bool,error?:string}
 */
function hqMailSend(
    PDO $pdo,
    string $to,
    string $subject,
    string $text,
    string $html = '',
    array $attachments = []
): array {
    $provider = hqMailProvider($pdo);
    if ($provider === 'microsoft' && function_exists('hqO365SendMail')) {
        $cfg = hqO365Config($pdo);
        if ($cfg['enabled'] && $cfg['configured']) {
            return hqO365SendMail($pdo, $to, $subject, $text, $html, $attachments);
        }
        return ['ok' => false, 'error' => 'Microsoft 365 non attivo o incompleto'];
    }
    if ($provider === 'google' && function_exists('hqGoogleSendMail')) {
        $cfg = hqGoogleMailConfig($pdo);
        if ($cfg['enabled'] && $cfg['configured']) {
            return hqGoogleSendMail($pdo, $to, $subject, $text, $html, $attachments);
        }
        return ['ok' => false, 'error' => 'Google Workspace non attivo o incompleto'];
    }
    if ($provider === 'smtp' && function_exists('hqSmtpSendMail')) {
        $cfg = hqSmtpMailConfig($pdo);
        if ($cfg['enabled'] && $cfg['configured']) {
            return hqSmtpSendMail($pdo, $to, $subject, $text, $html, $attachments);
        }
        return ['ok' => false, 'error' => 'SMTP non attivo o incompleto'];
    }
    return ['ok' => false, 'error' => 'Posta non configurata: apri Console → Autenticazione aziendale'];
}

function hqMailConfigUrl(): string
{
    return accAppUrl('admin/auth_mail.php');
}
