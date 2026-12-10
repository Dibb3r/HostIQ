<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEnsureTenantSchema($pdo);

$companies = hqCompanies($pdo);
$privDefs = accPrivilegeList();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $username = trim((string) ($_POST['username'] ?? ''));
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $role = (string) ($_POST['role'] ?? 'reception');
            if (!in_array($role, ['platform', 'company_admin', 'reception'], true)) {
                $role = 'reception';
            }
            $companyId = (int) ($_POST['company_id'] ?? 0);
            if ($role === 'platform') {
                $companyId = 0;
            } elseif ($companyId <= 0) {
                throw new InvalidArgumentException('Assegna un’azienda ai ruoli non platform.');
            }
            $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
            $password = (string) ($_POST['password'] ?? '');
            $privCsv = $role === 'reception'
                ? implode(',', accParsePrivileges(implode(',', array_keys(array_filter((array) ($_POST['priv'] ?? []))))))
                : implode(',', array_keys($privDefs));
            if ($username === '' || $name === '') {
                throw new InvalidArgumentException('Nome e utente obbligatori.');
            }
            if ($id <= 0) {
                if (strlen($password) < 8) {
                    throw new InvalidArgumentException('Password minimo 8 caratteri.');
                }
                $pdo->prepare(
                    'INSERT INTO users (username, password, full_name, email, role, privileges, company_id, status)
                     VALUES (?,?,?,?,?,?,?,?)'
                )->execute([
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    $name,
                    $email !== '' ? $email : null,
                    $role === 'company_admin' ? 'company_admin' : $role,
                    $privCsv,
                    $companyId > 0 ? $companyId : null,
                    $status,
                ]);
                accFlash('Utente creato.');
            } else {
                if ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new InvalidArgumentException('Password minimo 8 caratteri.');
                    }
                    $pdo->prepare(
                        'UPDATE users SET username=?, full_name=?, email=?, role=?, privileges=?, company_id=?, status=?, password=? WHERE id=?'
                    )->execute([
                        $username, $name, $email !== '' ? $email : null, $role, $privCsv,
                        $companyId > 0 ? $companyId : null, $status,
                        password_hash($password, PASSWORD_DEFAULT), $id,
                    ]);
                } else {
                    $pdo->prepare(
                        'UPDATE users SET username=?, full_name=?, email=?, role=?, privileges=?, company_id=?, status=? WHERE id=?'
                    )->execute([
                        $username, $name, $email !== '' ? $email : null, $role, $privCsv,
                        $companyId > 0 ? $companyId : null, $status, $id,
                    ]);
                }
                accFlash('Utente aggiornato.');
            }
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('platform/users.php');
}

$users = $pdo->query(
    'SELECT u.*, c.name AS company_name FROM users u
     LEFT JOIN companies c ON c.id = u.company_id
     ORDER BY FIELD(u.role, \'platform\',\'company_admin\',\'admin\',\'reception\'), u.full_name'
)->fetchAll() ?: [];
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
foreach ($users as $u) {
    if ((int) $u['id'] === $editId) {
        $edit = $u;
        break;
    }
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Utenti platform', 'platform/users.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2><?php echo $edit ? 'Modifica utente' : 'Nuovo utente'; ?></h2>
            <p><strong>Platform</strong> = tu (Core-One). <strong>Responsabile azienda</strong> = chi gestisce dati, O365, sedi e reception del cliente.</p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
        <div class="hq-form-grid">
            <label>Nome <input name="full_name" required value="<?php echo e((string) ($edit['full_name'] ?? '')); ?>"></label>
            <label>Utente <input name="username" required value="<?php echo e((string) ($edit['username'] ?? '')); ?>" autocomplete="off"></label>
            <label>Email <input name="email" type="email" value="<?php echo e((string) ($edit['email'] ?? '')); ?>"></label>
            <label>Password <?php echo $edit ? '(opzionale)' : ''; ?>
                <input name="password" type="password" minlength="8" autocomplete="new-password" <?php echo $edit ? '' : 'required'; ?>>
            </label>
            <label>Ruolo
                <select name="role" id="hq-role">
                    <?php
                    $cur = accNormalizeRole((string) ($edit['role'] ?? 'company_admin'));
                    foreach (['platform' => 'Platform Core-One', 'company_admin' => 'Responsabile azienda', 'reception' => 'Reception'] as $k => $lab):
                    ?>
                        <option value="<?php echo $k; ?>" <?php echo $cur === $k ? 'selected' : ''; ?>><?php echo e($lab); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Azienda
                <select name="company_id" id="hq-company">
                    <option value="0">— (solo platform) —</option>
                    <?php foreach ($companies as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) ($edit['company_id'] ?? 0) === (int) $c['id'] ? 'selected' : ''; ?>>
                            <?php echo e((string) $c['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Stato
                <select name="status">
                    <option value="active" <?php echo (($edit['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>active</option>
                    <option value="inactive" <?php echo (($edit['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>inactive</option>
                </select>
            </label>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Salva</button>
            <?php if ($edit): ?><a class="btn" href="<?php echo e(accAppUrl('platform/users.php')); ?>">Annulla</a><?php endif; ?>
        </div>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Elenco</h2></div></header>
    <div class="hq-table-wrap">
        <table class="hq-table">
            <thead><tr><th>Persona</th><th>Ruolo</th><th>Azienda</th><th>Stato</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <strong><?php echo e((string) $u['full_name']); ?></strong>
                        <div class="hq-muted"><?php echo e((string) $u['username']); ?><?php echo !empty($u['email']) ? ' · ' . e((string) $u['email']) : ''; ?></div>
                    </td>
                    <td><?php echo e(accRoleLabel((string) $u['role'])); ?></td>
                    <td><?php echo e((string) ($u['company_name'] ?? '—')); ?></td>
                    <td><?php echo e((string) $u['status']); ?></td>
                    <td><a class="btn" href="<?php echo e(accAppUrl('platform/users.php?edit=' . (int) $u['id'])); ?>">Modifica</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php accLayoutEnd(); ?>
