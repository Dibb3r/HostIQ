<?php

declare(strict_types=1);

/**
 * Google Workspace — Gmail API via service account + domain-wide delegation.
 * Parallelo enterprise a Entra client credentials.
 */

/**
 * @return array{
 *   client_email:string,private_key:string,mail_from:string,enabled:bool,
 *   last_ok_at:string,last_error:string,configured:bool
 * }
 */
function hqGoogleMailConfig(PDO $pdo, ?int $companyId = null): array
{
    $email = trim(hqMailGetSetting($pdo, 'google_mail_client_email', '', $companyId));
    $key = trim(hqMailGetSetting($pdo, 'google_mail_private_key', '', $companyId));
    $from = trim(hqMailGetSetting($pdo, 'google_mail_from', '', $companyId));
    $enabled = hqMailGetSetting($pdo, 'google_mail_enabled', '0', $companyId) === '1';
    return [
        'client_email' => $email,
        'private_key' => $key,
        'mail_from' => $from,
        'enabled' => $enabled,
        'last_ok_at' => trim(hqMailGetSetting($pdo, 'google_mail_last_ok_at', '', $companyId)),
        'last_error' => trim(hqMailGetSetting($pdo, 'google_mail_last_error', '', $companyId)),
        'configured' => $email !== '' && $key !== '' && $from !== '',
    ];
}

/**
 * Salva da campi espliciti o da JSON service account.
 *
 * @param array{client_email?:string,private_key?:string,service_json?:string,mail_from?:string,enabled?:bool|int|string} $in
 */
function hqGoogleMailSave(PDO $pdo, array $in, bool $keepKeyIfBlank = true, ?int $companyId = null): void
{
    $jsonRaw = trim((string) ($in['service_json'] ?? ''));
    $clientEmail = trim((string) ($in['client_email'] ?? ''));
    $privateKey = (string) ($in['private_key'] ?? '');
    $from = strtolower(trim((string) ($in['mail_from'] ?? '')));

    if ($jsonRaw !== '') {
        $parsed = json_decode($jsonRaw, true);
        if (is_array($parsed)) {
            if (!empty($parsed['client_email'])) {
                $clientEmail = trim((string) $parsed['client_email']);
            }
            if (!empty($parsed['private_key'])) {
                $privateKey = (string) $parsed['private_key'];
            }
        }
    }

    $privateKey = str_replace(["\r\n", "\r"], "\n", $privateKey);
    // JSON spesso ha \\n letterali
    if (str_contains($privateKey, '\\n') && !str_contains($privateKey, "\n-----")) {
        $privateKey = str_replace('\\n', "\n", $privateKey);
    }

    hqMailSetSetting($pdo, 'google_mail_client_email', $clientEmail, $companyId);
    if ($privateKey !== '' || !$keepKeyIfBlank) {
        hqMailSetSetting($pdo, 'google_mail_private_key', $privateKey, $companyId);
    }
    hqMailSetSetting($pdo, 'google_mail_from', $from, $companyId);
    if (!empty($in['enabled'])) {
        hqMailSetSetting($pdo, 'google_mail_enabled', '1', $companyId);
    }
}

function hqGoogleMailMaskKey(string $key): string
{
    $len = strlen($key);
    if ($len <= 0) {
        return '';
    }
    if ($len <= 24) {
        return str_repeat('•', min(12, $len));
    }
    return substr($key, 0, 10) . str_repeat('•', 12) . substr($key, -8);
}

