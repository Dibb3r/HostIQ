<?php

declare(strict_types=1);

/**
 * Google Calendar sale + Meet. Token separato da Gmail: se Calendar non è
 * autorizzato in domain-wide delegation, la posta resta funzionante.
 */

/**
 * @return array{ok:bool,token?:string,error?:string}
 */
function hqGoogleCalendarToken(PDO $pdo, string $impersonate, bool $force = false, ?int $companyId = null): array
{
    static $cache = [];
    $cfg = hqGoogleMailConfig($pdo, $companyId);
    if (!$cfg['configured']) {
        return ['ok' => false, 'error' => 'Google Workspace non configurato.'];
    }
    if (!$cfg['enabled']) {
        return ['ok' => false, 'error' => 'Integrazione Google Workspace disattivata.'];
    }
    $impersonate = strtolower(trim($impersonate));
    if ($impersonate === '' || !filter_var($impersonate, FILTER_VALIDATE_EMAIL)) {
        $impersonate = strtolower(trim((string) $cfg['mail_from']));
    }
    if ($impersonate === '' || !filter_var($impersonate, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Nessun utente Google da impersonare per il calendario.'];
    }
    if (!function_exists('openssl_sign') || !function_exists('hqGoogleBase64Url')) {
        return ['ok' => false, 'error' => 'OpenSSL / helper Google non disponibili.'];
    }

    $cid = hqMailScopeCompanyId($companyId);
    $slotKey = $cid . '|' . $impersonate;
    $slot = $cache[$slotKey] ?? null;
    if (!$force && is_array($slot) && ($slot['expires_at'] ?? 0) > time() + 60) {
        return ['ok' => true, 'token' => (string) $slot['token']];
    }

    $now = time();
    $header = hqGoogleBase64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES) ?: '{}');
    $claims = hqGoogleBase64Url(json_encode([
        'iss' => $cfg['client_email'],
        'sub' => $impersonate,
        'scope' => 'https://www.googleapis.com/auth/calendar',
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
        return ['ok' => false, 'error' => 'Token Google Calendar: ' . $err];
    }
    $data = json_decode((string) $body, true);
    if ($code >= 400 || !is_array($data) || empty($data['access_token'])) {
        $msg = is_array($data)
            ? (string) ($data['error_description'] ?? $data['error'] ?? 'token Calendar rifiutato')
            : 'token Calendar rifiutato';
        hqMailSetSetting($pdo, 'google_mail_last_error', mb_substr('Calendar: ' . $msg, 0, 500), $companyId);
        return ['ok' => false, 'error' => $msg];
    }
    $cache[$slotKey] = [
        'token' => (string) $data['access_token'],
        'expires_at' => time() + max(60, (int) ($data['expires_in'] ?? 3600)),
    ];
    return ['ok' => true, 'token' => (string) $data['access_token']];
}

/**
 * @param array<string,mixed>|null $json
 * @return array{ok:bool,code:int,data?:array,error?:string}
 */
function hqGoogleCalendarApi(
    PDO $pdo,
    string $method,
    string $path,
    ?array $json,
    string $impersonate,
    ?int $companyId = null
): array {
    $tok = hqGoogleCalendarToken($pdo, $impersonate, false, $companyId);
    if (!$tok['ok']) {
        return ['ok' => false, 'code' => 0, 'error' => (string) ($tok['error'] ?? 'token')];
    }
    $url = 'https://www.googleapis.com/calendar/v3/' . ltrim($path, '/');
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
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 25,
    ];
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_HTTPHEADER] = $headers;
        $opts[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $err !== '') {
        return ['ok' => false, 'code' => $code, 'error' => $err];
    }
    $data = json_decode((string) $body, true);
    if ($code >= 400) {
        $msg = is_array($data)
            ? (string) (($data['error']['message'] ?? '') ?: ($data['error_description'] ?? 'Calendar API errore'))
            : 'Calendar API errore';
        return ['ok' => false, 'code' => $code, 'error' => $msg, 'data' => is_array($data) ? $data : []];
    }
    return ['ok' => true, 'code' => $code, 'data' => is_array($data) ? $data : []];
}

