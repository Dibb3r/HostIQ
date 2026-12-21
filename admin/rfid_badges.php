<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/sites_hub.php';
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
        accRedirect('admin/rfid_badges.php' . ($id > 0 ? '?edit=' . $id : '?new=1'));
    }
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Badge', 'admin/rfid_badges.php');
hqSitesHubRenderTabs('badges');

$stock = accRfidStockSummary($pdo);
$integrityWarnings = accRfidIntegrityWarnings($pdo);
$rows = accRfidBadgeList($pdo, '', in_array($filterKind, accRfidHolderKinds(), true) ? $filterKind : '');
$next = accRfidNextAvailable($pdo);
$formKind = (string) ($editing['holder_kind'] ?? ($wantNew && in_array($filterKind, accRfidHolderKinds(), true) ? $filterKind : 'pool'));
$openDialog = $editing || $wantNew;
$companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
$peopleAll = function_exists('hqPeople') ? hqPeople($pdo, $companyId) : [];
$peopleByCat = [
    'employee' => [],
    'consultant' => [],
    'supplier' => [],
    'client' => [],
    'visitor' => [],
];
foreach ($peopleAll as $p) {
    $cat = (string) ($p['category'] ?? '');
    if (!isset($peopleByCat[$cat])) {
        continue;
    }
    if (($p['status'] ?? 'active') === 'blocked') {
        continue;
    }
    $peopleByCat[$cat][] = [
        'id' => (int) $p['id'],
        'name' => (string) ($p['full_name'] ?? ''),
        'email' => strtolower(trim((string) ($p['email'] ?? ''))),
        'phone' => trim((string) ($p['phone'] ?? '')),
        'company' => trim((string) ($p['company'] ?? '')),
        'category' => $cat,
    ];
}
$peopleJson = json_encode($peopleByCat, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

$hostLabel = trim((string) ($editing['host_name'] ?? ''));
$hostEmail = trim((string) ($editing['host_email'] ?? ''));
$hostPhone = trim((string) ($editing['host_phone'] ?? ''));
$holderLabel = trim((string) ($editing['holder_name'] ?? ''));
$selectedPersonId = (int) ($editing['person_id'] ?? 0);
$selectedHostId = (int) ($editing['host_person_id'] ?? 0);
$companyGates = accRfidCompanyGates($pdo, $companyId);
$selectedGateIds = $editing ? accRfidBadgeGateIds($pdo, (int) $editing['id']) : [];
$gatesByBranch = [];
foreach ($companyGates as $gateRow) {
    $gatesByBranch[(string) ($gateRow['branch_name'] ?? 'Sede')][] = $gateRow;
}
?>
<p class="lead">Associa ogni badge agli ingressi in cui è accettato. Dipendenti, consulenti, fornitori e clienti possono avere più sedi; l’ospite resta sulla sede della visita.</p>
<?php if (!$companyGates): ?>
    <p class="banner is-err">Crea prima almeno un ingresso nella linguetta Ingressi, poi registra i badge.</p>
<?php endif; ?>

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
            <?php foreach ($integrityWarnings as $warn): ?>
                <p class="banner is-err" role="alert"><?php echo e($warn); ?></p>
            <?php endforeach; ?>
        </div>
        <div class="btn-row">
            <a class="btn<?php echo $filterKind === '' ? ' btn-primary' : ''; ?>" href="<?php echo e(accAppUrl('admin/rfid_badges.php')); ?>">Tutti</a>
            <?php foreach (accRfidHolderKinds() as $kind): ?>
                <a class="btn<?php echo $filterKind === $kind ? ' btn-primary' : ''; ?>"
                   href="<?php echo e(accAppUrl('admin/rfid_badges.php?kind=' . urlencode($kind))); ?>"><?php echo e(accRfidHolderKindLabel($kind)); ?></a>
            <?php endforeach; ?>
            <?php if ($companyGates): ?>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/rfid_badges.php?new=1' . ($filterKind !== '' ? '&kind=' . urlencode($filterKind) : ''))); ?>">Nuovo</a>
            <?php endif; ?>
        </div>
    </header>
    <?php if (!$rows): ?>
        <p class="note">Nessun badge.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table hq-badge-table">
                <thead>
                    <tr>
                        <th>N°</th>
                        <th>RFID</th>
                        <th>Tipo</th>
                        <th>Stato</th>
                        <th>Titolare</th>
                        <th>Referente</th>
                        <th>Ingressi</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $kind = (string) ($row['holder_kind'] ?? 'pool');
                    $who = trim((string) ($row['holder_name'] ?? ''));
                    if ($kind === 'pool') {
                        $who = trim((string) ($row['visitor_name'] ?? ''));
                        if ($who === '' && ($row['status'] ?? '') === 'available') {
                            $who = 'Pool libero';
                        }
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
                        <td class="hq-muted"><?php echo e(accRfidBadgeGateLabels($pdo, (int) $row['id'])); ?></td>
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
                                   href="<?php echo e(accAppUrl('badge.php?b=' . urlencode($digitalToken))); ?>">QR</a>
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
    <div class="hq-glass-dialog hq-badge-form-dialog" role="dialog" aria-modal="true" aria-labelledby="badge-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="badge-form-title"><?php echo $editing ? 'Modifica badge' : 'Nuovo badge'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack hq-badge-form" method="post" id="badge-form">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) ($editing['id'] ?? 0); ?>">
                <script type="application/json" id="badge-people-data"><?php echo $peopleJson; ?></script>

                <fieldset class="hq-badge-kind-row">
                    <legend>Tipo</legend>
                    <?php foreach (accRfidHolderKinds() as $kind): ?>
                        <label>
                            <input type="radio" name="holder_kind" value="<?php echo e($kind); ?>"
                                <?php echo $formKind === $kind ? 'checked' : ''; ?>
                                data-kind-radio>
                            <?php echo e(accRfidHolderKindLabel($kind)); ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <div class="hq-form-grid hq-form-grid-3">
                    <label>Numero badge<?php echo hqFieldHelp('Progressivo stampato / assegnato al badge fisico.'); ?>
                        <input name="badge_number" type="number" min="1" max="999999" required
                               value="<?php echo e((string) ($editing['badge_number'] ?? '')); ?>" placeholder="Es. 12">
                    </label>
                    <label>Codice RFID<?php echo hqFieldHelp('Codice chip RFID (univoco).'); ?>
                        <input name="rfid_code" required maxlength="64"
                               value="<?php echo e((string) ($editing['rfid_code'] ?? '')); ?>" placeholder="Codice chip">
                    </label>
                    <label>Note<?php echo hqFieldHelp('Annotazione interna (opzionale).'); ?>
                        <input name="notes" maxlength="255" value="<?php echo e((string) ($editing['notes'] ?? '')); ?>" placeholder="Opzionale">
                    </label>
                </div>

                <!-- Ospite: pool temporaneo, senza titolare fisso -->
                <div class="js-kind-pool" <?php echo $formKind === 'pool' ? '' : 'hidden'; ?>>
                    <p class="note">
                        Badge <strong>Ospite</strong> = pool visitatori. Servono numero, codice RFID e gli ingressi di una sola sede.
                        Al check-in il totem chiede nome/cognome e dice «Prendi il badge n° …».
                        In visita entra ed esce solo dall’ingresso del check-in. In uscita il badge torna disponibile.
                    </p>
                </div>

                <!-- Dipendente / consulente / fornitore / cliente: menù anagrafica -->
                <div class="js-kind-person" <?php echo $formKind === 'pool' ? 'hidden' : ''; ?>>
                    <div class="hq-form-grid hq-form-grid-3">
                        <label>Filtra titolare
                            <input type="search" id="badge-person-filter" maxlength="80" autocomplete="off"
                                   placeholder="Nome, email o azienda…">
                        </label>
                        <label class="hq-span-2">Titolare<?php echo hqFieldHelp('Persona dall’anagrafica (filtrata per tipo).'); ?>
                            <select name="person_id" id="badge-person-select" required>
                                <option value="">— Seleziona —</option>
                            </select>
                        </label>
                        <label>Email
                            <input name="holder_email" id="badge-holder-email" type="email" maxlength="190" readonly
                                   value="<?php echo e($formKind !== 'pool' ? (string) ($editing['holder_email'] ?? '') : ''); ?>">
                        </label>
                        <label>Telefono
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

                <!-- Referente: menù solo dipendenti; obbligatorio per esterni; non per pool ospite -->
                <div class="js-kind-host" <?php echo $formKind === 'pool' ? 'hidden' : ''; ?>>
                    <div class="hq-form-grid hq-form-grid-3">
                        <label>Filtra referente
                            <input type="search" id="badge-host-filter" maxlength="80" autocomplete="off"
                                   placeholder="Filtra referente…">
                        </label>
                        <label class="hq-span-2"><span id="badge-host-label">Referente aziendale</span><?php echo hqFieldHelp('Solo dipendenti interni.'); ?>
                            <select name="host_person_id" id="badge-host-select">
                                <option value="">— Seleziona referente —</option>
                            </select>
                        </label>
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
                    <p class="note js-host-optional" <?php echo $formKind === 'employee' ? '' : 'hidden'; ?>>Per i dipendenti il referente è opzionale (H&amp;S / sicurezza).</p>
                </div>

                <fieldset class="hq-gate-acl">
                    <legend>Ingressi accettati<?php echo hqFieldHelp('Il badge apre solo i varchi selezionati. Per consulenti, fornitori, clienti e dipendenti puoi scegliere ingressi di più sedi della stessa azienda.'); ?></legend>
                    <input type="hidden" name="gate_ids[]" value="">
                    <?php if (!$companyGates): ?>
                        <p class="note">Nessun ingresso disponibile.</p>
                    <?php else: ?>
                        <?php foreach ($gatesByBranch as $branchName => $branchGates): ?>
                            <div class="hq-gate-acl-branch" data-branch-group>
                                <strong><?php echo e((string) $branchName); ?></strong>
                                <?php foreach ($branchGates as $gateRow): ?>
                                    <label>
                                        <input type="checkbox" name="gate_ids[]" value="<?php echo (int) $gateRow['id']; ?>"
                                            data-gate-branch="<?php echo (int) ($gateRow['sd_branch_id'] ?? 0); ?>"
                                            <?php echo in_array((int) $gateRow['id'], $selectedGateIds, true) ? 'checked' : ''; ?>>
                                        <?php echo e((string) $gateRow['name']); ?>
                                        <?php if (!(int) ($gateRow['active'] ?? 1)): ?>
                                            <span class="hq-muted">disattivato</span>
                                        <?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                        <p class="note js-pool-gate-hint" <?php echo $formKind === 'pool' ? '' : 'hidden'; ?>>Ospite: una sola sede.</p>
                    <?php endif; ?>
                </fieldset>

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
    var dataEl = document.getElementById('badge-people-data');
    var people = {};
    try { people = JSON.parse(dataEl ? dataEl.textContent : '{}') || {}; } catch (e) { people = {}; }

    var personSelect = document.getElementById('badge-person-select');
    var hostSelect = document.getElementById('badge-host-select');
    var personFilter = document.getElementById('badge-person-filter');
    var hostFilter = document.getElementById('badge-host-filter');
    var initialPersonId = <?php echo (int) $selectedPersonId; ?>;
    var initialHostId = <?php echo (int) $selectedHostId; ?>;
    var lastKind = null;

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

    function setDisabled(root) {
        if (!root) return;
        root.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (el.name === 'holder_kind' || el.name === 'csrf' || el.name === 'action' || el.name === 'id' || el.name === 'status') return;
            el.disabled = !!root.hidden;
        });
    }

    function optionLabel(row) {
        var parts = [row.name || ('#' + row.id)];
        if (row.company) parts.push(row.company);
        if (row.email) parts.push(row.email);
        return parts.join(' — ');
    }

    function fillSelect(select, rows, placeholder, selectedId, filterText) {
        if (!select) return;
        var q = (filterText || '').trim().toLowerCase();
        var keep = selectedId ? String(selectedId) : select.value;
        select.innerHTML = '';
        var empty = document.createElement('option');
        empty.value = '';
        empty.textContent = placeholder;
        select.appendChild(empty);
        (rows || []).forEach(function (row) {
            var hay = ((row.name || '') + ' ' + (row.email || '') + ' ' + (row.company || '') + ' ' + (row.phone || '')).toLowerCase();
            if (q && hay.indexOf(q) === -1) return;
            var opt = document.createElement('option');
            opt.value = String(row.id);
            opt.textContent = optionLabel(row);
            opt.setAttribute('data-name', row.name || '');
            opt.setAttribute('data-email', row.email || '');
            opt.setAttribute('data-phone', row.phone || '');
            opt.setAttribute('data-company', row.company || '');
            select.appendChild(opt);
        });
        if (keep) {
            select.value = keep;
            if (select.value !== keep) select.value = '';
        }
    }

    function applyPerson() {
        if (!personSelect) return;
        var opt = personSelect.options[personSelect.selectedIndex];
        var name = document.getElementById('badge-holder-name');
        var email = document.getElementById('badge-holder-email');
        var phone = document.getElementById('badge-holder-phone');
        var company = document.getElementById('badge-holder-company');
        if (!opt || !opt.value) {
            if (name) name.value = '';
            if (email) email.value = '';
            if (phone) phone.value = '';
            if (company) company.value = '';
            return;
        }
        if (name) name.value = opt.getAttribute('data-name') || '';
        if (email) email.value = opt.getAttribute('data-email') || '';
        if (phone) phone.value = opt.getAttribute('data-phone') || '';
        if (company) company.value = opt.getAttribute('data-company') || '';
    }

    function applyHost() {
        if (!hostSelect) return;
        var opt = hostSelect.options[hostSelect.selectedIndex];
        var name = document.getElementById('badge-host-name');
        var email = document.getElementById('badge-host-email');
        var phone = document.getElementById('badge-host-phone');
        if (!opt || !opt.value) {
            if (name) name.value = '';
            if (email) email.value = '';
            if (phone) phone.value = '';
            return;
        }
        if (name) name.value = opt.getAttribute('data-name') || '';
        if (email) email.value = opt.getAttribute('data-email') || '';
        if (phone) phone.value = opt.getAttribute('data-phone') || '';
    }

    function rebuildPersonSelect(preserveId) {
        var cat = personCategoryForKind(kind());
        fillSelect(
            personSelect,
            people[cat] || [],
            '— Seleziona —',
            preserveId != null ? preserveId : (personSelect ? personSelect.value : ''),
            personFilter ? personFilter.value : ''
        );
        if (personSelect) {
            personSelect.required = kind() !== 'pool';
        }
        applyPerson();
    }

    function rebuildHostSelect(preserveId) {
        fillSelect(
            hostSelect,
            people.employee || [],
            '— Seleziona referente —',
            preserveId != null ? preserveId : (hostSelect ? hostSelect.value : ''),
            hostFilter ? hostFilter.value : ''
        );
        var k = kind();
        if (hostSelect) {
            hostSelect.required = k === 'consultant' || k === 'supplier' || k === 'client';
        }
        applyHost();
    }

    function syncKind() {
        var k = kind();
        var kindChanged = lastKind !== null && lastKind !== k;
        var pool = form.querySelector('.js-kind-pool');
        var person = form.querySelector('.js-kind-person');
        var hostBox = form.querySelector('.js-kind-host');
        var hostOpt = form.querySelector('.js-host-optional');
        var hostLabelEl = document.getElementById('badge-host-label');
        if (pool) pool.hidden = k !== 'pool';
        if (person) person.hidden = k === 'pool';
        if (hostBox) hostBox.hidden = k === 'pool';
        if (hostOpt) hostOpt.hidden = k !== 'employee';
        var poolHint = form.querySelector('.js-pool-gate-hint');
        if (poolHint) poolHint.hidden = k !== 'pool';
        if (hostLabelEl) {
            hostLabelEl.textContent = k === 'employee' ? 'Referente interno (opzionale)' : 'Referente interno';
        }
        setDisabled(pool);
        setDisabled(person);
        setDisabled(hostBox);
        if (kindChanged && personFilter) personFilter.value = '';
        var preservePerson = kindChanged || k === 'pool'
            ? ''
            : (initialPersonId || (personSelect && personSelect.value) || '');
        var preserveHost = initialHostId || (hostSelect && hostSelect.value) || '';
        rebuildPersonSelect(preservePerson);
        rebuildHostSelect(preserveHost);
        initialPersonId = 0;
        initialHostId = 0;
        lastKind = k;
    }

    if (personSelect) personSelect.addEventListener('change', applyPerson);
    if (hostSelect) hostSelect.addEventListener('change', applyHost);
    if (personFilter) personFilter.addEventListener('input', function () { rebuildPersonSelect(personSelect.value); });
    if (hostFilter) hostFilter.addEventListener('input', function () { rebuildHostSelect(hostSelect.value); });

    form.querySelectorAll('[data-kind-radio]').forEach(function (el) {
        el.addEventListener('change', syncKind);
    });
    syncKind();
})();
</script>
<?php accLayoutEnd(); ?>
