<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('meetings')) {
    http_response_code(403);
    exit('Permesso Eventi / admin richiesto.');
}
hqRequireTenantOps();

$companyId = accWorkingCompanyId();
if ($companyId <= 0) {
    http_response_code(400);
    exit('Azienda non selezionata.');
}

$branches = accBranches();
$gates = array_values(array_filter(accGates($pdo), static fn ($g) => (int) ($g['active'] ?? 0) === 1));
$employees = hqPeople($pdo, $companyId, 'employee');
$eventId = (int) ($_GET['id'] ?? 0);
$editing = $eventId > 0 ? hqEventById($pdo, $eventId, $companyId) : null;
$showForm = isset($_GET['new']) || isset($_GET['edit']);
if ($eventId > 0 && !$editing) {
    accFlash('Evento non trovato.', 'err');
    accRedirect('admin/events.php');
}
if (isset($_GET['edit']) && $editing) {
    $showForm = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'save') {
            $res = hqEventSave($pdo, $companyId, $_POST, $id > 0 ? $id : 0);
            if (empty($res['ok'])) {
                accFlash((string) ($res['error'] ?? 'Salvataggio non riuscito.'), 'err');
                accRedirect($id > 0 ? ('admin/events.php?edit=1&id=' . $id) : 'admin/events.php?new=1');
            }
            accFlash($id > 0 ? 'Evento aggiornato.' : 'Evento creato.');
            accRedirect('admin/events.php?id=' . (int) $res['id']);
        }
        if ($action === 'status' && $id > 0) {
            $res = hqEventSetStatus($pdo, $companyId, $id, (string) ($_POST['status'] ?? ''));
            if (empty($res['ok'])) {
                accFlash((string) ($res['error'] ?? 'Stato non aggiornato.'), 'err');
            } else {
                accFlash('Stato evento aggiornato.');
            }
            accRedirect('admin/events.php?id=' . $id);
        }
        if ($action === 'invite' && $id > 0) {
            $ev = hqEventById($pdo, $id, $companyId);
            if (!$ev) {
                accFlash('Evento non trovato.', 'err');
                accRedirect('admin/events.php');
            }
            $sendMail = !empty($_POST['send_mail']);
            $res = hqEventCreateInvite($pdo, $ev, [
                'visitor_name' => (string) ($_POST['visitor_name'] ?? ''),
                'visitor_email' => (string) ($_POST['visitor_email'] ?? ''),
                'company' => (string) ($_POST['company'] ?? ''),
                'visitor_phone' => (string) ($_POST['visitor_phone'] ?? ''),
            ], $sendMail);
            if (empty($res['ok'])) {
                accFlash((string) ($res['error'] ?? 'Invito non creato.'), 'err');
            } else {
                $msg = 'Invito creato' . ($sendMail ? ' e mail inviata' : '') . '.';
                if (!empty($res['warning'])) {
                    $msg .= ' ' . $res['warning'];
                }
                accFlash($msg, !empty($res['warning']) ? 'ok' : 'ok');
            }
            accRedirect('admin/events.php?id=' . $id);
        }
        if ($action === 'import_csv' && $id > 0) {
            $ev = hqEventById($pdo, $id, $companyId);
            if (!$ev) {
                accFlash('Evento non trovato.', 'err');
                accRedirect('admin/events.php');
            }
            $csvText = '';
            if (!empty($_FILES['csv']['tmp_name']) && is_uploaded_file((string) $_FILES['csv']['tmp_name'])) {
                $csvText = (string) file_get_contents((string) $_FILES['csv']['tmp_name']);
            } else {
                $csvText = (string) ($_POST['csv_text'] ?? '');
            }
            $sendMail = !empty($_POST['send_mail']);
            $res = hqEventImportCsv($pdo, $ev, $csvText, $sendMail);
            if (empty($res['ok'])) {
                accFlash((string) ($res['error'] ?? 'Import non riuscito.'), 'err');
            } else {
                $msg = 'Import: ' . (int) $res['created'] . ' creati';
                if ((int) $res['skipped'] > 0) {
                    $msg .= ', ' . (int) $res['skipped'] . ' saltati';
                }
                $msg .= '.';
                if (!empty($res['errors'])) {
                    $msg .= ' ' . implode(' ', array_slice($res['errors'], 0, 5));
                }
                if (!empty($res['warning'])) {
                    $msg .= ' ' . $res['warning'];
                }
                accFlash($msg);
            }
            accRedirect('admin/events.php?id=' . $id);
        }
        if ($action === 'export' && $id > 0) {
            $ev = hqEventById($pdo, $id, $companyId);
            if (!$ev) {
                accFlash('Evento non trovato.', 'err');
                accRedirect('admin/events.php');
            }
            $visits = hqEventVisits($pdo, $id);
            $rows = [];
            foreach ($visits as $v) {
                $rows[] = [
                    (string) ($v['visitor_name'] ?? ''),
                    (string) ($v['visitor_email'] ?? ''),
                    (string) ($v['company'] ?? ''),
                    (string) ($v['visitor_phone'] ?? ''),
                    (string) ($v['status'] ?? ''),
                    (string) ($v['invite_code'] ?? ''),
                    (string) ($v['checked_in_at'] ?? ''),
                    (string) ($v['checked_out_at'] ?? ''),
                    (string) ($v['host_name'] ?? ''),
                ];
            }
            $slug = preg_replace('/[^a-zA-Z0-9]+/', '-', (string) ($ev['code'] ?: $ev['name'])) ?: 'evento';
            accCsvDownload(
                'evento_' . $slug . '_' . date('Y-m-d_H-i') . '.csv',
                ['Nome', 'Email', 'Azienda', 'Telefono', 'Stato', 'Codice', 'Check-in', 'Check-out', 'Referente'],
                $rows
            );
            exit;
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect($id > 0 ? ('admin/events.php?id=' . $id) : 'admin/events.php');
}

