<?php

declare(strict_types=1);

/**
 * PDF preventivo HostIQ (PDF 1.4, font Helvetica / WinAnsi).
 * File in uploads/quotes/{company_id}/ — accesso solo via quote_pdf.php.
 */

function hqQuotePdfDir(int $companyId): string
{
    $root = dirname(__DIR__) . '/uploads/quotes';
    if (!is_dir($root)) {
        @mkdir($root, 0775, true);
    }
    $deny = $root . '/.htaccess';
    if (is_dir($root) && !is_file($deny)) {
        @file_put_contents($deny, "Require all denied\n");
    }
    return $root . '/' . max(0, $companyId);
}

function hqQuotePdfWinAnsi(string $text): string
{
    $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $text);
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if (is_string($converted)) {
            return $converted;
        }
    }
    return preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '?', $text) ?? $text;
}

function hqQuotePdfEscape(string $text): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

/**
 * @param list<string> $lines
 */
function hqQuotePdfBuild(array $lines): string
{
    $content = "BT\n/F1 11 Tf\n14 TL\n50 790 Td\n";
    $first = true;
    foreach ($lines as $line) {
        $safe = hqQuotePdfEscape(hqQuotePdfWinAnsi($line));
        if ($first) {
            $content .= '(' . $safe . ") Tj\n";
            $first = false;
        } else {
            $content .= "T*\n(" . $safe . ") Tj\n";
        }
    }
    $content .= "ET\n";

    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>';
    $objects[] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $i => $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref
0 ' . (count($objects) + 1) . '
0000000000 65535 f 
';
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= 'trailer
<< /Size ' . (count($objects) + 1) . ' /Root 1 0 R >>
startxref
' . $xref . '
%%EOF
';
    return $pdf;
}

/** @return list<string> */
function hqQuotePdfLines(PDO $pdo, array $order): array
{
    $product = function_exists('accProductName') ? accProductName() : 'HostIQ';
    $amounts = function_exists('hqBillingResolveOrderAmounts')
        ? hqBillingResolveOrderAmounts($pdo, $order)
        : [];
    $fmt = static fn (int $cents): string => function_exists('hqBillingFormatEur')
        ? hqBillingFormatEur($cents)
        : number_format($cents / 100, 2, ',', '.') . ' EUR';

    $lines = [];
    $lines[] = $product . ' — Preventivo';
    $lines[] = 'Numero ' . (int) ($order['id'] ?? 0)
        . '  rev. ' . max(1, (int) ($order['pdf_rev'] ?? 0) + 1);
    $lines[] = 'Cliente: ' . (string) ($order['company_name'] ?? '');
    $lines[] = 'Piano: ' . (string) ($order['plan_name'] ?? '—');
    $lines[] = 'Tipo: ' . (function_exists('hqBillingOrderLabel')
        ? hqBillingOrderLabel((string) ($order['kind'] ?? ''))
        : (string) ($order['kind'] ?? ''));
    $lines[] = 'Stato: ' . (function_exists('hqBillingStatusLabel')
        ? hqBillingStatusLabel((string) ($order['status'] ?? ''))
        : (string) ($order['status'] ?? ''));
    $when = (string) (($order['paid_at'] ?? '') !== '' ? $order['paid_at'] : ($order['created_at'] ?? ''));
    $lines[] = 'Data: ' . $when;
    $lines[] = '';
    $lines[] = 'Voci (IVA esclusa)';

    $markup = 0.0;
    if (!empty($amounts['has_partner'])) {
        $companyId = (int) ($order['company_id'] ?? 0);
        $company = $companyId > 0 && function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
        $partner = $company && function_exists('hqPartnerForCompany') ? hqPartnerForCompany($pdo, $company) : null;
        if (is_array($partner)) {
            $markup = (float) ($partner['reseller_markup_rate'] ?? 0);
            $cap = (float) ($partner['reseller_markup_cap'] ?? 30);
            if ($cap < 0) {
                $cap = 0;
            }
            if ($markup < 0) {
                $markup = 0;
            }
            if ($markup > $cap) {
                $markup = $cap;
            }
        }
    }
    $customerUnit = static function (int $listCents) use ($markup): int {
        if ($markup <= 0) {
            return $listCents;
        }
        return (int) round($listCents * (1 + $markup / 100));
    };

    $users = (int) ($order['users_qty'] ?? 0);
    $antennas = (int) ($order['antennas_qty'] ?? 0);
    $badges = (int) ($order['badges_qty'] ?? 0);
    if ($users > 0) {
        $unit = $customerUnit((int) ($order['user_unit_cents'] ?? 0));
        $lines[] = 'Utenti: ' . $users . ' x ' . $fmt($unit) . ' / mese';
    }
    if ($antennas > 0) {
        $unit = $customerUnit((int) ($order['antenna_unit_cents'] ?? 0));
        $lines[] = 'Antenne RFID: ' . $antennas . ' x ' . $fmt($unit)
            . ' = ' . $fmt($antennas * $unit);
    }
    if ($badges > 0) {
        $unit = $customerUnit((int) ($order['badge_unit_cents'] ?? 0));
        $lines[] = 'Badge: ' . $badges . ' x ' . $fmt($unit)
            . ' = ' . $fmt($badges * $unit);
    }
    if ((int) ($order['install_qty'] ?? 0) > 0 || (int) ($order['install_amount_cents'] ?? 0) > 0) {
        $inst = 'Intervento installazione / configurazione: ' . $fmt($customerUnit((int) ($order['install_amount_cents'] ?? 0)));
        $note = trim((string) ($order['install_note'] ?? ''));
        if ($note !== '') {
            $inst .= ' — ' . $note;
        }
        $lines[] = $inst;
    }

    $lines[] = '';
    $cust = (int) ($amounts['customer_total_cents'] ?? $order['customer_total_cents'] ?? $order['total_cents'] ?? 0);
    $monthly = (int) ($amounts['customer_monthly_cents'] ?? $order['customer_monthly_cents'] ?? $order['monthly_cents'] ?? 0);
    $mode = (string) ($amounts['hw_payment_mode'] ?? $order['hw_payment_mode'] ?? 'upfront');
    $leaseMonths = (int) ($amounts['hw_lease_months'] ?? $order['hw_lease_months'] ?? 0);
    $leaseMonthly = (int) ($amounts['hw_lease_monthly_cents'] ?? $order['hw_lease_monthly_cents'] ?? 0);
    if ($mode === 'lease' && $leaseMonths > 0 && $leaseMonthly > 0) {
        $lines[] = 'Noleggio hardware: ' . $leaseMonths . ' rate da ' . $fmt($leaseMonthly);
        if ($cust > 0) {
            $lines[] = 'One-shot (intervento): ' . $fmt($cust);
        }
        $monthly = max(0, $monthly - $leaseMonthly);
    } else {
        $lines[] = 'Totale one-shot cliente: ' . $fmt($cust);
    }
    if ($monthly > 0) {
        $lines[] = 'Canone mensile: ' . $fmt($monthly);
    }
    $note = trim((string) ($order['note'] ?? ''));
    if ($note !== '') {
        $lines[] = '';
        $lines[] = 'Nota: ' . $note;
    }
    $lines[] = '';
    $lines[] = 'Documento archiviato in HostIQ. Importi IVA esclusa.';
    $lines[] = 'La conferma commerciale resta fuori app (nessun Accetta in prodotto).';

    $out = [];
    foreach ($lines as $line) {
        $line = trim($line) === '' ? '' : $line;
        if ($line === '') {
            $out[] = '';
            continue;
        }
        while (mb_strlen($line) > 92) {
            $out[] = mb_substr($line, 0, 92);
            $line = mb_substr($line, 92);
        }
        $out[] = $line;
    }
    return array_slice($out, 0, 48);
}

