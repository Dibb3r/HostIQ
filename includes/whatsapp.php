<?php

declare(strict_types=1);

/**
 * WhatsApp Business Cloud API (Meta) — allerte emergenza ai presenti in sede.
 */

/**
 * @return array{
 *   phone_number_id:string,waba_id:string,access_token:string,app_secret:string,
 *   template_name:string,template_lang:string,enabled:bool,
 *   last_ok_at:string,last_error:string,configured:bool
 * }
 */
function hqWhatsAppConfig(PDO $pdo): array
{
    $phoneId = trim(accSetting($pdo, 'whatsapp_phone_number_id', ''));
    $waba = trim(accSetting($pdo, 'whatsapp_waba_id', ''));
    $token = trim(accSetting($pdo, 'whatsapp_access_token', ''));
    $secret = trim(accSetting($pdo, 'whatsapp_app_secret', ''));
    $tpl = trim(accSetting($pdo, 'whatsapp_template_name', ''));
    $lang = trim(accSetting($pdo, 'whatsapp_template_lang', 'it'));
    if ($lang === '') {
        $lang = 'it';
    }
    $enabled = accSetting($pdo, 'whatsapp_enabled', '0') === '1';
    return [
        'phone_number_id' => $phoneId,
        'waba_id' => $waba,
        'access_token' => $token,
        'app_secret' => $secret,
        'template_name' => $tpl,
        'template_lang' => $lang,
        'enabled' => $enabled,
        'last_ok_at' => trim(accSetting($pdo, 'whatsapp_last_ok_at', '')),
        'last_error' => trim(accSetting($pdo, 'whatsapp_last_error', '')),
        'configured' => $phoneId !== '' && $token !== '' && $tpl !== '',
    ];
}

function hqWhatsAppIsReady(PDO $pdo): bool
{
    $cfg = hqWhatsAppConfig($pdo);
    return $cfg['enabled'] && $cfg['configured'];
}

/**
 * @param array<string,mixed> $in
 */
function hqWhatsAppSave(PDO $pdo, array $in, bool $keepTokenIfBlank = true): void
{
    $phoneId = trim((string) ($in['phone_number_id'] ?? ''));
    $waba = trim((string) ($in['waba_id'] ?? ''));
    $token = trim((string) ($in['access_token'] ?? ''));
    $secret = trim((string) ($in['app_secret'] ?? ''));
    $tpl = trim((string) ($in['template_name'] ?? ''));
    $lang = strtolower(trim((string) ($in['template_lang'] ?? 'it')));
    if ($lang === '') {
        $lang = 'it';
    }

    accSetSetting($pdo, 'whatsapp_phone_number_id', $phoneId);
    accSetSetting($pdo, 'whatsapp_waba_id', $waba);
    if ($token !== '' || !$keepTokenIfBlank) {
        accSetSetting($pdo, 'whatsapp_access_token', $token);
    }
    if ($secret !== '' || !$keepTokenIfBlank) {
        accSetSetting($pdo, 'whatsapp_app_secret', $secret);
    }
    accSetSetting($pdo, 'whatsapp_template_name', $tpl);
    accSetSetting($pdo, 'whatsapp_template_lang', $lang);
    if (array_key_exists('enabled', $in)) {
        accSetSetting($pdo, 'whatsapp_enabled', !empty($in['enabled']) ? '1' : '0');
    }
}

function hqWhatsAppMaskToken(string $token): string
{
    $len = strlen($token);
    if ($len <= 0) {
        return '';
    }
    if ($len <= 12) {
        return str_repeat('•', min(8, $len));
    }
    return substr($token, 0, 6) . str_repeat('•', 10) . substr($token, -4);
}

/**
 * @return array{ok:bool,code:int,data?:array,error?:string,raw?:string}
 */
