<?php

declare(strict_types=1);

/**
 * Seed: azienda Demo + platform Core-One + 2 responsabili + anagrafiche casuali.
 * Uso: docker compose exec -T app php tools/seed_demo_company.php
 */

require dirname(__DIR__) . '/db_connect.php';

hqEnsureTenantSchema($pdo);
hqEnsureRoomsSchema($pdo);

$firstNames = [
    'Luca', 'Giulia', 'Marco', 'Chiara', 'Andrea', 'Francesca', 'Matteo', 'Elena',
    'Alessandro', 'Sara', 'Davide', 'Valentina', 'Simone', 'Martina', 'Federico', 'Ilaria',
    'Riccardo', 'Alice', 'Stefano', 'Greta', 'Nicola', 'Beatrice', 'Paolo', 'Sofia',
];
$lastNames = [
    'Rossi', 'Bianchi', 'Ferrari', 'Romano', 'Esposito', 'Colombo', 'Ricci', 'Marino',
    'Greco', 'Bruno', 'Gallo', 'Conti', 'De Luca', 'Mancini', 'Costa', 'Giordano',
    'Rizzo', 'Lombardi', 'Moretti', 'Barbieri', 'Fontana', 'Santoro', 'Mariani', 'Rinaldi',
];
$companiesExt = [
    'NordLogistica Srl', 'Alpi Facility', 'Veneta Soft', 'Mediterranea Food',
    'TechBridge Spa', 'Orizzonte Consulenze', 'BluePeak IT', 'Eden Servizi',
    'QuattroStagioni SpA', 'Lumen Energy', 'Atlas Partner', 'Prisma Retail',
];

function rndName(array $first, array $last): string
{
    return $first[array_rand($first)] . ' ' . $last[array_rand($last)];
}

function upsertUser(PDO $pdo, string $username, string $password, string $name, string $role, ?int $companyId, string $email = ''): int
{
    $st = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $st->execute([$username]);
    $id = (int) ($st->fetchColumn() ?: 0);
    $priv = implode(',', array_keys(accPrivilegeList()));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if ($id > 0) {
        $pdo->prepare(
            'UPDATE users SET password=?, full_name=?, email=?, role=?, privileges=?, company_id=?, status=\'active\' WHERE id=?'
        )->execute([$hash, $name, $email !== '' ? $email : null, $role, $priv, $companyId, $id]);
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO users (username, password, full_name, email, role, privileges, company_id, status)
         VALUES (?,?,?,?,?,?,?,\'active\')'
    )->execute([$username, $hash, $name, $email !== '' ? $email : null, $role, $priv, $companyId]);
    return (int) $pdo->lastInsertId();
}

// --- Company Demo ---
$demo = hqCompanyBySlug($pdo, 'demo');
if (!$demo) {
    $demoId = hqSaveCompany($pdo, [
        'name' => 'Demo SpA',
        'slug' => 'demo',
        'plan' => 'business',
        'status' => 'active',
        'billing_status' => 'ok',
        'billing_email' => 'billing@demo.example',
        'max_users' => 25,
        'notes' => 'Azienda dimostrativa HostIQ',
    ]);
} else {
    $demoId = (int) $demo['id'];
    hqSaveCompany($pdo, [
        'name' => 'Demo SpA',
        'slug' => 'demo',
        'plan' => 'business',
        'status' => 'active',
        'billing_status' => 'ok',
        'billing_email' => 'billing@demo.example',
        'max_users' => 25,
        'notes' => 'Azienda dimostrativa HostIQ',
    ], $demoId);
}
accSetSetting($pdo, 'company_name', 'Demo SpA');
echo "company_id={$demoId}\n";

// Attach existing default company rows if any leftover "Azienda"
$pdo->prepare("UPDATE companies SET status='churned' WHERE slug <> 'demo' AND name IN ('Azienda')")->execute();

// Branches / room for demo
$branches = hqLocalBranches($pdo, false, $demoId);
$branchId = 0;
foreach ($branches as $b) {
    if ((int) ($b['id'] ?? 0) > 0) {
        $branchId = (int) $b['id'];
        break;
    }
}
if ($branchId <= 0) {
    $branchId = hqSaveBranch($pdo, [
        'company_id' => $demoId,
        'name' => 'Sede Milano',
        'code' => 'MI',
        'is_hq' => 1,
        'address' => 'Via Demo 1, Milano',
    ]);
}
if (!hqRooms($pdo, $branchId, false)) {
    hqSaveRoom($pdo, ['branch_id' => $branchId, 'name' => 'Sala Innovazione', 'location' => 'Piano 3', 'capacity' => 12]);
}
echo "branch_id={$branchId}\n";

// Platform (Core-One) = account locale `admin` (password già scelta dall’operatore: non sovrascrivere).
$st = $pdo->prepare("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
$st->execute();
$adminId = (int) ($st->fetchColumn() ?: 0);
$privAll = implode(',', array_keys(accPrivilegeList()));
if ($adminId > 0) {
    $pdo->prepare(
        "UPDATE users SET role='platform', company_id=NULL, privileges=?, full_name=COALESCE(NULLIF(full_name,''), 'Core-One'), email=COALESCE(email, 'support@core-one.eu') WHERE id=?"
    )->execute([$privAll, $adminId]);
    $platformId = $adminId;
    echo "platform_user=admin id={$platformId} (password invariata)\n";
} else {
    $platformId = upsertUser(
        $pdo,
        'admin',
        'Admin123!',
        'Core-One',
        'platform',
        null,
        'support@core-one.eu'
    );
    echo "platform_user=admin id={$platformId} (creato)\n";
}

// Alias coreone → stesso ruolo platform (password = hash admin se creato ora)
$st = $pdo->prepare("SELECT id FROM users WHERE username = 'coreone' LIMIT 1");
$st->execute();
if (!(int) ($st->fetchColumn() ?: 0)) {
    $stA = $pdo->prepare("SELECT password FROM users WHERE username = 'admin' LIMIT 1");
    $stA->execute();
    $hash = (string) ($stA->fetchColumn() ?: '');
    if ($hash !== '') {
        $pdo->prepare(
            "INSERT INTO users (username, password, full_name, email, role, privileges, company_id, status)
             VALUES ('coreone', ?, 'Giuseppe · Core-One', 'support@core-one.eu', 'platform', ?, NULL, 'active')"
        )->execute([$hash, $privAll]);
        echo "platform_alias=coreone (stessa password di admin)\n";
    }
} else {
    $pdo->prepare(
        "UPDATE users SET role='platform', company_id=NULL, privileges=? WHERE username='coreone'"
    )->execute([$privAll]);
    echo "platform_alias=coreone → platform\n";
}

// Due responsabili aziendali
$r1 = upsertUser($pdo, 'demo.admin', 'Demo-Admin1!', 'Laura Ferraris', 'company_admin', $demoId, 'laura.ferraris@demo.example');
$r2 = upsertUser($pdo, 'demo.hr', 'Demo-Hr1!', 'Marco Bellini', 'company_admin', $demoId, 'marco.bellini@demo.example');
echo "company_admins=demo.admin,demo.hr ({$r1},{$r2})\n";

// Reception
upsertUser($pdo, 'demo.reception', 'Demo-Desk1!', 'Anna Verdi', 'reception', $demoId, 'reception@demo.example');

// Clear previous demo people (same company) for idempotent re-seed of sample set
$pdo->prepare("DELETE FROM people WHERE company_id = ? AND email LIKE '%@demo.example'")->execute([$demoId]);

$counts = ['employee' => 8, 'supplier' => 6, 'client' => 6, 'consultant' => 3];
$created = 0;
foreach ($counts as $cat => $n) {
    for ($i = 0; $i < $n; $i++) {
        $name = rndName($firstNames, $lastNames);
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $name) ?: ('p' . $i));
        $email = $slug . '.' . $cat . '@demo.example';
        $ente = $cat === 'employee' ? 'Demo SpA' : $companiesExt[array_rand($companiesExt)];
        hqSavePerson($pdo, [
            'company_id' => $demoId,
            'full_name' => $name,
            'company' => $ente,
            'email' => $email,
            'phone' => '3' . random_int(30, 49) . random_int(1000000, 9999999),
            'category' => $cat,
        ]);
        $created++;
    }
}
echo "people_created={$created}\n";

