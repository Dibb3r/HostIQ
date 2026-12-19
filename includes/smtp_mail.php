<?php

declare(strict_types=1);

/**
 * SMTP generico (hosting, relay, Google/Microsoft via SMTP app password, ecc.).
 */

/**
 * @return array{
 *   host:string,port:int,encryption:string,username:string,password:string,
 *   mail_from:string,mail_from_name:string,enabled:bool,
 *   last_ok_at:string,last_error:string,configured:bool
 * }
 */
function hqSmtpMailConfig(PDO $pdo, ?int $companyId = null): array
{
    $host = trim(hqMailGetSetting($pdo, 'smtp_mail_host', '', $companyId));
    $port = (int) hqMailGetSetting($pdo, 'smtp_mail_port', '587', $companyId);
    if ($port <= 0) {
        $port = 587;
    }
    $enc = strtolower(trim(hqMailGetSetting($pdo, 'smtp_mail_encryption', 'tls', $companyId)));
    if (!in_array($enc, ['none', 'tls', 'ssl'], true)) {
        $enc = 'tls';
    }
    $user = trim(hqMailGetSetting($pdo, 'smtp_mail_username', '', $companyId));
    $pass = (string) hqMailGetSetting($pdo, 'smtp_mail_password', '', $companyId);
    $from = trim(hqMailGetSetting($pdo, 'smtp_mail_from', '', $companyId));
    $fromName = trim(hqMailGetSetting($pdo, 'smtp_mail_from_name', '', $companyId));
    $enabled = hqMailGetSetting($pdo, 'smtp_mail_enabled', '0', $companyId) === '1';
    return [
        'host' => $host,
        'port' => $port,
        'encryption' => $enc,
        'username' => $user,
        'password' => $pass,
        'mail_from' => $from,
        'mail_from_name' => $fromName,
        'enabled' => $enabled,
        'last_ok_at' => trim(hqMailGetSetting($pdo, 'smtp_mail_last_ok_at', '', $companyId)),
        'last_error' => trim(hqMailGetSetting($pdo, 'smtp_mail_last_error', '', $companyId)),
        'configured' => $host !== '' && $from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL) !== false,
    ];
}

/**
 * @param array<string,mixed> $in
 */
function hqSmtpMailSave(PDO $pdo, array $in, bool $keepPasswordIfBlank = true, ?int $companyId = null): void
{
    $host = trim((string) ($in['host'] ?? ''));
    $port = (int) ($in['port'] ?? 587);
    if ($port <= 0) {
        $port = 587;
    }
    $enc = strtolower(trim((string) ($in['encryption'] ?? 'tls')));
    if (!in_array($enc, ['none', 'tls', 'ssl'], true)) {
        $enc = 'tls';
    }
    $user = trim((string) ($in['username'] ?? ''));
    $pass = (string) ($in['password'] ?? '');
    $from = strtolower(trim((string) ($in['mail_from'] ?? '')));
    $fromName = trim((string) ($in['mail_from_name'] ?? ''));

    hqMailSetSetting($pdo, 'smtp_mail_host', $host, $companyId);
    hqMailSetSetting($pdo, 'smtp_mail_port', (string) $port, $companyId);
    hqMailSetSetting($pdo, 'smtp_mail_encryption', $enc, $companyId);
    hqMailSetSetting($pdo, 'smtp_mail_username', $user, $companyId);
    if ($pass !== '' || !$keepPasswordIfBlank) {
        hqMailSetSetting($pdo, 'smtp_mail_password', $pass, $companyId);
    }
    hqMailSetSetting($pdo, 'smtp_mail_from', $from, $companyId);
    hqMailSetSetting($pdo, 'smtp_mail_from_name', $fromName, $companyId);
    if (!empty($in['enabled'])) {
        hqMailSetSetting($pdo, 'smtp_mail_enabled', '1', $companyId);
    }
}

function hqSmtpMaskPassword(string $password): string
{
    $len = strlen($password);
    if ($len <= 0) {
        return '';
    }
    if ($len <= 4) {
        return str_repeat('•', $len);
    }
    return str_repeat('•', max(6, $len - 2)) . substr($password, -2);
}

