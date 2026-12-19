<?php

declare(strict_types=1);

/**
 * Microsoft Entra / Graph — autenticazione azienda (client credentials).
 * Mail e calendari sale usano l'account Office 365 del cliente, non Mailgun.
 */

/** @return array{tenant_id:string,client_id:string,client_secret:string,mail_from:string,enabled:bool,last_ok_at:string,last_error:string,configured:bool} */
function hqO365Config(PDO $pdo, ?int $companyId = null): array
{
    $tenant = trim(hqMailGetSetting($pdo, 'o365_tenant_id', '', $companyId));
    $client = trim(hqMailGetSetting($pdo, 'o365_client_id', '', $companyId));
    $secret = trim(hqMailGetSetting($pdo, 'o365_client_secret', '', $companyId));
    $from = trim(hqMailGetSetting($pdo, 'o365_mail_from', '', $companyId));
    $enabled = hqMailGetSetting($pdo, 'o365_enabled', '0', $companyId) === '1';
    return [
        'tenant_id' => $tenant,
        'client_id' => $client,
        'client_secret' => $secret,
        'mail_from' => $from,
        'enabled' => $enabled,
        'last_ok_at' => trim(hqMailGetSetting($pdo, 'o365_last_ok_at', '', $companyId)),
        'last_error' => trim(hqMailGetSetting($pdo, 'o365_last_error', '', $companyId)),
        'configured' => $tenant !== '' && $client !== '' && $secret !== '' && $from !== '',
    ];
}

function hqO365Save(PDO $pdo, array $in, bool $keepSecretIfBlank = true, ?int $companyId = null): void
{
    $tenant = trim((string) ($in['tenant_id'] ?? ''));
    $client = trim((string) ($in['client_id'] ?? ''));
    $secret = (string) ($in['client_secret'] ?? '');
    $from = strtolower(trim((string) ($in['mail_from'] ?? '')));
    $enabled = !empty($in['enabled']) ? '1' : '0';

    hqMailSetSetting($pdo, 'o365_tenant_id', $tenant, $companyId);
    hqMailSetSetting($pdo, 'o365_client_id', $client, $companyId);
    if ($secret !== '' || !$keepSecretIfBlank) {
        hqMailSetSetting($pdo, 'o365_client_secret', $secret, $companyId);
    }
    hqMailSetSetting($pdo, 'o365_mail_from', $from, $companyId);
    hqMailSetSetting($pdo, 'o365_enabled', $enabled, $companyId);
}

function hqO365MaskSecret(string $secret): string
{
    $len = strlen($secret);
    if ($len <= 8) {
        return $len > 0 ? str_repeat('•', $len) : '';
    }
    return substr($secret, 0, 4) . str_repeat('•', max(8, $len - 8)) . substr($secret, -4);
}

/**
 * Token app-only (client credentials). Cache in sessione/static.
 * @return array{ok:bool,token?:string,error?:string,expires_in?:int}
 */
function hqO365Token(PDO $pdo, bool $force = false, ?int $companyId = null): array
{
    static $cache = [];
    $cid = hqMailScopeCompanyId($companyId);
    $slot = $cache[$cid] ?? null;
    if (!$force && is_array($slot) && ($slot['expires_at'] ?? 0) > time() + 60) {
        return ['ok' => true, 'token' => (string) $slot['token'], 'expires_in' => (int) ($slot['expires_at'] - time())];
    }
    $cfg = hqO365Config($pdo, $companyId);
    if (!$cfg['configured']) {
        return ['ok' => false, 'error' => 'Compila Tenant ID, Client ID, Client secret e casella mittente.'];
    }
    if (!$cfg['enabled']) {
        return ['ok' => false, 'error' => 'Integrazione Office 365 disattivata.'];
    }

    $url = 'https://login.microsoftonline.com/' . rawurlencode($cfg['tenant_id']) . '/oauth2/v2.0/token';
    $post = http_build_query([
        'client_id' => $cfg['client_id'],
        'client_secret' => $cfg['client_secret'],
        'scope' => 'https://graph.microsoft.com/.default',
        'grant_type' => 'client_credentials',
    ]);
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'error' => 'cURL non disponibile'];
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT => 25,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $err !== '') {
        return ['ok' => false, 'error' => 'Token Entra: ' . $err];
    }
    $data = json_decode((string) $body, true);
    if ($code >= 400 || !is_array($data) || empty($data['access_token'])) {
        $msg = is_array($data)
            ? (string) ($data['error_description'] ?? $data['error'] ?? 'token rifiutato')
            : 'token rifiutato';
        hqMailSetSetting($pdo, 'o365_last_error', mb_substr($msg, 0, 500), $companyId);
        return ['ok' => false, 'error' => $msg];
    }
    $expires = time() + max(60, (int) ($data['expires_in'] ?? 3600));
    $cache[$cid] = ['token' => (string) $data['access_token'], 'expires_at' => $expires];
    return ['ok' => true, 'token' => (string) $cache[$cid]['token'], 'expires_in' => $expires - time()];
}

