<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequireCompanyAdmin();
hqRequireTenantOps();
hqEnsureTenantSchema($pdo);

$companyId = accWorkingCompanyId();
if ($companyId <= 0 && !accIsPlatform()) {
    accFlash('Nessuna azienda assegnata al tuo utente.', 'err');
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
            accFlash('Persona anonimizzata (' . (int) ($res['visits'] ?? 0) . ' visite).');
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
            accFlash('Persona eliminata' . (!empty($res['name']) ? ': ' . $res['name'] : '') . '.');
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
        $msg = $id ? 'Persona aggiornata.' : 'Persona creata.';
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
accLayoutStart('Anagrafiche', 'admin/people.php');
?>
<?php if ($overageBanner): ?>
    <p class="note" role="status"><?php echo e($overageBanner); ?></p>
<?php endif; ?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Elenco</h2>
            <p>
                Dipendenti, fornitori, clienti e ospiti dell’azienda attiva.
                <?php echo count($people); ?> record.
                <strong>Utenti</strong> (Console) e <strong>Simula utenti</strong> mostrano solo chi ha un
                <em>accesso app</em> (login), non le sole anagrafiche.
                Nome ed email di chi ha un login restano gli stessi in anagrafica e nell’account.
            </p>
        </div>
        <div class="btn-row">
            <form class="filters" method="get">
                <label>Filtro
                    <select name="cat" onchange="this.form.submit()">
                        <option value="">Tutti</option>
                        <?php foreach (['employee','supplier','client','consultant','visitor'] as $c): ?>
                            <option value="<?php echo $c; ?>" <?php echo $filter === $c ? 'selected' : ''; ?>><?php echo e(hqPersonCategoryLabel($c)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/people.php?new=1')); ?>">Nuovo</a>
        </div>
    </header>
    <?php if (!$people): ?>
        <p class="note">Nessuna anagrafica.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Nome</th><th>Tipo</th><th>Accesso app</th><th>Ruoli sicurezza</th><th>Stato</th><th>Ente</th><th>Contatti</th><th></th></tr></thead>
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
                                <span class="hq-muted">Senza login</span>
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
                                <span class="hq-chip">Bloccata (piano)</span>
                            <?php else: ?>
                                <span class="hq-muted">Attiva</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e((string) ($p['company'] ?: '—')); ?></td>
                        <td>
                            <?php echo e((string) ($p['email'] ?: '—')); ?>
                            <?php if (!empty($p['phone'])): ?><div class="hq-muted"><?php echo e((string) $p['phone']); ?></div><?php endif; ?>
                        </td>
                        <td>
                            <div class="btn-row" style="justify-content:flex-end;flex-wrap:wrap;gap:6px">
                                <a class="btn" href="<?php echo e(accAppUrl('admin/people.php?edit=' . (int) $p['id'] . ($filter !== '' ? '&cat=' . rawurlencode($filter) : ''))); ?>">Modifica</a>
                                <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Eliminare definitivamente «<?php echo e((string) $p['full_name']); ?>»? Le visite restano in storico senza anagrafica.');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                                    <button class="btn btn-danger" type="submit">Elimina</button>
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
                <h2 id="person-form-title"><?php echo $edit ? 'Modifica persona' : 'Nuova persona'; ?></h2>
                <p class="hq-muted">Anagrafica, ruoli sicurezza e (opzionale) accesso all’app HostIQ.</p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <?php if ($edit && (($edit['status'] ?? 'active') === 'blocked')): ?>
                <p class="note">Questa anagrafica è bloccata per superamento piano: non può fare check-in/badge finché non si regolarizza.</p>
            <?php endif; ?>
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
                <div class="hq-form-grid">
                    <label>Nome completo<?php echo hqFieldHelp('Nome e cognome della persona in anagrafica.'); ?>
                        <input name="full_name" required maxlength="160" value="<?php echo e((string) ($edit['full_name'] ?? '')); ?>">
                    </label>
                    <label>Tipologia<?php echo hqFieldHelp('Categoria della persona (dipendente, fornitore, cliente, consulente, visitatore). Influisce su badge e conteggi fatturabili.'); ?>
                        <select name="category">
                            <?php foreach (['employee','supplier','client','consultant','visitor'] as $c): ?>
                                <option value="<?php echo $c; ?>" <?php echo (($edit['category'] ?? 'employee') === $c) ? 'selected' : ''; ?>>
                                    <?php echo e(hqPersonCategoryLabel($c)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Azienda / ente<?php echo hqFieldHelp('Azienda o ente di appartenenza (opzionale), utile per visitatori e fornitori.'); ?>
                        <input name="company" maxlength="160" value="<?php echo e((string) ($edit['company'] ?? '')); ?>" placeholder="Opzionale">
                    </label>
                    <label>Email<?php echo hqFieldHelp('Obbligatoria se assegni un accesso app (credenziali e notifiche).'); ?>
                        <input name="email" type="email" maxlength="190" value="<?php echo e((string) ($edit['email'] ?? '')); ?>">
                    </label>
                    <label>Telefono<?php echo hqFieldHelp('Numero di telefono di contatto (opzionale).'); ?>
                        <input name="phone" maxlength="60" value="<?php echo e((string) ($edit['phone'] ?? '')); ?>">
                    </label>
                </div>
                <fieldset class="hq-priv">
                    <legend>Permessi app<?php echo hqFieldHelp('Come in Console: ruolo di login + privilegi. Serve un’email valida.'); ?></legend>
                    <div class="choices">
                        <?php foreach ($appAccessDefs as $ak => $alabel): ?>
                            <label class="choice">
                                <input type="radio" name="app_access" value="<?php echo e($ak); ?>"
                                    <?php echo $editAppAccess === $ak ? 'checked' : ''; ?>
                                    data-hq-app-access>
                                <span>
                                    <strong><?php echo e($alabel); ?></strong>
                                    <?php if ($ak === 'company_admin'): ?>
                                        <small>Tutti i privilegi del tenant</small>
                                    <?php elseif ($ak === 'reception'): ?>
                                        <small>Desk operativo; spunta sotto i moduli consentiti</small>
                                    <?php else: ?>
                                        <small>Solo anagrafica, senza login</small>
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <fieldset class="hq-priv" id="hq-person-privs">
                    <legend>Moduli consentiti<?php echo hqFieldHelp('Stessi privilegi della Console azienda. Valgono per il Receptionist (l’Amministratore li ha già tutti).'); ?></legend>
                    <?php foreach ($privDefs as $pk => $plabel): ?>
                        <label class="choice">
                            <input type="checkbox" name="priv[<?php echo e($pk); ?>]" value="1"
                                <?php echo in_array($pk, $editPrivs, true) || ($editAppAccess === 'company_admin') ? 'checked' : ''; ?>>
                            <span><?php echo e($plabel); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <fieldset class="hq-priv">
                    <legend>Ruoli sicurezza<?php echo hqFieldHelp('Responsabilità H&S sull’anagrafica (RLS, RSPP, …). Si possono cumulare. Entrano anche tra i destinatari mail emergenza.'); ?></legend>
                    <?php foreach ($safetyDefs as $sk => $slabel): ?>
                        <label class="choice">
                            <input type="checkbox" name="safety_roles[<?php echo e($sk); ?>]" value="1"
                                <?php echo in_array($sk, $editSafety, true) ? 'checked' : ''; ?>>
                            <span><?php echo e($slabel); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="hint">
                    «Nessun accesso app» = solo anagrafica (badge, presenti, emergenza H&amp;S): non compare in Console → Utenti né in Simula utenti.
                    Con Amministratore o Receptionist viene creato/aggiornato il login (password temporanea + mail se possibile).
                    I ruoli sicurezza (addetto evacuazione, RLS, …) non creano l’account.
                </p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva' : 'Aggiungi'; ?></button>
                    <?php if ($edit): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('admin/people.php' . ($filter !== '' ? '?cat=' . rawurlencode($filter) : ''))); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($edit && (int) ($edit['id'] ?? 0) > 0): ?>
                <div class="btn-row" style="margin-top:12px;flex-wrap:wrap">
                    <a class="btn" href="<?php echo e(accAppUrl('admin/export_person.php?id=' . (int) $edit['id'])); ?>">Esporta dati (JSON)</a>
                    <form method="post" style="margin:0" onsubmit="return confirm('Eliminare definitivamente «<?php echo e((string) ($edit['full_name'] ?? '')); ?>»? Le visite restano in storico senza anagrafica.');">
                        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
                        <button class="btn btn-danger" type="submit">Elimina</button>
                    </form>
                    <form method="post" style="margin:0" onsubmit="return confirm('Anonimizzare questa anagrafica e le visite chiuse collegate?');">
                        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                        <input type="hidden" name="action" value="anonymize">
                        <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
                        <button class="btn" type="submit">Anonimizza</button>
                    </form>
                </div>
                <p class="hint">Esporta = pacchetto DSAR per il titolare (admin). Elimina cancella l’anagrafica. Anonimizza lascia il record senza dati personali e anonimizza le visite chiuse.</p>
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
    form.addEventListener('submit', function () {
        privInputs.forEach(function (el) { el.disabled = false; });
    });
    syncPrivs();
})();
</script>
<?php accLayoutEnd(); ?>