<?php

declare(strict_types=1);

/** @return array<string,string> */
function accMailSettings(): array
{
    $cfg = accoglienzaIsolatedConfig();
    if (trim((string) ($cfg['MAILGUN_API_KEY'] ?? '')) !== '') {
        return $cfg;
    }
    $file = dirname(__DIR__, 2) . '/PrascoSD/config.local.php';
    if (!is_file($file)) {
        return $cfg;
    }
    $borrow = static function (string $path): array {
        $APP_CONFIG = [];
        require $path;
        return isset($APP_CONFIG) && is_array($APP_CONFIG) ? $APP_CONFIG : [];
    };
    $sd = $borrow($file);
    foreach (['MAILGUN_API_KEY', 'MAILGUN_DOMAIN', 'MAIL_TEST_MODE', 'MAIL_TEST_ADMIN_EMAIL'] as $key) {
        if (trim((string) ($cfg[$key] ?? '')) === '' && trim((string) ($sd[$key] ?? '')) !== '') {
            $cfg[$key] = (string) $sd[$key];
        }
    }
    return $cfg;
}

/**
 * @param list<array{path:string,name:string,mime:string}> $attachments
 * @return array{ok:bool,error?:string}
 */
function accSendMail(string $to, string $subject, string $text, string $html = '', array $attachments = []): array
{
    $to = strtolower(trim($to));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Destinatario non valido'];
    }
    $cfg = accMailSettings();
    $intended = $to;
    if (($cfg['MAIL_TEST_MODE'] ?? '') === '1') {
        $test = trim((string) ($cfg['MAIL_TEST_ADMIN_EMAIL'] ?? ''));
        if ($test !== '' && filter_var($test, FILTER_VALIDATE_EMAIL)) {
            $to = $test;
            $subject = '[TEST → ' . $intended . '] ' . $subject;
        }
    }
    $apiKey = trim((string) ($cfg['MAILGUN_API_KEY'] ?? ''));
    $domain = trim((string) ($cfg['MAILGUN_DOMAIN'] ?? ''));
    if ($apiKey === '' || $domain === '') {
        return ['ok' => false, 'error' => 'Posta non configurata'];
    }
    $from = trim((string) ($cfg['MAIL_FROM'] ?? ''));
    if ($from === '') {
        $from = (function_exists('accProductName') ? accProductName() : 'HostIQ') . ' <support@' . $domain . '>';
    }
    if ($html === '') {
        $html = '<p>' . nl2br(e($text)) . '</p>';
    }
    $post = [
        'from' => $from,
        'to' => $to,
        'subject' => $subject,
        'text' => $text,
        'html' => $html,
    ];
    foreach ($attachments as $i => $att) {
        if (!is_file($att['path'])) {
            continue;
        }
        $post['attachment[' . $i . ']'] = new CURLFile($att['path'], $att['mime'], $att['name']);
    }
    $ch = curl_init('https://api.eu.mailgun.net/v3/' . $domain . '/messages');
    if ($ch === false) {
        return ['ok' => false, 'error' => 'Invio non disponibile'];
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post,
        CURLOPT_USERPWD => 'api:' . $apiKey,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300) {
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => 'Invio non riuscito (' . $code . ') ' . substr((string) $body, 0, 180)];
}
