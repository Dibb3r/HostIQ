<?php

declare(strict_types=1);

/**
 * Provider posta / autenticazione aziendale: microsoft | google | smtp.
 * Scope: company_id > 0 = impostazioni del tenant; 0 = Posta Core-One (settings globali).
 */

/** company_id per lettura/scrittura posta (null = working company; 0 = platform globale). */
function hqMailScopeCompanyId(?int $companyId = null): int
{
    if ($companyId !== null) {
        return max(0, $companyId);
    }
    return function_exists('accWorkingCompanyId') ? max(0, accWorkingCompanyId()) : 0;
}

function hqMailGetSetting(PDO $pdo, string $key, string $default = '', ?int $companyId = null): string
{
    $cid = hqMailScopeCompanyId($companyId);
    if ($cid > 0) {
        return accCompanySetting($pdo, $cid, $key, $default);
    }
    return accSetting($pdo, $key, $default);
}

function hqMailSetSetting(PDO $pdo, string $key, string $value, ?int $companyId = null): void
{
    $cid = hqMailScopeCompanyId($companyId);
    if ($cid > 0) {
        accSetCompanySetting($pdo, $cid, $key, $value);
        return;
    }
    accSetSetting($pdo, $key, $value);
}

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
 * $companyId null = tenant corrente; 0 = Posta Core-One globale.
 */
function hqMailProvider(PDO $pdo, ?int $companyId = null): string
{
    $p = strtolower(trim(hqMailGetSetting($pdo, 'mail_provider', '', $companyId)));
    if (in_array($p, hqMailProviderIds(), true)) {
        return $p;
    }
    if (function_exists('hqO365Config')) {
        $o365 = hqO365Config($pdo, $companyId);
        if ($o365['enabled'] && $o365['configured']) {
            return 'microsoft';
        }
    }
    return '';
}

/**
 * @return array{provider:string,label:string,ready:bool,status:string,detail:string}
 */
function hqMailProviderStatus(PDO $pdo, ?int $companyId = null): array
{
    $provider = hqMailProvider($pdo, $companyId);
    if ($provider === '') {
        return [
            'provider' => '',
            'label' => 'Nessuno',
            'ready' => false,
            'status' => 'Da collegare',
            'detail' => 'Scegli Microsoft 365, Google Workspace o SMTP del cliente.',
        ];
    }
    $label = hqMailProviderLabel($provider);
    if ($provider === 'microsoft') {
        $cfg = hqO365Config($pdo, $companyId);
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
        $cfg = hqGoogleMailConfig($pdo, $companyId);
        $ready = $cfg['enabled'] && $cfg['configured'];
        return [
            'provider' => $provider,
            'label' => $label,
            'ready' => $ready,
            'status' => $ready ? 'Attivo' : ($cfg['configured'] ? 'Configurato' : 'Incompleto'),
            'detail' => $cfg['mail_from'] !== '' ? $cfg['mail_from'] : 'Casella non impostata',
        ];
    }
    $cfg = hqSmtpMailConfig($pdo, $companyId);
    $ready = $cfg['enabled'] && $cfg['configured'];
    return [
        'provider' => $provider,
        'label' => $label,
        'ready' => $ready,
        'status' => $ready ? 'Attivo' : ($cfg['configured'] ? 'Configurato' : 'Incompleto'),
        'detail' => $cfg['mail_from'] !== '' ? ($cfg['host'] . ' · ' . $cfg['mail_from']) : ($cfg['host'] ?: 'Host non impostato'),
    ];
}

function hqMailIsReady(PDO $pdo, ?int $companyId = null): bool
{
    return hqMailProviderStatus($pdo, $companyId)['ready'];
}

/**
 * Scope invio operativo: posta del tenant se pronta, altrimenti Posta Core-One.
 *
 * @return array{ready:bool,scope:int,fallback:bool}
 */