function hqWhatsAppApi(PDO $pdo, string $method, string $path, ?array $json = null): array
{
    $cfg = hqWhatsAppConfig($pdo);
    if ($cfg['access_token'] === '') {
        return ['ok' => false, 'code' => 0, 'error' => 'Access token WhatsApp mancante'];
    }
    $url = 'https://graph.facebook.com/v21.0/' . ltrim($path, '/');
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'code' => 0, 'error' => 'cURL non disponibile'];
    }
    $headers = [
        'Authorization: Bearer ' . $cfg['access_token'],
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
        return ['ok' => false, 'code' => $code, 'error' => 'WhatsApp API: ' . $err];
    }
    $data = json_decode((string) $raw, true);
    if ($code >= 400) {
        $msg = 'errore WhatsApp';
        if (is_array($data)) {
            $msg = (string) (($data['error']['message'] ?? null) ?: ($data['error']['error_user_msg'] ?? $msg));
        }
        return ['ok' => false, 'code' => $code, 'error' => $msg, 'raw' => (string) $raw, 'data' => is_array($data) ? $data : []];
    }
    return ['ok' => true, 'code' => $code, 'data' => is_array($data) ? $data : [], 'raw' => (string) $raw];
}

/** @return array{ok:bool,error?:string,display_name?:string,tested_at?:string} */
function hqWhatsAppTestConnection(PDO $pdo): array
{
    $cfg = hqWhatsAppConfig($pdo);
    if ($cfg['phone_number_id'] === '' || $cfg['access_token'] === '') {
        return ['ok' => false, 'error' => 'Compila Phone Number ID e Access Token.'];
    }
    $was = $cfg['enabled'];
    if (!$was) {
        accSetSetting($pdo, 'whatsapp_enabled', '1');
    }
    $res = hqWhatsAppApi($pdo, 'GET', $cfg['phone_number_id'] . '?fields=display_phone_number,verified_name,quality_rating');
    if (!$was) {
        accSetSetting($pdo, 'whatsapp_enabled', '0');
    }
    if (!$res['ok']) {
        accSetSetting($pdo, 'whatsapp_last_error', (string) ($res['error'] ?? ''));
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Test fallito')];
    }
    $now = date('Y-m-d H:i:s');
    accSetSetting($pdo, 'whatsapp_last_ok_at', $now);
    accSetSetting($pdo, 'whatsapp_last_error', '');
    $dn = (string) (($res['data']['verified_name'] ?? '') ?: ($res['data']['display_phone_number'] ?? 'WhatsApp'));
    $phone = (string) ($res['data']['display_phone_number'] ?? '');
    if ($phone !== '') {
        $dn .= ' · ' . $phone;
    }
    return ['ok' => true, 'display_name' => $dn, 'tested_at' => $now];
}

/**
 * Normalizza telefono verso cifre E.164 senza + (API Meta: "3933…").
 * Default IT (+39) se numero locale 9–10 cifre che inizia per 3.
 */
function hqWhatsAppNormalizePhone(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '00')) {
        $digits = substr($digits, 2);
    }
    // già internazionale IT
    if (str_starts_with($digits, '39') && strlen($digits) >= 11 && strlen($digits) <= 13) {
        return $digits;
    }
    // cellulare IT senza prefisso
    if (str_starts_with($digits, '3') && strlen($digits) >= 9 && strlen($digits) <= 10) {
        return '39' . $digits;
    }
    // altro internazionale già con country code
    if (strlen($digits) >= 10 && strlen($digits) <= 15) {
        return $digits;
    }
    return '';
}

/**
 * Invia template emergenza: header immagine (opz.) + body {{1}} messaggio, {{2}} punto raccolta.
 *
 * @return array{ok:bool,error?:string,message_id?:string}
 */
