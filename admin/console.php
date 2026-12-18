<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin()) {
    http_response_code(403);
    exit('Solo un amministratore può aprire la console HostIQ.');
}
hqRequireTenantOps();
hqEnsureTenantSchema($pdo);
hqOnboardingRedirectIfNeeded($pdo);

$workingCid = accWorkingCompanyId();
if ($workingCid > 0 && function_exists('hqNotifyUsersOverageIfNeeded')) {
    try {
        hqNotifyUsersOverageIfNeeded($pdo, $workingCid);
    } catch (Throwable $e) {
        // ignore
    }
}

$privDefs = accPrivilegeList();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'user_create') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = ($_POST['role'] ?? '') === 'company_admin' || ($_POST['role'] ?? '') === 'admin'
            ? 'company_admin' : 'reception';
        $selected = array_keys(array_filter((array) ($_POST['priv'] ?? [])));
        $privCsv = implode(',', accParsePrivileges(implode(',', $selected)));
        $companyId = accWorkingCompanyId();
        if ($username === '' || $name === '') {
            accFlash('Nome e utente obbligatori.', 'err');
        } elseif ($password !== '' && strlen($password) < 8) {
            accFlash('Password minimo 8 caratteri (oppure lascia vuota per quella iniziale automatica).', 'err');
        } elseif ($companyId <= 0 && !accIsPlatform()) {
            accFlash('Nessuna azienda attiva.', 'err');
        } else {
            try {
                hqEnsurePasswordPolicySchema($pdo);
                $creds = accCredentialsForNewLocalUser($username, $password);
                $pdo->prepare(
                    'INSERT INTO users (username, password, must_change_password, full_name, email, role, privileges, company_id, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'active\')'
                )->execute([
                    $username,
                    $creds['hash'],
                    $creds['must_change'],
                    $name,
                    $email !== '' ? $email : null,
                    $role,
                    $role === 'company_admin' ? implode(',', array_keys($privDefs)) : $privCsv,
                    $companyId > 0 ? $companyId : null,
                ]);
                $newId = (int) $pdo->lastInsertId();
                if ($newId > 0 && function_exists('hqSyncPersonFromUser')) {
                    hqSyncPersonFromUser($pdo, $newId);
                }
                accAudit($pdo, 'user.create', 'user', $newId, [
                    'username' => $username,
                    'role' => $role,
                    'source' => 'console',
                    'must_change' => 1,
                ]);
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
            } catch (Throwable $e) {
                accFlash('Utente già presente o non valido.', 'err');
            }
        }
    } elseif ($action === 'user_delete') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $me = (int) (accUser()['id'] ?? 0);
        if ($id <= 0 || $id === $me) {
            accFlash('Eliminazione non valida (non puoi eliminare te stesso).', 'err');
        } else {
            $st = $pdo->prepare('SELECT id, username, full_name, role, company_id FROM users WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $target = $st->fetch() ?: null;
            if (!$target) {
                accFlash('Utente non trovato.', 'err');
            } elseif (accNormalizeRole((string) ($target['role'] ?? '')) === 'platform' && !accIsPlatform()) {
                accFlash('Non puoi eliminare un account platform.', 'err');
            } else {
                $cid = accWorkingCompanyId();
                $targetCid = (int) ($target['company_id'] ?? 0);
                if ($cid > 0 && $targetCid > 0 && $targetCid !== $cid && !accIsPlatform()) {
                    accFlash('Utente non appartenente a questa azienda.', 'err');
                } else {
                    if (function_exists('hqUnlinkPersonFromUser')) {
                        hqUnlinkPersonFromUser($pdo, $id);
                    }
                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                    accAudit($pdo, 'user.delete', 'user', $id, [
                        'username' => (string) ($target['username'] ?? ''),
                        'source' => 'console',
                    ]);
                    accFlash('Utente eliminato: ' . (string) ($target['full_name'] ?: $target['username']) . '.');
                }
            }
        }
    } elseif ($action === 'user_reset_initial') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $me = (int) (accUser()['id'] ?? 0);
        if ($id <= 0 || $id === $me) {
            accFlash('Ripristino non valido (non puoi ripristinare te stesso).', 'err');
        } else {
            $st = $pdo->prepare('SELECT id, username, full_name, email, role, company_id FROM users WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $target = $st->fetch() ?: null;
            if (!$target) {
                accFlash('Utente non trovato.', 'err');
            } elseif (accNormalizeRole((string) ($target['role'] ?? '')) === 'platform' && !accIsPlatform()) {
                accFlash('Non puoi ripristinare un account platform.', 'err');
            } else {
                hqEnsurePasswordPolicySchema($pdo);
                $creds = accCredentialsForInitialReset((string) $target['username']);
                $pdo->prepare(
                    'UPDATE users SET password = ?, must_change_password = 1, password_changed_at = NULL WHERE id = ?'
                )->execute([$creds['hash'], $id]);
                accAudit($pdo, 'user.reset_initial', 'user', $id, [
                    'username' => (string) $target['username'],
                    'source' => 'console',
                ]);
                $msg = 'Credenziali reinviate. Password temporanea: ' . $creds['password'];
                $mail = hqNotifyNewAccountCredentials(
                    $pdo,
                    (string) ($target['email'] ?? ''),
                    (string) ($target['full_name'] ?? ''),
                    (string) $target['username'],
                    $creds['password'],
                    'reset',
                    (int) ($target['company_id'] ?? 0) > 0 ? (int) $target['company_id'] : null
                );
                accFlash(hqAppendCredentialEmailNotice($msg, $mail, 'reset'));
            }
        }
    } elseif ($action === 'user_update') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = ($_POST['role'] ?? '') === 'company_admin' || ($_POST['role'] ?? '') === 'admin'
            ? 'company_admin' : 'reception';
        $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
        $selected = array_keys(array_filter((array) ($_POST['priv'] ?? [])));
        $privCsv = $role === 'company_admin'
            ? implode(',', array_keys($privDefs))
            : implode(',', accParsePrivileges(implode(',', $selected)));
        $password = (string) ($_POST['password'] ?? '');
        if ($id <= 0 || $name === '') {
            accFlash('Dati utente non validi.', 'err');
        } else {
            // Non permettere a company_admin di promuovere a platform
            $st = $pdo->prepare('SELECT role, company_id FROM users WHERE id = ?');
            $st->execute([$id]);
            $existing = $st->fetch() ?: [];
            if (accNormalizeRole((string) ($existing['role'] ?? '')) === 'platform' && !accIsPlatform()) {
                accFlash('Non puoi modificare un account platform.', 'err');
                accRedirect('admin/console.php');
            }
            hqEnsurePasswordPolicySchema($pdo);
            if ($password !== '') {
                if (strlen($password) < 8) {
                    accFlash('Password minimo 8 caratteri.', 'err');
                    accRedirect('admin/console.php');
                }
                $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, role = ?, privileges = ?, status = ?,
                        password = ?, must_change_password = 1, password_changed_at = NULL WHERE id = ?'
                )->execute([
                    $name,
                    $email !== '' ? $email : null,
                    $role,
                    $privCsv,
                    $status,
                    password_hash($password, PASSWORD_DEFAULT),
                    $id,
                ]);
            } else {
                $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, role = ?, privileges = ?, status = ? WHERE id = ?'
                )->execute([$name, $email !== '' ? $email : null, $role, $privCsv, $status, $id]);
            }
            if (function_exists('hqSyncPersonFromUser')) {
                hqSyncPersonFromUser($pdo, $id);
            }
            accAudit($pdo, 'user.update', 'user', $id, [
                'role' => $role,
                'status' => $status,
                'password_changed' => $password !== '',
                'source' => 'console',
            ]);
            accFlash('Utente aggiornato.');
        }
    }
    accRedirect('admin/console.php');
}

