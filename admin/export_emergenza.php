<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

if (!accIsAdmin() && !accCan('emergency')) {
    http_response_code(403);
    exit('Permesso negato.');
}

$branchId = accWorkingBranchId(isset($_GET['branch']) ? (int) $_GET['branch'] : null);
if ($branchId <= 0) {
    http_response_code(400);
    exit('Seleziona una sede.');
}

$event = accEmergencyActive($pdo, $branchId);
if (!$event) {
    http_response_code(404);
    exit('Nessuna raccolta emergenza attiva per questa sede.');
}

$people = accEmergencyPeople($pdo, (int) $event['id']);
$rows = [];
foreach ($people as $p) {
    $status = (string) ($p['status'] ?? '');
    $rows[] = [
        $status === 'safe' ? 'Al sicuro' : 'Da recuperare',
        (string) ($p['display_name'] ?? ''),
        accEmergencyKindLabel((string) ($p['kind'] ?? '')),
        (string) ($p['company'] ?? ''),
        (string) ($p['host_name'] ?? ''),
        (string) ($p['host_phone'] ?? ''),
        (string) ($p['place_label'] ?? ''),
        accAreaLabel((string) ($p['area'] ?? '')),
        (string) ($p['badge_number'] ?? ''),
        accEmergencyConfirmLabel((string) ($p['confirm_source'] ?? '')),
        (string) ($p['assigned_instruction'] ?? ''),
        (string) ($p['muster_point'] ?? ''),
        (string) ($p['confirmed_at'] ?? ''),
        (string) ($p['confirmed_by'] ?? ''),
    ];
}

$branchSlug = preg_replace('/[^a-zA-Z0-9]+/', '-', accBranchName($branchId)) ?: 'sede';
$stamp = date('Y-m-d_H-i');
$eventId = (int) ($event['id'] ?? 0);

accAudit($pdo, 'export.emergenza', 'emergency_event', $eventId, [
    'branch_id' => $branchId,
    'count' => count($rows),
    'missing' => count(array_filter($people, static fn ($p) => ($p['status'] ?? '') !== 'safe')),
    'safe' => count(array_filter($people, static fn ($p) => ($p['status'] ?? '') === 'safe')),
]);

accCsvDownload(
    'emergenza_raccolta_' . $branchSlug . '_' . $stamp . '.csv',
    [
        'Stato',
        'Nome',
        'Tipo',
        'Azienda',
        'Referente',
        'Telefono referente',
        'Luogo',
        'Area',
        'Badge',
        'Conferma',
        'Punto indicato',
        'Confermato al punto',
        'Confermato alle',
        'Confermato da',
    ],
    $rows
);
