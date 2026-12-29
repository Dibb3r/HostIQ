<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequireCompanyAdmin();
hqRequireTenantOps();
hqEnsureTenantSchema($pdo);

$companyId = accWorkingCompanyId();
if ($companyId <= 0 && !accIsPlatform()) {
    accFlash(__('people.no_company'), 'err');
    accRedirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'save');
    try {
        if ($action === 'anonymize') {
            $pid = (int) ($_POST['id'] ?? 0);
            $res = accAnonymizePerson($pdo, $pid);
            if (empty($res['ok'])) {
                throw new RuntimeException((string) ($res['error'] ?? 'Anonimizzazione non riuscita.'));
            }
            if (function_exists('accAudit')) {
                accAudit($pdo, 'person.anonymize', 'person', $pid, [
                    'visits' => (int) ($res['visits'] ?? 0),
                ]);
            }
            accFlash(__('people.anonymized', ['count' => (string) (int) ($res['visits'] ?? 0)]));
            accRedirect('admin/people.php');
        }
        if ($action === 'delete') {
            $pid = (int) ($_POST['id'] ?? 0);
            $res = hqDeletePerson($pdo, $pid, $companyId > 0 ? $companyId : 0);
            if (empty($res['ok'])) {
                throw new RuntimeException((string) ($res['error'] ?? 'Eliminazione non riuscita.'));
            }
            if (function_exists('accAudit')) {
                accAudit($pdo, 'person.delete', 'person', $pid, [
                    'full_name' => (string) ($res['name'] ?? ''),
                ]);
            }
            accFlash(__('people.deleted') . (!empty($res['name']) ? ': ' . $res['name'] : '') . '.');
            accRedirect('admin/people.php');
        }
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        $_POST['company_id'] = $companyId > 0 ? $companyId : (int) ($_POST['company_id'] ?? 0);
        $savedId = hqSavePerson($pdo, $_POST, $id);
        accAudit($pdo, $id ? 'person.update' : 'person.create', 'person', $savedId, [
            'full_name' => trim((string) ($_POST['full_name'] ?? '')),
            'category' => (string) ($_POST['category'] ?? ''),
            'safety_roles' => hqSafetyRolesToCsv($_POST['safety_roles'] ?? []),
        ]);
        $msg = $id ? __('people.updated') : __('people.created');
        $cid = (int) ($_POST['company_id'] ?? 0);
        $appAccess = (string) ($_POST['app_access'] ?? '');
        if ($appAccess !== '' && $cid > 0 && function_exists('hqPersonSyncAppAccess')) {
            $sync = hqPersonSyncAppAccess(
                $pdo,
                $savedId,
                $appAccess,
                $cid,
                (array) ($_POST['priv'] ?? [])
            );
            if (empty($sync['ok'])) {
                throw new RuntimeException((string) ($sync['error'] ?? 'Accesso app non configurato.'));
            }
            if (!empty($sync['message'])) {
                $msg .= ' ' . $sync['message'];
            }
        }
        if ($cid > 0 && function_exists('hqNotifyUsersOverageIfNeeded')) {
            // Re-legge esito (già eseguito in hqSavePerson; qui solo messaggio UI).
            $ov = [
                'count' => function_exists('hqPeopleBillableCount') ? hqPeopleBillableCount($pdo, $cid) : 0,
                'active' => function_exists('hqPeopleBillableCount') ? hqPeopleBillableCount($pdo, $cid, true) : 0,
                'limit' => function_exists('hqCompanyBilledUserLimit') ? hqCompanyBilledUserLimit($pdo, $cid) : 0,
            ];
            $lim = (int) $ov['limit'];
            $n = (int) $ov['count'];
            $grace = function_exists('hqUsersOverageGraceDays') ? hqUsersOverageGraceDays() : 7;
            if ($lim > 0 && $n > $lim) {
                $msg .= ' Attenzione: ' . $n . ' anagrafiche billabili oltre i ' . $lim
                    . ' utenti del piano. Senza regolarizzazione, dopo ' . $grace
                    . ' giorni le utenze più recenti in eccesso vengono bloccate.';
            }
            if (function_exists('hqRefuseIfPersonBlocked')) {
                $blockedMsg = hqRefuseIfPersonBlocked($pdo, $savedId);
                if ($blockedMsg !== null) {
                    $msg .= ' Questa anagrafica risulta bloccata per superamento piano.';
                }
            }
        }
        accFlash($msg);
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'save') {
            $failId = (int) ($_POST['id'] ?? 0);
            accRedirect($failId > 0 ? ('admin/people.php?edit=' . $failId) : 'admin/people.php?new=1');
        }
    }
    accRedirect('admin/people.php');
}