$companyId = accWorkingCompanyId();
if ($companyId > 0) {
    $st = $pdo->prepare(
        "SELECT id, username, full_name, email, role, privileges, status, created_at, must_change_password
         FROM users
         WHERE company_id = ? OR (role IN ('admin','company_admin','reception') AND company_id IS NULL)
         ORDER BY role ASC, full_name ASC"
    );
    $st->execute([$companyId]);
    $users = $st->fetchAll() ?: [];
} else {
    $users = $pdo->query(
        "SELECT id, username, full_name, email, role, privileges, status, created_at, must_change_password
         FROM users WHERE role <> 'platform' ORDER BY role ASC, full_name ASC"
    )->fetchAll() ?: [];
}

$theme = accBrandTheme($pdo);
$company = accCompany($pdo);
$product = accProductName();
$mode = accDeployMode();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Console HostIQ', 'admin/console.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker"><?php echo e($company); ?> · console cliente</p>
        <h2 class="hq-title">Configurazione azienda</h2>
        <p class="hq-lead">Ambiente del cliente: sedi, sale, ingressi, Entra, anagrafiche e utenti reception. La gestione tenant/pagamenti resta sulla Platform Core-One.</p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat">
            <span>Cliente</span>
            <strong><?php echo e($company); ?></strong>
        </article>
        <article class="hq-stat">
            <span>Utenti</span>
            <strong><?php echo e((string) count($users)); ?></strong>
        </article>
        <article class="hq-stat">
            <span>Primario</span>
            <strong class="hq-swatch" style="--sw:<?php echo e($theme['primary']); ?>"><?php echo e($theme['primary']); ?></strong>
        </article>
    </div>
