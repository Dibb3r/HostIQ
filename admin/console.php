<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin()) {
    http_response_code(403);
    exit(__('console.denied'));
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
            accFlash(__('console.need_name_user'), 'err');
        } elseif ($password !== '' && strlen($password) < 8) {
            accFlash(__('console.password_min'), 'err');
        } elseif ($companyId <= 0 && !accIsPlatform()) {
            accFlash(__('console.no_company'), 'err');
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
                $msg = __('console.created_pw', ['password' => $creds['password']]);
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
                accFlash(__('console.user_exists'), 'err');
            }
        }
    } elseif ($action === 'user_delete') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $me = (int) (accUser()['id'] ?? 0);
        if ($id <= 0 || $id === $me) {
            accFlash(__('console.delete_invalid'), 'err');
        } else {
            $st = $pdo->prepare('SELECT id, username, full_name, role, company_id FROM users WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $target = $st->fetch() ?: null;
            if (!$target) {
                accFlash(__('console.user_missing'), 'err');
            } elseif (accNormalizeRole((string) ($target['role'] ?? '')) === 'platform' && !accIsPlatform()) {
                accFlash(__('console.no_delete_platform'), 'err');
            } else {
                $cid = accWorkingCompanyId();
                $targetCid = (int) ($target['company_id'] ?? 0);
                if ($cid > 0 && $targetCid > 0 && $targetCid !== $cid && !accIsPlatform()) {
                    accFlash(__('console.user_other_company'), 'err');
                } else {
                    if (function_exists('hqUnlinkPersonFromUser')) {
                        hqUnlinkPersonFromUser($pdo, $id);
                    }
                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                    accAudit($pdo, 'user.delete', 'user', $id, [
                        'username' => (string) ($target['username'] ?? ''),
                        'source' => 'console',
                    ]);
                    accFlash(__('console.user_deleted', ['name' => (string) ($target['full_name'] ?: $target['username'])]));
                }
            }
        }
    } elseif ($action === 'user_reset_initial') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $me = (int) (accUser()['id'] ?? 0);
        if ($id <= 0 || $id === $me) {
            accFlash(__('console.reset_invalid'), 'err');
        } else {
            $st = $pdo->prepare('SELECT id, username, full_name, email, role, company_id FROM users WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $target = $st->fetch() ?: null;
            if (!$target) {
                accFlash(__('console.user_missing'), 'err');
            } elseif (accNormalizeRole((string) ($target['role'] ?? '')) === 'platform' && !accIsPlatform()) {
                accFlash(__('console.no_reset_platform'), 'err');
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
                $msg = __('console.reset_ok', ['password' => $creds['password']]);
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
            accFlash(__('console.user_invalid'), 'err');
        } else {
            $st = $pdo->prepare('SELECT role, company_id FROM users WHERE id = ?');
            $st->execute([$id]);
            $existing = $st->fetch() ?: [];
            if (accNormalizeRole((string) ($existing['role'] ?? '')) === 'platform' && !accIsPlatform()) {
                accFlash(__('console.no_edit_platform'), 'err');
                accRedirect('admin/console.php');
            }
            hqEnsurePasswordPolicySchema($pdo);
            if ($password !== '') {
                if (strlen($password) < 8) {
                    accFlash(__('console.password_min_short'), 'err');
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
            accFlash(__('console.user_updated'));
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

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart(__('console.title'), 'admin/console.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker"><?php echo e(__('console.kicker', ['company' => $company])); ?></p>
        <h2 class="hq-title"><?php echo e(__('console.heading')); ?></h2>
        <p class="hq-lead"><?php echo e(__('console.lead')); ?></p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat">
            <span><?php echo e(__('console.client')); ?></span>
            <strong><?php echo e($company); ?></strong>
        </article>
        <article class="hq-stat">
            <span><?php echo e(__('console.users')); ?></span>
            <strong><?php echo e((string) count($users)); ?></strong>
        </article>
        <article class="hq-stat">
            <span><?php echo e(__('console.primary')); ?></span>
            <strong class="hq-swatch" style="--sw:<?php echo e($theme['primary']); ?>"><?php echo e($theme['primary']); ?></strong>
        </article>
    </div>
</section>

<section class="hq-grid">
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/people.php')); ?>">
        <h3><?php echo e(__('console.card_people')); ?></h3>
        <p><?php echo e(__('console.card_people_p')); ?></p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/settings.php')); ?>">
        <h3><?php echo e(__('console.card_identity')); ?></h3>
        <p><?php echo e(__('console.card_identity_p')); ?></p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/quotes.php')); ?>">
        <h3><?php echo e(__('console.card_quotes')); ?></h3>
        <p><?php echo e(__('console.card_quotes_p')); ?></p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/auth_mail.php')); ?>">
        <h3><?php echo e(__('console.card_auth')); ?></h3>
        <p><?php echo e(__('console.card_auth_p')); ?></p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/branches.php')); ?>">
        <h3><?php echo e(__('console.card_sites')); ?></h3>
        <p><?php echo e(__('console.card_sites_p')); ?></p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">
        <h3><?php echo e(__('console.card_rooms')); ?></h3>
        <p><?php echo e(__('console.card_rooms_p')); ?></p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('rooms/index.php')); ?>">
        <h3><?php echo e(__('console.card_bookings')); ?></h3>
        <p><?php echo e(__('console.card_bookings_p')); ?></p>
    </a>
</section>

<section class="hq-panel" id="utenti">
    <header class="hq-panel-head">
        <div>
            <h2><?php echo e(__('console.users_title')); ?></h2>
            <p><?php echo e(__('console.users_lead')); ?></p>
        </div>
    </header>

    <div class="hq-table-wrap">
        <table class="hq-table">
            <thead>
            <tr>
                <th><?php echo e(__('console.col_person')); ?></th>
                <th><?php echo e(__('console.col_role')); ?></th>
                <th><?php echo e(__('console.col_privs')); ?></th>
                <th><?php echo e(__('console.col_status')); ?></th>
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
                            <span class="hq-chip"><?php echo e(__('console.all')); ?></span>
                        <?php elseif (!$privs): ?>
                            <span class="hq-muted"><?php echo e(__('console.reception_base')); ?></span>
                        <?php else: ?>
                            <?php foreach ($privs as $p): ?>
                                <span class="hq-chip"><?php echo e((string) ($privDefs[$p] ?? $p)); ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php echo e(($u['status'] ?? '') === 'inactive' ? __('console.status_inactive') : __('console.status_active')); ?>
                        <?php if (!empty($u['must_change_password'])): ?>
                            <div><span class="hq-chip"><?php echo e(__('console.must_change')); ?></span></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="btn-row" style="flex-wrap:wrap;gap:6px;justify-content:flex-end">
                            <button type="button" class="btn" data-hq-edit="<?php echo e((string) $uid); ?>"><?php echo e(__('common.edit')); ?></button>
                            <?php if ($uid !== (int) (accUser()['id'] ?? 0)): ?>
                                <form method="post" style="display:inline;margin:0" onsubmit="return confirm(<?php echo json_encode(__('console.reset_confirm'), JSON_UNESCAPED_UNICODE); ?>);">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="user_reset_initial">
                                    <input type="hidden" name="user_id" value="<?php echo e((string) $uid); ?>">
                                    <button class="btn" type="submit"><?php echo e(__('console.reset')); ?></button>
                                </form>
                                <form method="post" style="display:inline;margin:0" onsubmit="return confirm(<?php echo json_encode(__('console.delete_confirm', ['name' => (string) $u['full_name']]), JSON_UNESCAPED_UNICODE); ?>);">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="user_delete">
                                    <input type="hidden" name="user_id" value="<?php echo e((string) $uid); ?>">
                                    <button class="btn btn-danger" type="submit"><?php echo e(__('common.delete')); ?></button>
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
                                <label><?php echo e(__('console.name')); ?><?php echo hqFieldHelp(__('console.name_help')); ?> <input name="full_name" required value="<?php echo e((string) $u['full_name']); ?>"></label>
                                <label><?php echo e(__('console.email')); ?><?php echo hqFieldHelp(__('console.email_help')); ?> <input name="email" type="email" value="<?php echo e((string) ($u['email'] ?? '')); ?>"></label>
                                <label><?php echo e(__('console.col_role')); ?><?php echo hqFieldHelp(__('console.role_help')); ?>
                                    <select name="role">
                                        <option value="reception" <?php echo accNormalizeRole((string) $u['role']) === 'reception' ? 'selected' : ''; ?>><?php echo e(accRoleLabel('reception')); ?></option>
                                        <option value="company_admin" <?php echo accNormalizeRole((string) $u['role']) === 'company_admin' ? 'selected' : ''; ?>><?php echo e(accRoleLabel('company_admin')); ?></option>
                                    </select>
                                </label>
                                <label><?php echo e(__('console.col_status')); ?><?php echo hqFieldHelp(__('console.status_help')); ?>
                                    <select name="status">
                                        <option value="active" <?php echo ($u['status'] === 'active') ? 'selected' : ''; ?>><?php echo e(__('console.status_active')); ?></option>
                                        <option value="inactive" <?php echo ($u['status'] === 'inactive') ? 'selected' : ''; ?>><?php echo e(__('console.status_inactive')); ?></option>
                                    </select>
                                </label>
                                <label><?php echo e(__('console.new_password')); ?><?php echo hqFieldHelp(__('console.new_password_help')); ?>
                                    <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="<?php echo e(__('console.password_keep')); ?>">
                                </label>
                            </div>
                            <p class="hint"><?php echo e(__('console.password_hint')); ?></p>
                            <fieldset class="hq-priv">
                                <legend><?php echo e(__('console.col_privs')); ?></legend>
                                <?php foreach ($privDefs as $key => $label): ?>
                                    <label class="choice">
                                        <input type="checkbox" name="priv[<?php echo e($key); ?>]" value="1" <?php echo in_array($key, $privs, true) || accNormalizeRole((string) $u['role']) === 'company_admin' ? 'checked' : ''; ?>>
                                        <span><?php echo e($label); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                            <div class="btn-row">
                                <button class="btn btn-primary" type="submit"><?php echo e(__('console.save_user')); ?></button>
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
            <h2><?php echo e(__('console.new_user')); ?></h2>
            <p><?php echo e(__('console.new_user_lead')); ?></p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="user_create">
        <div class="hq-form-grid">
            <label><?php echo e(__('console.name')); ?><?php echo hqFieldHelp(__('console.name_new_help')); ?> <input name="full_name" required maxlength="160"></label>
            <label><?php echo e(__('console.username')); ?><?php echo hqFieldHelp(__('console.username_help')); ?> <input name="username" required maxlength="80" autocomplete="off"></label>
            <label><?php echo e(__('console.email')); ?><?php echo hqFieldHelp(__('console.email_new_help')); ?> <input name="email" type="email" maxlength="190"></label>
            <label><?php echo e(__('console.password_opt')); ?><?php echo hqFieldHelp(__('console.password_opt_help')); ?>
                <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="<?php echo e(__('console.password_random')); ?>">
            </label>
            <label><?php echo e(__('console.col_role')); ?><?php echo hqFieldHelp(__('console.role_new_help')); ?>
                <select name="role">
                    <option value="reception"><?php echo e(accRoleLabel('reception')); ?></option>
                    <option value="company_admin"><?php echo e(accRoleLabel('company_admin')); ?></option>
                </select>
            </label>
        </div>
        <p class="hint"><?php echo e(__('console.new_user_hint')); ?></p>
        <fieldset class="hq-priv">
            <legend><?php echo e(__('console.col_privs')); ?></legend>
            <?php foreach ($privDefs as $key => $label): ?>
                <label class="choice">
                    <input type="checkbox" name="priv[<?php echo e($key); ?>]" value="1">
                    <span><?php echo e($label); ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <button class="btn btn-primary" type="submit"><?php echo e(__('console.create_user')); ?></button>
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