/**
 * @return array{ok:bool,error?:string,display_name?:string,tested_at?:string}
 */
function hqSmtpMailTestConnection(PDO $pdo, ?int $companyId = null): array
{
    $cfg = hqSmtpMailConfig($pdo, $companyId);
    if (!$cfg['configured']) {
        return ['ok' => false, 'error' => 'Configurazione incompleta (host e mittente obbligatori).'];
    }
    $was = $cfg['enabled'];
    if (!$was) {
        hqMailSetSetting($pdo, 'smtp_mail_enabled', '1', $companyId);
    }
    $res = hqSmtpDialog($pdo, null, $companyId);
    if (!$was) {
        hqMailSetSetting($pdo, 'smtp_mail_enabled', '0', $companyId);
    }
    if (!$res['ok']) {
        hqMailSetSetting($pdo, 'smtp_mail_last_error', (string) ($res['error'] ?? ''), $companyId);
        return $res;
    }
    $now = date('Y-m-d H:i:s');
    hqMailSetSetting($pdo, 'smtp_mail_last_ok_at', $now, $companyId);
    hqMailSetSetting($pdo, 'smtp_mail_last_error', '', $companyId);
    return [
        'ok' => true,
        'display_name' => $cfg['host'] . ':' . $cfg['port'] . ' · ' . $cfg['mail_from'],
        'tested_at' => $now,
    ];
}

/**
 * @param list<array{path:string,name:string,mime:string}> $attachments
 * @return array{ok:bool,error?:string}
 */
function hqSmtpSendMail(
    PDO $pdo,
    string $to,
    string $subject,
    string $text,
    string $html = '',
    array $attachments = [],
    ?int $companyId = null
): array {
    $cfg = hqSmtpMailConfig($pdo, $companyId);
    if (!$cfg['enabled'] || !$cfg['configured']) {
        return ['ok' => false, 'error' => 'SMTP non attivo'];
    }
    $to = strtolower(trim($to));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Destinatario non valido'];
    }
    if ($html === '') {
        $html = '<p>' . nl2br(e($text)) . '</p>';
    }

    $boundary = 'hq_' . bin2hex(random_bytes(8));
    $fromHeader = $cfg['mail_from_name'] !== ''
        ? hqSmtpEncodeHeader($cfg['mail_from_name']) . ' <' . $cfg['mail_from'] . '>'
        : $cfg['mail_from'];

    $headers = [
        'From: ' . $fromHeader,
        'To: ' . $to,
        'Subject: ' . hqSmtpEncodeHeader($subject),
        'MIME-Version: 1.0',
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@hostiq.local>',
    ];

    $body = '';
    [$inlineAtt, $fileAtt] = function_exists('hqMailSplitAttachments')
        ? hqMailSplitAttachments($attachments)
        : [[], $attachments];
    $alt = 'alt_' . $boundary;
    $rel = 'rel_' . $boundary;
    $altBody = '--' . $alt . "\r\n";
    $altBody .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text . "\r\n";
    $altBody .= '--' . $alt . "\r\n";
    $altBody .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $html . "\r\n";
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
        $body .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text . "\r\n";
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $html . "\r\n";
        $body .= '--' . $boundary . "--\r\n";
    }

    $raw = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    return hqSmtpDialog($pdo, [
        'to' => $to,
        'from' => $cfg['mail_from'],
        'data' => $raw,
    ], $companyId);
}