require dirname(__DIR__) . '/includes/layout.php';

if ($editing && !$showForm) {
    $counts = hqEventCounts($pdo, (int) $editing['id']);
    $visits = hqEventVisits($pdo, (int) $editing['id']);
    $cap = $editing['capacity'] !== null ? (int) $editing['capacity'] : null;
    $filled = $counts['expected'] + $counts['in'];
    accLayoutStart((string) $editing['name'], 'admin/events.php');
    ?>
    <p class="lead">
        <a href="<?php echo e(accAppUrl('admin/events.php')); ?>">← Eventi</a>
        · <?php echo e(hqEventStatusLabel((string) $editing['status'])); ?>
        · <?php echo e((string) ($editing['branch_name'] ?? '')); ?>
        <?php if (!empty($editing['gate_name'])): ?>
            · ingresso <?php echo e((string) $editing['gate_name']); ?>
        <?php endif; ?>
    </p>

    <section class="hq-panel">
        <header class="hq-panel-head hq-toolbar">
            <div>
                <h2>Dettaglio</h2>
                <p>
                    <?php echo e(accFormatWhen((string) $editing['starts_at'])); ?>
                    – <?php echo e(date('d/m/Y H:i', strtotime((string) $editing['ends_at']))); ?>
                    · codice <strong><?php echo e((string) $editing['code']); ?></strong>
                </p>
            </div>
            <div class="btn-row">
                <a class="btn" href="<?php echo e(accAppUrl('admin/events.php?edit=1&id=' . (int) $editing['id'])); ?>">Modifica</a>
                <form method="post" style="display:inline">
                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                    <input type="hidden" name="action" value="export">
                    <input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
                    <button class="btn" type="submit">Export CSV</button>
                </form>
            </div>
        </header>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Attesi</th><th>In</th><th>Out</th><th>Annullati</th><th>Capienza</th></tr></thead>
                <tbody>
                <tr>
                    <td><?php echo (int) $counts['expected']; ?></td>
                    <td><?php echo (int) $counts['in']; ?></td>
                    <td><?php echo (int) $counts['out']; ?></td>
                    <td><?php echo (int) $counts['cancelled']; ?></td>
                    <td>
                        <?php if ($cap === null): ?>
                            Illimitata (<?php echo (int) $filled; ?> iscritti)
                        <?php else: ?>
                            <?php echo (int) $filled; ?> / <?php echo $cap; ?>
                            <?php if ($filled > $cap): ?>
                                <span class="hq-muted"> — soft warn: oltre capienza</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
        <?php if (trim((string) ($editing['host_name'] ?? '')) !== '' || trim((string) ($editing['host_email'] ?? '')) !== ''): ?>
            <p class="note">Referente notify: <?php echo e(trim((string) $editing['host_name'] . ' ' . $editing['host_email'] . ' ' . $editing['host_phone'])); ?></p>
        <?php endif; ?>
        <form method="post" class="btn-row" style="margin-top:12px">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
            <label>Stato
                <select name="status">
                    <?php foreach (['draft', 'scheduled', 'live', 'closed', 'cancelled'] as $st): ?>
                        <option value="<?php echo e($st); ?>" <?php echo ($editing['status'] ?? '') === $st ? 'selected' : ''; ?>>
                            <?php echo e(hqEventStatusLabel($st)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="btn btn-primary" type="submit">Aggiorna stato</button>
        </form>
        <p class="hint">Con stato Programmato o In corso, nella finestra oraria il totem della sede/ingresso mostra solo check-in invito.</p>
    </section>

    <section class="hq-panel">
        <header class="hq-panel-head">
            <div>
                <h2>Invito singolo</h2>
                <p>Genera codice/QR e (opzionale) invia la mail branded</p>
            </div>
        </header>
        <form method="post" class="stack">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <input type="hidden" name="action" value="invite">
            <input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
            <label>Nome
                <input name="visitor_name" maxlength="160">
            </label>
            <label>Email *
                <input type="email" name="visitor_email" required maxlength="190">
            </label>
            <label>Azienda
                <input name="company" maxlength="160">
            </label>
            <label>Telefono
                <input name="visitor_phone" maxlength="60">
            </label>
            <label>
                <input type="checkbox" name="send_mail" value="1" checked>
                Invia mail invito
            </label>
            <button class="btn btn-primary" type="submit">Crea invito</button>
        </form>
    </section>

    <section class="hq-panel">
        <header class="hq-panel-head">
            <div>
                <h2>Import CSV</h2>
                <p>Header: <code>nome,email,azienda,telefono</code> (email obbligatoria; separatore , o ;)</p>
            </div>
        </header>
        <form method="post" enctype="multipart/form-data" class="stack">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <input type="hidden" name="action" value="import_csv">
            <input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
            <label>File CSV
                <input type="file" name="csv" accept=".csv,text/csv,text/plain">
            </label>
            <label>Oppure incolla CSV
                <textarea name="csv_text" rows="6" placeholder="nome,email,azienda,telefono"></textarea>
            </label>
            <label>
                <input type="checkbox" name="send_mail" value="1" checked>
                Invia mail a ogni nuovo invito
            </label>
            <button class="btn btn-primary" type="submit">Importa</button>
        </form>
    </section>

    <section class="hq-panel">
        <header class="hq-panel-head">
            <div>
                <h2>Invitati</h2>
                <p><?php echo count($visits); ?> record</p>
            </div>
        </header>
        <?php if (!$visits): ?>
            <p class="note">Nessun invito ancora.</p>
        <?php else: ?>
            <div class="hq-table-wrap">
                <table class="hq-table">
                    <thead>
                    <tr>
                        <th>Nome</th><th>Email</th><th>Azienda</th><th>Stato</th><th>Codice</th><th>Check-in</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($visits as $v): ?>
                        <tr>
                            <td><?php echo e((string) ($v['visitor_name'] ?? '')); ?></td>
                            <td><?php echo e((string) ($v['visitor_email'] ?? '')); ?></td>
                            <td><?php echo e((string) ($v['company'] ?? '')); ?></td>
                            <td><?php echo e((string) ($v['status'] ?? '')); ?></td>
                            <td><code><?php echo e((string) ($v['invite_code'] ?? '')); ?></code></td>
                            <td><?php echo e((string) ($v['checked_in_at'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php
    accLayoutEnd();
    exit;
}

accLayoutStart($showForm ? ($editing ? 'Modifica evento' : 'Nuovo evento') : 'Eventi', 'admin/events.php');
$events = hqEvents($pdo, $companyId, true);
?>
<p class="lead">Organizza open day e convention sulla tua sede: inviti QR/codice, check-in solo invito sul totem quando l’evento è attivo, report e stessa emergenza della sede.</p>
<?php if (!$branches): ?>
    <p class="banner is-err">Crea almeno una sede in <a href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Sedi</a> prima degli eventi.</p>
<?php endif; ?>

<?php if (!$showForm): ?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Eventi</h2>
            <p><?php echo count($events); ?> evento/i</p>
        </div>
        <?php if ($branches): ?>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/events.php?new=1')); ?>">Nuovo</a>
        <?php endif; ?>
    </header>
    <?php if (!$events): ?>
        <p class="note">Nessun evento ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr><th>Evento</th><th>Sede</th><th>Quando</th><th>Stato</th><th>Capienza</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($events as $ev): ?>
                    <?php
                    $c = hqEventCounts($pdo, (int) $ev['id']);
                    $filled = $c['expected'] + $c['in'];
                    $cap = $ev['capacity'] !== null ? (int) $ev['capacity'] : null;
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $ev['name']); ?></strong>
                            <div class="hq-muted"><?php echo e((string) $ev['code']); ?></div>
                        </td>
                        <td><?php echo e((string) ($ev['branch_name'] ?? '')); ?></td>
                        <td><?php echo e(accFormatWhen((string) $ev['starts_at'])); ?></td>
                        <td><?php echo e(hqEventStatusLabel((string) $ev['status'])); ?></td>
                        <td><?php echo $cap === null ? ((int) $filled . ' / ∞') : ((int) $filled . ' / ' . $cap); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('admin/events.php?id=' . (int) $ev['id'])); ?>">Apri</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php else: ?>
<p><a href="<?php echo e(accAppUrl($editing ? ('admin/events.php?id=' . (int) $editing['id']) : 'admin/events.php')); ?>">← Indietro</a></p>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2><?php echo $editing ? 'Modifica evento' : 'Nuovo evento'; ?></h2>
        </div>
    </header>
    <form method="post" class="stack">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save">
        <?php if ($editing): ?>
            <input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
        <?php endif; ?>
        <?php
        $ef = is_array($editing) ? $editing : [];
        ?>
        <label>Nome *
            <input name="name" required maxlength="190" value="<?php echo e((string) ($ef['name'] ?? '')); ?>">
        </label>
        <label>Codice
            <input name="code" maxlength="48" value="<?php echo e((string) ($ef['code'] ?? '')); ?>" placeholder="Auto se vuoto">
        </label>
        <label>Sede *
            <select name="sd_branch_id" required id="ev-branch">
                <option value="">—</option>
                <?php foreach ($branches as $b): ?>
                    <option value="<?php echo (int) $b['id']; ?>" <?php echo (int) ($ef['sd_branch_id'] ?? 0) === (int) $b['id'] ? 'selected' : ''; ?>>
                        <?php echo e((string) $b['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Ingresso totem (opzionale)
            <select name="gate_id" id="ev-gate">
                <option value="0">Tutti gli ingressi della sede</option>
                <?php foreach ($gates as $g): ?>
                    <option value="<?php echo (int) $g['id']; ?>"
                        data-branch="<?php echo (int) ($g['sd_branch_id'] ?? 0); ?>"
                        <?php echo (int) ($ef['gate_id'] ?? 0) === (int) $g['id'] ? 'selected' : ''; ?>>
                        <?php echo e((string) $g['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Inizio *
            <input type="datetime-local" name="starts_at" required value="<?php echo e(hqEventToLocalInput($ef['starts_at'] ?? null)); ?>">
        </label>
        <label>Fine *
            <input type="datetime-local" name="ends_at" required value="<?php echo e(hqEventToLocalInput($ef['ends_at'] ?? null)); ?>">
        </label>
        <label>Capienza (opzionale)
            <input type="number" name="capacity" min="1" value="<?php echo e(isset($ef['capacity']) && $ef['capacity'] !== null ? (string) (int) $ef['capacity'] : ''); ?>" placeholder="Illimitata">
        </label>
        <label>Stato
            <select name="status">
                <?php foreach (['draft', 'scheduled', 'live', 'closed', 'cancelled'] as $st): ?>
                    <option value="<?php echo e($st); ?>" <?php echo ($ef['status'] ?? 'scheduled') === $st ? 'selected' : ''; ?>>
                        <?php echo e(hqEventStatusLabel($st)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <fieldset class="stack">
            <legend>Referente per notify all’ingresso</legend>
            <label>Da anagrafica (opzionale)
                <select name="host_user_id" id="ev-host">
                    <option value="0">— Manuale —</option>
                    <?php foreach ($employees as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>"
                            data-name="<?php echo e((string) ($p['full_name'] ?? '')); ?>"
                            data-email="<?php echo e((string) ($p['email'] ?? '')); ?>"
                            data-phone="<?php echo e((string) ($p['phone'] ?? '')); ?>"
                            <?php echo (int) ($ef['host_user_id'] ?? 0) === (int) $p['id'] ? 'selected' : ''; ?>>
                            <?php echo e((string) ($p['full_name'] ?? '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Nome
                <input name="host_name" id="ev-host-name" maxlength="160" value="<?php echo e((string) ($ef['host_name'] ?? '')); ?>">
            </label>
            <label>Email
                <input type="email" name="host_email" id="ev-host-email" maxlength="190" value="<?php echo e((string) ($ef['host_email'] ?? '')); ?>">
            </label>
            <label>Telefono (WhatsApp se attivo)
                <input name="host_phone" id="ev-host-phone" maxlength="60" value="<?php echo e((string) ($ef['host_phone'] ?? '')); ?>">
            </label>
        </fieldset>
        <label>Note
            <textarea name="notes" rows="3" maxlength="500"><?php echo e((string) ($ef['notes'] ?? '')); ?></textarea>
        </label>
        <button class="btn btn-primary" type="submit">Salva</button>
    </form>
</section>
<script>
(function () {
    var branch = document.getElementById('ev-branch');
    var gate = document.getElementById('ev-gate');
    function filterGates() {
        if (!branch || !gate) return;
        var bid = branch.value;
        Array.prototype.forEach.call(gate.options, function (opt) {
            if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
            opt.hidden = bid !== '' && opt.getAttribute('data-branch') !== bid;
        });
        if (gate.selectedOptions[0] && gate.selectedOptions[0].hidden) gate.value = '0';
    }
    if (branch) branch.addEventListener('change', filterGates);
    filterGates();
    var host = document.getElementById('ev-host');
    if (host) {
        host.addEventListener('change', function () {
            var opt = host.selectedOptions[0];
            if (!opt || !opt.value || opt.value === '0') return;
            var n = document.getElementById('ev-host-name');
            var e = document.getElementById('ev-host-email');
            var p = document.getElementById('ev-host-phone');
            if (n) n.value = opt.getAttribute('data-name') || '';
            if (e) e.value = opt.getAttribute('data-email') || '';
            if (p) p.value = opt.getAttribute('data-phone') || '';
        });
    }
})();
</script>
<?php endif; ?>
<?php
accLayoutEnd();