if ($companyId > 0 && function_exists('hqNotifyUsersOverageIfNeeded')) {
    try {
        hqNotifyUsersOverageIfNeeded($pdo, $companyId);
    } catch (Throwable $e) {
        // ignore
    }
}

$filter = (string) ($_GET['cat'] ?? '');
if (!in_array($filter, ['', 'employee', 'supplier', 'client', 'consultant', 'visitor'], true)) {
    $filter = '';
}
$people = hqPeople($pdo, $companyId, $filter);
$overageBanner = null;
if ($companyId > 0 && function_exists('hqPeopleBillableCount') && function_exists('hqCompanyBilledUserLimit')) {
    $ovCount = hqPeopleBillableCount($pdo, $companyId);
    $ovActive = hqPeopleBillableCount($pdo, $companyId, true);
    $ovLimit = hqCompanyBilledUserLimit($pdo, $companyId);
    if ($ovLimit > 0 && $ovCount > $ovLimit) {
        $co = hqCompanyById($pdo, $companyId);
        $since = (string) ($co['users_overage_since'] ?? '');
        $daysOver = 0;
        if ($since !== '') {
            try {
                $sinceDt = new DateTimeImmutable($since, accTimezone());
                $daysOver = (int) $sinceDt->diff(new DateTimeImmutable(accNow(), accTimezone()))->days;
            } catch (Throwable $e) {
                $daysOver = 0;
            }
        }
        $grace = hqUsersOverageGraceDays();
        $blockedN = max(0, $ovCount - $ovActive);
        if ($daysOver >= $grace) {
            $overageBanner = 'Piano superato: ' . $ovCount . ' anagrafiche su ' . $ovLimit
                . ' utenti. Bloccate ' . $blockedN . ' utenze più recenti. Regolarizzare per sbloccare.';
        } else {
            $left = max(0, $grace - $daysOver);
            $overageBanner = 'Piano superato: ' . $ovCount . ' anagrafiche su ' . $ovLimit
                . ' utenti. Tra ' . $left . ' giorni le utenze più recenti in eccesso verranno bloccate.';
        }
    }
}
$editId = (int) ($_GET['edit'] ?? 0);
$openNew = isset($_GET['new']);
$edit = null;
foreach ($people as $p) {
    if ((int) $p['id'] === $editId) {
        $edit = $p;
        break;
    }
}
if ($editId > 0 && !$edit) {
    $st = $pdo->prepare('SELECT * FROM people WHERE id = ?');
    $st->execute([$editId]);
    $edit = $st->fetch() ?: null;
}
$tenantCompanyName = accCompany($pdo);
$formCategory = (string) ($edit['category'] ?? 'employee');
$formCompany = (string) ($edit['company'] ?? '');
if ($formCategory === 'employee' && $tenantCompanyName !== '') {
    $formCompany = $tenantCompanyName;
}
$editSafety = $edit ? hqParseSafetyRoles((string) ($edit['safety_roles'] ?? '')) : [];
$editAppAccess = '';
$editPrivs = [];
$linked = null;
if ($edit && $companyId > 0) {
    $linked = hqPersonLinkedUser($pdo, $companyId, (string) ($edit['email'] ?? ''), (int) ($edit['id'] ?? 0));
    $editAppAccess = hqPersonAppAccessFromUser($linked);
    if ($linked) {
        $editPrivs = accParsePrivileges((string) ($linked['privileges'] ?? ''));
    }
}
$safetyDefs = hqSafetyRoleList();
$appAccessDefs = hqPersonAppAccessList();
$privDefs = accPrivilegeList();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart(__('people.title'), 'admin/people.php');
?>
<?php if ($overageBanner): ?>
    <p class="note" role="status"><?php echo e($overageBanner); ?></p>