function hqWhatsAppSendEmergencyTemplate(
    PDO $pdo,
    string $toPhone,
    string $alertMessage,
    string $assemblyPoint,
    string $imageUrl = ''
): array {
    $cfg = hqWhatsAppConfig($pdo);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'error' => 'WhatsApp non attivo o incompleto'];
    }
    $to = hqWhatsAppNormalizePhone($toPhone);
    if ($to === '') {
        return ['ok' => false, 'error' => 'Numero non valido'];
    }

    $alertMessage = trim($alertMessage);
    if ($alertMessage === '') {
        $alertMessage = 'ALLERTA EMERGENZA — raggiungi immediatamente il punto di raccolta.';
    }
    $assemblyPoint = trim($assemblyPoint);
    if ($assemblyPoint === '') {
        $assemblyPoint = 'Punto di raccolta: vedi mappa allegata / indicazioni in sede.';
    }
    // WhatsApp body params: max 1024, no newline in some templates — keep single line-ish
    $alertMessage = mb_substr(preg_replace("/\s+/u", ' ', $alertMessage) ?? $alertMessage, 0, 900);
    $assemblyPoint = mb_substr(preg_replace("/\s+/u", ' ', $assemblyPoint) ?? $assemblyPoint, 0, 900);

    $components = [];
    if ($imageUrl !== '') {
        $components[] = [
            'type' => 'header',
            'parameters' => [
                [
                    'type' => 'image',
                    'image' => ['link' => $imageUrl],
                ],
            ],
        ];
    }
    $components[] = [
        'type' => 'body',
        'parameters' => [
            ['type' => 'text', 'text' => $alertMessage],
            ['type' => 'text', 'text' => $assemblyPoint],
        ],
    ];

    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => $to,
        'type' => 'template',
        'template' => [
            'name' => $cfg['template_name'],
            'language' => ['code' => $cfg['template_lang']],
            'components' => $components,
        ],
    ];

    $res = hqWhatsAppApi($pdo, 'POST', $cfg['phone_number_id'] . '/messages', $payload);
    if (!$res['ok']) {
        accSetSetting($pdo, 'whatsapp_last_error', mb_substr((string) ($res['error'] ?? ''), 0, 500));
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Invio WhatsApp fallito')];
    }
    $mid = '';
    if (!empty($res['data']['messages'][0]['id'])) {
        $mid = (string) $res['data']['messages'][0]['id'];
    }
    accSetSetting($pdo, 'whatsapp_last_ok_at', date('Y-m-d H:i:s'));
    accSetSetting($pdo, 'whatsapp_last_error', '');
    return ['ok' => true, 'message_id' => $mid];
}

/**
 * Avviso referente/host all’ingresso ospite (stesso template Meta a 2 body params).
 * {{1}} = messaggio ospite, {{2}} = dove / contesto.
 *
 * @return array{ok:bool,error?:string,message_id?:string}
 */
function hqWhatsAppSendHostAlert(
    PDO $pdo,
    string $toPhone,
    string $guestLine,
    string $placeLine
): array {
    $cfg = hqWhatsAppConfig($pdo);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'error' => 'WhatsApp non attivo o incompleto'];
    }
    $to = hqWhatsAppNormalizePhone($toPhone);
    if ($to === '') {
        return ['ok' => false, 'error' => 'Numero non valido'];
    }
    $guestLine = trim($guestLine);
    if ($guestLine === '') {
        $guestLine = 'Un ospite è arrivato in reception.';
    }
    $placeLine = trim($placeLine);
    if ($placeLine === '') {
        $placeLine = 'Vai in reception a prenderlo.';
    }
    $guestLine = mb_substr(preg_replace("/\s+/u", ' ', $guestLine) ?? $guestLine, 0, 900);
    $placeLine = mb_substr(preg_replace("/\s+/u", ' ', $placeLine) ?? $placeLine, 0, 900);

    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => $to,
        'type' => 'template',
        'template' => [
            'name' => $cfg['template_name'],
            'language' => ['code' => $cfg['template_lang']],
            'components' => [
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $guestLine],
                        ['type' => 'text', 'text' => $placeLine],
                    ],
                ],
            ],
        ],
    ];

    $res = hqWhatsAppApi($pdo, 'POST', $cfg['phone_number_id'] . '/messages', $payload);
    if (!$res['ok']) {
        accSetSetting($pdo, 'whatsapp_last_error', mb_substr((string) ($res['error'] ?? ''), 0, 500));
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Invio WhatsApp fallito')];
    }
    $mid = '';
    if (!empty($res['data']['messages'][0]['id'])) {
        $mid = (string) $res['data']['messages'][0]['id'];
    }
    accSetSetting($pdo, 'whatsapp_last_ok_at', date('Y-m-d H:i:s'));
    return ['ok' => true, 'message_id' => $mid];
}