/**
 * @param array<string,mixed>|null $json
 * @return array{ok:bool,code:int,data?:array,error?:string,raw?:string}
 */
function hqO365Graph(PDO $pdo, string $method, string $path, ?array $json = null, ?int $companyId = null): array
{
    $tok = hqO365Token($pdo, false, $companyId);
    if (!$tok['ok']) {
        return ['ok' => false, 'code' => 0, 'error' => (string) ($tok['error'] ?? 'token')];
    }
    $url = str_starts_with($path, 'https://') ? $path : ('https://graph.microsoft.com/v1.0/' . ltrim($path, '/'));
    $headers = [
        'Authorization: Bearer ' . $tok['token'],
        'Accept: application/json',
    ];
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'code' => 0, 'error' => 'cURL non disponibile'];
    }
    $opts = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($json !== null) {
        $payload = json_encode($json, JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_HTTPHEADER] = $headers;
        $opts[CURLOPT_POSTFIELDS] = $payload;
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
            ? (string) (($data['error']['message'] ?? null) ?: ($data['error']['code'] ?? 'errore Graph'))
            : substr((string) $body, 0, 200);
        return ['ok' => false, 'code' => $code, 'error' => $msg, 'raw' => (string) $body];
    }
    return ['ok' => true, 'code' => $code, 'data' => is_array($data) ? $data : []];
}

/** Verifica token + lettura casella mittente. */
function hqO365TestConnection(PDO $pdo, ?int $companyId = null): array
{
    $cfg = hqO365Config($pdo, $companyId);
    if (!$cfg['configured']) {
        return ['ok' => false, 'error' => 'Configurazione incompleta.'];
    }
    // Temporaneamente forza enabled per il test se i campi ci sono
    $was = $cfg['enabled'];
    if (!$was) {
        hqMailSetSetting($pdo, 'o365_enabled', '1', $companyId);
    }
    $tok = hqO365Token($pdo, true, $companyId);
    if (!$tok['ok']) {
        if (!$was) {
            hqMailSetSetting($pdo, 'o365_enabled', '0', $companyId);
        }
        hqMailSetSetting($pdo, 'o365_last_error', (string) ($tok['error'] ?? ''), $companyId);
        return $tok;
    }
    $mailbox = rawurlencode($cfg['mail_from']);
    $res = hqO365Graph($pdo, 'GET', 'users/' . $mailbox . '?$select=id,displayName,mail,userPrincipalName', null, $companyId);
    if (!$was) {
        hqMailSetSetting($pdo, 'o365_enabled', '0', $companyId);
    }
    if (!$res['ok']) {
        hqMailSetSetting($pdo, 'o365_last_error', (string) ($res['error'] ?? ''), $companyId);
        return [
            'ok' => false,
            'error' => 'Token OK, ma la casella mittente non è leggibile: ' . ($res['error'] ?? '')
                . ' — assegna all’app le permission Application Mail.Send e User.Read.All (o MailboxSettings.Read).',
        ];
    }
    $now = date('Y-m-d H:i:s');
    hqMailSetSetting($pdo, 'o365_last_ok_at', $now, $companyId);
    hqMailSetSetting($pdo, 'o365_last_error', '', $companyId);
    $dn = (string) (($res['data']['displayName'] ?? '') ?: ($res['data']['mail'] ?? $cfg['mail_from']));
    return ['ok' => true, 'display_name' => $dn, 'tested_at' => $now];
}

/**
 * Invio mail via Graph (account aziendale).
 * @param list<array{path:string,name:string,mime:string}> $attachments
 * @return array{ok:bool,error?:string}
 */