function hqMailOperationalScope(PDO $pdo, ?int $companyId = null): array
{
    $cid = hqMailScopeCompanyId($companyId);
    if ($cid > 0 && hqMailIsReady($pdo, $cid)) {
        return ['ready' => true, 'scope' => $cid, 'fallback' => false];
    }
    if ($cid > 0 && hqMailIsReady($pdo, 0)) {
        return ['ready' => true, 'scope' => 0, 'fallback' => true];
    }
    if ($cid === 0 && hqMailIsReady($pdo, 0)) {
        return ['ready' => true, 'scope' => 0, 'fallback' => false];
    }
    return ['ready' => false, 'scope' => $cid, 'fallback' => false];
}

/**
 * Ultimo errore del provider attivo (visibile anche in Autenticazione aziendale).
 */
function hqMailLastError(PDO $pdo, ?int $companyId = null): string
{
    $provider = hqMailProvider($pdo, $companyId);
    if ($provider === 'microsoft' && function_exists('hqO365Config')) {
        return trim((string) (hqO365Config($pdo, $companyId)['last_error'] ?? ''));
    }
    if ($provider === 'google' && function_exists('hqGoogleMailConfig')) {
        return trim((string) (hqGoogleMailConfig($pdo, $companyId)['last_error'] ?? ''));
    }
    if ($provider === 'smtp' && function_exists('hqSmtpMailConfig')) {
        return trim((string) (hqSmtpMailConfig($pdo, $companyId)['last_error'] ?? ''));
    }
    return '';
}

/**
 * Messaggio chiaro se il provider non è pronto (emergenza, test, ecc.).
 */
function hqMailNotReadyMessage(PDO $pdo, ?int $companyId = null): string
{
    $st = hqMailProviderStatus($pdo, $companyId);
    if ($st['provider'] === '') {
        return 'Posta non configurata: apri Console → Autenticazione aziendale '
            . '(Microsoft 365, Google Workspace o SMTP del cliente).';
    }
    $detail = trim((string) ($st['detail'] ?? ''));
    $msg = 'Provider posta «' . $st['label'] . '» non pronto (' . $st['status'] . ').';
    if ($detail !== '') {
        $msg .= ' ' . $detail . '.';
    }
    $msg .= ' Completa Console → Autenticazione aziendale.';
    $last = hqMailLastError($pdo, $companyId);
    if ($last !== '') {
        $msg .= ' Ultimo errore: ' . $last;
    }
    return $msg;
}

/**
 * Attiva un provider e spegne gli altri flag enabled (nel scope company/platform).
 */
function hqMailActivateProvider(PDO $pdo, string $provider, ?int $companyId = null): void
{
    if (!in_array($provider, hqMailProviderIds(), true)) {
        return;
    }
    hqMailSetSetting($pdo, 'mail_provider', $provider, $companyId);
    hqMailSetSetting($pdo, 'o365_enabled', $provider === 'microsoft' ? '1' : '0', $companyId);
    hqMailSetSetting($pdo, 'google_mail_enabled', $provider === 'google' ? '1' : '0', $companyId);
    hqMailSetSetting($pdo, 'smtp_mail_enabled', $provider === 'smtp' ? '1' : '0', $companyId);
}

