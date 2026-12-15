<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('badges')) {
    http_response_code(403);
    exit('Permesso badge / admin richiesto.');
}
hqRequireTenantOps();

$editId = (int) ($_GET['edit'] ?? 0);
$filterKind = (string) ($_GET['kind'] ?? '');
$wantNew = isset($_GET['new']);
$editing = $editId > 0 ? accRfidBadgeById($pdo, $editId) : null;
if ($editId > 0 && !$editing) {
    accFlash('Badge non trovato.', 'err');
    accRedirect('admin/rfid_badges.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'save') {
            $result = accRfidBadgeSave($pdo, $_POST, $id);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Salvataggio non riuscito.'));
            }
            $savedId = $id > 0 ? $id : (int) ($result['id'] ?? $pdo->lastInsertId());
            accAudit($pdo, $id > 0 ? 'badge.update' : 'badge.create', 'rfid_badge', $savedId, [
                'badge_number' => (string) ($_POST['badge_number'] ?? ''),
                'holder_kind' => (string) ($_POST['holder_kind'] ?? ''),
            ]);
            accFlash($id > 0 ? 'Badge aggiornato.' : 'Badge aggiunto.');
            accRedirect('admin/rfid_badges.php');
        }
        if ($action === 'retire' || $action === 'activate') {
            $row = accRfidBadgeById($pdo, $id);
            if (!$row) {
                throw new InvalidArgumentException('Badge non trovato.');
            }
            $payload = $row;
            $payload['status'] = $action === 'activate'
                ? ((($row['holder_kind'] ?? '') === 'pool') ? 'available' : 'assigned')
                : 'retired';
            $result = accRfidBadgeSave($pdo, $payload, $id);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Operazione non riuscita.'));
            }
            accAudit($pdo, $action === 'activate' ? 'badge.activate' : 'badge.retire', 'rfid_badge', $id);
            accFlash($action === 'activate' ? 'Badge riattivato.' : 'Badge disattivato.');
            accRedirect('admin/rfid_badges.php');
        }
        if ($action === 'release') {
            $row = accRfidBadgeById($pdo, $id);
            if (!$row) {
                throw new InvalidArgumentException('Badge non trovato.');
            }
            accRfidReleaseFromVisit($pdo, (int) ($row['visit_id'] ?? 0));
            accAudit($pdo, 'badge.release', 'rfid_badge', $id, [
                'visit_id' => (int) ($row['visit_id'] ?? 0),
            ]);
            accFlash('Badge ospite liberato.');
            accRedirect('admin/rfid_badges.php');
        }
        if ($action === 'delete') {
            $result = accRfidBadgeDelete($pdo, $id);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Eliminazione non riuscita.'));
            }
            accAudit($pdo, 'badge.delete', 'rfid_badge', $id);
            accFlash('Badge eliminato.');
            accRedirect('admin/rfid_badges.php');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        accRedirect('admin/rfid_badges.php' . ($id > 0 ? '?edit=' . $id : ''));
    }
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Badge', 'admin/rfid_badges.php');

$stock = accRfidStockSummary($pdo);
$rows = accRfidBadgeList($pdo, '', in_array($filterKind, accRfidHolderKinds(), true) ? $filterKind : '');
$next = accRfidNextAvailable($pdo);
$formKind = (string) ($editing['holder_kind'] ?? ($wantNew && in_array($filterKind, accRfidHolderKinds(), true) ? $filterKind : 'pool'));
$peopleSearchUrl = accAppUrl('api/people_search.php');
$openDialog = $editing || $wantNew;

