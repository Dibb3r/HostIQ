<?php

declare(strict_types=1);

/**
 * Payload corto e stabile per QR ingresso (il totem estrae ?t= / ?b= da qualsiasi URL).
 */
function accQrVisitPayload(string $token): string
{
    $token = strtolower(trim($token));
    return accAppUrl('t.php?t=' . rawurlencode($token));
}

function accQrBadgePayload(string $token): string
{
    $token = strtolower(trim($token));
    return accAppUrl('t.php?b=' . rawurlencode($token));
}

/** Percorsi candidati per TCPDF2DBarcode (vendored HostIQ + legacy RepairTracker). */
function accQrTcpdfLibPath(): ?string
{
    $candidates = [
        __DIR__ . '/lib/tcpdf/tcpdf_barcodes_2d.php',
        dirname(__DIR__, 2) . '/RepairTracker/includes/tcpdf/tcpdf_barcodes_2d.php',
        dirname(__DIR__) . '/../RepairTracker/includes/tcpdf/tcpdf_barcodes_2d.php',
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

function accQrMatrix(string $payload): ?array
{
    $lib = accQrTcpdfLibPath();
    if ($lib === null) {
        return null;
    }
    require_once $lib;
    if (!class_exists('TCPDF2DBarcode')) {
        return null;
    }
    // Q: buon recupero errori senza densificare troppo come H su URL lunghi
    $barcode = new TCPDF2DBarcode($payload, 'QRCODE,Q');
    $arr = $barcode->getBarcodeArray();
    if (empty($arr['num_rows']) || empty($arr['bcode'])) {
        return null;
    }
    return $arr;
}

function accQrPng(string $payload): ?string
{
    $arr = accQrMatrix($payload);
    if (!$arr || !function_exists('imagecreatetruecolor')) {
        return null;
    }
    $rows = (int) $arr['num_rows'];
    $cols = (int) $arr['num_cols'];
    // Moduli grandi + quiet zone ≥ 4 moduli (meglio 6) per fotocamere tablet/telefono
    $scale = 14;
    $margin = $scale * 6;
    $width = $cols * $scale + $margin * 2;
    $height = $rows * $scale + $margin * 2;
    $image = imagecreatetruecolor($width, $height);
    if ($image === false) {
        return null;
    }
    $white = imagecolorallocate($image, 255, 255, 255);
    $ink = imagecolorallocate($image, 0, 0, 0);
    imagefilledrectangle($image, 0, 0, $width, $height, $white);
    for ($r = 0; $r < $rows; $r++) {
        for ($c = 0; $c < $cols; $c++) {
            if (!empty($arr['bcode'][$r][$c])) {
                $x1 = $margin + $c * $scale;
                $y1 = $margin + $r * $scale;
                imagefilledrectangle($image, $x1, $y1, $x1 + $scale - 1, $y1 + $scale - 1, $ink);
            }
        }
    }
    ob_start();
    imagepng($image, null, 6);
    $png = ob_get_clean();
    imagedestroy($image);
    return is_string($png) && $png !== '' ? $png : null;
}

function accQrSvg(string $payload): string
{
    $arr = accQrMatrix($payload);
    if (!$arr) {
        return '';
    }
    $rows = (int) $arr['num_rows'];
    $cols = (int) $arr['num_cols'];
    $margin = 6;
    $size = $cols + $margin * 2;
    $rects = '';
    for ($r = 0; $r < $rows; $r++) {
        for ($c = 0; $c < $cols; $c++) {
            if (!empty($arr['bcode'][$r][$c])) {
                $rects .= '<rect x="' . ($c + $margin) . '" y="' . ($r + $margin) . '" width="1" height="1"/>';
            }
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . ($rows + $margin * 2) . '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/>' . $rects . '</svg>';
}
