<?php

declare(strict_types=1);

/**
 * Posta operativa Core-One (platform): dove arrivano le notifiche SaaS
 * e (opzionale) SMTP usato per inviarle.
 * Scope company_id = 0 (settings globali), mai confuso con Autenticazione aziendale del tenant.
 */

function hqPlatformNotifyEmail(PDO $pdo): string
{
    $email = strtolower(trim(accSetting($pdo, 'platform_notify_email', '')));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $email;
    }
    // Fallback env (lab / bootstrap)
    $cfg = function_exists('accMailSettings') ? accMailSettings() : [];
    $fallback = strtolower(trim((string) ($cfg['PLATFORM_NOTIFY_EMAIL'] ?? $cfg['MAIL_TEST_ADMIN_EMAIL'] ?? '')));
    if ($fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
        return $fallback;
    }
    return '';
}

function hqPlatformNotifyName(PDO $pdo): string
{
    $name = trim(accSetting($pdo, 'platform_notify_name', ''));
    return $name !== '' ? $name : 'Core-One · HostIQ';
}

/**
 * @return array{ok:bool,error?:string}
 */
function hqPlatformNotifySave(PDO $pdo, string $email, string $name = ''): array
{
    $email = strtolower(trim($email));
    $name = trim($name);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Indica un’email Core-One valida (es. support@core-one.eu).'];
    }
    accSetSetting($pdo, 'platform_notify_email', $email);
    accSetSetting($pdo, 'platform_notify_name', mb_substr($name !== '' ? $name : 'Core-One · HostIQ', 0, 120));
    return ['ok' => true];
}

function hqPlatformNotifyIsConfigured(PDO $pdo): bool
{
    return hqPlatformNotifyEmail($pdo) !== '';
}

/**
 * Invia una notifica operativa a Core-One (platform_notify_email).
 *
 * @return array{ok:bool,error?:string,to?:string}
 */
function hqPlatformNotify(
    PDO $pdo,
    string $subject,
    string $text,
    string $htmlBody = '',
    string $htmlTitle = ''
): array {
    $to = hqPlatformNotifyEmail($pdo);
    if ($to === '') {
        return ['ok' => false, 'error' => 'Email notifiche Platform non configurata (Platform → Posta Core-One).'];
    }
    if ($htmlTitle === '') {
        $htmlTitle = $subject;
    }
    if ($htmlBody === '') {
        $htmlBody = '<p>' . nl2br(e($text)) . '</p>';
    }
    $html = function_exists('accMailBrandedHtml')
        ? accMailBrandedHtml($htmlTitle, $htmlBody)
        : '<html><body>' . $htmlBody . '</body></html>';

    if (function_exists('hqMailSend') && function_exists('hqMailIsReady') && hqMailIsReady($pdo, 0)) {
        $res = hqMailSend($pdo, $to, $subject, $text, $html, [], 'platform_notify', 0);
    } elseif (function_exists('accSendMailRich')) {
        $res = accSendMailRich($to, $subject, $text, $html);
    } else {
        return ['ok' => false, 'error' => 'Nessun canale di invio attivo: configura SMTP in Platform → Posta Core-One.'];
    }
    if (empty($res['ok'])) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Invio non riuscito'), 'to' => $to];
    }
    return ['ok' => true, 'to' => $to];
}

/**
 * Prova: invia una mail di test all’indirizzo notifiche Platform.
 *
 * @return array{ok:bool,error?:string,to?:string}
 */
function hqPlatformNotifySendTest(PDO $pdo): array
{
    $to = hqPlatformNotifyEmail($pdo);
    if ($to === '') {
        return ['ok' => false, 'error' => 'Salva prima l’email notifiche.'];
    }
    if (function_exists('hqMailIsReady') && !hqMailIsReady($pdo, 0)) {
        return ['ok' => false, 'error' => 'SMTP Core-One non pronto: verifica e attiva in Platform → Posta Core-One.'];
    }
    $when = date('d/m/Y H:i');
    return hqPlatformNotify(
        $pdo,
        'HostIQ · test notifiche Platform',
        "Questa è una mail di prova inviata il {$when}.\nSe la ricevi su {$to}, le notifiche Core-One sono configurate.",
        '<p>Questa è una mail di prova inviata il <strong>' . e($when) . '</strong>.</p>'
        . '<p>Se la ricevi su <strong>' . e($to) . '</strong>, le notifiche operative Core-One sono configurate.</p>'
        . '<p class="muted">Scadenze tenant, rinnovi, richieste preventivo e alert piano arriveranno qui.</p>',
        'Test notifiche Platform'
    );
}
