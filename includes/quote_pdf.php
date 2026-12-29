<?php

declare(strict_types=1);

/**
 * PDF offerta HostIQ: intestazione, anagrafiche, tabella voci, totali e IVA.
 * File in uploads/quotes/{company_id}/ — accesso solo via quote_pdf.php.
 */

const HQ_QUOTE_PDF_LAYOUT = 'HostIQ Offerta v3';
const HQ_QUOTE_PDF_VAT_RATE = 22;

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

function hqQuotePdfFmt(int $cents): string
{
    if (function_exists('hqBillingFormatEur')) {
        return hqBillingFormatEur($cents);
    }
    return number_format($cents / 100, 2, ',', '.') . ' EUR';
}

function hqQuotePdfNum(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.');
}

/** Larghezze Helvetica / Helvetica-Bold (unità 1/1000 em) per allineare gli importi. */
function hqQuotePdfGlyph(int $code, bool $bold): int
{
    static $regular = [
        32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556,
        64 => 1015, 65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556,
        96 => 333, 97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556,
        104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556, 111 => 556,
        112 => 556, 113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556, 118 => 500, 119 => 722,
        120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260, 125 => 334, 126 => 584,
    ];
    static $heavy = [
        32 => 278, 33 => 333, 34 => 474, 35 => 556, 36 => 556, 37 => 889, 38 => 722, 39 => 238,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 333, 59 => 333, 60 => 584, 61 => 584, 62 => 584, 63 => 611,
        64 => 975, 65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 333, 92 => 278, 93 => 333, 94 => 584, 95 => 556,
        96 => 333, 97 => 556, 98 => 611, 99 => 556, 100 => 611, 101 => 556, 102 => 333, 103 => 611,
        104 => 611, 105 => 278, 106 => 278, 107 => 556, 108 => 278, 109 => 889, 110 => 611, 111 => 611,
        112 => 611, 113 => 611, 114 => 389, 115 => 556, 116 => 333, 117 => 611, 118 => 556, 119 => 778,
        120 => 556, 121 => 556, 122 => 500, 123 => 389, 124 => 280, 125 => 389, 126 => 584,
    ];
    $table = $bold ? $heavy : $regular;
    return $table[$code] ?? 556;
}

function hqQuotePdfTextWidth(string $text, int $size, bool $bold = false): float
{
    $ansi = hqQuotePdfWinAnsi($text);
    $units = 0;
    $len = strlen($ansi);
    for ($i = 0; $i < $len; $i++) {
        $units += hqQuotePdfGlyph(ord($ansi[$i]), $bold);
    }
    return $units * $size / 1000;
}

function hqQuotePdfVat(int $netCents): int
{
    return (int) round($netCents * HQ_QUOTE_PDF_VAT_RATE / 100);
}

/**
 * Logo HostIQ ritagliato e convertito in JPEG per l'XObject PDF.
 *
 * @return array{jpeg:string,w:int,h:int}|null
 */
function hqQuotePdfLogoJpeg(): ?array
{
    $path = dirname(__DIR__) . '/img/hostiq-logo.png';
    if (!is_file($path) || !function_exists('imagecreatefrompng')) {
        return null;
    }
    $src = @imagecreatefrompng($path);
    if ($src === false) {
        return null;
    }
    $sw = imagesx($src);
    $sh = imagesy($src);
    $minX = $sw;
    $minY = $sh;
    $maxX = 0;
    $maxY = 0;
    for ($y = 0; $y < $sh; $y++) {
        for ($x = 0; $x < $sw; $x++) {
            $rgb = imagecolorat($src, $x, $y);
            $r = ($rgb >> 16) & 255;
            $g = ($rgb >> 8) & 255;
            $b = $rgb & 255;
            if ($r < 248 || $g < 248 || $b < 248) {
                if ($x < $minX) {
                    $minX = $x;
                }
                if ($y < $minY) {
                    $minY = $y;
                }
                if ($x > $maxX) {
                    $maxX = $x;
                }
                if ($y > $maxY) {
                    $maxY = $y;
                }
            }
        }
    }
    if ($maxX <= $minX || $maxY <= $minY) {
        $minX = 0;
        $minY = 0;
        $maxX = $sw - 1;
        $maxY = $sh - 1;
    }
    $pad = 8;
    $minX = max(0, $minX - $pad);
    $minY = max(0, $minY - $pad);
    $maxX = min($sw - 1, $maxX + $pad);
    $maxY = min($sh - 1, $maxY + $pad);
    $cw = $maxX - $minX + 1;
    $ch = $maxY - $minY + 1;
    $dst = imagecreatetruecolor($cw, $ch);
    if ($dst === false) {
        imagedestroy($src);
        return null;
    }
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefill($dst, 0, 0, $white);
    imagecopy($dst, $src, 0, 0, $minX, $minY, $cw, $ch);
    ob_start();
    imagejpeg($dst, null, 90);
    $jpeg = (string) ob_get_clean();
    imagedestroy($src);
    imagedestroy($dst);
    if ($jpeg === '') {
        return null;
    }
    return ['jpeg' => $jpeg, 'w' => $cw, 'h' => $ch];
}