<?php endif; ?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2><?php echo e(__('people.list')); ?></h2>
            <p>
                <?php echo e(__('people.lead', ['count' => (string) count($people)])); ?>
                <?php echo e(__('people.lead_users')); ?>
            </p>
        </div>
        <div class="btn-row">
            <form class="filters" method="get">
                <label><?php echo e(__('people.filter')); ?>
                    <select name="cat" onchange="this.form.submit()">
                        <option value=""><?php echo e(__('people.filter_all')); ?></option>
                        <?php foreach (['employee','supplier','client','consultant','visitor'] as $c): ?>
                            <option value="<?php echo $c; ?>" <?php echo $filter === $c ? 'selected' : ''; ?>><?php echo e(hqPersonCategoryLabel($c)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/people.php?new=1')); ?>"><?php echo e(__('common.new')); ?></a>
        </div>
    </header>
    <?php if (!$people): ?>
        <p class="note"><?php echo e(__('people.empty')); ?></p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th><?php echo e(__('people.col_name')); ?></th><th><?php echo e(__('people.col_type')); ?></th><th><?php echo e(__('people.col_access')); ?></th><th><?php echo e(__('people.col_safety')); ?></th><th><?php echo e(__('people.col_status')); ?></th><th><?php echo e(__('people.col_org')); ?></th><th><?php echo e(__('people.col_contacts')); ?></th><th><?php echo e(__('people.col_lang')); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($people as $p): ?>
                    <?php
                    $isBlocked = (($p['status'] ?? 'active') === 'blocked');
                    $roles = hqParseSafetyRoles((string) ($p['safety_roles'] ?? ''));
                    $linkedUser = $companyId > 0
                        ? hqPersonLinkedUser($pdo, $companyId, (string) ($p['email'] ?? ''), (int) ($p['id'] ?? 0))
                        : null;
                    $appProfile = hqPersonAppAccessFromUser($linkedUser);
                    $rowPrivs = $linkedUser ? accParsePrivileges((string) ($linkedUser['privileges'] ?? '')) : [];
                    ?>
                    <tr>
                        <td><strong><?php echo e((string) $p['full_name']); ?></strong></td>
                        <td><span class="hq-chip"><?php echo e(hqPersonCategoryLabel((string) $p['category'])); ?></span></td>
                        <td>
                            <?php if ($appProfile !== ''): ?>
                                <span class="hq-chip"><?php echo e($appAccessDefs[$appProfile] ?? $appProfile); ?></span>
                                <?php foreach ($rowPrivs as $pk): ?>
                                    <span class="hq-chip"><?php echo e($privDefs[$pk] ?? $pk); ?></span>
                                <?php endforeach; ?>
                                <?php if ($linkedUser && !empty($linkedUser['username'])): ?>
                                    <div class="hq-muted"><?php echo e((string) $linkedUser['username']); ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="hq-muted"><?php echo e(__('people.no_login')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($roles): ?>
                                <?php foreach ($roles as $rk): ?>
                                    <span class="hq-chip"><?php echo e($safetyDefs[$rk] ?? $rk); ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="hq-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isBlocked): ?>
                                <span class="hq-chip"><?php echo e(__('people.blocked')); ?></span>
                            <?php else: ?>
                                <span class="hq-muted"><?php echo e(__('people.active')); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e((string) ($p['company'] ?: '—')); ?></td>
                        <td>
                            <?php echo e((string) ($p['email'] ?: '—')); ?>
                            <?php if (!empty($p['phone'])): ?><div class="hq-muted"><?php echo e((string) $p['phone']); ?></div><?php endif; ?>
                        </td>
                        <td><?php echo e(hqLocaleNativeName((string) ($p['locale'] ?? 'it'))); ?></td>
                        <td>
                            <div class="btn-row" style="justify-content:flex-end;flex-wrap:wrap;gap:6px">
                                <a class="btn" href="<?php echo e(accAppUrl('admin/people.php?edit=' . (int) $p['id'] . ($filter !== '' ? '&cat=' . rawurlencode($filter) : ''))); ?>"><?php echo e(__('common.edit')); ?></a>
                                <form method="post" style="display:inline;margin:0" onsubmit="return confirm(<?php echo json_encode(__('people.confirm_delete', ['name' => (string) $p['full_name']]), JSON_UNESCAPED_UNICODE); ?>);">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                                    <button class="btn btn-danger" type="submit"><?php echo e(__('common.delete')); ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="person-form" hidden data-hq-dialog<?php echo ($edit || $openNew) ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="person-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="person-form-title"><?php echo e($edit ? __('people.edit_title') : __('people.new_title')); ?></h2>
                <p class="hq-muted"><?php echo e(__('people.form_lead')); ?></p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="<?php echo e(__('common.close')); ?>">&times;</button>
        </header>
        <div class="hq-glass-body">
            <?php if ($edit && (($edit['status'] ?? 'active') === 'blocked')): ?>
                <p class="note"><?php echo e(__('people.blocked_note')); ?></p>
            <?php endif; ?>
            <form class="stack" method="post" data-tenant-company="<?php echo e($tenantCompanyName); ?>">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
                <div class="hq-form-grid">
                    <label><?php echo e(__('people.full_name')); ?><?php echo hqFieldHelp(__('people.full_name_help')); ?>
                        <input name="full_name" required maxlength="160" value="<?php echo e((string) ($edit['full_name'] ?? '')); ?>">
                    </label>
                    <label><?php echo e(__('people.category')); ?><?php echo hqFieldHelp(__('people.category_help')); ?>
                        <select name="category">
                            <?php foreach (['employee','supplier','client','consultant','visitor'] as $c): ?>
                                <option value="<?php echo $c; ?>" <?php echo (($edit['category'] ?? 'employee') === $c) ? 'selected' : ''; ?>>
                                    <?php echo e(hqPersonCategoryLabel($c)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><?php echo e(__('people.company')); ?><?php echo hqFieldHelp(__('people.company_help')); ?>
                        <input name="company" maxlength="160" value="<?php echo e($formCompany); ?>" placeholder="<?php echo e(__('common.optional')); ?>" <?php echo $formCategory === 'employee' ? 'readonly' : ''; ?>>
                    </label>
                    <label><?php echo e(__('people.email')); ?><?php echo hqFieldHelp(__('people.email_help')); ?>
                        <input name="email" type="email" maxlength="190" value="<?php echo e((string) ($edit['email'] ?? '')); ?>">
                    </label>
                    <label><?php echo e(__('people.phone')); ?><?php echo hqFieldHelp(__('people.phone_help')); ?>
                        <input name="phone" maxlength="60" value="<?php echo e((string) ($edit['phone'] ?? '')); ?>">
                    </label>
                </div>
                <?php echo hqPersonLocalePickerHtml((string) ($edit['locale'] ?? 'it')); ?>
                <fieldset class="hq-priv">
                    <legend><?php echo e(__('people.app_access')); ?><?php echo hqFieldHelp(__('people.app_access_help')); ?></legend>
                    <div class="choices">
                        <?php foreach ($appAccessDefs as $ak => $alabel): ?>
                            <label class="choice">
                                <input type="radio" name="app_access" value="<?php echo e($ak); ?>"
                                    <?php echo $editAppAccess === $ak ? 'checked' : ''; ?>
                                    data-hq-app-access>
                                <span>
                                    <strong><?php echo e($alabel); ?></strong>
                                    <?php if ($ak === 'company_admin'): ?>
                                        <small><?php echo e(__('people.access_admin_hint')); ?></small>
                                    <?php elseif ($ak === 'reception'): ?>
                                        <small><?php echo e(__('people.access_reception_hint')); ?></small>
                                    <?php else: ?>
                                        <small><?php echo e(__('people.access_none_hint')); ?></small>
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <fieldset class="hq-priv" id="hq-person-privs">
                    <legend><?php echo e(__('people.modules')); ?><?php echo hqFieldHelp(__('people.modules_help')); ?></legend>
                    <?php foreach ($privDefs as $pk => $plabel): ?>
                        <label class="choice">
                            <input type="checkbox" name="priv[<?php echo e($pk); ?>]" value="1"
                                <?php echo in_array($pk, $editPrivs, true) || ($editAppAccess === 'company_admin') ? 'checked' : ''; ?>>
                            <span><?php echo e($plabel); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <fieldset class="hq-priv">
                    <legend><?php echo e(__('people.safety')); ?><?php echo hqFieldHelp(__('people.safety_help')); ?></legend>
                    <?php foreach ($safetyDefs as $sk => $slabel): ?>
                        <label class="choice">
                            <input type="checkbox" name="safety_roles[<?php echo e($sk); ?>]" value="1"
                                <?php echo in_array($sk, $editSafety, true) ? 'checked' : ''; ?>>
                            <span><?php echo e($slabel); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="hint"><?php echo e(__('people.hint')); ?></p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo e($edit ? __('common.save') : __('people.add')); ?></button>
                    <?php if ($edit): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('admin/people.php' . ($filter !== '' ? '?cat=' . rawurlencode($filter) : ''))); ?>"><?php echo e(__('common.cancel')); ?></a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close><?php echo e(__('common.close')); ?></button>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($edit && (int) ($edit['id'] ?? 0) > 0): ?>
                <div class="btn-row" style="margin-top:12px;flex-wrap:wrap">
                    <a class="btn" href="<?php echo e(accAppUrl('admin/export_person.php?id=' . (int) $edit['id'])); ?>"><?php echo e(__('people.export')); ?></a>
                    <form method="post" style="margin:0" onsubmit="return confirm(<?php echo json_encode(__('people.confirm_delete', ['name' => (string) ($edit['full_name'] ?? '')]), JSON_UNESCAPED_UNICODE); ?>);">
                        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
                        <button class="btn btn-danger" type="submit"><?php echo e(__('common.delete')); ?></button>
                    </form>
                    <form method="post" style="margin:0" onsubmit="return confirm(<?php echo json_encode(__('people.confirm_anonymize'), JSON_UNESCAPED_UNICODE); ?>);">
                        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                        <input type="hidden" name="action" value="anonymize">
                        <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
                        <button class="btn" type="submit"><?php echo e(__('people.anonymize')); ?></button>
                    </form>
                </div>
                <p class="hint"><?php echo e(__('people.export_hint')); ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
(function () {
    var form = document.querySelector('#person-form form.stack');
    if (!form) return;
    var privBox = document.getElementById('hq-person-privs');
    var privInputs = privBox ? privBox.querySelectorAll('input[type="checkbox"]') : [];
    function syncPrivs() {
        var access = form.querySelector('input[name="app_access"]:checked');
        var val = access ? access.value : '';
        var isAdmin = val === 'company_admin';
        var enabled = val === 'reception';
        privInputs.forEach(function (el) {
            if (isAdmin) {
                el.checked = true;
                el.disabled = true;
            } else if (enabled) {
                el.disabled = false;
            } else {
                el.disabled = true;
            }
        });
        if (privBox) {
            privBox.hidden = val === '' || val === 'none';
        }
    }
    form.querySelectorAll('input[name="app_access"]').forEach(function (el) {
        el.addEventListener('change', syncPrivs);
    });
    var companyInput = form.querySelector('input[name="company"]');
    var categorySelect = form.querySelector('select[name="category"]');
    var tenantCompany = form.getAttribute('data-tenant-company') || '';
    function syncEmployeeCompany() {
        if (!companyInput || !categorySelect) return;
        var isEmployee = categorySelect.value === 'employee';
        if (isEmployee) {
            if (tenantCompany !== '') {
                companyInput.value = tenantCompany;
            }
            companyInput.readOnly = true;
        } else {
            companyInput.readOnly = false;
            if (tenantCompany !== '' && companyInput.value === tenantCompany) {
                companyInput.value = '';
            }
        }
    }
    if (categorySelect) {
        categorySelect.addEventListener('change', syncEmployeeCompany);
    }
    form.addEventListener('submit', function () {
        privInputs.forEach(function (el) { el.disabled = false; });
    });
    syncPrivs();
    syncEmployeeCompany();
})();
</script>
<?php accLayoutEnd(); ?>