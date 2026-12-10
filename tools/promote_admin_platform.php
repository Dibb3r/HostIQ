<?php

declare(strict_types=1);

require dirname(__DIR__) . '/db_connect.php';

hqEnsureTenantSchema($pdo);
$priv = implode(',', array_keys(accPrivilegeList()));
$st = $pdo->prepare("SELECT id, role, company_id FROM users WHERE username = 'admin' LIMIT 1");
$st->execute();
$row = $st->fetch();
if (!$row) {
    fwrite(STDERR, "Utente admin non trovato.\n");
    exit(1);
}
$pdo->prepare(
    "UPDATE users SET role = 'platform', company_id = NULL, privileges = ? WHERE id = ?"
)->execute([$priv, (int) $row['id']]);

echo "admin id={$row['id']} → platform (password invariata)\n";
$all = $pdo->query('SELECT id, username, role, company_id FROM users ORDER BY id')->fetchAll();
foreach ($all as $u) {
    echo $u['id'] . '|' . $u['username'] . '|' . $u['role'] . '|' . ($u['company_id'] ?? 'null') . PHP_EOL;
}