</section>

<section class="hq-grid">
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/people.php')); ?>">
        <h3>Anagrafiche</h3>
        <p>Dipendenti, fornitori, clienti e consulenti dell’azienda.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/settings.php')); ?>">
        <h3>Identità aziendale</h3>
        <p>Nome, logo, Pantone/hex. La UI e le mail seguono questi colori.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/rfid_badges.php')); ?>">
        <h3>Badge</h3>
        <p>Stock ospiti e badge permanenti (dipendenti, consulenti, fornitori).</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/quotes.php')); ?>">
        <h3>Preventivi hardware</h3>
        <p>Richiedi a Core-One antenne per i punti di raccolta e badge aggiuntivi.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/gates.php')); ?>">
        <h3>Ingressi</h3>
        <p>Totem, token kiosk, fotocamera e sede.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/auth_mail.php')); ?>">
        <h3>Autenticazione aziendale</h3>
        <p>Microsoft 365, Google Workspace o SMTP: un provider per inviti, emergenza e notifiche.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/branches.php')); ?>">
        <h3>Sedi</h3>
        <p>Filiali HostIQ usate in «Persone in sede», ingressi e sale.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">
        <h3>Sale riunioni</h3>
        <p>Sale per sede, email resource mailbox e agenda prenotazioni.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('rooms/index.php')); ?>">
        <h3>Prenotazioni</h3>
        <p>Crea riunioni, invita partecipanti, badge QR per gli esterni.</p>
    </a>
</section>