function hqSmtpEncodeHeader(string $value): string
{
    if (preg_match('/^[\x20-\x7E]*$/', $value)) {
        return $value;
    }
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

/**
 * Connessione SMTP: se $send è null fa solo EHLO(+AUTH), altrimenti MAIL/RCPT/DATA.
 *
 * @param array{to:string,from:string,data:string}|null $send
 * @return array{ok:bool,error?:string}
 */
function hqSmtpDialog(PDO $pdo, ?array $send, ?int $companyId = null): array
{
    $cfg = hqSmtpMailConfig($pdo, $companyId);
    if (!$cfg['configured']) {
        return ['ok' => false, 'error' => 'SMTP incompleto'];
    }
    if (!$cfg['enabled']) {
        return ['ok' => false, 'error' => 'SMTP disattivato'];
    }

    $remote = $cfg['encryption'] === 'ssl'
        ? 'ssl://' . $cfg['host'] . ':' . $cfg['port']
        : 'tcp://' . $cfg['host'] . ':' . $cfg['port'];

    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
    if ($fp === false) {
        return ['ok' => false, 'error' => 'Connessione SMTP fallita: ' . ($errstr !== '' ? $errstr : (string) $errno)];
    }
    stream_set_timeout($fp, 20);

    $read = static function () use ($fp): array {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($data, 0, 3);
        return ['code' => $code, 'text' => trim($data)];
    };
    $write = static function (string $cmd) use ($fp): void {
        fwrite($fp, $cmd . "\r\n");
    };

    try {
        $banner = $read();
        if ($banner['code'] !== 220) {
            fclose($fp);
            return ['ok' => false, 'error' => 'Banner SMTP: ' . $banner['text']];
        }

        $ehloHost = 'hostiq.local';
        $write('EHLO ' . $ehloHost);
        $ehlo = $read();
        if ($ehlo['code'] !== 250) {
            $write('HELO ' . $ehloHost);
            $ehlo = $read();
            if ($ehlo['code'] !== 250) {
                fclose($fp);
                return ['ok' => false, 'error' => 'EHLO/HELO fallito: ' . $ehlo['text']];
            }
        }

        if ($cfg['encryption'] === 'tls') {
            $write('STARTTLS');
            $tls = $read();
            if ($tls['code'] !== 220) {
                fclose($fp);
                return ['ok' => false, 'error' => 'STARTTLS rifiutato: ' . $tls['text']];
            }
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                return ['ok' => false, 'error' => 'Handshake TLS fallito'];
            }
            $write('EHLO ' . $ehloHost);
            $ehlo = $read();
            if ($ehlo['code'] !== 250) {
                fclose($fp);
                return ['ok' => false, 'error' => 'EHLO post-TLS fallito: ' . $ehlo['text']];
            }
        }

        if ($cfg['username'] !== '') {
            $write('AUTH LOGIN');
            $auth = $read();
            if ($auth['code'] !== 334) {
                fclose($fp);
                return ['ok' => false, 'error' => 'AUTH LOGIN non accettato: ' . $auth['text']];
            }
            $write(base64_encode($cfg['username']));
            $auth = $read();
            if ($auth['code'] !== 334) {
                fclose($fp);
                return ['ok' => false, 'error' => 'Username SMTP rifiutato'];
            }
            $write(base64_encode($cfg['password']));
            $auth = $read();
            if ($auth['code'] !== 235) {
                fclose($fp);
                return ['ok' => false, 'error' => 'Autenticazione SMTP fallita: ' . $auth['text']];
            }
        }

        if ($send === null) {
            $write('QUIT');
            fclose($fp);
            return ['ok' => true];
        }

        $write('MAIL FROM:<' . $send['from'] . '>');
        $mailFrom = $read();
        if ($mailFrom['code'] !== 250) {
            fclose($fp);
            return ['ok' => false, 'error' => 'MAIL FROM: ' . $mailFrom['text']];
        }
        $write('RCPT TO:<' . $send['to'] . '>');
        $rcpt = $read();
        if ($rcpt['code'] !== 250 && $rcpt['code'] !== 251) {
            fclose($fp);
            return ['ok' => false, 'error' => 'RCPT TO: ' . $rcpt['text']];
        }
        $write('DATA');
        $data = $read();
        if ($data['code'] !== 354) {
            fclose($fp);
            return ['ok' => false, 'error' => 'DATA: ' . $data['text']];
        }
        // Dot-stuffing
        $payload = preg_replace('/^\./m', '..', $send['data']) ?? $send['data'];
        fwrite($fp, $payload . "\r\n.\r\n");
        $done = $read();
        if ($done['code'] !== 250) {
            fclose($fp);
            return ['ok' => false, 'error' => 'Invio DATA: ' . $done['text']];
        }
        $write('QUIT');
        fclose($fp);
        return ['ok' => true];
    } catch (Throwable $e) {
        if (is_resource($fp)) {
            fclose($fp);
        }
        return ['ok' => false, 'error' => 'SMTP: ' . $e->getMessage()];
    }
}
