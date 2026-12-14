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
$rows = accRfidBadgeList($pdo, '', in_array($filterKind, accRfidHolderKinds(), true) ? $filterKind : '');
$next = accRfidNextAvailable($pdo);
$poolAvail = count(array_filter($rows, static fn ($r) => ($r['holder_kind'] ?? '') === 'pool' && ($r['status'] ?? '') === 'available'));
$formKind = (string) ($editing['holder_kind'] ?? 'pool');
?>
<p class="lead">Anagrafica unica dei badge fisici RFID: ospiti temporanei, dipendenti, consulenti, fornitori/clienti.</p>
<p class="hint">
    Ospiti liberi: <strong><?php echo (int) $poolAvail; ?></strong>
    · Prossimo ospite: <strong><?php echo $next ? ('n° ' . (int) $next['badge_number']) : 'nessuno'; ?></strong>
</p>

<form class="stack" method="post" style="margin-bottom:22px" id="badge-form">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?php echo (int) ($editing['id'] ?? 0); ?>">
    <h2 style="margin:0;font-size:1.1rem"><?php echo $editing ? 'Modifica badge' : 'Nuovo badge'; ?></h2>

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
        <label>Numero badge
            <input name="badge_number" type="number" min="1" max="999999" required
                   value="<?php echo e((string) ($editing['badge_number'] ?? '')); ?>" placeholder="Es. 12">
        </label>
        <label>Codice RFID
            <input name="rfid_code" required maxlength="64"
                   value="<?php echo e((string) ($editing['rfid_code'] ?? '')); ?>" placeholder="Codice chip">
        </label>
        <label>Note
            <input name="notes" maxlength="255" value="<?php echo e((string) ($editing['notes'] ?? '')); ?>" placeholder="Opzionale">
        </label>
    </div>

    <div class="filters js-kind-permanent" style="align-items:end" <?php echo $formKind === 'pool' ? 'hidden' : ''; ?>>
        <label>Nome e cognome titolare
            <input name="holder_name" maxlength="160" value="<?php echo e((string) ($editing['holder_name'] ?? '')); ?>">
        </label>
        <label>Email
            <input name="holder_email" type="email" maxlength="190" value="<?php echo e((string) ($editing['holder_email'] ?? '')); ?>">
        </label>
        <label>Azienda
            <input name="holder_company" maxlength="160" value="<?php echo e((string) ($editing['holder_company'] ?? '')); ?>">
        </label>
    </div>

    <div class="filters js-kind-consultant" style="align-items:end" <?php echo $formKind === 'consultant' ? '' : 'hidden'; ?>>
        <label>Referente interno
            <input name="host_name" maxlength="160" value="<?php echo e((string) ($editing['host_name'] ?? '')); ?>">
        </label>
        <label>Email referente
            <input name="host_email" type="email" maxlength="190" value="<?php echo e((string) ($editing['host_email'] ?? '')); ?>">
        </label>
        <label>Telefono referente
            <input name="host_phone" maxlength="60" value="<?php echo e((string) ($editing['host_phone'] ?? '')); ?>">
        </label>
    </div>

    <?php if ($editing && !in_array(($editing['status'] ?? ''), ['in_use'], true)): ?>
        <input type="hidden" name="status" value="<?php echo e((string) ($editing['status'] ?? 'available')); ?>">
    <?php endif; ?>

    <div class="btn-row">
        <button class="btn btn-primary" type="submit"><?php echo $editing ? 'Salva' : 'Aggiungi'; ?></button>
        <?php if ($editing): ?>
            <a class="btn" href="<?php echo e(accAppUrl('admin/rfid_badges.php')); ?>">Annulla</a>
        <?php endif; ?>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('badge-form');
    if (!form) return;
    function syncKind() {
        var checked = form.querySelector('input[name="holder_kind"]:checked');
        var kind = checked ? checked.value : 'pool';
        form.querySelectorAll('.js-kind-permanent').forEach(function (el) {
            el.hidden = kind === 'pool';
        });
        form.querySelectorAll('.js-kind-consultant').forEach(function (el) {
            el.hidden = kind !== 'consultant';
        });
    }
    form.querySelectorAll('[data-kind-radio]').forEach(function (el) {
        el.addEventListener('change', syncKind);
    });
    syncKind();
})();
</script>

<p class="filters">
    <a class="btn<?php echo $filterKind === '' ? ' btn-primary' : ''; ?>" href="<?php echo e(accAppUrl('admin/rfid_badges.php')); ?>">Tutti</a>
    <?php foreach (accRfidHolderKinds() as $kind): ?>
        <a class="btn<?php echo $filterKind === $kind ? ' btn-primary' : ''; ?>"
           href="<?php echo e(accAppUrl('admin/rfid_badges.php?kind=' . urlencode($kind))); ?>"><?php echo e(accRfidHolderKindLabel($kind)); ?></a>
    <?php endforeach; ?>
</p>

<div class="table-wrap">
<table>
    <thead>
        <tr>
            <th>N°</th>
            <th>RFID</th>
            <th>Tipo</th>
            <th>Stato</th>
            <th>Titolare / ospite</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <?php
        $kind = (string) ($row['holder_kind'] ?? 'pool');
        $who = $kind === 'pool'
            ? (string) ($row['visitor_name'] ?? '—')
            : trim((string) ($row['holder_name'] ?? '—'));
        $digitalToken = trim((string) ($row['digital_token'] ?? ''));
        ?>
        <tr>
            <td><strong><?php echo (int) $row['badge_number']; ?></strong></td>
            <td><code><?php echo e((string) $row['rfid_code']); ?></code></td>
            <td><?php echo e(accRfidHolderKindLabel($kind)); ?></td>
            <td><?php echo e(accRfidStatusLabel((string) ($row['status'] ?? ''))); ?></td>
            <td>
                <?php echo e($who !== '' ? $who : '—'); ?>
                <?php if ($kind !== 'pool' && !empty($row['holder_company'])): ?>
                    <br><span class="hint"><?php echo e((string) $row['holder_company']); ?></span>
                <?php endif; ?>
            </td>
            <td class="btn-row">
                <a class="btn" href="<?php echo e(accAppUrl('admin/rfid_badges.php?edit=' . (int) $row['id'])); ?>">Modifica</a>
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
    <?php if (!$rows): ?>
        <tr><td colspan="6">Nessun badge. Aggiungi numero, RFID e tipo sopra.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
<?php accLayoutEnd(); ?>
