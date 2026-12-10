<?php

declare(strict_types=1);

/**
 * Dati di esempio generici per Accoglienza (locale).
 * Uso: php tools/seed_examples.php
 *      php tools/seed_examples.php --reset   (cancella solo i dati di esempio e li ricrea)
 */
require_once dirname(__DIR__, 2) . '/_security/bootstrap.php';
prascoRequireCli();

require_once dirname(__DIR__) . '/db_connect.php';

$reset = in_array('--reset', $argv, true);

function seedMark(): string
{
    return '[esempio]';
}

function seedDay(string $relative, string $time = '09:30:00'): string
{
    return (new DateTimeImmutable($relative, accTimezone()))->format('Y-m-d') . ' ' . $time;
}

if ($reset) {
    $pdo->exec("DELETE FROM visits WHERE notes LIKE '%" . seedMark() . "%' OR company LIKE 'Demo %' OR visitor_name LIKE 'Demo %'");
    $pdo->exec("DELETE FROM badges WHERE code LIKE 'V-%' OR code LIKE 'C-%'");
    $pdo->exec("DELETE FROM people WHERE company LIKE 'Demo %' OR full_name LIKE 'Demo %'");
    $pdo->exec("DELETE FROM zones WHERE name LIKE 'Demo %'");
    echo "Esempi precedenti rimossi.\n";
}

$branchId = accDefaultBranchId();
if ($branchId <= 0) {
    fwrite(STDERR, "Nessuna sede da Prenotazione sale.\n");
    exit(1);
}
$branchName = accBranchName($branchId);

$zones = [
    'Demo Arrivi',
    'Demo Collaudo',
    'Demo Spedizioni',
];
$zoneIds = [];
foreach ($zones as $i => $name) {
    $st = $pdo->prepare("SELECT id FROM zones WHERE name = ? AND sd_branch_id = ? AND kind = 'warehouse' LIMIT 1");
    $st->execute([$name, $branchId]);
    $id = (int) ($st->fetchColumn() ?: 0);
    if ($id <= 0) {
        $pdo->prepare("INSERT INTO zones (name, sd_branch_id, kind, sort_order, active) VALUES (?, ?, 'warehouse', ?, 1)")
            ->execute([$name, $branchId, $i + 1]);
        $id = (int) $pdo->lastInsertId();
    }
    $zoneIds[$name] = $id;
}

$offices = [
    'Demo Ufficio Amministrazione',
    'Demo Ufficio Commerciale',
    'Demo Ufficio Tecnico',
];
$officeIds = [];
foreach ($offices as $i => $name) {
    $st = $pdo->prepare("SELECT id FROM zones WHERE name = ? AND sd_branch_id = ? AND kind = 'office' LIMIT 1");
    $st->execute([$name, $branchId]);
    $id = (int) ($st->fetchColumn() ?: 0);
    if ($id <= 0) {
        $pdo->prepare("INSERT INTO zones (name, sd_branch_id, kind, sort_order, active) VALUES (?, ?, 'office', ?, 1)")
            ->execute([$name, $branchId, $i + 1]);
        $id = (int) $pdo->lastInsertId();
    }
    $officeIds[$name] = $id;
}

$hosts = [];
$sd = accSdPdo();
if ($sd) {
    $hosts = $sd->query(
        "SELECT id, full_name, email FROM users
         WHERE status = 'active' AND role <> 'supplier' AND email <> ''
         ORDER BY full_name LIMIT 8"
    )->fetchAll() ?: [];
}
if (!$hosts) {
    $hosts = [
        ['id' => null, 'full_name' => 'Referente Demo Ufficio', 'email' => 'referente.ufficio@example.com'],
        ['id' => null, 'full_name' => 'Referente Demo Magazzino', 'email' => 'referente.magazzino@example.com'],
    ];
}