function hqGoogleBase64Url(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * @return array{ok:bool,token?:string,error?:string,expires_in?:int}
 */
function hqGoogleMailToken(PDO $pdo, bool $force = false, ?int $companyId = null): array
{
    static $cache = [];
    $cid = hqMailScopeCompanyId($companyId);
    $slot = $cache[$cid] ?? null;
    if (!$force && is_array($slot) && ($slot['expires_at'] ?? 0) > time() + 60) {
        return ['ok' => true, 'token' => (string) $slot['token'], 'expires_in' => (int) ($slot['expires_at'] - time())];
    }
    $cfg = hqGoogleMailConfig($pdo, $companyId);
    if (!$cfg['configured']) {
        return ['ok' => false, 'error' => 'Compila service account (client email + private key) e casella mittente.'];
    }
    if (!$cfg['enabled']) {
        return ['ok' => false, 'error' => 'Integrazione Google Workspace disattivata.'];
    }
    if (!function_exists('openssl_sign')) {
        return ['ok' => false, 'error' => 'OpenSSL non disponibile sul server PHP.'];
    }

    $now = time();
    $header = hqGoogleBase64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES) ?: '{}');
    $claims = hqGoogleBase64Url(json_encode([
        'iss' => $cfg['client_email'],
        'sub' => $cfg['mail_from'],
        'scope' => 'https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/gmail.readonly',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    ], JSON_UNESCAPED_SLASHES) ?: '{}');
    $unsigned = $header . '.' . $claims;
    $signature = '';
    $ok = openssl_sign($unsigned, $signature, $cfg['private_key'], OPENSSL_ALGO_SHA256);
    if (!$ok || $signature === '') {
        return ['ok' => false, 'error' => 'Private key non valida (atteso PEM RSA del service account).'];
    }
    $jwt = $unsigned . '.' . hqGoogleBase64Url($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    if ($ch === false) {
        return ['ok' => false, 'error' => 'cURL non disponibile'];
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT => 25,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $err !== '') {
        return ['ok' => false, 'error' => 'Token Google: ' . $err];
    }
    $data = json_decode((string) $body, true);
    if ($code >= 400 || !is_array($data) || empty($data['access_token'])) {
        $msg = is_array($data)
            ? (string) ($data['error_description'] ?? $data['error'] ?? 'token rifiutato')
            : 'token rifiutato';
        hqMailSetSetting($pdo, 'google_mail_last_error', mb_substr($msg, 0, 500), $companyId);
        return ['ok' => false, 'error' => $msg];
    }
    $expires = time() + max(60, (int) ($data['expires_in'] ?? 3600));
    $cache[$cid] = ['token' => (string) $data['access_token'], 'expires_at' => $expires];
    return ['ok' => true, 'token' => (string) $data['access_token'], 'expires_in' => $expires - time()];
}

/**
 * @return array{ok:bool,code:int,data?:array,error?:string,raw?:string}
 */
function hqGoogleMailApi(PDO $pdo, string $method, string $path, ?array $json = null, ?int $companyId = null): array
{
    $tok = hqGoogleMailToken($pdo, false, $companyId);
    if (!$tok['ok']) {
        return ['ok' => false, 'code' => 0, 'error' => (string) ($tok['error'] ?? 'token')];
    }
    $url = 'https://gmail.googleapis.com/gmail/v1/' . ltrim($path, '/');
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'code' => 0, 'error' => 'cURL non disponibile'];
    }
    $headers = [
        'Authorization: Bearer ' . $tok['token'],
        'Accept: application/json',
    ];
    $opts = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ];
    if ($json !== null) {
        $payload = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = $payload !== false ? $payload : '{}';
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false || $err !== '') {
        return ['ok' => false, 'code' => $code, 'error' => 'Gmail API: ' . $err];
    }
    $data = json_decode((string) $raw, true);
    if ($code >= 400) {
        $msg = is_array($data)
            ? (string) (($data['error']['message'] ?? null) ?: ($data['error'] ?? 'errore Gmail'))
            : 'errore Gmail';
        if (is_array($msg)) {
            $msg = json_encode($msg) ?: 'errore Gmail';
        }
        return ['ok' => false, 'code' => $code, 'error' => $msg, 'raw' => (string) $raw, 'data' => is_array($data) ? $data : []];
    }
    return ['ok' => true, 'code' => $code, 'data' => is_array($data) ? $data : [], 'raw' => (string) $raw];
}

