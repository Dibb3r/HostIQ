<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/sites_hub.php';
if (!accIsAdmin() && !accCan('gates')) {
    http_response_code(403);
    exit('Permesso ingressi / admin richiesto.');
}
hqRequireTenantOps();

$branches = accBranches();
$editId = (int) ($_GET['edit'] ?? 0);
$editing = $editId > 0 ? accGetGate($pdo, $editId) : null;
if ($editId > 0 && !$editing) {
    accFlash('Ingresso non trovato.', 'err');
    accRedirect('admin/gates.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'save') {
            accSaveGate(
                $pdo,
                (string) ($_POST['name'] ?? ''),
                (int) ($_POST['sd_branch_id'] ?? 0),
                $id > 0 ? $id : null,
                (string) ($_POST['camera_facing'] ?? 'environment'),
                (int) ($_POST['assembly_point_id'] ?? 0)
            );
            accFlash($id > 0 ? 'Ingresso aggiornato.' : 'Ingresso creato.');
        } elseif ($action === 'off') {
            accSetGateActive($pdo, $id, false);
            accFlash('Ingresso disattivato.');
        } elseif ($action === 'on') {
            accSetGateActive($pdo, $id, true);
            accFlash('Ingresso riattivato.');
        } elseif ($action === 'delete') {
            accDeleteGate($pdo, $id);
            accFlash('Ingresso eliminato.');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'save') {
            accRedirect($id > 0 ? ('admin/gates.php?edit=' . $id) : 'admin/gates.php?new=1');
        }
    }
    accRedirect('admin/gates.php');
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart($editing ? 'Modifica ingresso' : 'Ingressi', 'admin/gates.php');
$gates = accGates($pdo);
hqSitesHubRenderTabs('gates');
?>
<p class="lead">Ogni tablet appartiene a una sola sede. Prima crea la sede, poi l’ingresso. I badge si abilitano sui singoli varchi.</p>
<?php if (!$branches): ?>
    <p class="banner is-err">Nessuna sede configurata: crea prima una sede nella linguetta Sedi, poi gli ingressi.</p>
<?php endif; ?>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Ingressi</h2>
            <p><?php echo count($gates); ?> ingresso/i configurati</p>
        </div>
        <?php if ($branches): ?>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/gates.php?new=1')); ?>">Nuovo</a>
        <?php endif; ?>
    </header>
    <?php if (!$gates): ?>
        <p class="note">Nessun ingresso ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Ingresso</th><th>Sede</th><th>Punto di raccolta</th><th>Fotocamera</th><th>Tablet</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($gates as $gate): ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $gate['name']); ?></strong>
                            <?php if (!(int) $gate['active']): ?>
                                <div class="hq-muted">Disattivato</div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e(accBranchName((int) $gate['sd_branch_id'])); ?></td>
                        <td><?php echo e(hqAssemblyGatePointName($pdo, (int) $gate['id'], (int) $gate['sd_branch_id']) ?: '—'); ?></td>
                        <td><?php echo accGateCameraFacing($gate) === 'user' ? 'Frontale' : 'Posteriore'; ?></td>
                        <td>
                            <?php $kioskUrl = accAppUrl('kiosk/index.php?g=' . (string) $gate['token']); ?>
                            <div class="hq-kiosk-link">
                                <a href="<?php echo e(accAppUrl('kiosk/index.php?g=' . urlencode((string) $gate['token']))); ?>">
                                    <?php echo e($kioskUrl); ?>
                                </a>
                                <button type="button" class="btn" data-hq-copy="<?php echo e($kioskUrl); ?>">Copia link</button>
                            </div>
                        </td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('admin/gates.php?edit=' . (int) $gate['id'])); ?>">Modifica</a>
                            <?php if ((int) $gate['active']): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="off">
                                    <input type="hidden" name="id" value="<?php echo (int) $gate['id']; ?>">
                                    <button class="btn" type="submit">Disattiva</button>
                                </form>
                            <?php else: ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="on">
                                    <input type="hidden" name="id" value="<?php echo (int) $gate['id']; ?>">
                                    <button class="btn" type="submit">Riattiva</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" onsubmit="return confirm('Eliminare questo ingresso? Il tablet smetterà di funzionare. Lo storico visite resta.');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int) $gate['id']; ?>">
                                <button class="btn btn-danger" type="submit">Elimina</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($branches): ?>
