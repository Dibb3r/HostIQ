<?php

declare(strict_types=1);

/**
 * Bootstrap tenant on-prem (idempotente per slug).
 *
 * Uso:
 *   docker compose exec -T app php tools/bootstrap_onprem_tenant.php \
 *     --name='Acme SpA' --slug=acme \
 *     --admin-user=azienda.admin --admin-password='...' \
 *     --branch='Sede principale'
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Solo CLI.\n");
    exit(1);
}

require dirname(__DIR__) . '/db_connect.php';

hqEnsureTenantSchema($pdo);
hqEnsureRoomsSchema($pdo);

$opts = [
    'name' => '',
    'slug' => '',
    'admin-user' => 'azienda.admin',
    'admin-password' => '',
    'admin-name' => 'Amministratore aziendale',
    'admin-email' => '',
    'branch' => 'Sede principale',
    'max-users' => '50',
];

foreach (array_slice($argv, 1) as $arg) {
    if (!str_starts_with($arg, '--') || !str_contains($arg, '=')) {
        continue;
    }
    [$k, $v] = explode('=', substr($arg, 2), 2);
    if (array_key_exists($k, $opts)) {
        $opts[$k] = $v;
    }
}

$name = trim($opts['name']);
if ($name === '') {
    fwrite(STDERR, "Obbligatorio: --name='Ragione sociale'\n");
    exit(1);
}

$slug = strtolower(trim($opts['slug']));
if ($slug === '') {
    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?: 'cliente';
    $slug = trim($slug, '-') ?: 'cliente';
}
if (!preg_match('/^[a-z0-9\-]+$/', $slug)) {
    fwrite(STDERR, "Slug non valido: {$slug}\n");
    exit(1);
}

$adminUser = trim($opts['admin-user']);
$adminPass = (string) $opts['admin-password'];
$adminName = trim($opts['admin-name']) ?: 'Amministratore aziendale';
$adminEmail = strtolower(trim($opts['admin-email']));
$branchName = trim($opts['branch']) ?: 'Sede principale';
$maxUsers = max(1, (int) $opts['max-users']);

if ($adminUser === '') {
    fwrite(STDERR, "Obbligatorio: --admin-user=...\n");
    exit(1);
}
if (strlen($adminPass) < 8) {
    fwrite(STDERR, "Password company_admin troppo corta (min 8).\n");
    exit(1);
}

$existing = hqCompanyBySlug($pdo, $slug);
$payload = [
    'name' => $name,
    'slug' => $slug,
    'plan' => 'business',
    'status' => 'active',
    'billing_status' => 'ok',
    'deployment_mode' => 'onprem',
    'max_users' => $maxUsers,
    'billed_users' => $maxUsers,
    'notes' => 'Tenant on-prem bootstrap automatico',
];
if ($existing) {
    $companyId = hqSaveCompany($pdo, $payload, (int) $existing['id']);
    echo "company=updated id={$companyId} slug={$slug}\n";
} else {
    $companyId = hqSaveCompany($pdo, $payload);
    echo "company=created id={$companyId} slug={$slug}\n";
}

accSetSetting($pdo, 'company_name', $name);

$priv = implode(',', array_keys(accPrivilegeList()));
$hash = password_hash($adminPass, PASSWORD_DEFAULT);
$st = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
$st->execute([$adminUser]);
$uid = (int) ($st->fetchColumn() ?: 0);
if ($uid > 0) {
    $pdo->prepare(
        "UPDATE users SET password=?, full_name=?, email=?, role='company_admin', privileges=?, company_id=?, status='active' WHERE id=?"
    )->execute([
        $hash,
        $adminName,
        $adminEmail !== '' ? $adminEmail : null,
        $priv,
        $companyId,
        $uid,
    ]);
    echo "company_admin=updated user={$adminUser} id={$uid}\n";
} else {
    $pdo->prepare(
        "INSERT INTO users (username, password, full_name, email, role, privileges, company_id, status)
         VALUES (?,?,?,?,'company_admin',?,?,'active')"
    )->execute([
        $adminUser,
        $hash,
        $adminName,
        $adminEmail !== '' ? $adminEmail : null,
        $priv,
        $companyId,
    ]);
    $uid = (int) $pdo->lastInsertId();
    echo "company_admin=created user={$adminUser} id={$uid}\n";
}

$st = $pdo->prepare('SELECT id FROM branches WHERE company_id = ? ORDER BY is_hq DESC, id ASC LIMIT 1');
$st->execute([$companyId]);
$branchId = (int) ($st->fetchColumn() ?: 0);
if ($branchId <= 0) {
    $branchId = hqSaveBranch($pdo, [
        'company_id' => $companyId,
        'name' => $branchName,
        'code' => 'HQ',
        'is_hq' => 1,
        'address' => '',
    ]);
    echo "branch=created id={$branchId} name={$branchName}\n";
} else {
    $pdo->prepare('UPDATE branches SET name = ?, company_id = ? WHERE id = ?')
        ->execute([$branchName, $companyId, $branchId]);
    echo "branch=updated id={$branchId} name={$branchName}\n";
}

$gateCount = (int) $pdo->query('SELECT COUNT(*) FROM gates')->fetchColumn();
$gateUrl = '';
if ($gateCount === 0) {
    $token = bin2hex(random_bytes(24));
    $pdo->prepare('INSERT INTO gates (name, sd_branch_id, token) VALUES (?, 0, ?)')
        ->execute(['Ingresso principale', $token]);
    $gateUrl = accAppUrl('kiosk/index.php?g=' . $token);
    echo "gate=created\n";
} else {
    $token = (string) $pdo->query('SELECT token FROM gates ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($token !== '') {
        $gateUrl = accAppUrl('kiosk/index.php?g=' . $token);
    }
    echo "gate=existing count={$gateCount}\n";
}

echo "deployment_mode=onprem\n";
echo "login_url=" . accAppUrl('login.php') . "\n";
if ($gateUrl !== '') {
    echo "kiosk_url={$gateUrl}\n";
}

echo "OK bootstrap on-prem completato.\n";
