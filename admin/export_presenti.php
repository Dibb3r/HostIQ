<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

if (!accIsAdmin() && !accCan('meetings') && !accCan('emergency') && !accCan('company')) {
    http_response_code(403);
    exit('Permesso negato.');
}

$branchId = accWorkingBranchId(isset($_GET['branch']) ? (int) $_GET['branch'] : null);
$view = (string) ($_GET['view'] ?? 'all');
if (!in_array($view, ['all', 'visitor', 'consultant'], true)) {
    $view = 'all';
}

if ($branchId <= 0) {
    http_response_code(400);
    exit('Seleziona una sede.');
}

$inside = accInside($pdo, $branchId);
$rows = [];
foreach ($inside as $row) {
    $cat = (string) ($row['category'] ?? '');
    if ($view === 'visitor' && $cat === 'consultant') {
        continue;
    }
    if ($view === 'consultant' && $cat !== 'consultant') {
        continue;
    }
    $rows[] = [
        (string) ($row['visitor_name'] ?? ''),
        accCategoryLabel($cat),
        (string) ($row['company'] ?? ''),
        accAreaLabel((string) ($row['area'] ?? '')),
        (string) ($row['place_label'] ?? ''),
        (string) ($row['host_name'] ?? ''),
        (string) ($row['host_email'] ?? ''),
        (string) ($row['host_phone'] ?? ''),
        (string) ($row['checked_in_at'] ?? ''),
        (string) ($row['badge_code'] ?? ''),
        (string) ($row['gate_name'] ?? ''),
        (string) ($row['id'] ?? ''),
    ];
}

$branchSlug = preg_replace('/[^a-zA-Z0-9]+/', '-', accBranchName($branchId)) ?: 'sede';
$stamp = date('Y-m-d_H-i');
$viewSlug = $view === 'all' ? 'tutti' : ($view === 'visitor' ? 'visitatori' : 'consulenti');

accAudit($pdo, 'export.presenti', 'branch', $branchId, [
    'view' => $view,
    'count' => count($rows),
]);

accCsvDownload(
    'presenti_' . $branchSlug . '_' . $viewSlug . '_' . $stamp . '.csv',
    [
        'Persona',
        'Categoria',
        'Azienda',
        'Area',
        'Luogo',
        'Referente',
        'Email referente',
        'Telefono referente',
        'Ingresso',
        'Badge',
        'Cancello',
        'ID visita',
    ],
    $rows
);
