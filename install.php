<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/security/bootstrap.php';
prascoDenyRemoteInstall();

require_once __DIR__ . '/includes/config_load.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/directory.php';

date_default_timezone_set(accCfg('APP_TIMEZONE', 'Europe/Rome'));

function accServerPdo(): PDO
{
    return new PDO(
        'mysql:host=' . accCfg('DB_HOST', 'db') . ';charset=utf8mb4',
        accCfg('DB_USER', 'hostiq'),
        accCfg('DB_PASS', accCfg('DB_PASSWORD', 'hostiq_dev')),
        accPdoOptions()
    );
}

function accInstallPdo(): PDO
{
    $name = accCfg('DB_NAME', 'hostiq');
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
        throw new RuntimeException('Nome database non valido.');
    }
    try {
        $server = accServerPdo();
        $server->exec(
            'CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        // Utente non-root: DB già creato da docker-compose
    }
    $pdo = new PDO(
        'mysql:host=' . accCfg('DB_HOST', 'db') . ';dbname=' . $name . ';charset=utf8mb4',
        accCfg('DB_USER', 'hostiq'),
        accCfg('DB_PASS', accCfg('DB_PASSWORD', 'hostiq_dev')),
        accPdoOptions()
    );
    migrateAccoglienzaSchema($pdo);
    return $pdo;
}

function accUserCount(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

function accCreateAdmin(PDO $pdo, string $username, string $password, string $name): void
{
    if (strlen($password) < 8) {
        throw new InvalidArgumentException('La password deve avere almeno 8 caratteri.');
    }
    // Primo utente install = platform Core-One (non admin del singolo cliente).
    $pdo->prepare(
        'INSERT INTO users (username, password, full_name, role, privileges, company_id) VALUES (?, ?, ?, \'platform\', ?, NULL)'
    )->execute([
        $username,
        password_hash($password, PASSWORD_DEFAULT),
        $name !== '' ? $name : $username,
        implode(',', array_keys(function_exists('accPrivilegeList') ? accPrivilegeList() : [])),
    ]);
}

$message = '';
$error = '';

try {
    $pdo = accInstallPdo();
} catch (Throwable $e) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    exit('Installazione non riuscita: verifica che MariaDB Docker sia su.');
}

if (PHP_SAPI === 'cli') {
    require_once __DIR__ . '/includes/helpers.php';
    if (accUserCount($pdo) === 0) {
        $username = 'admin';
        $password = '';
        $name = 'Amministratore';
        foreach (array_slice($argv, 1) as $arg) {
            if (str_starts_with($arg, '--user=')) {
                $username = substr($arg, 7);
            } elseif (str_starts_with($arg, '--password=')) {
                $password = substr($arg, 11);
            } elseif (str_starts_with($arg, '--name=')) {
                $name = substr($arg, 7);
            }
        }
        if ($password === '') {
            $password = 'HostIQ-Admin!' . bin2hex(random_bytes(2));
        }
        accCreateAdmin($pdo, $username, $password, $name);
        echo "Utente {$username} creato.\nPassword: {$password}\n";
    } else {
        echo "Già installato.\n";
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM gates')->fetchColumn() === 0) {
        $token = bin2hex(random_bytes(24));
        $pdo->prepare('INSERT INTO gates (name, sd_branch_id, token) VALUES (?, 0, ?)')
            ->execute(['Ingresso principale', $token]);
        echo 'Kiosk: ' . accAppUrl('kiosk/index.php?g=' . $token) . "\n";
    }
    exit;
}

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/brand.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accUserCount($pdo) === 0) {
    try {
        accCreateAdmin(
            $pdo,
            trim((string) ($_POST['username'] ?? 'admin')),
            (string) ($_POST['password'] ?? ''),
            trim((string) ($_POST['full_name'] ?? ''))
        );
        $message = 'Accesso creato. Ora puoi entrare.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$ready = accUserCount($pdo) > 0;
$product = accProductName();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Installa <?php echo e($product); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>">
    <?php echo accFaviconLinksHtml(); ?>
</head>
<body>
<main class="content login-panel">
    <p class="login-product"><?php echo e($product); ?></p>
    <h1>Installazione</h1>
    <?php if ($error): ?><p class="banner is-err"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($message): ?><p class="banner is-ok"><?php echo e($message); ?></p><?php endif; ?>
    <?php if ($ready): ?>
        <p>Il database è pronto.</p>
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('login.php')); ?>">Entra</a>
    <?php else: ?>
        <p class="lead">Crea il primo amministratore.</p>
        <form class="stack" method="post">
            <label>Nome <input name="full_name" required maxlength="160" value="Amministratore"></label>
            <label>Utente <input name="username" required maxlength="80" value="admin" autocomplete="username"></label>
            <label>Password <input name="password" type="password" required minlength="8" autocomplete="new-password"></label>
            <button class="btn btn-primary" type="submit">Crea admin</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