function hqMailDeactivateAll(PDO $pdo, ?int $companyId = null): void
{
    hqMailSetSetting($pdo, 'mail_provider', '', $companyId);
    hqMailSetSetting($pdo, 'o365_enabled', '0', $companyId);
    hqMailSetSetting($pdo, 'google_mail_enabled', '0', $companyId);
    hqMailSetSetting($pdo, 'smtp_mail_enabled', '0', $companyId);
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
    array $attachments = [],
    string $context = '',
    ?int $companyId = null
): array {
    $provider = hqMailProvider($pdo, $companyId);
    $result = ['ok' => false, 'error' => 'Posta non configurata: apri Platform → Posta Core-One oppure Autenticazione aziendale'];
    if ($provider === 'microsoft' && function_exists('hqO365SendMail')) {
        $cfg = hqO365Config($pdo, $companyId);
        if ($cfg['enabled'] && $cfg['configured']) {
            $result = hqO365SendMail($pdo, $to, $subject, $text, $html, $attachments, $companyId);
        } else {
            $result = ['ok' => false, 'error' => 'Microsoft 365 non attivo o incompleto'];
        }
    } elseif ($provider === 'google' && function_exists('hqGoogleSendMail')) {
        $cfg = hqGoogleMailConfig($pdo, $companyId);
        if ($cfg['enabled'] && $cfg['configured']) {
            $result = hqGoogleSendMail($pdo, $to, $subject, $text, $html, $attachments, $companyId);
        } else {
            $result = ['ok' => false, 'error' => 'Google Workspace non attivo o incompleto'];
        }
    } elseif ($provider === 'smtp' && function_exists('hqSmtpSendMail')) {
        $cfg = hqSmtpMailConfig($pdo, $companyId);
        if ($cfg['enabled'] && $cfg['configured']) {
            $result = hqSmtpSendMail($pdo, $to, $subject, $text, $html, $attachments, $companyId);
        } else {
            $result = ['ok' => false, 'error' => 'SMTP non attivo o incompleto'];
        }
    }
    if (function_exists('hqMailLogWrite')) {
        $logCompanyId = $companyId;
        if ($logCompanyId === null && function_exists('hqMailScopeCompanyId')) {
            $logCompanyId = hqMailScopeCompanyId(null);
            $logCompanyId = $logCompanyId > 0 ? $logCompanyId : null;
        } elseif ($logCompanyId !== null && $logCompanyId <= 0) {
            $logCompanyId = null; // Posta Core-One (scope 0): niente tenant sul log
        }
        hqMailLogWrite(
            $pdo,
            $to,
            $subject,
            $result,
            $provider,
            $context !== '' ? $context : 'hqMailSend',
            $logCompanyId
        );
    }
    return $result;
}

function hqMailConfigUrl(): string
{
    return accAppUrl('admin/auth_mail.php');
}

/**
 * @param list<array<string,mixed>> $attachments
 * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
 */
function hqMailSplitAttachments(array $attachments): array
{
    $inline = [];
    $files = [];
    foreach ($attachments as $att) {
        $cid = trim((string) ($att['contentId'] ?? ''));
        if ($cid !== '' || !empty($att['inline'])) {
            if ($cid === '') {
                $cid = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($att['name'] ?? 'inline')) ?: 'inline';
            }
            $att['contentId'] = $cid;
            $inline[] = $att;
        } else {
            $files[] = $att;
        }
    }
    return [$inline, $files];
}

/**
 * @param array<string,mixed> $att
 */
function hqMailMimeFilePart(array $att, bool $inline = false): string
{
    if (empty($att['path']) || !is_file((string) $att['path'])) {
        return '';
    }
    $bytes = file_get_contents((string) $att['path']);
    if ($bytes === false) {
        return '';
    }
    $mime = (string) (($att['mime'] ?? '') !== '' ? $att['mime'] : 'application/octet-stream');
    $name = str_replace(["\r", "\n", '"'], '', (string) ($att['name'] ?? 'file'));
    $part = 'Content-Type: ' . $mime . '; name="' . $name . "\"\r\n";
    $part .= "Content-Transfer-Encoding: base64\r\n";
    if ($inline) {
        $cid = str_replace(['<', '>', "\r", "\n"], '', (string) ($att['contentId'] ?? $name));
        $part .= 'Content-ID: <' . $cid . ">\r\n";
        $part .= 'Content-Disposition: inline; filename="' . $name . "\"\r\n\r\n";
    } else {
        $part .= 'Content-Disposition: attachment; filename="' . $name . "\"\r\n\r\n";
    }
    $part .= chunk_split(base64_encode($bytes)) . "\r\n";
    return $part;
}