/**
 * @return array{
 *   issuer_name:string,issuer_lines:list<string>,
 *   customer_name:string,customer_lines:list<string>,
 *   title:string,number:string,rev:int,date:string,kind:string,plan:string,status:string,
 *   rows:list<array<string,mixed>>,
 *   oneshot_net:int,monthly_net:int,lease_note:string,note:string,channel_note:string
 * }
 */
function hqQuotePdfOfferData(PDO $pdo, array $order): array
{
    $legal = [];
    $legalFile = dirname(__DIR__) . '/legal/_common.php';
    if (is_file($legalFile)) {
        require_once $legalFile;
    }
    if (function_exists('legalPlaceholders')) {
        $legal = legalPlaceholders();
    }

    $companyId = (int) ($order['company_id'] ?? 0);
    $company = $companyId > 0 && function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
    $partner = $company && function_exists('hqPartnerForCompany') ? hqPartnerForCompany($pdo, $company) : null;
    $fiscal = ($company && function_exists('hqCompanyFiscalParty'))
        ? hqCompanyFiscalParty($company)
        : ['legal_name' => (string) ($order['company_name'] ?? ''), 'vat_number' => '', 'legal_address' => '', 'legal_city' => '', 'legal_postal' => '', 'pec_email' => '', 'billing_email' => '', 'tax_code' => '', 'sdi_code' => ''];

    $issuerName = (string) ($legal['legal_name'] ?? 'Core-One Srl');
    $issuerLines = [
        (string) ($legal['address'] ?? ''),
        'P.IVA / C.F. ' . (string) ($legal['vat'] ?? ''),
        'REA ' . (string) ($legal['rea'] ?? '') . '  ·  Cap. soc. ' . (string) ($legal['share_capital'] ?? ''),
        'PEC ' . (string) ($legal['pec_email'] ?? '') . '  ·  ' . (string) ($legal['privacy_email'] ?? ''),
    ];
    $channelNote = '';
    if (is_array($partner)) {
        $pName = trim((string) ($partner['legal_name'] ?? ''));
        if ($pName === '') {
            $pName = trim((string) ($partner['firm_name'] ?? 'Partner'));
        }
        $issuerName = $pName;
        $issuerLines = [];
        $addr = trim((string) ($partner['legal_address'] ?? ''));
        $city = trim((string) ($partner['legal_city'] ?? ''));
        if ($addr !== '' || $city !== '') {
            $issuerLines[] = trim($addr . ($city !== '' ? ', ' . $city : ''));
        }
        $pVat = trim((string) ($partner['vat_number'] ?? ''));
        if ($pVat !== '') {
            $issuerLines[] = 'P.IVA ' . $pVat;
        }
        $pMail = trim((string) ($partner['invoice_email'] ?? $partner['pec_email'] ?? ''));
        if ($pMail !== '') {
            $issuerLines[] = $pMail;
        }
        $channelNote = 'Fornitore commerciale: ' . $pName . '. Infrastruttura HostIQ: Core-One Srl.';
    }

    $customerLines = [];
    $custName = (string) ($fiscal['legal_name'] ?? $order['company_name'] ?? '');
    $addrBits = array_filter([
        (string) ($fiscal['legal_address'] ?? ''),
        trim(((string) ($fiscal['legal_postal'] ?? '')) . ' ' . ((string) ($fiscal['legal_city'] ?? ''))),
    ]);
    if ($addrBits) {
        $customerLines[] = implode(' — ', $addrBits);
    }
    if (($fiscal['vat_number'] ?? '') !== '') {
        $customerLines[] = 'P.IVA ' . $fiscal['vat_number'];
    }
    if (($fiscal['tax_code'] ?? '') !== '' && ($fiscal['tax_code'] ?? '') !== ($fiscal['vat_number'] ?? '')) {
        $customerLines[] = 'C.F. ' . $fiscal['tax_code'];
    }
    if (($fiscal['pec_email'] ?? '') !== '') {
        $customerLines[] = 'PEC ' . $fiscal['pec_email'];
    }
    if (($fiscal['sdi_code'] ?? '') !== '') {
        $customerLines[] = 'SDI ' . $fiscal['sdi_code'];
    }
    if (($fiscal['billing_email'] ?? '') !== '') {
        $customerLines[] = $fiscal['billing_email'];
    }
    $branchName = trim((string) ($order['branch_name'] ?? ''));
    if ($branchName === '' && (int) ($order['branch_id'] ?? 0) > 0 && function_exists('hqBranchById')) {
        $branchRow = hqBranchById($pdo, (int) $order['branch_id']);
        $branchName = trim((string) ($branchRow['name'] ?? ''));
    }
    if ($branchName !== '') {
        $customerLines[] = 'Sede: ' . $branchName;
    }

    $amounts = function_exists('hqBillingResolveOrderAmounts')
        ? hqBillingResolveOrderAmounts($pdo, $order)
        : [];
    $markup = 0.0;
    if (!empty($amounts['has_partner']) && is_array($partner)) {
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
    $customerUnit = static function (int $listCents) use ($markup): int {
        if ($markup <= 0) {
            return $listCents;
        }
        return (int) round($listCents * (1 + $markup / 100));
    };

    $rows = [];
    $users = (int) ($order['users_qty'] ?? 0);
    $antennas = (int) ($order['antennas_qty'] ?? 0);
    $badges = (int) ($order['badges_qty'] ?? 0);
    $kind = (string) ($order['kind'] ?? '');
    $mode = (string) ($amounts['hw_payment_mode'] ?? $order['hw_payment_mode'] ?? 'upfront');
    $leaseMonths = (int) ($amounts['hw_lease_months'] ?? $order['hw_lease_months'] ?? 0);
    $leaseMonthly = (int) ($amounts['hw_lease_monthly_cents'] ?? $order['hw_lease_monthly_cents'] ?? 0);
    $leaseHw = $mode === 'lease' && $leaseMonths > 0 && $leaseMonthly > 0;
    $oneshotLines = 0;
    $monthlyLines = 0;

    if ($users > 0) {
        $unit = $customerUnit((int) ($order['user_unit_cents'] ?? 0));
        $line = $users * $unit;
        $monthlyLines += $line;
        $rows[] = [
            'code' => 'SAAS-UT',
            'desc' => 'Canone HostIQ — utenti del piano',
            'qty' => (string) $users,
            'um' => 'mese',
            'unit_cents' => $unit,
            'amount_cents' => $line,
            'amount_label' => hqQuotePdfNum($line),
            'monthly' => true,
            'in_lease' => false,
        ];
    }
    if ($antennas > 0) {
        $unit = $customerUnit((int) ($order['antenna_unit_cents'] ?? 0));
        $line = $antennas * $unit;
        if (!$leaseHw) {
            $oneshotLines += $line;
        }
        $rows[] = [
            'code' => 'HW-ANT',
            'desc' => 'Kit antenna RFID UHF outdoor IP65, punto di raccolta',
            'qty' => (string) $antennas,
            'um' => 'pz',
            'unit_cents' => $unit,
            'amount_cents' => $leaseHw ? 0 : $line,
            'amount_label' => $leaseHw ? 'in noleggio' : hqQuotePdfNum($line),
            'monthly' => false,
            'in_lease' => $leaseHw,
        ];
    }
    $tablets = (int) ($order['tablets_qty'] ?? 0);
    $accessoriesAmt = (int) ($order['accessories_amount_cents'] ?? 0);
    if ($badges > 0) {
        $unit = $customerUnit((int) ($order['badge_unit_cents'] ?? 0));
        $line = $badges * $unit;
        if (!$leaseHw) {
            $oneshotLines += $line;
        }
        $rows[] = [
            'code' => 'HW-BDG',
            'desc' => 'Badge RFID UHF programmato',
            'qty' => (string) $badges,
            'um' => 'pz',
            'unit_cents' => $unit,
            'amount_cents' => $leaseHw ? 0 : $line,
            'amount_label' => $leaseHw ? 'in noleggio' : hqQuotePdfNum($line),
            'monthly' => false,
            'in_lease' => $leaseHw,
        ];
    }
    if ($tablets > 0) {
        $unit = $customerUnit((int) ($order['tablet_unit_cents'] ?? 0));
        $line = $tablets * $unit;
        if (!$leaseHw) {
            $oneshotLines += $line;
        }
        $rows[] = [
            'code' => 'HW-TAB',
            'desc' => 'Tablet per totem / ingresso',
            'qty' => (string) $tablets,
            'um' => 'pz',
            'unit_cents' => $unit,
            'amount_cents' => $leaseHw ? 0 : $line,
            'amount_label' => $leaseHw ? 'in noleggio' : hqQuotePdfNum($line),
            'monthly' => false,
            'in_lease' => $leaseHw,
        ];
    }
    if ($accessoriesAmt > 0) {
        $acc = $customerUnit($accessoriesAmt);
        $desc = 'Accessori';
        $accNote = trim((string) ($order['accessories_note'] ?? ''));
        if ($accNote !== '') {
            $desc .= ' — ' . $accNote;
        }
        if (!$leaseHw) {
            $oneshotLines += $acc;
        }
        $rows[] = [
            'code' => 'HW-ACC',
            'desc' => $desc,
            'qty' => '1',
            'um' => 'corpo',
            'unit_cents' => $acc,
            'amount_cents' => $leaseHw ? 0 : $acc,
            'amount_label' => $leaseHw ? 'in noleggio' : hqQuotePdfNum($acc),
            'monthly' => false,
            'in_lease' => $leaseHw,
        ];
    }
    if ((int) ($order['install_qty'] ?? 0) > 0 || (int) ($order['install_amount_cents'] ?? 0) > 0) {
        $inst = $customerUnit((int) ($order['install_amount_cents'] ?? 0));
        $desc = 'Intervento di installazione e configurazione';
        $noteInst = trim((string) ($order['install_note'] ?? ''));
        if ($noteInst !== '') {
            $desc .= ' — ' . $noteInst;
        }
        $oneshotLines += $inst;
        $rows[] = [
            'code' => 'SRV-INST',
            'desc' => $desc,
            'qty' => '1',
            'um' => 'corpo',
            'unit_cents' => $inst,
            'amount_cents' => $inst,
            'amount_label' => hqQuotePdfNum($inst),
            'monthly' => false,
            'in_lease' => false,
        ];
    }
    if ($leaseHw) {
        $monthlyLines += $leaseMonthly;
        $rows[] = [
            'code' => 'NOL-HW',
            'desc' => 'Noleggio hardware, ' . $leaseMonths . ' rate mensili',
            'qty' => (string) $leaseMonths,
            'um' => 'rata',
            'unit_cents' => $leaseMonthly,
            'amount_cents' => $leaseMonthly,
            'amount_label' => hqQuotePdfNum($leaseMonthly),
            'monthly' => true,
            'in_lease' => false,
        ];
    }

    $cust = (int) ($amounts['customer_total_cents'] ?? $order['customer_total_cents'] ?? $order['total_cents'] ?? 0);
    $monthly = (int) ($amounts['customer_monthly_cents'] ?? $order['customer_monthly_cents'] ?? $order['monthly_cents'] ?? 0);
    $leaseNote = '';
    if ($leaseHw) {
        $leaseNote = 'Hardware in noleggio: antenne, badge, tablet e accessori restano in elenco al prezzo unitario; il corrispettivo è la rata di '
            . hqQuotePdfFmt($leaseMonthly) . ' per ' . $leaseMonths . ' mesi. L’intervento, se presente, resta una tantum.';
        // customer_monthly include la rata: il canone SaaS resta la differenza.
        $monthly = max(0, $monthly - $leaseMonthly);
    }
    if ($cust <= 0 && $oneshotLines > 0) {
        $cust = $oneshotLines;
    }
    if ($monthly <= 0 && $users > 0) {
        $monthly = max(0, $monthlyLines - ($leaseHw ? $leaseMonthly : 0));
    }
    // Sul rinnovo il totale cliente è il canone del periodo, non un importo una tantum.
    if ($kind === 'renewal') {
        $cust = 0;
        $oneshotLines = 0;
        if ($monthly <= 0) {
            $monthly = (int) ($amounts['customer_monthly_cents'] ?? $order['customer_monthly_cents'] ?? $order['monthly_cents'] ?? 0);
        }
    }

    $when = (string) (($order['paid_at'] ?? '') !== '' ? $order['paid_at'] : ($order['created_at'] ?? ''));
    $date = $when !== '' ? date('d/m/Y', strtotime($when) ?: time()) : date('d/m/Y');
    $rev = max(1, (int) ($order['pdf_rev'] ?? 0) + 1);

    return [
        'issuer_name' => $issuerName,
        'issuer_lines' => array_values(array_filter($issuerLines, static fn ($l) => trim((string) $l) !== '')),
        'customer_name' => $custName,
        'customer_lines' => $customerLines,
        'title' => 'Offerta commerciale',
        'number' => (string) (int) ($order['id'] ?? 0),
        'rev' => $rev,
        'date' => $date,
        'kind' => function_exists('hqBillingOrderLabel') ? hqBillingOrderLabel($kind) : $kind,
        'plan' => (string) ($order['plan_name'] ?? '—'),
        'status' => function_exists('hqBillingStatusLabel')
            ? hqBillingStatusLabel((string) ($order['status'] ?? ''))
            : (string) ($order['status'] ?? ''),
        'rows' => $rows,
        'oneshot_net' => max(0, $cust),
        'oneshot_lines' => max(0, $oneshotLines),
        'monthly_net' => max(0, $monthly),
        'monthly_lines' => max(0, $monthlyLines),
        'lease_note' => $leaseNote,
        'lease_monthly' => $leaseHw ? max(0, $leaseMonthly) : 0,
        'lease_months' => $leaseHw ? $leaseMonths : 0,
        'has_hw' => $antennas > 0 || $badges > 0 || $tablets > 0 || $accessoriesAmt > 0,
        'note' => trim((string) ($order['note'] ?? '')),
        'channel_note' => $channelNote,
        'period' => trim((string) ($order['period_label'] ?? '')),
    ];
}

/**
 * @param list<string> $ops
 */
function hqQuotePdfText(array &$ops, float $x, float $y, string $text, int $size = 10, bool $bold = false, string $rgb = '0.12 0.16 0.20'): void
{
    $font = $bold ? '/F2' : '/F1';
    $safe = hqQuotePdfEscape(hqQuotePdfWinAnsi($text));
    $ops[] = sprintf('BT %s %d Tf %s rg %.2f %.2f Td (%s) Tj ET', $font, $size, $rgb, $x, $y, $safe);
}

function hqQuotePdfTextRight(array &$ops, float $right, float $y, string $text, int $size = 10, bool $bold = false, string $rgb = '0.12 0.16 0.20'): void
{
    $x = $right - hqQuotePdfTextWidth($text, $size, $bold);
    hqQuotePdfText($ops, $x, $y, $text, $size, $bold, $rgb);
}

function hqQuotePdfRect(array &$ops, float $x, float $y, float $w, float $h, string $rgb, bool $fill = true): void
{
    $ops[] = sprintf('%s rg %.2f %.2f %.2f %.2f re %s', $rgb, $x, $y, $w, $h, $fill ? 'f' : 'S');
}

function hqQuotePdfWrap(string $text, int $maxChars): array
{
    $text = trim($text);
    if ($text === '') {
        return [''];
    }
    $out = [];
    while (mb_strlen($text) > $maxChars) {
        $cut = mb_strrpos(mb_substr($text, 0, $maxChars), ' ');
        if ($cut === false || $cut < 12) {
            $cut = $maxChars;
        }
        $out[] = mb_substr($text, 0, $cut);
        $text = trim(mb_substr($text, $cut));
    }
    $out[] = $text;
    return $out;
}

/**
 * @param array<string,mixed> $data
 */
function hqQuotePdfBuildOffer(array $data): string
{
    $logo = hqQuotePdfLogoJpeg();
    $ops = [];
    $left = 36.0;
    $right = 559.0;
    $tableW = 523.0;

    hqQuotePdfRect($ops, 0, 786, 595, 56, '0.12 0.16 0.20');
    hqQuotePdfRect($ops, 0, 782, 595, 4, '0.24 0.72 0.31');
    if ($logo) {
        $maxW = 148.0;
        $scale = $maxW / max(1, $logo['w']);
        $lw = $logo['w'] * $scale;
        $lh = $logo['h'] * $scale;
        if ($lh > 36) {
            $scale = 36 / $logo['h'];
            $lw = $logo['w'] * $scale;
            $lh = $logo['h'] * $scale;
        }
        $ops[] = sprintf('q %.2f 0 0 %.2f 36 %.2f cm /Im1 Do Q', $lw, $lh, 796);
    } else {
        hqQuotePdfText($ops, 36, 808, 'HostIQ', 18, true, '1 1 1');
    }
    hqQuotePdfTextRight($ops, $right, 814, (string) $data['title'], 14, true, '1 1 1');
    hqQuotePdfTextRight($ops, $right, 798, 'N. ' . $data['number'] . '   rev. ' . $data['rev'], 9, false, '0.85 0.88 0.90');

    $y = 762;
    hqQuotePdfText($ops, $left, $y, (string) $data['issuer_name'], 11, true);
    $y -= 13;
    foreach ($data['issuer_lines'] as $line) {
        hqQuotePdfText($ops, $left, $y, (string) $line, 8, false, '0.30 0.34 0.38');
        $y -= 11;
    }

    $metaX = 332;
    $metaY = 762;
    $meta = [
        'Data' => (string) $data['date'],
        'Piano' => (string) $data['plan'],
        'Tipo' => (string) $data['kind'],
        'Stato' => (string) $data['status'],
        'Validità' => '30 giorni',
    ];
    if (trim((string) ($data['period'] ?? '')) !== '') {
        $meta['Periodo'] = (string) $data['period'];
    }
    foreach ($meta as $k => $v) {
        hqQuotePdfText($ops, $metaX, $metaY, $k, 8, true, '0.35 0.40 0.44');
        $value = (string) $v;
        if (hqQuotePdfTextWidth($value, 8) > 168) {
            $value = mb_substr($value, 0, 34);
        }
        hqQuotePdfText($ops, $metaX + 52, $metaY, $value, 8, false);
        $metaY -= 12;
    }

    $custLines = array_values(array_filter(array_map('strval', $data['customer_lines'] ?? []), static fn ($l) => trim($l) !== ''));
    $boxTop = min($y, $metaY) - 8;
    $boxH = 36 + max(1, count($custLines)) * 11;
    $boxY = $boxTop - $boxH;
    hqQuotePdfRect($ops, $left, $boxY, $tableW, $boxH, '0.95 0.97 0.96');
    hqQuotePdfRect($ops, $left, $boxY, 4, $boxH, '0.24 0.72 0.31');
    hqQuotePdfText($ops, 48, $boxY + $boxH - 14, 'Spett.le', 8, false, '0.35 0.40 0.44');
    hqQuotePdfText($ops, 48, $boxY + $boxH - 28, (string) $data['customer_name'], 12, true);
    $cy = $boxY + $boxH - 42;
    if (!$custLines) {
        hqQuotePdfText($ops, 48, $cy, 'Anagrafica fiscale da completare in HostIQ.', 8, false, '0.40 0.44 0.48');
    }
    foreach ($custLines as $line) {
        hqQuotePdfText($ops, 48, $cy, $line, 8, false, '0.30 0.34 0.38');
        $cy -= 11;
    }

    $tableTop = $boxY - 20;
    hqQuotePdfText($ops, $left, $tableTop + 6, 'Articoli e attività', 11, true);
    hqQuotePdfTextRight($ops, $right, $tableTop + 6, 'Importi in EUR, IVA esclusa', 8, false, '0.35 0.40 0.44');
    $headerY = $tableTop - 16;
    hqQuotePdfRect($ops, $left, $headerY, $tableW, 18, '0.12 0.16 0.20');
    hqQuotePdfText($ops, 42, $headerY + 5, 'Codice', 8, true, '1 1 1');
    hqQuotePdfText($ops, 98, $headerY + 5, 'Descrizione', 8, true, '1 1 1');
    hqQuotePdfTextRight($ops, 348, $headerY + 5, 'Q.tà', 8, true, '1 1 1');
    hqQuotePdfText($ops, 356, $headerY + 5, 'UM', 8, true, '1 1 1');
    hqQuotePdfTextRight($ops, 470, $headerY + 5, 'Prezzo', 8, true, '1 1 1');
    hqQuotePdfTextRight($ops, 552, $headerY + 5, 'Importo', 8, true, '1 1 1');

    $rowY = $headerY;
    $i = 0;
    foreach ($data['rows'] as $row) {
        $descLines = hqQuotePdfWrap((string) $row['desc'], 38);
        $rh = max(17, 7 + count($descLines) * 10);
        $rowY -= $rh;
        $bg = ($i % 2 === 0) ? '0.97 0.98 0.98' : '1 1 1';
        hqQuotePdfRect($ops, $left, $rowY, $tableW, $rh, $bg);
        $base = $rowY + $rh - 12;
        hqQuotePdfText($ops, 42, $base, (string) $row['code'], 8, true);
        $dy = $base;
        foreach ($descLines as $dl) {
            hqQuotePdfText($ops, 98, $dy, $dl, 8);
            $dy -= 10;
        }
        hqQuotePdfTextRight($ops, 348, $base, (string) $row['qty'], 8);
        hqQuotePdfText($ops, 356, $base, (string) ($row['um'] ?? ''), 8);
        $unitLabel = hqQuotePdfNum((int) ($row['unit_cents'] ?? 0));
        if (!empty($row['monthly']) && empty($row['in_lease']) && (string) ($row['code'] ?? '') !== 'NOL-HW') {
            $unitLabel .= ' /m';
        }
        hqQuotePdfTextRight($ops, 470, $base, $unitLabel, 8);
        $amountLabel = (string) ($row['amount_label'] ?? hqQuotePdfNum((int) ($row['amount_cents'] ?? 0)));
        if (!empty($row['monthly']) && $amountLabel !== 'in noleggio') {
            $amountLabel .= ' /m';
        }
        hqQuotePdfTextRight($ops, 552, $base, $amountLabel, 8, true);
        $i++;
    }
    if (!$data['rows']) {
        $rowY -= 18;
        hqQuotePdfRect($ops, $left, $rowY, $tableW, 18, '0.97 0.98 0.98');
        hqQuotePdfText($ops, 42, $rowY + 5, 'Nessuna voce economica su questa offerta.', 8, false, '0.40 0.44 0.48');
    }

    $oneshotLines = (int) ($data['oneshot_lines'] ?? $data['oneshot_net'] ?? 0);
    $monthlyLines = (int) ($data['monthly_lines'] ?? 0);
    if ($oneshotLines > 0 || ((int) ($data['lease_monthly'] ?? 0) <= 0 && $monthlyLines <= 0)) {
        $rowY -= 18;
        hqQuotePdfRect($ops, $left, $rowY, $tableW, 18, '0.90 0.94 0.91');
        hqQuotePdfText($ops, 98, $rowY + 5, 'Totale imponibile una tantum', 8, true);
        hqQuotePdfTextRight($ops, 552, $rowY + 5, hqQuotePdfNum($oneshotLines), 8, true);
    }
    if ($monthlyLines > 0) {
        $rowY -= 18;
        hqQuotePdfRect($ops, $left, $rowY, $tableW, 18, '0.90 0.94 0.91');
        hqQuotePdfText($ops, 98, $rowY + 5, 'Totale imponibile mensile', 8, true);
        hqQuotePdfTextRight($ops, 552, $rowY + 5, hqQuotePdfNum($monthlyLines) . ' /m', 8, true);
    }

    $oneshot = (int) $data['oneshot_net'];
    $monthly = (int) $data['monthly_net'];
    $leaseM = (int) ($data['lease_monthly'] ?? 0);
    $linesTot = [];
    if ($oneshot > 0) {
        $vat = hqQuotePdfVat($oneshot);
        $linesTot[] = ['Imponibile una tantum', hqQuotePdfNum($oneshot), false];
        $linesTot[] = ['IVA ' . HQ_QUOTE_PDF_VAT_RATE . '%', hqQuotePdfNum($vat), false];
        $linesTot[] = ['Totale una tantum IVA inclusa', hqQuotePdfNum($oneshot + $vat), true];
    }
    if ($monthly > 0) {
        $vatM = hqQuotePdfVat($monthly);
        $linesTot[] = ['Canone SaaS mensile', hqQuotePdfNum($monthly), false];
        $linesTot[] = ['IVA ' . HQ_QUOTE_PDF_VAT_RATE . '% sul canone', hqQuotePdfNum($vatM), false];
        $linesTot[] = ['Canone mensile IVA inclusa', hqQuotePdfNum($monthly + $vatM), true];
        $year = $monthly * 12;
        $linesTot[] = ['Canone annuale IVA inclusa', hqQuotePdfNum($year + hqQuotePdfVat($year)), true];
    }
    if ($leaseM > 0) {
        $vatL = hqQuotePdfVat($leaseM);
        $linesTot[] = ['Rata noleggio hardware', hqQuotePdfNum($leaseM), false];
        $linesTot[] = ['IVA ' . HQ_QUOTE_PDF_VAT_RATE . '% sulla rata', hqQuotePdfNum($vatL), false];
        $linesTot[] = ['Rata noleggio IVA inclusa', hqQuotePdfNum($leaseM + $vatL), true];
    }
    if ($monthly > 0 || $leaseM > 0) {
        $dueMonth = $monthly + $leaseM;
        $linesTot[] = ['Totale mensile IVA inclusa', hqQuotePdfNum($dueMonth + hqQuotePdfVat($monthly) + hqQuotePdfVat($leaseM)), true];
    }

    $totTop = $rowY - 14;
    $boxH = 18 + count($linesTot) * 13;
    $boxY = $totTop - $boxH;
    hqQuotePdfRect($ops, 292, $boxY, 267, $boxH, '0.95 0.97 0.96');
    hqQuotePdfText($ops, 302, $totTop - 13, 'Riepilogo', 8, true, '0.20 0.28 0.24');
    $ty = $totTop - 26;
    foreach ($linesTot as $lt) {
        $size = $lt[2] ? 8 : 8;
        hqQuotePdfText($ops, 302, $ty, (string) $lt[0], $size, (bool) $lt[2]);
        hqQuotePdfTextRight($ops, 548, $ty, (string) $lt[1], $size, (bool) $lt[2]);
        $ty -= 13;
    }

    $footY = min($boxY, $rowY) - 16;
    if ((string) ($data['lease_note'] ?? '') !== '') {
        foreach (hqQuotePdfWrap((string) $data['lease_note'], 108) as $ln) {
            hqQuotePdfText($ops, $left, $footY, $ln, 7, false, '0.25 0.30 0.34');
            $footY -= 10;
        }
        $footY -= 6;
    }
    if ((string) ($data['note'] ?? '') !== '') {
        hqQuotePdfText($ops, $left, $footY, 'Note', 9, true);
        $footY -= 11;
        foreach (hqQuotePdfWrap((string) $data['note'], 108) as $ln) {
            hqQuotePdfText($ops, $left, $footY, $ln, 8);
            $footY -= 10;
        }
        $footY -= 3;
    }
    if ((string) ($data['channel_note'] ?? '') !== '') {
        foreach (hqQuotePdfWrap((string) $data['channel_note'], 108) as $ln) {
            hqQuotePdfText($ops, $left, $footY, $ln, 8, false, '0.30 0.34 0.38');
            $footY -= 10;
        }
        $footY -= 3;
    }

    if (!empty($data['has_hw'])) {
        hqQuotePdfText($ops, $left, $footY, 'Fornitura', 9, true);
        $footY -= 11;
        $incluso = 'Incluso: reader RFID UHF outdoor IP65 con interfaccia IP (Ethernet/PoE), kit di montaggio, iniettore PoE, HostIQ Edge preconfigurato per sede e punto di raccolta, token device, badge UHF nella quantità ordinata, canone SaaS del piano.';
        $carico = 'A carico del Cliente: presa 230 V nel locale tecnico, tratta Ethernet outdoor fino al punto di raccolta, Internet con HTTPS in uscita verso HostIQ, installazione meccanica e opere accessorie. VPN e porte in ingresso non sono richieste.';
        foreach (hqQuotePdfWrap($incluso, 112) as $ln) {
            hqQuotePdfText($ops, $left, $footY, $ln, 7, false, '0.28 0.32 0.36');
            $footY -= 9;
        }
        $footY -= 2;
        foreach (hqQuotePdfWrap($carico, 112) as $ln) {
            hqQuotePdfText($ops, $left, $footY, $ln, 7, false, '0.28 0.32 0.36');
            $footY -= 9;
        }
        $footY -= 4;
    }

    $terms = [
        'Condizioni',
        'Importi in euro. Il canone SaaS è esposto al mese; la fatturazione del servizio è annuale anticipata (12 × canone). IVA 22% indicativa, regime ordinario.',
        'Offerta valida 30 giorni. La conferma commerciale avviene fuori piattaforma. Pagamento con bonifico, secondo accordi.',
        'Documento commerciale non fiscale. Gli importi seguono il listino del preventivo archiviato in HostIQ.',
    ];
    hqQuotePdfText($ops, $left, $footY, $terms[0], 9, true);
    $footY -= 11;
    foreach (array_slice($terms, 1) as $t) {
        foreach (hqQuotePdfWrap($t, 112) as $ln) {
            hqQuotePdfText($ops, $left, $footY, $ln, 7, false, '0.30 0.34 0.38');
            $footY -= 9;
        }
    }

    hqQuotePdfRect($ops, 0, 0, 595, 32, '0.12 0.16 0.20');
    hqQuotePdfText($ops, 36, 13, (string) $data['issuer_name'] . '  ·  Offerta HostIQ', 8, false, '0.85 0.88 0.90');
    hqQuotePdfTextRight($ops, 559, 13, 'Pagina 1 / 1', 8, false, '0.85 0.88 0.90');

    $content = implode("\n", $ops) . "\n";

    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $resources = '/Font << /F1 5 0 R /F2 6 0 R >>';
    if ($logo) {
        $resources .= ' /XObject << /Im1 7 0 R >>';
    }
    $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << ' . $resources . ' >> >>';
    $objects[] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    if ($logo) {
        $objects[] = '<< /Type /XObject /Subtype /Image /Width ' . (int) $logo['w']
            . ' /Height ' . (int) $logo['h']
            . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '
            . strlen($logo['jpeg']) . " >>\nstream\n" . $logo['jpeg'] . "\nendstream";
    }
    $infoId = count($objects) + 1;
    $objects[] = '<< /Title (' . hqQuotePdfEscape(hqQuotePdfWinAnsi(HQ_QUOTE_PDF_LAYOUT)) . ') /Producer (HostIQ) >>';

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $idx => $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= ($idx + 1) . " 0 obj\n" . $obj . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref
0 ' . (count($objects) + 1) . '
0000000000 65535 f 
';
    for ($n = 1; $n <= count($objects); $n++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$n]);
    }
    $pdf .= 'trailer
<< /Size ' . (count($objects) + 1) . ' /Root 1 0 R /Info ' . $infoId . ' 0 R >>
startxref
' . $xref . '
%%EOF
';
    return $pdf;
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
    $bytes = hqQuotePdfBuildOffer(hqQuotePdfOfferData($pdo, $order));
    if (@file_put_contents($path, $bytes) === false) {
        return (string) ($order['pdf_file'] ?? '');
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

function hqQuotePdfNeedsRebuild(string $path): bool
{
    if ($path === '' || !is_file($path)) {
        return true;
    }
    $head = (string) @file_get_contents($path, false, null, 0, 8000);
    $tail = (string) @file_get_contents($path, false, null, max(0, (int) filesize($path) - 400));
    return !str_contains($head . $tail, HQ_QUOTE_PDF_LAYOUT);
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
