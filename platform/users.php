<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEnsureTenantSchema($pdo);

$companies = hqCompanies($pdo);
$privDefs = accPrivilegeList();
$filterKeys = ['q', 'company', 'role', 'status'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $me = (int) (accUser()['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Utente non valido.');
            }
            if ($id === $me) {
                throw new InvalidArgumentException('Non puoi eliminare te stesso.');
            }
            $st = $pdo->prepare('SELECT id, username, full_name, role FROM users WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $target = $st->fetch();
            if (!$target) {
                throw new InvalidArgumentException('Utente non trovato.');
            }
            if (accNormalizeRole((string) ($target['role'] ?? '')) === 'platform') {
                $left = (int) $pdo->query(
                    "SELECT COUNT(*) FROM users WHERE role IN ('platform','admin') AND id <> " . (int) $id
                )->fetchColumn();
                if ($left < 1) {
                    throw new InvalidArgumentException('Non puoi eliminare l’ultimo account platform.');
                }
            }
            if (function_exists('hqUnlinkPersonFromUser')) {
                hqUnlinkPersonFromUser($pdo, $id);
            }
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            if (function_exists('accAudit')) {
                accAudit($pdo, 'user.delete', 'user', $id, [
                    'username' => (string) ($target['username'] ?? ''),
                    'full_name' => (string) ($target['full_name'] ?? ''),
                ]);
            }
            accFlash('Utente eliminato: ' . (string) ($target['full_name'] ?: $target['username']) . '.');
        } elseif ($action === 'save') {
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
            hqEnsurePasswordPolicySchema($pdo);
            if ($id <= 0) {
                if ($password !== '' && strlen($password) < 8) {
                    throw new InvalidArgumentException('Password minimo 8 caratteri (oppure lascia vuota).');
                }
                $creds = accCredentialsForNewLocalUser($username, $password);
                $pdo->prepare(
                    'INSERT INTO users (username, password, must_change_password, full_name, email, role, privileges, company_id, status)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $username,
                    $creds['hash'],
                    $creds['must_change'],
                    $name,
                    $email !== '' ? $email : null,
                    $role === 'company_admin' ? 'company_admin' : $role,
                    $privCsv,
                    $companyId > 0 ? $companyId : null,
                    $status,
                ]);
                $newId = (int) $pdo->lastInsertId();
                if ($newId > 0 && function_exists('hqSyncPersonFromUser')) {
                    hqSyncPersonFromUser($pdo, $newId);
                }
                $msg = 'Utente creato. Password temporanea: ' . $creds['password'];
                $mail = hqNotifyNewAccountCredentials(
                    $pdo,
                    $email,
                    $name,
                    $username,
                    $creds['password'],
                    'welcome',
                    $companyId > 0 ? $companyId : null
                );
                accFlash(hqAppendCredentialEmailNotice($msg, $mail, 'welcome'));
            } else {
                $resetInitial = !empty($_POST['reset_initial_access']);
                if ($resetInitial) {
                    if ($id === (int) (accUser()['id'] ?? 0)) {
                        throw new InvalidArgumentException('Non puoi ripristinare te stesso.');
                    }
                    $creds = accCredentialsForInitialReset($username);
                    $pdo->prepare(
                        'UPDATE users SET username=?, full_name=?, email=?, role=?, privileges=?, company_id=?, status=?,
                            password=?, must_change_password=1, password_changed_at=NULL WHERE id=?'
                    )->execute([
                        $username, $name, $email !== '' ? $email : null, $role, $privCsv,
                        $companyId > 0 ? $companyId : null, $status,
                        $creds['hash'], $id,
                    ]);
                    $msg = 'Credenziali reinviate. Password temporanea: ' . $creds['password'];
                    $mail = hqNotifyNewAccountCredentials(
                        $pdo,
                        $email,
                        $name,
                        $username,
                        $creds['password'],
                        'reset',
                        $companyId > 0 ? $companyId : null
                    );
                    accFlash(hqAppendCredentialEmailNotice($msg, $mail, 'reset'));
                } elseif ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new InvalidArgumentException('Password minimo 8 caratteri.');
                    }
                    $pdo->prepare(
                        'UPDATE users SET username=?, full_name=?, email=?, role=?, privileges=?, company_id=?, status=?,
                            password=?, must_change_password=1, password_changed_at=NULL WHERE id=?'
                    )->execute([
                        $username, $name, $email !== '' ? $email : null, $role, $privCsv,
                        $companyId > 0 ? $companyId : null, $status,
                        password_hash($password, PASSWORD_DEFAULT), $id,
                    ]);
                    accFlash('Utente aggiornato (cambio password obbligatorio al prossimo login).');
                } else {
                    $pdo->prepare(
                        'UPDATE users SET username=?, full_name=?, email=?, role=?, privileges=?, company_id=?, status=? WHERE id=?'
                    )->execute([
                        $username, $name, $email !== '' ? $email : null, $role, $privCsv,
                        $companyId > 0 ? $companyId : null, $status, $id,
                    ]);
                    accFlash('Utente aggiornato.');
                }
                if ($id > 0 && function_exists('hqSyncPersonFromUser')) {
                    hqSyncPersonFromUser($pdo, $id);
                }
            }
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        $back = hqListFilterQuery($filterKeys, $_GET);
        if ($action === 'save') {
            $failId = (int) ($_POST['id'] ?? 0);
            $qs = $failId > 0 ? ('edit=' . $failId) : 'new=1';
            if ($back !== '') {
                $qs .= '&' . $back;
            }
            accRedirect('platform/users.php?' . $qs);
        }
    }
    $back = hqListFilterQuery($filterKeys, $_GET);
    accRedirect('platform/users.php' . ($back !== '' ? '?' . $back : ''));
}