function hqGoogleMeetUrlFromEvent(array $event): string
{
    $hangout = trim((string) ($event['hangoutLink'] ?? ''));
    if ($hangout !== '') {
        return $hangout;
    }
    foreach (($event['conferenceData']['entryPoints'] ?? []) as $ep) {
        if (!is_array($ep)) {
            continue;
        }
        if (($ep['entryPointType'] ?? '') === 'video') {
            $uri = trim((string) ($ep['uri'] ?? ''));
            if ($uri !== '') {
                return $uri;
            }
        }
    }
    return '';
}

/**
 * @param array{
 *   subject:string,starts_at:string,ends_at:string,body?:string,location?:string,
 *   attendees?:list<array{email:string,name?:string}>,
 *   online_meeting?:bool,calendar_id?:string,impersonate?:string,room_email?:string
 * } $event
 * @return array{ok:bool,skipped?:bool,id?:string,join_url?:string,calendar_id?:string,error?:string}
 */
function hqGoogleCreateRoomCalendarEvent(PDO $pdo, array $event): array
{
    $cfg = hqGoogleMailConfig($pdo);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Google Workspace non attivo'];
    }
    $subject = trim((string) ($event['subject'] ?? ''));
    $starts = trim((string) ($event['starts_at'] ?? ''));
    $ends = trim((string) ($event['ends_at'] ?? ''));
    if ($subject === '' || $starts === '' || $ends === '') {
        return ['ok' => false, 'skipped' => true, 'error' => 'Dati evento incompleti'];
    }
    $impersonate = strtolower(trim((string) ($event['impersonate'] ?? '')));
    if ($impersonate === '' || !filter_var($impersonate, FILTER_VALIDATE_EMAIL)) {
        $impersonate = strtolower(trim((string) $cfg['mail_from']));
    }
    $calendarId = strtolower(trim((string) ($event['calendar_id'] ?? '')));
    if ($calendarId === '') {
        $calendarId = 'primary';
    }
    $roomEmail = strtolower(trim((string) ($event['room_email'] ?? '')));

    try {
        $tz = accTimezone();
        $startIso = (new DateTimeImmutable($starts, $tz))->format('c');
        $endIso = (new DateTimeImmutable($ends, $tz))->format('c');
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Orario evento non valido'];
    }

    $payload = [
        'summary' => $subject,
        'description' => trim((string) ($event['body'] ?? '')),
        'location' => trim((string) ($event['location'] ?? '')),
        'start' => ['dateTime' => $startIso, 'timeZone' => $tz->getName()],
        'end' => ['dateTime' => $endIso, 'timeZone' => $tz->getName()],
        'attendees' => [],
    ];
    $seen = [];
    foreach (($event['attendees'] ?? []) as $a) {
        if (!is_array($a)) {
            continue;
        }
        $email = strtolower(trim((string) ($a['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
            continue;
        }
        $seen[$email] = true;
        $row = ['email' => $email];
        $name = trim((string) ($a['name'] ?? ''));
        if ($name !== '') {
            $row['displayName'] = $name;
        }
        $payload['attendees'][] = $row;
    }
    if ($roomEmail !== '' && filter_var($roomEmail, FILTER_VALIDATE_EMAIL) && $calendarId !== $roomEmail && !isset($seen[$roomEmail])) {
        $payload['attendees'][] = ['email' => $roomEmail, 'resource' => true];
    }
    $wantMeet = !empty($event['online_meeting']);
    if ($wantMeet) {
        $payload['conferenceData'] = [
            'createRequest' => [
                'requestId' => bin2hex(random_bytes(8)),
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ],
        ];
    }

    $qs = 'sendUpdates=all';
    if ($wantMeet) {
        $qs .= '&conferenceDataVersion=1';
    }
    $path = 'calendars/' . rawurlencode($calendarId) . '/events?' . $qs;
    $res = hqGoogleCalendarApi($pdo, 'POST', $path, $payload, $impersonate);
    if (!$res['ok'] && $calendarId !== 'primary') {
        $path = 'calendars/primary/events?' . $qs;
        $res = hqGoogleCalendarApi($pdo, 'POST', $path, $payload, $impersonate);
        $calendarId = 'primary';
    }
    if (!$res['ok'] && $impersonate !== strtolower(trim((string) $cfg['mail_from']))) {
        $impersonate = strtolower(trim((string) $cfg['mail_from']));
        $path = 'calendars/' . rawurlencode($calendarId === 'primary' ? 'primary' : $calendarId) . '/events?' . $qs;
        $res = hqGoogleCalendarApi($pdo, 'POST', $path, $payload, $impersonate);
        if (!$res['ok']) {
            $res = hqGoogleCalendarApi($pdo, 'POST', 'calendars/primary/events?' . $qs, $payload, $impersonate);
            $calendarId = 'primary';
        }
    }
    if (!$res['ok']) {
        $msg = (string) ($res['error'] ?? 'Creazione evento Google fallita');
        hqMailSetSetting($pdo, 'google_mail_last_error', mb_substr('Calendar: ' . $msg, 0, 500));
        return ['ok' => false, 'error' => $msg];
    }
    $id = trim((string) (($res['data']['id'] ?? '') ?: ''));
    if ($id === '') {
        return ['ok' => false, 'error' => 'Google non ha restituito id evento'];
    }
    $join = hqGoogleMeetUrlFromEvent($res['data'] ?? []);
    if ($join === '' && $wantMeet) {
        $got = hqGoogleCalendarApi(
            $pdo,
            'GET',
            'calendars/' . rawurlencode($calendarId) . '/events/' . rawurlencode($id) . '?conferenceDataVersion=1',
            null,
            $impersonate
        );
        if (!empty($got['ok'])) {
            $join = hqGoogleMeetUrlFromEvent($got['data'] ?? []);
        }
    }
    $out = ['ok' => true, 'id' => $id, 'calendar_id' => $calendarId];
    if ($join !== '') {
        $out['join_url'] = $join;
    }
    return $out;
}

/**
 * @return array{ok:bool,skipped?:bool,error?:string}
 */
function hqGoogleDeleteRoomCalendarEvent(PDO $pdo, string $calendarId, string $eventId, string $impersonate): array
{
    $cfg = hqGoogleMailConfig($pdo);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Google Workspace non attivo'];
    }
    $calendarId = trim($calendarId) !== '' ? trim($calendarId) : 'primary';
    $eventId = trim($eventId);
    if ($eventId === '') {
        return ['ok' => false, 'skipped' => true, 'error' => 'Evento Google mancante'];
    }
    $res = hqGoogleCalendarApi(
        $pdo,
        'DELETE',
        'calendars/' . rawurlencode($calendarId) . '/events/' . rawurlencode($eventId) . '?sendUpdates=all',
        null,
        $impersonate
    );
    if (!$res['ok'] && (int) ($res['code'] ?? 0) !== 404 && (int) ($res['code'] ?? 0) !== 410) {
        if ($calendarId !== 'primary') {
            $res = hqGoogleCalendarApi(
                $pdo,
                'DELETE',
                'calendars/primary/events/' . rawurlencode($eventId) . '?sendUpdates=all',
                null,
                $impersonate !== '' ? $impersonate : (string) $cfg['mail_from']
            );
        }
    }
    if (!$res['ok'] && (int) ($res['code'] ?? 0) !== 404 && (int) ($res['code'] ?? 0) !== 410) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Cancellazione Google fallita')];
    }
    return ['ok' => true];
}