<div class="hq-glass-overlay" id="gate-form" hidden data-hq-dialog<?php echo ($editing || isset($_GET['new'])) ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="gate-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="gate-form-title"><?php echo $editing ? 'Modifica ingresso' : 'Nuovo ingresso'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <?php if ($editing): ?>
                    <input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
                    <p class="hint">Stai modificando «<?php echo e((string) $editing['name']); ?>». Il link del tablet non cambia.</p>
                <?php endif; ?>
                <label>Nome ingresso<?php echo hqFieldHelp('Nome del punto di accesso (es. Reception, Cancelletto nord).'); ?>
                    <input name="name" required maxlength="120" value="<?php echo e((string) ($editing['name'] ?? '')); ?>">
                </label>
                <label>Sede<?php echo hqFieldHelp('Sede a cui appartiene questo ingresso.'); ?>
                    <select name="sd_branch_id" required>
                        <option value="">Scegli la sede</option>
                        <?php foreach ($branches as $branch): ?>
                            <option value="<?php echo (int) $branch['id']; ?>" <?php echo (int) ($editing['sd_branch_id'] ?? 0) === (int) $branch['id'] ? 'selected' : ''; ?>>
                                <?php echo e($branch['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php
                $gateBranchId = (int) ($editing['sd_branch_id'] ?? 0);
                $gatePointId = (int) ($editing['assembly_point_id'] ?? 0);
                $pointsByBranch = [];
                foreach ($branches as $branch) {
                    $pointsByBranch[(int) $branch['id']] = hqAssemblyPoints($pdo, (int) $branch['id']);
                }
                $gatePoints = $gateBranchId > 0 ? ($pointsByBranch[$gateBranchId] ?? []) : [];
                ?>
                <label>Punto di raccolta<?php echo hqFieldHelp('Chi entra da questo ingresso riceve per primo questo punto, poi gli altri punti della sede.'); ?>
                    <select name="assembly_point_id" id="gate-assembly-point" required>
                        <option value="">Scegli il punto</option>
                        <?php foreach ($gatePoints as $point): ?>
                            <option value="<?php echo (int) $point['id']; ?>" <?php echo $gatePointId === (int) $point['id'] || ($gatePointId <= 0 && !empty($point['is_default'])) ? 'selected' : ''; ?>>
                                <?php echo e((string) $point['name']); ?><?php echo !empty($point['is_default']) ? ' · predefinito' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <p class="hint" id="gate-assembly-hint"<?php echo $gatePoints ? ' hidden' : ''; ?>>Questa sede non ha ancora un punto di raccolta. Aggiungilo in Sedi.</p>
                <?php $cameraFacing = accGateCameraFacing($editing ?? []); ?>
                <label>Fotocamera del tablet<?php echo hqFieldHelp('Fotocamera usata dal tablet per scan QR: di solito posteriore in portineria, frontale su PC di prova.'); ?>
                    <select name="camera_facing" required>
                        <option value="environment" <?php echo $cameraFacing === 'environment' ? 'selected' : ''; ?>>Posteriore</option>
                        <option value="user" <?php echo $cameraFacing === 'user' ? 'selected' : ''; ?>>Frontale</option>
                    </select>
                </label>
                <p class="hint">Si applica a check-in e check-out QR di questo ingresso. Di solito i tablet di portineria usano la posteriore; i PC di prova la frontale.</p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $editing ? 'Salva modifiche' : 'Crea ingresso'; ?></button>
                    <?php if ($editing): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('admin/gates.php')); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
(function () {
    var points = <?php echo json_encode($pointsByBranch ?? [], JSON_UNESCAPED_UNICODE); ?>;
    var branch = document.querySelector('#gate-form select[name="sd_branch_id"]');
    var select = document.getElementById('gate-assembly-point');
    var hint = document.getElementById('gate-assembly-hint');
    if (!branch || !select) return;
    function fill() {
        var list = points[branch.value] || [];
        var current = select.value;
        select.innerHTML = '<option value="">Scegli il punto</option>';
        list.forEach(function (point) {
            var opt = document.createElement('option');
            opt.value = String(point.id);
            opt.textContent = point.name + (point.is_default ? ' · predefinito' : '');
            if (String(point.id) === current || (!current && point.is_default)) opt.selected = true;
            select.appendChild(opt);
        });
        if (hint) hint.hidden = list.length > 0;
        select.required = list.length > 0;
    }
    branch.addEventListener('change', function () {
        select.value = '';
        fill();
    });
    fill();
})();
</script>
<script>
document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-hq-copy]');
    if (!btn) return;
    var url = btn.getAttribute('data-hq-copy') || '';
    if (!url) return;
    var label = btn.textContent;
    function done(ok) {
        btn.textContent = ok ? 'Copiato' : 'Errore';
        window.setTimeout(function () { btn.textContent = label; }, 1600);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () { done(true); }).catch(function () { done(false); });
        return;
    }
    var ta = document.createElement('textarea');
    ta.value = url;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try { done(document.execCommand('copy')); } catch (e) { done(false); }
    document.body.removeChild(ta);
});
</script>
<?php accLayoutEnd(); ?>