$q = trim((string) ($_GET['q'] ?? ''));
$filterCompany = trim((string) ($_GET['company'] ?? ''));
$filterRole = trim((string) ($_GET['role'] ?? ''));
if (!in_array($filterRole, ['', 'platform', 'company_admin', 'reception'], true)) {
    $filterRole = '';
}
$filterStatus = trim((string) ($_GET['status'] ?? ''));
if (!in_array($filterStatus, ['', 'active', 'inactive'], true)) {
    $filterStatus = '';
}

$sql = 'SELECT u.*, c.name AS company_name FROM users u
        LEFT JOIN companies c ON c.id = u.company_id
        WHERE 1=1';
$args = [];
if ($q !== '') {
    $sql .= ' AND (u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR c.name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($args, $like, $like, $like, $like);
}
if ($filterCompany === 'platform') {
    $sql .= ' AND (u.company_id IS NULL OR u.company_id = 0 OR u.role = \'platform\')';
} elseif ($filterCompany !== '' && ctype_digit($filterCompany)) {
    $sql .= ' AND u.company_id = ?';
    $args[] = (int) $filterCompany;
}
if ($filterRole !== '') {
    $sql .= ' AND u.role = ?';
    $args[] = $filterRole;
}
if ($filterStatus !== '') {
    $sql .= ' AND u.status = ?';
    $args[] = $filterStatus;
}
$sql .= ' ORDER BY COALESCE(c.name, \'\'), FIELD(u.role, \'platform\',\'company_admin\',\'admin\',\'reception\'), u.full_name';

if ($args) {
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $users = $st->fetchAll() ?: [];
} else {
    $users = $pdo->query($sql)->fetchAll() ?: [];
}

$grouped = [];
foreach ($users as $u) {
    $cid = (int) ($u['company_id'] ?? 0);
    $key = $cid > 0 ? ('c' . $cid) : 'platform';
    if (!isset($grouped[$key])) {
        $grouped[$key] = [
            'label' => $cid > 0
                ? (string) ($u['company_name'] ?: ('Azienda #' . $cid))
                : 'Platform / Core-One',
            'company_id' => $cid,
            'users' => [],
        ];
    }
    $grouped[$key]['users'][] = $u;
}

$companyOptions = ['platform' => 'Platform / Core-One'];
foreach ($companies as $c) {
    $companyOptions[(string) (int) $c['id']] = (string) $c['name'];
}