/** @return array{ok:bool,error?:string,display_name?:string,tested_at?:string} */
function hqGoogleMailTestConnection(PDO $pdo, ?int $companyId = null): array
{
    $cfg = hqGoogleMailConfig($pdo, $companyId);
    if (!$cfg['configured']) {
        return ['ok' => false, 'error' => 'Configurazione incompleta.'];
    }
    $was = $cfg['enabled'];
    if (!$was) {
        hqMailSetSetting($pdo, 'google_mail_enabled', '1', $companyId);
    }
    $tok = hqGoogleMailToken($pdo, true, $companyId);
    if (!$tok['ok']) {
        if (!$was) {
            hqMailSetSetting($pdo, 'google_mail_enabled', '0', $companyId);
        }
        hqMailSetSetting($pdo, 'google_mail_last_error', (string) ($tok['error'] ?? ''), $companyId);
        return $tok;
    }
    $res = hqGoogleMailApi($pdo, 'GET', 'users/me/profile', null, $companyId);
    if (!$was) {
        hqMailSetSetting($pdo, 'google_mail_enabled', '0', $companyId);
    }
    if (!$res['ok']) {
        hqMailSetSetting($pdo, 'google_mail_last_error', (string) ($res['error'] ?? ''), $companyId);
        return [
            'ok' => false,
            'error' => 'Token OK, ma il profilo casella non è leggibile: ' . ($res['error'] ?? '')
                . ' — abilita domain-wide delegation sul service account con scope Gmail e autorizza in Admin Console.',
        ];
    }
    $now = date('Y-m-d H:i:s');
    hqMailSetSetting($pdo, 'google_mail_last_ok_at', $now, $companyId);
    hqMailSetSetting($pdo, 'google_mail_last_error', '', $companyId);
    $dn = (string) (($res['data']['emailAddress'] ?? '') ?: $cfg['mail_from']);
    return ['ok' => true, 'display_name' => $dn, 'tested_at' => $now];
}

/**
 * @param list<array{path:string,name:string,mime:string}> $attachments
 * @return array{ok:bool,error?:string}
 */
function hqGoogleSendMail(
    PDO $pdo,
    string $to,
    string $subject,
    string $text,
    string $html = '',
    array $attachments = [],
    ?int $companyId = null
): array {
    $cfg = hqGoogleMailConfig($pdo, $companyId);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'error' => 'Google Workspace non attivo'];
    }
    $to = strtolower(trim($to));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Destinatario non valido'];
    }
    if ($html === '') {
        $html = '<p>' . nl2br(e($text)) . '</p>';
    }

    $boundary = 'hq_' . bin2hex(random_bytes(8));
    $from = $cfg['mail_from'];
    $headers = [
        'From: ' . $from,
        'To: ' . $to,
        'Subject: ' . hqGoogleEncodeHeader($subject),
        'MIME-Version: 1.0',
    ];

    $body = '';
    [$inlineAtt, $fileAtt] = function_exists('hqMailSplitAttachments')
        ? hqMailSplitAttachments($attachments)
        : [[], $attachments];
    $alt = 'alt_' . $boundary;
    $rel = 'rel_' . $boundary;
    $altBody = '--' . $alt . "\r\n";
    $altBody .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n" . $text . "\r\n";
    $altBody .= '--' . $alt . "\r\n";
    $altBody .= "Content-Type: text/html; charset=UTF-8\r\n\r\n" . $html . "\r\n";
    $altBody .= '--' . $alt . "--\r\n";
    if ($inlineAtt || $fileAtt) {
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
        $body .= '--' . $boundary . "\r\n";
        if ($inlineAtt) {
            $body .= 'Content-Type: multipart/related; boundary="' . $rel . "\"\r\n\r\n";
            $body .= '--' . $rel . "\r\n";
            $body .= 'Content-Type: multipart/alternative; boundary="' . $alt . "\"\r\n\r\n";
            $body .= $altBody;
            foreach ($inlineAtt as $att) {
                $part = function_exists('hqMailMimeFilePart') ? hqMailMimeFilePart($att, true) : '';
                if ($part === '') {
                    continue;
                }
                $body .= '--' . $rel . "\r\n" . $part;
            }
            $body .= '--' . $rel . "--\r\n";
        } else {
            $body .= 'Content-Type: multipart/alternative; boundary="' . $alt . "\"\r\n\r\n";
            $body .= $altBody;
        }
        foreach ($fileAtt as $att) {
            $part = function_exists('hqMailMimeFilePart') ? hqMailMimeFilePart($att, false) : '';
            if ($part === '') {
                continue;
            }
            $body .= '--' . $boundary . "\r\n" . $part;
        }
        $body .= '--' . $boundary . "--\r\n";
    } else {
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n" . $text . "\r\n";
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n\r\n" . $html . "\r\n";
        $body .= '--' . $boundary . "--\r\n";
    }

    $raw = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    $res = hqGoogleMailApi($pdo, 'POST', 'users/me/messages/send', [
        'raw' => hqGoogleBase64Url($raw),
    ], $companyId);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Invio Gmail fallito')];
    }
    return ['ok' => true];
}

function hqGoogleEncodeHeader(string $value): string
{
    if (preg_match('/^[\x20-\x7E]*$/', $value)) {
        return $value;
    }
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}
