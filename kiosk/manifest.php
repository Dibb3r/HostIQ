<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$token = (string) $gate['token'];
$start = accAppUrl('kiosk/index.php?g=' . urlencode($token));
$product = accProductName();
$tenantCid = (int) ($GLOBALS['hq_kiosk_tenant_company_id'] ?? 0);
$tenant = $tenantCid > 0 && function_exists('hqCompanyById') ? hqCompanyById($pdo, $tenantCid) : null;
$company = $tenant && trim((string) ($tenant['name'] ?? '')) !== ''
    ? (string) $tenant['name']
    : accCompany($pdo);
$theme = accBrandTheme($pdo, $tenantCid > 0 ? $tenantCid : null);
$gateName = trim((string) ($gate['name'] ?? ''));
$short = $gateName !== '' ? $gateName : $company;

header('Content-Type: application/manifest+json; charset=UTF-8');
header('Cache-Control: no-store');

echo json_encode([
    'id' => '/kiosk/?g=' . $token,
    'name' => $company . ($gateName !== '' ? ' — ' . $gateName : '') . ' · ' . $product,
    'short_name' => $short,
    'description' => function_exists('__') ? __('kiosk.manifest_desc', ['product' => $product]) : ('Totem di ingresso ' . $product),
    'start_url' => $start,
    'scope' => accAppUrl('kiosk/'),
    'display' => 'standalone',
    'orientation' => 'any',
    'background_color' => '#121414',
    'theme_color' => $theme['primary'],
    'lang' => function_exists('hqHtmlLang') ? hqHtmlLang() : 'it',
    'icons' => [
        [
            'src' => accAppUrl('icons/icon-192.png'),
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => accAppUrl('icons/icon-512.png'),
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => accAppUrl('icons/icon-512.png'),
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'maskable',
        ],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