$hostLabel = trim((string) ($editing['host_name'] ?? ''));
$hostEmail = trim((string) ($editing['host_email'] ?? ''));
$hostPhone = trim((string) ($editing['host_phone'] ?? ''));
$holderLabel = trim((string) ($editing['holder_name'] ?? ''));
?>
<p class="lead">Anagrafica badge RFID: stock da badge acquistati; associazione a dipendenti, ospiti, consulenti, fornitori e clienti.</p>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Badge</h2>
            <p>
                Acquistati: <strong><?php echo (int) $stock['purchased']; ?></strong>
                · Registrati: <strong><?php echo (int) $stock['registered']; ?></strong>
                · Liberi: <strong><?php echo (int) $stock['slots_free']; ?></strong>
                · Pool ospiti disponibili: <strong><?php echo (int) $stock['pool_available']; ?></strong>
                <?php if ($next): ?>
                    · Prossimo ospite: <strong>n° <?php echo (int) $next['badge_number']; ?></strong>
                <?php endif; ?>
            </p>
            <?php if ((int) $stock['purchased'] > 0 && (int) $stock['slots_free'] <= 0): ?>
                <p class="note">Stock esaurito: richiedi un add-on badge in Billing / preventivo hardware.</p>
            <?php endif; ?>
        </div>
        <div class="btn-row">
            <a class="btn<?php echo $filterKind === '' ? ' btn-primary' : ''; ?>" href="<?php echo e(accAppUrl('admin/rfid_badges.php')); ?>">Tutti</a>
            <?php foreach (accRfidHolderKinds() as $kind): ?>
                <a class="btn<?php echo $filterKind === $kind ? ' btn-primary' : ''; ?>"
                   href="<?php echo e(accAppUrl('admin/rfid_badges.php?kind=' . urlencode($kind))); ?>"><?php echo e(accRfidHolderKindLabel($kind)); ?></a>
            <?php endforeach; ?>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/rfid_badges.php?new=1' . ($filterKind !== '' ? '&kind=' . urlencode($filterKind) : ''))); ?>">Nuovo</a>
        </div>
    </header>
    <?php if (!$rows): ?>
        <p class="note">Nessun badge.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                    <tr>
                        <th>N°</th>
                        <th>RFID</th>
                        <th>Tipo</th>
                        <th>Stato</th>
                        <th>Titolare</th>
                        <th>Referente</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $kind = (string) ($row['holder_kind'] ?? 'pool');
                    $who = trim((string) ($row['holder_name'] ?? ''));
                    if ($who === '' && $kind === 'pool') {
                        $who = (string) ($row['visitor_name'] ?? '');
                    }
                    $digitalToken = trim((string) ($row['digital_token'] ?? ''));
                    $ref = trim((string) ($row['host_name'] ?? ''));
                    ?>
                    <tr>
                        <td><strong><?php echo (int) $row['badge_number']; ?></strong></td>
                        <td><code><?php echo e((string) $row['rfid_code']); ?></code></td>
                        <td><?php echo e(accRfidHolderKindLabel($kind)); ?></td>
                        <td><?php echo e(accRfidStatusLabel((string) ($row['status'] ?? ''))); ?></td>
                        <td>
                            <?php echo e($who !== '' ? $who : '—'); ?>
                            <?php if (!empty($row['holder_company'])): ?>
                                <div class="hq-muted"><?php echo e((string) $row['holder_company']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e($ref !== '' ? $ref : '—'); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('admin/rfid_badges.php?edit=' . (int) $row['id'] . ($filterKind !== '' ? '&kind=' . urlencode($filterKind) : ''))); ?>">Modifica</a>
                            <?php if (($row['status'] ?? '') === 'in_use'): ?>
                                <form method="post" onsubmit="return confirm('Liberare questo badge senza uscita ospite?');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="release">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button class="btn" type="submit">Libera</button>
                                </form>
                            <?php elseif (($row['status'] ?? '') !== 'retired'): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="retire">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button class="btn" type="submit">Disattiva</button>
                                </form>
                            <?php else: ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="activate">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button class="btn" type="submit">Riattiva</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($digitalToken !== ''): ?>
                                <a class="btn" target="_blank" rel="noopener"
                                   href="<?php echo e(accAppUrl('qr.php?b=' . urlencode($digitalToken))); ?>">QR</a>
                            <?php endif; ?>
                            <?php if (($row['status'] ?? '') !== 'in_use'): ?>
                                <form method="post" onsubmit="return confirm('Eliminare il badge n° <?php echo (int) $row['badge_number']; ?>?');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button class="btn btn-danger" type="submit">Elimina</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="badge-form-overlay" hidden data-hq-dialog<?php echo $openDialog ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="badge-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="badge-form-title"><?php echo $editing ? 'Modifica badge' : 'Nuovo badge'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post" id="badge-form" data-people-url="<?php echo e($peopleSearchUrl); ?>">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) ($editing['id'] ?? 0); ?>">
                <input type="hidden" name="person_id" id="badge-person-id" value="<?php echo (int) ($editing['person_id'] ?? 0); ?>">
                <input type="hidden" name="host_person_id" id="badge-host-person-id" value="<?php echo (int) ($editing['host_person_id'] ?? 0); ?>">

                <fieldset style="border:1px solid var(--line);border-radius:12px;padding:12px 14px;margin:0">
                    <legend style="padding:0 6px">Tipo</legend>
                    <?php foreach (accRfidHolderKinds() as $kind): ?>
                        <label style="display:inline-flex;align-items:center;gap:8px;margin:4px 16px 4px 0">
                            <input type="radio" name="holder_kind" value="<?php echo e($kind); ?>"
                                <?php echo $formKind === $kind ? 'checked' : ''; ?>
                                data-kind-radio>
                            <?php echo e(accRfidHolderKindLabel($kind)); ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <div class="filters" style="align-items:end">
                    <label>Numero badge<?php echo hqFieldHelp('Numero progressivo stampato o assegnato al badge fisico.'); ?>
                        <input name="badge_number" type="number" min="1" max="999999" required
                               value="<?php echo e((string) ($editing['badge_number'] ?? '')); ?>" placeholder="Es. 12">
                    </label>
                    <label>Codice RFID<?php echo hqFieldHelp('Codice letto dal chip RFID (univoco).'); ?>
                        <input name="rfid_code" required maxlength="64"
                               value="<?php echo e((string) ($editing['rfid_code'] ?? '')); ?>" placeholder="Codice chip">
                    </label>
                    <label>Note<?php echo hqFieldHelp('Annotazioni interne sul badge (opzionale).'); ?>
                        <input name="notes" maxlength="255" value="<?php echo e((string) ($editing['notes'] ?? '')); ?>" placeholder="Opzionale">
                    </label>
                </div>

                <!-- Ospite: campi liberi titolare -->
                <div class="js-kind-pool" <?php echo $formKind === 'pool' ? '' : 'hidden'; ?>>
                    <div class="filters" style="align-items:end">
                        <label>Nome e cognome titolare<?php echo hqFieldHelp('Ospite a cui è associato il badge.'); ?>
                            <input name="holder_name" id="badge-holder-name-pool" maxlength="160"
                                   value="<?php echo e($formKind === 'pool' ? $holderLabel : ''); ?>"
                                   placeholder="Nome e cognome" autocomplete="off">
                        </label>
                        <label>Email<?php echo hqFieldHelp('Email dell’ospite.'); ?>
                            <input name="holder_email" id="badge-holder-email-pool" type="email" maxlength="190"
                                   value="<?php echo e($formKind === 'pool' ? (string) ($editing['holder_email'] ?? '') : ''); ?>"
                                   placeholder="Opzionale" autocomplete="off">
                        </label>
                        <label>Telefono<?php echo hqFieldHelp('Telefono dell’ospite.'); ?>
                            <input name="holder_phone" id="badge-holder-phone-pool" maxlength="60"
                                   value="<?php echo e($formKind === 'pool' ? (string) ($editing['holder_phone'] ?? '') : ''); ?>"
                                   placeholder="Opzionale" autocomplete="off">
                        </label>
                        <label>Azienda<?php echo hqFieldHelp('Azienda dell’ospite.'); ?>
                            <input name="holder_company" id="badge-holder-company-pool" maxlength="160"
                                   value="<?php echo e($formKind === 'pool' ? (string) ($editing['holder_company'] ?? '') : ''); ?>"
                                   placeholder="Opzionale" autocomplete="off">
                        </label>
                    </div>
                </div>

                <!-- Dipendente / consulente / fornitore / cliente: picker anagrafica -->
                <div class="js-kind-person" <?php echo $formKind === 'pool' ? 'hidden' : ''; ?>>
                    <label>Titolare<?php echo hqFieldHelp('Cerca e seleziona dall’anagrafica (filtro per tipo).'); ?>
                        <input type="search" id="badge-person-search" maxlength="160" autocomplete="off"
                               placeholder="Cerca per nome, email o azienda…"
                               value="<?php echo e($formKind !== 'pool' ? $holderLabel : ''); ?>"
                               data-people-picker="person">
                        <div class="suggests" id="badge-person-suggests" hidden></div>
                    </label>
                    <div class="filters" style="align-items:end">
                        <label>Email titolare
                            <input name="holder_email" id="badge-holder-email" type="email" maxlength="190" readonly
                                   value="<?php echo e($formKind !== 'pool' ? (string) ($editing['holder_email'] ?? '') : ''); ?>">
                        </label>
                        <label>Telefono titolare
                            <input name="holder_phone" id="badge-holder-phone" maxlength="60" readonly
                                   value="<?php echo e($formKind !== 'pool' ? (string) ($editing['holder_phone'] ?? '') : ''); ?>">
                        </label>
                        <label>Azienda
                            <input name="holder_company" id="badge-holder-company" maxlength="160" readonly
                                   value="<?php echo e($formKind !== 'pool' ? (string) ($editing['holder_company'] ?? '') : ''); ?>">
                        </label>
                    </div>
                    <input type="hidden" name="holder_name" id="badge-holder-name" value="<?php echo e($formKind !== 'pool' ? $holderLabel : ''); ?>">
                </div>

                <!-- Referente: sempre dropdown solo referenti (dipendenti); obbligatorio tranne dipendente (opzionale) -->
                <div class="js-kind-host">
                    <label><span id="badge-host-label">Referente aziendale</span><?php echo hqFieldHelp('Solo referenti interni (dipendenti). Email e telefono si compilano dalla selezione.'); ?>
                        <input type="search" id="badge-host-search" maxlength="160" autocomplete="off"
                               placeholder="Cerca referente…"
                               value="<?php echo e($hostLabel); ?>"
                               data-people-picker="host">
                        <div class="suggests" id="badge-host-suggests" hidden></div>
                    </label>
                    <div class="filters" style="align-items:end">
                        <label>Email referente
                            <input name="host_email" id="badge-host-email" type="email" maxlength="190" readonly
                                   value="<?php echo e($hostEmail); ?>">
                        </label>
                        <label>Telefono referente
                            <input name="host_phone" id="badge-host-phone" maxlength="60" readonly
                                   value="<?php echo e($hostPhone); ?>">
                        </label>
                    </div>
                    <input type="hidden" name="host_name" id="badge-host-name" value="<?php echo e($hostLabel); ?>">
                    <p class="note js-host-optional" <?php echo $formKind === 'employee' ? '' : 'hidden'; ?>>Per i dipendenti il referente interno è opzionale (utile per H&amp;S / sicurezza).</p>
                </div>

                <?php if ($editing && !in_array(($editing['status'] ?? ''), ['in_use'], true)): ?>
                    <input type="hidden" name="status" value="<?php echo e((string) ($editing['status'] ?? 'available')); ?>">
                <?php endif; ?>

                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $editing ? 'Salva' : 'Aggiungi'; ?></button>
                    <?php if ($editing): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('admin/rfid_badges.php' . ($filterKind !== '' ? '?kind=' . urlencode($filterKind) : ''))); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('badge-form');
    if (!form) return;
    var searchUrl = form.getAttribute('data-people-url') || '';
    var timers = {};

    function kind() {
        var checked = form.querySelector('input[name="holder_kind"]:checked');
        return checked ? checked.value : 'pool';
    }

    function personCategoryForKind(k) {
        if (k === 'employee') return 'employee';
        if (k === 'supplier') return 'supplier';
        if (k === 'client') return 'client';
        if (k === 'consultant') return 'consultant';
        return 'visitor';
    }

    function setDisabled(root, disabled) {
        if (!root) return;
        root.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (el.type === 'hidden' && (el.name === 'person_id' || el.name === 'host_person_id')) return;
            if (el.name === 'holder_kind' || el.name === 'csrf' || el.name === 'action' || el.name === 'id' || el.name === 'status') return;
            // Keep search inputs enabled for UX; only disable duplicate named fields in hidden panels
            if (root.hidden) {
                el.disabled = true;
            } else {
                el.disabled = false;
            }
        });
    }

    function syncKind() {
        var k = kind();
        var pool = form.querySelector('.js-kind-pool');
        var person = form.querySelector('.js-kind-person');
        var hostOpt = form.querySelector('.js-host-optional');
        var hostLabel = document.getElementById('badge-host-label');
        if (pool) pool.hidden = k !== 'pool';
        if (person) person.hidden = k === 'pool';
        if (hostOpt) hostOpt.hidden = k !== 'employee';
        if (hostLabel) {
            hostLabel.textContent = (k === 'pool')
                ? 'Referente aziendale'
                : (k === 'employee' ? 'Referente interno (opzionale)' : 'Referente interno');
        }
        setDisabled(pool, k !== 'pool');
        setDisabled(person, k === 'pool');
        // Clear person id when switching to pool
        if (k === 'pool') {
            var pid = document.getElementById('badge-person-id');
            if (pid) pid.value = '';
        }
    }

    function clearSuggest(box) {
        if (!box) return;
        box.innerHTML = '';
        box.hidden = true;
    }

    function bindPicker(opts) {
        var input = document.getElementById(opts.searchId);
        var box = document.getElementById(opts.boxId);
        if (!input || !box) return;
        input.addEventListener('input', function () {
            if (opts.onClear) opts.onClear();
            window.clearTimeout(timers[opts.searchId]);
            var q = input.value.trim();
            if (q.length < 1) {
                clearSuggest(box);
                return;
            }
            timers[opts.searchId] = window.setTimeout(function () {
                var cat = opts.category();
                fetch(searchUrl + '?q=' + encodeURIComponent(q) + '&category=' + encodeURIComponent(cat), {
                    credentials: 'same-origin'
                })
                    .then(function (res) { return res.json(); })
                    .then(function (rows) {
                        box.innerHTML = '';
                        (rows || []).forEach(function (row) {
                            var button = document.createElement('button');
                            button.type = 'button';
                            button.className = 'suggest';
                            button.textContent = row.name
                                + (row.hint ? ' · ' + row.hint : '')
                                + (row.company ? ' · ' + row.company : '')
                                + (row.email ? ' — ' + row.email : '');
                            button.addEventListener('click', function () {
                                opts.onPick(row);
                                clearSuggest(box);
                            });
                            box.appendChild(button);
                        });
                        box.hidden = !rows || rows.length === 0;
                    })
                    .catch(function () { clearSuggest(box); });
            }, 200);
        });
        input.addEventListener('blur', function () {
            window.setTimeout(function () { clearSuggest(box); }, 180);
        });
    }

    bindPicker({
        searchId: 'badge-person-search',
        boxId: 'badge-person-suggests',
        category: function () { return personCategoryForKind(kind()); },
        onClear: function () {
            var pid = document.getElementById('badge-person-id');
            if (pid) pid.value = '';
        },
        onPick: function (row) {
            var pid = document.getElementById('badge-person-id');
            var name = document.getElementById('badge-holder-name');
            var email = document.getElementById('badge-holder-email');
            var phone = document.getElementById('badge-holder-phone');
            var company = document.getElementById('badge-holder-company');
            var search = document.getElementById('badge-person-search');
            if (pid) pid.value = row.id || '';
            if (name) name.value = row.name || '';
            if (email) email.value = row.email || '';
            if (phone) phone.value = row.phone || '';
            if (company) company.value = row.company || '';
            if (search) search.value = row.name || '';
        }
    });

    bindPicker({
        searchId: 'badge-host-search',
        boxId: 'badge-host-suggests',
        category: function () { return 'referent'; },
        onClear: function () {
            var hid = document.getElementById('badge-host-person-id');
            var hn = document.getElementById('badge-host-name');
            var he = document.getElementById('badge-host-email');
            var hp = document.getElementById('badge-host-phone');
            if (hid) hid.value = '';
            if (hn) hn.value = '';
            if (he) he.value = '';
            if (hp) hp.value = '';
        },
        onPick: function (row) {
            var hid = document.getElementById('badge-host-person-id');
            var hn = document.getElementById('badge-host-name');
            var he = document.getElementById('badge-host-email');
            var hp = document.getElementById('badge-host-phone');
            var search = document.getElementById('badge-host-search');
            if (hid) hid.value = row.id || '';
            if (hn) hn.value = row.name || '';
            if (he) he.value = row.email || '';
            if (hp) hp.value = row.phone || '';
            if (search) search.value = row.name || '';
        }
    });

    form.querySelectorAll('[data-kind-radio]').forEach(function (el) {
        el.addEventListener('change', syncKind);
    });
    syncKind();
})();
</script>
<?php accLayoutEnd(); ?>
