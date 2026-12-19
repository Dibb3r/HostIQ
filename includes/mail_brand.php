<?php

declare(strict_types=1);

function accMailLogoPath(?PDO $pdo = null, ?int $companyId = null): string
{
    $client = accCompanyLogoPath($pdo, $companyId);
    if ($client !== '') {
        return $client;
    }
    return accProductLogoPath();
}

/**
 * HTML email HostIQ — brand cliente + logo (URL pubblico: Graph/Gmail/SMTP non usano CID Mailgun).
 *
 * @param list<array{label:string,value:string}> $details
 */
function accMailBrandedHtml(
    string $heading,
    string $introHtml,
    array $details = [],
    string $footerNote = '',
    bool $withLogoCid = true,
    ?int $companyId = null
): string {
    $theme = accBrandTheme();
    $green = $theme['primary'];
    $gray = $theme['secondary'];
    $company = 'Cliente';
    $product = accProductName();
    $pdo = null;
    try {
        if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            $pdo = $GLOBALS['pdo'];
            $theme = accBrandTheme($pdo);
            $green = $theme['primary'];
            $gray = $theme['secondary'];
            if ($companyId !== null && $companyId > 0 && function_exists('hqCompanyById')) {
                $co = hqCompanyById($pdo, $companyId);
                $company = trim((string) ($co['name'] ?? '')) !== ''
                    ? (string) $co['name']
                    : $company;
            } else {
                $company = accCompany($pdo);
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    $rows = '';
    foreach ($details as $row) {
        $label = trim((string) ($row['label'] ?? ''));
        $value = trim((string) ($row['value'] ?? ''));
        if ($label === '' || $value === '') {
            continue;
        }
        $rows .= '<tr>'
            . '<td style="padding:10px 0;border-bottom:1px solid #e8ece9;color:' . $gray . ';font-size:13px;width:38%;vertical-align:top">'
            . e($label) . '</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #e8ece9;color:#1a1f1c;font-size:14px;font-weight:600;vertical-align:top">'
            . e($value) . '</td>'
            . '</tr>';
    }

    $logoBlock = '';
    if ($withLogoCid) {
        // Preferisci URL https pubblico (funziona con Microsoft/Google/SMTP).
        $logoUrl = function_exists('accMailLogoPublicUrl')
            ? accMailLogoPublicUrl($pdo, $companyId)
            : '';
        if ($logoUrl !== '') {
            $logoBlock = '<img src="' . e($logoUrl) . '" alt="' . e($company) . '" width="160" '
                . 'style="display:block;max-width:160px;height:auto;border:0;margin:0 0 18px">';
        } else {
            // Fallback CID (solo se un day si usa Mailgun con inline).
            $logoPath = accMailLogoPath($pdo, $companyId);
            if ($logoPath !== '') {
                $cid = accMailLogoCidName($logoPath);
                $logoBlock = '<img src="cid:' . e($cid) . '" alt="' . e($company) . '" width="160" '
                    . 'style="display:block;max-width:160px;height:auto;border:0;margin:0 0 18px">';
            }
        }
    }

    $footer = $footerNote !== ''
        ? '<p style="margin:22px 0 0;font-size:12px;line-height:1.5;color:#8a9290">' . e($footerNote) . '</p>'
        : '';

    return '<!DOCTYPE html><html lang="it"><body style="margin:0;padding:0;background:#f3f5f4">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . e(strip_tags($heading)) . '</div>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f5f4;padding:24px 12px">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e7e4">'
        . '<tr><td style="height:6px;background:' . $green . ';font-size:0;line-height:0">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 28px 8px">' . $logoBlock
        . '<p style="margin:0 0 6px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:' . $gray . ';font-weight:700">' . e($product) . '</p>'
        . '<h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#1a1f1c;font-family:Segoe UI,Arial,Helvetica,sans-serif">'
        . e($heading) . '</h1>'
        . '<div style="margin:0 0 8px;font-size:15px;line-height:1.55;color:#2b322f;font-family:Segoe UI,Arial,Helvetica,sans-serif">'
        . $introHtml . '</div>'
        . ($rows !== ''
            ? '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:18px 0 0">' . $rows . '</table>'
            : '')
        . $footer
        . '</td></tr>'
        . '<tr><td style="padding:18px 28px 24px;background:#f7f9f8;border-top:1px solid #e8ece9">'
        . '<p style="margin:0;font-size:12px;color:' . $gray . '">' . e($company)
        . ' · Notifica automatica ' . e($product) . '</p>'
        . '</td></tr>'
        . '</table>'
        . '</td></tr></table></body></html>';
}

/**
 * @param list<array{path:string,name:string,mime:string}> $attachments
 * @param list<array{path:string,name:string,mime:string}> $inline
 * @return array{ok:bool,error?:string}
 */
function accSendMailRich(
    string $to,
    string $subject,
    string $text,
    string $html,
    array $attachments = [],
    array $inline = [],
    ?int $companyId = null,
    string $context = 'accSendMailRich'
): array {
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
    global $pdo;
    $merged = array_merge($attachments, $inline);
    $logResult = null;
    if ($pdo instanceof PDO && function_exists('hqMailOperationalScope')) {
        $op = hqMailOperationalScope($pdo, $companyId);
        if (!empty($op['ready'])) {
            // Graph/Gmail/SMTP: niente CID inline come Mailgun — allegati normali + HTML.
            // hqMailSend già scrive email_logs.
            return hqMailSend($pdo, $to, $subject, $text, $html, $merged, $context !== '' ? $context : 'accSendMailRich', (int) $op['scope']);
        }
    } elseif ($pdo instanceof PDO && function_exists('hqMailProvider') && hqMailProvider($pdo, $companyId) !== '') {
        // Graph/Gmail/SMTP: niente CID inline come Mailgun — allegati normali + HTML.
        // hqMailSend già scrive email_logs.
        return hqMailSend($pdo, $to, $subject, $text, $html, $merged, $context !== '' ? $context : 'accSendMailRich', $companyId);
    }
    if ($pdo instanceof PDO && function_exists('hqO365Config') && function_exists('hqO365SendMail')) {
        $o365 = hqO365Config($pdo);
        if ($o365['enabled'] && $o365['configured']) {
            $logResult = hqO365SendMail($pdo, $to, $subject, $text, $html, $merged);
            if (function_exists('hqMailLogWrite')) {
                hqMailLogWrite($pdo, $to, $subject, $logResult, 'microsoft', 'accSendMailRich');
            }
            return $logResult;
        }
    }

    $apiKey = trim((string) ($cfg['MAILGUN_API_KEY'] ?? ''));
    $domain = trim((string) ($cfg['MAILGUN_DOMAIN'] ?? ''));
    if ($apiKey === '' || $domain === '') {
        $fail = ['ok' => false, 'error' => 'Posta non configurata: apri Platform → Posta Core-One'];
        if ($pdo instanceof PDO && function_exists('hqMailLogWrite')) {
            hqMailLogWrite($pdo, $to, $subject, $fail, '', 'accSendMailRich');
        }
        return $fail;
    }
    $from = trim((string) ($cfg['MAIL_FROM'] ?? ''));
    if ($from === '') {
        $from = accProductName() . ' <support@' . $domain . '>';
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
    foreach ($inline as $i => $att) {
        if (!is_file($att['path'])) {
            continue;
        }
        $post['inline[' . $i . ']'] = new CURLFile($att['path'], $att['mime'], $att['name']);
    }
    $ch = curl_init('https://api.eu.mailgun.net/v3/' . $domain . '/messages');
    if ($ch === false) {
        $fail = ['ok' => false, 'error' => 'Invio non disponibile'];
        if ($pdo instanceof PDO && function_exists('hqMailLogWrite')) {
            hqMailLogWrite($pdo, $to, $subject, $fail, 'mailgun', 'accSendMailRich');
        }
        return $fail;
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
        $ok = ['ok' => true, 'response' => (string) $body];
        if ($pdo instanceof PDO && function_exists('hqMailLogWrite')) {
            hqMailLogWrite($pdo, $to, $subject, $ok, 'mailgun', 'accSendMailRich');
        }
        return $ok;
    }
    $fail = ['ok' => false, 'error' => 'Invio non riuscito (' . $code . ') ' . substr((string) $body, 0, 180), 'response' => (string) $body];
    if ($pdo instanceof PDO && function_exists('hqMailLogWrite')) {
        hqMailLogWrite($pdo, $to, $subject, $fail, 'mailgun', 'accSendMailRich');
    }
    return $fail;
}