$filterQs = hqListFilterQuery($filterKeys);
$listBase = 'platform/users.php' . ($filterQs !== '' ? '?' . $filterQs : '');
$editId = (int) ($_GET['edit'] ?? 0);
$isNew = isset($_GET['new']);
$edit = null;
if ($editId > 0) {
    foreach ($users as $u) {
        if ((int) $u['id'] === $editId) {
            $edit = $u;
            break;
        }
    }
    if (!$edit) {
        $st = $pdo->prepare(
            'SELECT u.*, c.name AS company_name FROM users u
             LEFT JOIN companies c ON c.id = u.company_id WHERE u.id = ?'
        );
        $st->execute([$editId]);
        $edit = $st->fetch() ?: null;
    }
}
$openForm = (bool) $edit || $isNew;

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Utenti platform', 'platform/users.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Utenti</h2>
            <p>Raggruppati per azienda. Filtra prima di scorrere elenchi lunghi.</p>
        </div>
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('platform/users.php?new=1' . ($filterQs !== '' ? '&' . $filterQs : ''))); ?>">Nuovo</a>
    </header>

    <?php
    hqRenderLiveFilterForm('users-filter-form', 'platform/users.php', [
        ['name' => 'q', 'label' => 'Cerca', 'value' => $q, 'placeholder' => 'Nome, utente, email, azienda'],
        ['name' => 'company', 'label' => 'Azienda', 'value' => $filterCompany, 'empty' => 'Tutte le aziende', 'options' => $companyOptions],
        ['name' => 'role', 'label' => 'Ruolo', 'value' => $filterRole, 'empty' => 'Tutti i ruoli', 'options' => [
            'platform' => 'Platform Core-One',
            'company_admin' => 'Responsabile azienda',
            'reception' => 'Reception',
        ]],
        ['name' => 'status', 'label' => 'Stato', 'value' => $filterStatus, 'empty' => 'Tutti gli stati', 'options' => [
            'active' => 'active',
            'inactive' => 'inactive',
        ]],
    ]);
    ?>

    <p class="hq-muted" style="margin:0 0 12px"><?php echo count($users); ?> utenti in elenco</p>

    <?php if (!$users): ?>
        <p class="note">Nessun utente con questi filtri.</p>
    <?php else: ?>
        <?php foreach ($grouped as $group):
            $isPlatformGroup = (int) ($group['company_id'] ?? 0) <= 0;
            $groupCount = count($group['users']);
            ?>
            <div class="hq-group <?php echo $isPlatformGroup ? 'is-platform' : 'is-tenant'; ?>">
                <div class="hq-group-head">
                    <div class="hq-group-title">
                        <span class="hq-group-kicker"><?php echo $isPlatformGroup ? 'Platform' : 'Azienda'; ?></span>
                        <h3><?php echo e((string) $group['label']); ?></h3>
                    </div>
                    <span class="hq-group-count"><?php echo $groupCount; ?> <?php echo $groupCount === 1 ? 'utente' : 'utenti'; ?></span>
                </div>
                <div class="hq-table-wrap">
                    <table class="hq-table">
                        <thead><tr><th>Persona</th><th>Ruolo</th><th>Stato</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($group['users'] as $u):
                            $roleNorm = accNormalizeRole((string) ($u['role'] ?? ''));
                            $isAdminRow = in_array($roleNorm, ['company_admin', 'platform', 'admin'], true);
                            ?>
                            <tr class="<?php echo $isAdminRow ? 'is-admin-user' : ''; ?>">
                                <td>
                                    <strong class="hq-person-name"><?php echo e((string) $u['full_name']); ?></strong>
                                    <div class="hq-muted"><?php echo e((string) $u['username']); ?><?php echo !empty($u['email']) ? ' · ' . e((string) $u['email']) : ''; ?></div>
                                </td>
                                <td><span class="hq-role-pill<?php echo $isAdminRow ? ' is-admin' : ''; ?>"><?php echo e(accRoleLabel((string) $u['role'])); ?></span></td>
                                <td>
                                    <span class="hq-status-pill is-<?php echo e((string) $u['status']); ?>"><?php echo e((string) $u['status']); ?></span>
                                    <?php if (!empty($u['must_change_password'])): ?>
                                        <div><span class="hq-chip">cambio password</span></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="btn-row" style="flex-wrap:wrap;gap:6px;justify-content:flex-end">
                                        <a class="btn" href="<?php echo e(accAppUrl('platform/users.php?edit=' . (int) $u['id'] . ($filterQs !== '' ? '&' . $filterQs : ''))); ?>">Modifica</a>
                                        <?php if ((int) $u['id'] !== (int) (accUser()['id'] ?? 0)): ?>
                                            <form method="post" action="<?php echo e(accAppUrl($listBase)); ?>" style="display:inline;margin:0" onsubmit="return confirm('Reinviare le credenziali? Verrà generata una nuova password temporanea casuale, cambio obbligatorio al login e email (se presente).');">
                                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                                <input type="hidden" name="action" value="save">
                                                <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                                                <input type="hidden" name="username" value="<?php echo e((string) $u['username']); ?>">
                                                <input type="hidden" name="full_name" value="<?php echo e((string) $u['full_name']); ?>">
                                                <input type="hidden" name="email" value="<?php echo e((string) ($u['email'] ?? '')); ?>">
                                                <input type="hidden" name="role" value="<?php echo e(accNormalizeRole((string) $u['role'])); ?>">
                                                <input type="hidden" name="company_id" value="<?php echo (int) ($u['company_id'] ?? 0); ?>">
                                                <input type="hidden" name="status" value="<?php echo e((string) ($u['status'] ?? 'active')); ?>">
                                                <input type="hidden" name="reset_initial_access" value="1">
                                                <button class="btn" type="submit">Reinvia credenziali</button>
                                            </form>
                                            <form method="post" action="<?php echo e(accAppUrl($listBase)); ?>" style="display:inline;margin:0" onsubmit="return confirm('Eliminare definitivamente l’utente «<?php echo e((string) $u['full_name']); ?>» (<?php echo e((string) $u['username']); ?>)?');">
                                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                                                <button class="btn btn-danger" type="submit">Elimina</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="user-form" hidden data-hq-dialog<?php echo $openForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="user-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="user-form-title"><?php echo $edit ? 'Modifica utente' : 'Nuovo utente'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post" action="<?php echo e(accAppUrl($listBase)); ?>">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
                <div class="hq-form-grid">
                    <label>Nome<?php echo hqFieldHelp('Nome e cognome dell’utente.'); ?> <input name="full_name" required value="<?php echo e((string) ($edit['full_name'] ?? '')); ?>"></label>
                    <label>Utente<?php echo hqFieldHelp('Username di login (univoco).'); ?> <input name="username" required value="<?php echo e((string) ($edit['username'] ?? '')); ?>" autocomplete="off"></label>
                    <label>Email<?php echo hqFieldHelp('Email per notifiche e invio credenziali.'); ?> <input name="email" type="email" value="<?php echo e((string) ($edit['email'] ?? '')); ?>"></label>
                    <label>Password <?php echo $edit ? '(opzionale)' : '(opzionale)'; ?><?php echo hqFieldHelp('In creazione, vuoto = password temporanea casuale. In modifica, vuoto = lascia invariata.'); ?>
                        <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="<?php echo $edit ? 'Lascia vuoto' : 'Vuoto = password casuale'; ?>">
                    </label>
                    <?php if ($edit && (int) ($edit['id'] ?? 0) !== (int) (accUser()['id'] ?? 0)): ?>
                        <label class="choice">
                            <input type="checkbox" name="reset_initial_access" value="1">
                            <span>Reinvia credenziali (password casuale + cambio obbligatorio + email)<?php echo hqFieldHelp('Genera una nuova password temporanea, obbliga il cambio al login e invia la mail se c’è email.'); ?></span>
                        </label>
                    <?php endif; ?>
                    <?php
                    $cur = accNormalizeRole((string) (($edit ?? [])['role'] ?? 'company_admin'));
                    $defaultCompany = (int) (($edit ?? [])['company_id'] ?? 0);
                    if ($defaultCompany <= 0 && $filterCompany !== '' && ctype_digit($filterCompany)) {
                        $defaultCompany = (int) $filterCompany;
                    }
                    ?>
                    <label>Ruolo<?php echo hqFieldHelp('platform = Core-One; responsabile azienda / reception = utenti del tenant.'); ?>
                        <select name="role" id="hq-role">
                            <?php foreach (['platform' => 'Platform Core-One', 'company_admin' => 'Responsabile azienda', 'reception' => 'Reception'] as $k => $lab): ?>
                                <option value="<?php echo $k; ?>" <?php echo $cur === $k ? 'selected' : ''; ?>><?php echo e($lab); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Azienda<?php echo hqFieldHelp('Tenant di appartenenza. Vuoto solo per utenti platform.'); ?>
                        <select name="company_id" id="hq-company">
                            <option value="0">— (solo platform) —</option>
                            <?php foreach ($companies as $c): ?>
                                <option value="<?php echo (int) $c['id']; ?>" <?php echo $defaultCompany === (int) $c['id'] ? 'selected' : ''; ?>>
                                    <?php echo e((string) $c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Stato<?php echo hqFieldHelp('inactive disabilita l’accesso senza cancellare l’utente.'); ?>
                        <select name="status">
                            <option value="active" <?php echo (($edit['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>active</option>
                            <option value="inactive" <?php echo (($edit['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>inactive</option>
                        </select>
                    </label>
                </div>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Salva</button>
                    <?php if ($edit): ?>
                        <a class="btn" href="<?php echo e(accAppUrl($listBase)); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($edit && (int) ($edit['id'] ?? 0) > 0 && (int) $edit['id'] !== (int) (accUser()['id'] ?? 0)): ?>
                <form method="post" action="<?php echo e(accAppUrl($listBase)); ?>" style="margin-top:12px" onsubmit="return confirm('Eliminare definitivamente l’utente «<?php echo e((string) ($edit['full_name'] ?? '')); ?>»?');">
                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
                    <button class="btn btn-danger" type="submit">Elimina utente</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php accLayoutEnd(); ?>