<section class="hq-panel" id="utenti">
    <header class="hq-panel-head">
        <div>
            <h2>Utenti e privilegi</h2>
            <p>Gli admin hanno tutto. Gli altri ruoli ricevono solo i privilegi spuntati.</p>
        </div>
    </header>

    <div class="hq-table-wrap">
        <table class="hq-table">
            <thead>
            <tr>
                <th>Persona</th>
                <th>Ruolo</th>
                <th>Privilegi</th>
                <th>Stato</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php
                $uid = (int) $u['id'];
                $privs = accParsePrivileges((string) $u['privileges']);
                $isAdminRow = accNormalizeRole((string) ($u['role'] ?? '')) === 'company_admin';
                ?>
                <tr class="<?php echo $isAdminRow ? 'is-admin-user' : ''; ?>">
                    <td>
                        <strong><?php echo e((string) $u['full_name']); ?></strong>
                        <div class="hq-muted"><?php echo e((string) $u['username']); ?><?php echo !empty($u['email']) ? ' · ' . e((string) $u['email']) : ''; ?></div>
                    </td>
                    <td><?php echo e(accRoleLabel((string) $u['role'])); ?></td>
                    <td>
                        <?php if (accNormalizeRole((string) ($u['role'] ?? '')) === 'company_admin'): ?>
                            <span class="hq-chip">tutti</span>
                        <?php elseif (!$privs): ?>
                            <span class="hq-muted">reception base</span>
                        <?php else: ?>
                            <?php foreach ($privs as $p): ?>
                                <span class="hq-chip"><?php echo e($p); ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php echo e((string) $u['status']); ?>
                        <?php if (!empty($u['must_change_password'])): ?>
                            <div><span class="hq-chip">cambio password obbligatorio</span></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="btn-row" style="flex-wrap:wrap;gap:6px;justify-content:flex-end">
                            <button type="button" class="btn" data-hq-edit="<?php echo e((string) $uid); ?>">Modifica</button>
                            <?php if ($uid !== (int) (accUser()['id'] ?? 0)): ?>
                                <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Reinviare le credenziali? Verrà generata una nuova password temporanea casuale, obbligato il cambio al login e inviata l’email (se presente).');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="user_reset_initial">
                                    <input type="hidden" name="user_id" value="<?php echo e((string) $uid); ?>">
                                    <button class="btn" type="submit">Reinvia credenziali</button>
                                </form>
                                <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Eliminare definitivamente l’utente «<?php echo e((string) $u['full_name']); ?>»?');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="user_delete">
                                    <input type="hidden" name="user_id" value="<?php echo e((string) $uid); ?>">
                                    <button class="btn btn-danger" type="submit">Elimina</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <tr class="hq-edit-row" id="edit-<?php echo e((string) $uid); ?>" hidden>
                    <td colspan="5">
                        <form class="stack hq-edit-form" method="post">
                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                            <input type="hidden" name="action" value="user_update">
                            <input type="hidden" name="user_id" value="<?php echo e((string) $uid); ?>">
                            <div class="hq-form-grid">
                                <label>Nome<?php echo hqFieldHelp('Nome e cognome visualizzato in console.'); ?> <input name="full_name" required value="<?php echo e((string) $u['full_name']); ?>"></label>
                                <label>Email<?php echo hqFieldHelp('Email per notifiche e reinvio credenziali.'); ?> <input name="email" type="email" value="<?php echo e((string) ($u['email'] ?? '')); ?>"></label>
                                <label>Ruolo<?php echo hqFieldHelp('Receptionist = desk operativo; Amministratore azienda = piena gestione del tenant.'); ?>
                                    <select name="role">
                                        <option value="reception" <?php echo accNormalizeRole((string) $u['role']) === 'reception' ? 'selected' : ''; ?>>Receptionist</option>
                                        <option value="company_admin" <?php echo accNormalizeRole((string) $u['role']) === 'company_admin' ? 'selected' : ''; ?>>Amministratore azienda</option>
                                    </select>
                                </label>
                                <label>Stato<?php echo hqFieldHelp('inactive disabilita l’accesso senza cancellare l’utente.'); ?>
                                    <select name="status">
                                        <option value="active" <?php echo ($u['status'] === 'active') ? 'selected' : ''; ?>>active</option>
                                        <option value="inactive" <?php echo ($u['status'] === 'inactive') ? 'selected' : ''; ?>>inactive</option>
                                    </select>
                                </label>
                                <label>Nuova password (opzionale)<?php echo hqFieldHelp('Lascia vuoto per non cambiare. Se impostata, al prossimo login dovrà cambiarla.'); ?>
                                    <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Lascia vuoto per non cambiare">
                                </label>
                            </div>
                            <p class="hint">Se imposti una nuova password, al prossimo login l’utente dovrà cambiarla. Per reinviare subito le credenziali usa «Reinvia credenziali».</p>
                            <fieldset class="hq-priv">
                                <legend>Privilegi</legend>
                                <?php foreach ($privDefs as $key => $label): ?>
                                    <label class="choice">
                                        <input type="checkbox" name="priv[<?php echo e($key); ?>]" value="1" <?php echo in_array($key, $privs, true) || accNormalizeRole((string) $u['role']) === 'company_admin' ? 'checked' : ''; ?>>
                                        <span><?php echo e($label); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                            <div class="btn-row">
                                <button class="btn btn-primary" type="submit">Salva utente</button>
                            </div>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Nuovo utente</h2>
            <p>Assegna privilegi solo dove serve. Reception senza privilegi resta sul desk operativo.</p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="user_create">
        <div class="hq-form-grid">
            <label>Nome<?php echo hqFieldHelp('Nome e cognome del nuovo utente.'); ?> <input name="full_name" required maxlength="160"></label>
            <label>Utente<?php echo hqFieldHelp('Username di login (univoco nel sistema).'); ?> <input name="username" required maxlength="80" autocomplete="off"></label>
            <label>Email<?php echo hqFieldHelp('Se valorizzata, riceve la mail con le credenziali di primo accesso.'); ?> <input name="email" type="email" maxlength="190"></label>
            <label>Password (opzionale)<?php echo hqFieldHelp('Vuoto = genera una password temporanea casuale. Al primo accesso dovrà cambiarla.'); ?>
                <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Vuoto = password casuale">
            </label>
            <label>Ruolo<?php echo hqFieldHelp('Receptionist = desk; Amministratore azienda = piena gestione del tenant.'); ?>
                <select name="role">
                    <option value="reception">Receptionist</option>
                    <option value="company_admin">Amministratore azienda</option>
                </select>
            </label>
        </div>
        <p class="hint">Se lasci la password vuota viene generata una password temporanea casuale (mostrata una sola volta o inviata via email). Al primo accesso l’utente dovrà cambiarla.</p>
        <fieldset class="hq-priv">
            <legend>Privilegi</legend>
            <?php foreach ($privDefs as $key => $label): ?>
                <label class="choice">
                    <input type="checkbox" name="priv[<?php echo e($key); ?>]" value="1">
                    <span><?php echo e($label); ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <button class="btn btn-primary" type="submit">Crea utente</button>
    </form>
</section>

<script>
document.querySelectorAll('[data-hq-edit]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-hq-edit');
        var row = document.getElementById('edit-' + id);
        if (!row) return;
        row.hidden = !row.hidden;
    });
});
</script>
<?php accLayoutEnd(); ?>