function hqO365SendMail(PDO $pdo, string $to, string $subject, string $text, string $html = '', array $attachments = [], ?int $companyId = null): array
{
    $cfg = hqO365Config($pdo, $companyId);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'error' => 'Office 365 non attivo'];
    }
    $to = strtolower(trim($to));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Destinatario non valido'];
    }
    if ($html === '') {
        $html = '<p>' . nl2br(e($text)) . '</p>';
    }
    $message = [
        'message' => [
            'subject' => $subject,
            'body' => [
                'contentType' => 'HTML',
                'content' => $html,
            ],
            'toRecipients' => [
                ['emailAddress' => ['address' => $to]],
            ],
        ],
        'saveToSentItems' => true,
    ];
    if ($attachments) {
        $fileAtt = [];
        foreach ($attachments as $att) {
            if (!is_file($att['path'])) {
                continue;
            }
            $bytes = file_get_contents($att['path']);
            if ($bytes === false) {
                continue;
            }
            $entry = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => (string) $att['name'],
                'contentType' => (string) ($att['mime'] ?: 'application/octet-stream'),
                'contentBytes' => base64_encode($bytes),
            ];
            // Inline CID (es. logo mail) se richiesto dal chiamante
            if (!empty($att['inline']) || !empty($att['contentId'])) {
                $cid = trim((string) ($att['contentId'] ?? $att['name'] ?? ''));
                if ($cid !== '') {
                    $entry['contentId'] = $cid;
                    $entry['isInline'] = true;
                }
            }
            $fileAtt[] = $entry;
        }
        if ($fileAtt) {
            $message['message']['attachments'] = $fileAtt;
        }
    }
    $mailbox = rawurlencode($cfg['mail_from']);
    $res = hqO365Graph($pdo, 'POST', 'users/' . $mailbox . '/sendMail', $message, $companyId);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Invio Graph fallito')];
    }
    return ['ok' => true];
}

/**
 * Elenco risorse sala da Graph (opzionale).
 * @return list<array{email:string,name:string}>
 */
