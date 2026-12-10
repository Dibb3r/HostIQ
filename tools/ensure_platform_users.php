<?php

declare(strict_types=1);

/**
 * Assicura account platform Core-One (admin + alias coreone).
 * Password di coreone = stessa di admin se creato ora; altrimenti non la cambia.
 */
require dirname(__DIR__) . '/db_connect.php';

hqEnsureTenantSchema($pdo);
$priv = implode(',', array_keys(accPrivilegeList()));

$st = $pdo->prepare("SELECT * FROM users WHERE username = 'admin' LIMIT 1");
$st->execute();
$admin = $st->fetch();
if (!$admin) {
    fwrite(STDERR, "Utente admin non trovato: esegui install.php prima.\n");
    exit(1);
}

$pdo->prepare(
    "UPDATE users SET role = 'platform', company_id = NULL, privileges = ?,
        full_name = COALESCE(NULLIF(full_name, ''), 'Core-One'),
        email = COALESCE(NULLIF(email, ''), 'support@core-one.eu')
     WHERE id = ?"
)->execute([$priv, (int) $admin['id']]);
echo "admin id={$admin['id']} → platform\n";

$st = $pdo->prepare("SELECT * FROM users WHERE username = 'coreone' LIMIT 1");
$st->execute();
$core = $st->fetch();
if ($core) {
    $pdo->prepare(
        "UPDATE users SET role = 'platform', company_id = NULL, privileges = ?, status = 'active',
            full_name = COALESCE(NULLIF(full_name, ''), 'Giuseppe · Core-One'),
            email = COALESCE(NULLIF(email, ''), 'support@core-one.eu')
         WHERE id = ?"
    )->execute([$priv, (int) $core['id']]);
    echo "coreone id={$core['id']} → platform (password invariata)\n";
} else {
    $pdo->prepare(
        "INSERT INTO users (username, password, full_name, email, role, privileges, company_id, status)
         VALUES ('coreone', ?, 'Giuseppe · Core-One', 'support@core-one.eu', 'platform', ?, NULL, 'active')"
    )->execute([(string) $admin['password'], $priv]);
    echo 'coreone id=' . (int) $pdo->lastInsertId() . " → platform (stessa password di admin)\n";
}

// Tenant di default se manca (azienda già presente dall'install)
$n = (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();
if ($n === 0) {
    $pdo->prepare(
        "INSERT INTO companies (slug, name, plan, status, billing_status) VALUES ('azienda', 'Azienda', 'trial', 'active', 'trialing')"
    )->execute();
    echo "created company Azienda\n";
}

foreach ($pdo->query('SELECT id, username, role, company_id FROM users ORDER BY id') as $u) {
    echo $u['id'] . '|' . $u['username'] . '|' . $u['role'] . '|' . ($u['company_id'] ?? 'null') . PHP_EOL;
}