$rooms = ['Uffici', 'Sala TO1', 'Sala TO2', 'Sala Roma1'];
$gateId = (int) ($pdo->query('SELECT id FROM gates WHERE active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

$people = [
    ['Demo Luca Bianchi', 'Demo Tech Service', 'visitor', 'luca.bianchi@demo-tech.example', '3331001001'],
    ['Demo Sara Conti', 'Demo SoftLab', 'visitor', 'sara.conti@demo-softlab.example', '3331001002'],
    ['Demo Marco Esposito', 'Demo Logistica Nord', 'visitor', 'marco.esposito@demo-logi.example', '3331001003'],
    ['Demo Giulia Romano', 'Demo Audit Partner', 'consultant', 'giulia.romano@demo-audit.example', '3331001004'],
    ['Demo Paolo Ricci', 'Demo Facility Plus', 'consultant', 'paolo.ricci@demo-facility.example', '3331001005'],
    ['Demo Elena Greco', 'Demo Formazione Esterna', 'visitor', 'elena.greco@demo-form.example', '3331001006'],
    ['Demo Andrea Moretti', 'Demo Sicurezza Group', 'visitor', 'andrea.moretti@demo-sic.example', '3331001007'],
    ['Demo Chiara Fontana', 'Demo Marketing Hub', 'visitor', 'chiara.fontana@demo-mkt.example', '3331001008'],
    ['Demo Roberto Serra', 'Demo Auto Parts', 'visitor', 'roberto.serra@demo-parts.example', '3331001009'],
    ['Demo Martina Russo', 'Demo Consulenza IT', 'consultant', 'martina.russo@demo-it.example', '3331001010'],
];

$personIds = [];
$badgeByPerson = [];
foreach ($people as $row) {
    [$name, $company, $category, $email, $phone] = $row;
    $personId = accSavePerson($pdo, $name, $company, $email, $phone, $category);
    $personIds[$name] = $personId;
    if ($category === 'consultant') {
        $badge = accIssueBadge($pdo, 'consultant', $personId, null);
        // Referente permanente sul badge (non scelto al totem come un invito).
        if ($hosts) {
            [$hostId, $hostName, $hostEmail] = seedHost($hosts, count($badgeByPerson));
            $pdo->prepare(
                'UPDATE badges
                 SET host_user_id = ?, host_name = ?, host_email = ?
                 WHERE id = ?'
            )->execute([$hostId, $hostName, $hostEmail, (int) $badge['id']]);
            $badge['host_user_id'] = $hostId;
            $badge['host_name'] = $hostName;
            $badge['host_email'] = $hostEmail;
        }
        $badgeByPerson[$name] = $badge;
    }
}

$note = seedMark() . ' dati generati in locale.';

/** @return array{0:?int,1:string,2:string} */
function seedHost(array $hosts, int $index): array
{
    $host = $hosts[$index % count($hosts)];
    return [
        isset($host['id']) ? (int) $host['id'] : null,
        (string) $host['full_name'],
        strtolower(trim((string) ($host['email'] ?? ''))),
    ];
}

function seedInsertVisit(PDO $pdo, array $data): void
{
    $cols = array_keys($data);
    $place = implode(',', array_fill(0, count($cols), '?'));
    $pdo->prepare(
        'INSERT INTO visits (' . implode(',', $cols) . ') VALUES (' . $place . ')'
    )->execute(array_values($data));
}

// --- Presenti adesso ---
$inside = [
    [
        'name' => 'Demo Luca Bianchi',
        'area' => 'office',
        'place' => 'Sala TO1',
        'host' => 0,
        'from' => seedDay('today', '08:40:00'),
        'until' => seedDay('today', '12:30:00'),
        'source' => 'invite',
        'title' => 'Riunione fornitore Demo Soft',
    ],
    [
        'name' => 'Demo Giulia Romano',
        'area' => 'office',
        'place' => 'Demo Ufficio Tecnico',
        'office' => 'Demo Ufficio Tecnico',
        'host' => 1,
        'from' => seedDay('today', '09:05:00'),
        'until' => null,
        'source' => 'walkin',
        'title' => '',
        'use_consultant_badge' => true,
    ],
    [
        'name' => 'Demo Marco Esposito',
        'area' => 'warehouse',
        'place' => 'Demo Spedizioni',
        'zone' => 'Demo Spedizioni',
        'host' => 2,
        'from' => seedDay('today', '07:55:00'),
        'until' => seedDay('today', '16:00:00'),
        'source' => 'walkin',
        'title' => '',
    ],
    [
        'name' => 'Demo Paolo Ricci',
        'area' => 'warehouse',
        'place' => 'Demo Collaudo',
        'zone' => 'Demo Collaudo',
        'host' => 3,
        'from' => seedDay('today', '08:15:00'),
        'until' => null,
        'source' => 'walkin',
        'title' => '',
        'use_consultant_badge' => true,
    ],
];

foreach ($inside as $i => $row) {
    [$hostId, $hostName, $hostEmail] = seedHost($hosts, (int) $row['host']);
    $person = $people[array_search($row['name'], array_column($people, 0), true)];
    $category = $person[2];
    $personId = $personIds[$row['name']];
    if (!empty($row['use_consultant_badge'])) {
        $badge = $badgeByPerson[$row['name']];
    } else {
        $badge = accIssueBadge($pdo, 'visitor', $personId, null);
    }
    seedInsertVisit($pdo, [
        'person_id' => $personId,
        'badge_id' => (int) $badge['id'],
        'badge_code' => (string) $badge['code'],
        'category' => $category,
        'source' => $row['source'],
        'status' => 'in',
        'gate_id' => $gateId ?: null,
        'sd_branch_id' => $branchId,
        'branch_name' => $branchName,
        'host_user_id' => $hostId ?: null,
        'host_name' => $hostName,
        'host_email' => $hostEmail,
        'host_phone' => '011' . str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT),
        'area' => $row['area'],
        'place_label' => $row['place'],
        'zone_id' => isset($row['zone'])
            ? $zoneIds[$row['zone']]
            : (isset($row['office']) ? $officeIds[$row['office']] : null),
        'title' => $row['title'],
        'visitor_name' => $row['name'],
        'visitor_email' => $person[3],
        'company' => $person[1],
        'visitor_phone' => $person[4],
        'expected_from' => $row['source'] === 'invite' ? $row['from'] : null,
        'expected_until' => $row['until'],
        'token' => accToken(),
        'checked_in_at' => $row['from'],
        'notes' => $note,
    ]);
}

// --- Attesi oggi (invito da sala) ---
$expected = [
    ['Demo Sara Conti', 'Sala TO2', '14:00:00', '16:00:00', 'Demo Kick-off progetto', 4],
    ['Demo Elena Greco', 'Sala Roma1', '15:30:00', '17:00:00', 'Demo formazione sicurezza', 5],
];
foreach ($expected as $i => $row) {
    [$hostId, $hostName, $hostEmail] = seedHost($hosts, $row[5]);
    $person = $people[array_search($row[0], array_column($people, 0), true)];
    seedInsertVisit($pdo, [
        'person_id' => $personIds[$row[0]],
        'badge_id' => null,
        'badge_code' => '',
        'category' => 'visitor',
        'source' => 'invite',
        'status' => 'expected',
        'gate_id' => null,
        'sd_branch_id' => $branchId,
        'branch_name' => $branchName,
        'host_user_id' => $hostId ?: null,
        'host_name' => $hostName,
        'host_email' => $hostEmail,
        'host_phone' => '',
        'area' => 'office',
        'place_label' => $row[1],
        'zone_id' => null,
        'title' => $row[4],
        'visitor_name' => $row[0],
        'visitor_email' => $person[3],
        'company' => $person[1],
        'visitor_phone' => $person[4],
        'expected_from' => seedDay('today', $row[2]),
        'expected_until' => seedDay('today', $row[3]),
        'token' => accToken(),
        'qr_sent_at' => seedDay('today', '07:00:00'),
        'notes' => $note,
    ]);
}

// --- Storico uscite (ultimi giorni) ---
$history = [
    ['Demo Chiara Fontana', 'office', 'Sala Roma1', null, 'walkin', '-1 day', '10:10:00', '12:40:00', 6],
    ['Demo Andrea Moretti', 'warehouse', 'Demo Arrivi', 'Demo Arrivi', 'walkin', '-1 day', '08:20:00', '11:05:00', 0],
    ['Demo Roberto Serra', 'office', 'Uffici', null, 'invite', '-2 days', '09:00:00', '10:15:00', 1],
    ['Demo Sara Conti', 'office', 'Sala TO1', null, 'invite', '-2 days', '14:30:00', '16:10:00', 2],
    ['Demo Elena Greco', 'office', 'Uffici', null, 'reception', '-3 days', '09:40:00', '11:20:00', 3],
    ['Demo Martina Russo', 'warehouse', 'Demo Collaudo', 'Demo Collaudo', 'walkin', '-3 days', '08:00:00', '17:10:00', 4],
    ['Demo Luca Bianchi', 'office', 'Sala TO2', null, 'invite', '-4 days', '11:00:00', '12:00:00', 5],
    ['Demo Marco Esposito', 'warehouse', 'Demo Spedizioni', 'Demo Spedizioni', 'walkin', '-5 days', '07:45:00', '15:30:00', 6],
    ['Demo Chiara Fontana', 'office', 'Uffici', null, 'walkin', '-6 days', '15:00:00', '16:20:00', 0],
    ['Demo Andrea Moretti', 'office', 'Sala TO1', null, 'invite', '-7 days', '09:30:00', '11:00:00', 1],
    ['Demo Roberto Serra', 'warehouse', 'Demo Arrivi', 'Demo Arrivi', 'walkin', '-8 days', '10:00:00', '13:45:00', 2],
    ['Demo Martina Russo', 'office', 'Uffici', null, 'walkin', '-9 days', '08:50:00', '18:00:00', 3],
];

foreach ($history as $i => $row) {
    [$name, $area, $place, $zone, $source, $day, $inTime, $outTime, $hostIdx] = $row;
    [$hostId, $hostName, $hostEmail] = seedHost($hosts, $hostIdx);
    $personRow = $people[array_search($name, array_column($people, 0), true)];
    $category = $personRow[2];
    $personId = $personIds[$name];
    if ($category === 'consultant') {
        $badge = $badgeByPerson[$name];
    } else {
        $badge = accIssueBadge($pdo, 'visitor', $personId, null);
        $pdo->prepare("UPDATE badges SET status = 'returned' WHERE id = ?")->execute([(int) $badge['id']]);
    }
    $inAt = seedDay($day, $inTime);
    $outAt = seedDay($day, $outTime);
    seedInsertVisit($pdo, [
        'person_id' => $personId,
        'badge_id' => (int) $badge['id'],
        'badge_code' => (string) $badge['code'],
        'category' => $category,
        'source' => $source,
        'status' => 'out',
        'gate_id' => $gateId ?: null,
        'sd_branch_id' => $branchId,
        'branch_name' => $branchName,
        'host_user_id' => $hostId ?: null,
        'host_name' => $hostName,
        'host_email' => $hostEmail,
        'host_phone' => '',
        'area' => $area,
        'place_label' => $place,
        'zone_id' => $zone ? $zoneIds[$zone] : null,
        'title' => $source === 'invite' ? 'Demo riunione chiusa' : '',
        'visitor_name' => $name,
        'visitor_email' => $personRow[3],
        'company' => $personRow[1],
        'visitor_phone' => $personRow[4],
        'expected_from' => $source === 'invite' ? $inAt : null,
        'expected_until' => $source === 'invite' ? $outAt : null,
        'token' => accToken(),
        'checked_in_at' => $inAt,
        'checked_out_at' => $outAt,
        'created_at' => $inAt,
        'notes' => $note,
    ]);
}

$in = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'in' AND notes LIKE '%[esempio]%'")->fetchColumn();
$out = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'out' AND notes LIKE '%[esempio]%'")->fetchColumn();
$exp = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'expected' AND notes LIKE '%[esempio]%'")->fetchColumn();

echo "Esempi pronti.\n";
echo "In sede: {$in}\n";
echo "Attesi: {$exp}\n";
echo "Storico usciti: {$out}\n";
echo "Zone demo: " . implode(', ', $zones) . "\n";
echo "Uffici demo: " . implode(', ', $offices) . "\n";
echo "Presenti: " . accAppUrl('index.php') . "\n";
echo "Storico: " . accAppUrl('history.php') . "\n";
echo "Emergenza: " . accAppUrl('emergenza.php') . "\n";
echo "Per rifare da zero: php tools/seed_examples.php --reset\n";