/**
 * Genera e archivia il PDF del preventivo. Ritorna il nome file o ''.
 */
function hqQuotePdfStore(PDO $pdo, int $orderId): string
{
    if ($orderId <= 0 || !function_exists('hqBillingOrderById')) {
        return '';
    }
    $order = hqBillingOrderById($pdo, $orderId);
    if (!$order) {
        return '';
    }
    $status = (string) ($order['status'] ?? '');
    if (!in_array($status, ['quoted', 'paid', 'canceled', 'pending'], true)) {
        return (string) ($order['pdf_file'] ?? '');
    }

    $companyId = (int) ($order['company_id'] ?? 0);
    $dir = hqQuotePdfDir($companyId);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return '';
    }
    $rev = (int) ($order['pdf_rev'] ?? 0) + 1;
    $file = 'order-' . $orderId . '-r' . $rev . '.pdf';
    $path = $dir . '/' . $file;
    $order['pdf_rev'] = $rev - 1;
    $bytes = hqQuotePdfBuild(hqQuotePdfLines($pdo, $order));
    if (file_put_contents($path, $bytes) === false) {
        return '';
    }
    try {
        $pdo->prepare('UPDATE company_orders SET pdf_file = ?, pdf_rev = ? WHERE id = ?')
            ->execute([$file, $rev, $orderId]);
    } catch (Throwable $e) {
        return '';
    }
    if (function_exists('hqBillingLogOrderEvent')) {
        hqBillingLogOrderEvent($pdo, $orderId, $companyId, 'pdf', $status, $status, $file);
    }
    return $file;
}

function hqQuotePdfCanAccess(PDO $pdo, array $order): bool
{
    if (function_exists('accIsPlatform') && accIsPlatform()) {
        return true;
    }
    $companyId = (int) ($order['company_id'] ?? 0);
    if ($companyId <= 0) {
        return false;
    }
    if (function_exists('accIsPartner') && accIsPartner()
        && function_exists('hqCurrentPartnerId') && function_exists('hqPartnerOwnsCompany')
    ) {
        $partnerId = hqCurrentPartnerId();
        if ($partnerId > 0 && hqPartnerOwnsCompany($pdo, $partnerId, $companyId)) {
            return true;
        }
    }
    if (function_exists('accIsCompanyAdmin') && accIsCompanyAdmin()
        && function_exists('accWorkingCompanyId')
        && accWorkingCompanyId() === $companyId
    ) {
        return true;
    }
    return false;
}

function hqQuotePdfAbsolutePath(array $order): string
{
    $file = basename((string) ($order['pdf_file'] ?? ''));
    if ($file === '' || !preg_match('/^order-\d+-r\d+\.pdf$/', $file)) {
        return '';
    }
    $path = hqQuotePdfDir((int) ($order['company_id'] ?? 0)) . '/' . $file;
    return is_file($path) ? $path : '';
}