function hqO365ListRoomResources(PDO $pdo): array
{
    $res = hqO365Graph($pdo, 'GET', "places/microsoft.graph.room?\$top=100");
    if (!$res['ok']) {
        // fallback: users with mailbox type room is harder; return empty with soft fail
        return [];
    }
    $out = [];
    foreach (($res['data']['value'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $email = strtolower(trim((string) ($row['emailAddress'] ?? '')));
        $name = trim((string) ($row['displayName'] ?? ''));
        if ($email === '') {
            continue;
        }
        $out[] = ['email' => $email, 'name' => $name !== '' ? $name : $email];
    }
    return $out;
}

/**
 * Crea evento sul calendario della resource mailbox sala (meeting_rooms.o365_email).
 * Soft-fail: se O365 non attivo/configurato o Graph fallisce, non lancia eccezioni.
 *
 *
 * @param array{
 *   subject:string,
 *   starts_at:string,
 *   ends_at:string,
 *   body?:string,
 *   location?:string,
 *   attendees?:list<array{email:string,name?:string}>,
 *   online_meeting?:bool
 * } $event
 * @return array{ok:bool,skipped?:bool,id?:string,join_url?:string,error?:string}
 */
function hqO365CreateRoomCalendarEvent(PDO $pdo, string $roomEmail, array $event): array
{
    $cfg = hqO365Config($pdo);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Office 365 non attivo'];
    }
    $roomEmail = strtolower(trim($roomEmail));
    if ($roomEmail === '' || !filter_var($roomEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Sala senza email calendario O365'];
    }

    $subject = trim((string) ($event['subject'] ?? ''));
    $starts = trim((string) ($event['starts_at'] ?? ''));
    $ends = trim((string) ($event['ends_at'] ?? ''));
    if ($subject === '' || $starts === '' || $ends === '') {
        return ['ok' => false, 'skipped' => true, 'error' => 'Dati evento incompleti'];
    }

    $tzName = accTimezone()->getName();
    $startDt = hqO365NormalizeGraphDateTime($starts);
    $endDt = hqO365NormalizeGraphDateTime($ends);
    if ($startDt === null || $endDt === null) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Orario evento non valido'];
    }

    $bodyText = trim((string) ($event['body'] ?? ''));
    $location = trim((string) ($event['location'] ?? ''));
    $payload = [
        'subject' => $subject,
        'body' => [
            'contentType' => 'HTML',
            'content' => $bodyText !== ''
                ? '<p>' . nl2br(e($bodyText)) . '</p>'
                : '<p>' . e($subject) . '</p>',
        ],
        'start' => [
            'dateTime' => $startDt,
            'timeZone' => $tzName,
        ],
        'end' => [
            'dateTime' => $endDt,
            'timeZone' => $tzName,
        ],
        'isReminderOn' => false,
        'allowNewTimeProposals' => false,
    ];
    if ($location !== '') {
        $payload['location'] = ['displayName' => $location];
    }

    $graphAttendees = [];
    foreach (($event['attendees'] ?? []) as $a) {
        if (!is_array($a)) {
            continue;
        }
        $email = strtolower(trim((string) ($a['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $email === $roomEmail) {
            continue;
        }
        $name = trim((string) ($a['name'] ?? ''));
        $entry = [
            'emailAddress' => ['address' => $email],
            'type' => 'required',
        ];
        if ($name !== '') {
            $entry['emailAddress']['name'] = $name;
        }
        $graphAttendees[] = $entry;
    }
    if ($graphAttendees) {
        $payload['attendees'] = $graphAttendees;
    }
    if (!empty($event['online_meeting'])) {
        $payload['isOnlineMeeting'] = true;
        $payload['onlineMeetingProvider'] = 'teamsForBusiness';
    }

    $mailbox = rawurlencode($roomEmail);
    $res = hqO365Graph($pdo, 'POST', 'users/' . $mailbox . '/calendar/events', $payload);
    if (!$res['ok'] && !empty($event['online_meeting'])) {
        unset($payload['isOnlineMeeting'], $payload['onlineMeetingProvider']);
        $res = hqO365Graph($pdo, 'POST', 'users/' . $mailbox . '/calendar/events', $payload);
    }
    if (!$res['ok']) {
        $msg = (string) ($res['error'] ?? 'Creazione evento Graph fallita');
        hqMailSetSetting($pdo, 'o365_last_error', mb_substr('Calendar: ' . $msg, 0, 500));
        return ['ok' => false, 'error' => $msg];
    }
    $id = trim((string) (($res['data']['id'] ?? '') ?: ''));
    if ($id === '') {
        return ['ok' => false, 'error' => 'Graph non ha restituito id evento'];
    }
    $join = trim((string) (($res['data']['onlineMeeting']['joinUrl'] ?? '') ?: ''));
    if ($join === '' && !empty($event['online_meeting'])) {
        $got = hqO365Graph($pdo, 'GET', 'users/' . $mailbox . '/events/' . rawurlencode($id) . '?$select=onlineMeeting');
        if (!empty($got['ok'])) {
            $join = trim((string) (($got['data']['onlineMeeting']['joinUrl'] ?? '') ?: ''));
        }
    }
    $out = ['ok' => true, 'id' => $id];
    if ($join !== '') {
        $out['join_url'] = $join;
    }
    return $out;
}

/**
 * Crea riunione Teams (onlineMeetings, poi evento calendario sull'organizzatore).
 *
 * @param array{title?:string,starts_at?:string,ends_at?:string} $meta
 * @return array{ok:bool,join_url?:string,event_id?:string,error?:string}
 */
function hqO365CreateTeamsMeeting(PDO $pdo, string $mailbox, array $meta): array
{
    $cfg = hqO365Config($pdo);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'error' => 'Office 365 non attivo'];
    }
    $mailbox = strtolower(trim($mailbox));
    if ($mailbox === '' || !filter_var($mailbox, FILTER_VALIDATE_EMAIL)) {
        $mailbox = strtolower(trim((string) $cfg['mail_from']));
    }
    if ($mailbox === '' || !filter_var($mailbox, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Nessuna casella per creare la riunione Teams'];
    }
    $starts = trim((string) ($meta['starts_at'] ?? ''));
    $ends = trim((string) ($meta['ends_at'] ?? ''));
    $title = trim((string) ($meta['title'] ?? 'Riunione'));
    $startIso = '';
    $endIso = '';
    try {
        $tz = accTimezone();
        $startIso = (new DateTimeImmutable($starts, $tz))->format('c');
        $endIso = (new DateTimeImmutable($ends, $tz))->format('c');
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Orario Teams non valido'];
    }

    $box = rawurlencode($mailbox);
    $res = hqO365Graph($pdo, 'POST', 'users/' . $box . '/onlineMeetings', [
        'subject' => $title !== '' ? $title : 'Riunione',
        'startDateTime' => $startIso,
        'endDateTime' => $endIso,
    ]);
    if (!empty($res['ok'])) {
        $join = trim((string) (($res['data']['joinUrl'] ?? '') ?: ($res['data']['joinWebUrl'] ?? '')));
        $id = trim((string) (($res['data']['id'] ?? '') ?: ''));
        if ($join !== '') {
            return ['ok' => true, 'join_url' => $join, 'event_id' => $id !== '' ? $id : null];
        }
    }

    $tzName = accTimezone()->getName();
    $startDt = hqO365NormalizeGraphDateTime($starts);
    $endDt = hqO365NormalizeGraphDateTime($ends);
    if ($startDt === null || $endDt === null) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Teams non creato')];
    }
    $res2 = hqO365Graph($pdo, 'POST', 'users/' . $box . '/calendar/events', [
        'subject' => $title !== '' ? $title : 'Riunione',
        'start' => ['dateTime' => $startDt, 'timeZone' => $tzName],
        'end' => ['dateTime' => $endDt, 'timeZone' => $tzName],
        'isOnlineMeeting' => true,
        'onlineMeetingProvider' => 'teamsForBusiness',
    ]);
    if (!empty($res2['ok'])) {
        $join = trim((string) (($res2['data']['onlineMeeting']['joinUrl'] ?? '') ?: ''));
        $id = trim((string) (($res2['data']['id'] ?? '') ?: ''));
        if ($join === '' && $id !== '') {
            $got = hqO365Graph($pdo, 'GET', 'users/' . $box . '/events/' . rawurlencode($id) . '?$select=onlineMeeting');
            if (!empty($got['ok'])) {
                $join = trim((string) (($got['data']['onlineMeeting']['joinUrl'] ?? '') ?: ''));
            }
        }
        if ($join !== '') {
            return ['ok' => true, 'join_url' => $join, 'event_id' => $id !== '' ? $id : null];
        }
        return ['ok' => true, 'event_id' => $id !== '' ? $id : null];
    }
    $err = (string) (($res2['error'] ?? '') ?: ($res['error'] ?? 'Creazione Teams fallita'));
    hqMailSetSetting($pdo, 'o365_last_error', mb_substr('Teams: ' . $err, 0, 500));
    return ['ok' => false, 'error' => $err];
}

/**
 * Elimina evento dal calendario resource mailbox. Soft-fail.
 * @return array{ok:bool,skipped?:bool,error?:string}
 */
function hqO365DeleteRoomCalendarEvent(PDO $pdo, string $roomEmail, string $eventId): array
{
    $cfg = hqO365Config($pdo);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'skipped' => true, 'error' => 'Office 365 non attivo'];
    }
    $roomEmail = strtolower(trim($roomEmail));
    $eventId = trim($eventId);
    if ($roomEmail === '' || !filter_var($roomEmail, FILTER_VALIDATE_EMAIL) || $eventId === '') {
        return ['ok' => false, 'skipped' => true, 'error' => 'Dati cancellazione incompleti'];
    }
    $mailbox = rawurlencode($roomEmail);
    $eid = rawurlencode($eventId);
    $res = hqO365Graph($pdo, 'DELETE', 'users/' . $mailbox . '/events/' . $eid);
    if (!$res['ok'] && (int) ($res['code'] ?? 0) !== 404) {
        $msg = (string) ($res['error'] ?? 'Eliminazione evento Graph fallita');
        hqMailSetSetting($pdo, 'o365_last_error', mb_substr('Calendar delete: ' . $msg, 0, 500));
        return ['ok' => false, 'error' => $msg];
    }
    return ['ok' => true];
}

/** Normalizza datetime DB / datetime-local → Graph local dateTime (senza offset). */
function hqO365NormalizeGraphDateTime(string $raw): ?string
{
    $raw = trim(str_replace('T', ' ', $raw));
    $ts = strtotime($raw);
    if ($ts === false) {
        return null;
    }
    return date('Y-m-d\TH:i:s', $ts);
}