// Sample RFID badges for a few employees / suppliers
$demoGateIds = array_map(
    static fn (array $g): int => (int) $g['id'],
    accRfidCompanyGates($pdo, $demoId)
);
$people = hqPeople($pdo, $demoId, 'employee');
$badgeNum = 100;
foreach (array_slice($people, 0, 3) as $p) {
    try {
        accRfidBadgeSave($pdo, [
            'company_id' => $demoId,
            'badge_number' => $badgeNum++,
            'rfid_code' => 'DEMO' . strtoupper(bin2hex(random_bytes(3))),
            'holder_kind' => 'employee',
            'status' => 'assigned',
            'holder_name' => $p['full_name'],
            'holder_email' => $p['email'],
            'holder_company' => 'Demo SpA',
            'person_id' => (int) $p['id'],
            'gate_ids' => $demoGateIds,
        ], 0);
    } catch (Throwable $e) {
        // ignore duplicates
    }
}
$sup = hqPeople($pdo, $demoId, 'supplier');
foreach (array_slice($sup, 0, 2) as $p) {
    try {
        accRfidBadgeSave($pdo, [
            'company_id' => $demoId,
            'badge_number' => $badgeNum++,
            'rfid_code' => 'SUP' . strtoupper(bin2hex(random_bytes(3))),
            'holder_kind' => 'supplier',
            'status' => 'assigned',
            'holder_name' => $p['full_name'],
            'holder_email' => $p['email'],
            'holder_company' => $p['company'],
            'person_id' => (int) $p['id'],
            'gate_ids' => $demoGateIds,
        ], 0);
    } catch (Throwable $e) {
        // ignore
    }
}

// Payment sample
$st = $pdo->prepare('SELECT COUNT(*) FROM company_payments WHERE company_id = ?');
$st->execute([$demoId]);
if ((int) $st->fetchColumn() === 0) {
    hqAddPayment($pdo, $demoId, 14900, 'paid', date('Y-m'), 'Canone Demo business');
}

echo "OK Demo SpA ready\n";
echo "Login platform (tu): admin / (la tua password)\n";
echo "Login azienda:       demo.admin / Demo-Admin1!\n";
echo "Login azienda:       demo.hr / Demo-Hr1!\n";
echo "Login desk:          demo.reception / Demo-Desk1!\n";
