<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/sites_hub.php';
if (!accIsAdmin()) {
    http_response_code(403);
    exit('Solo l’amministratore azienda può gestire le antenne Edge.');
}
hqRequireTenantOps();
hqEdgeDevicesEnsureSchema($pdo);

$branches = accBranches();
$companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
$companyName = accCompany($pdo);
$placements = hqEdgeBranchPlacements($pdo, $companyId);
$editId = (int) ($_GET['edit'] ?? 0);
$editing = $editId > 0 ? hqEdgeDeviceById($pdo, $editId) : null;
$flashToken = (string) ($_SESSION['hq_edge_new_token'] ?? '');
unset($_SESSION['hq_edge_new_token']);

if ($editId > 0 && !$editing) {
    accFlash('Device non trovato.', 'err');
    accRedirect('admin/edge_devices.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'save') {
            $result = hqEdgeDeviceSave($pdo, [
                'name' => $_POST['name'] ?? '',
                'branch_id' => (int) ($_POST['branch_id'] ?? 0),
                'muster_point' => $_POST['muster_point'] ?? '',
                'assembly_point_id' => (int) ($_POST['assembly_point_id'] ?? 0),
                'note' => $_POST['note'] ?? '',
                'active' => $id > 0 ? (isset($_POST['active']) ? 1 : 0) : 1,
            ], $id > 0 ? $id : 0);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Salvataggio fallito.'));
            }
            if (!empty($result['token'])) {
                $_SESSION['hq_edge_new_token'] = (string) $result['token'];
                accFlash('Antenna Edge creata. Copia il token ora: non sarà più mostrato per intero.');
            } else {
                accFlash('Antenna Edge aggiornata.');
            }
        } elseif ($action === 'rotate') {
            $result = hqEdgeDeviceRotateToken($pdo, $id);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Rotazione fallita.'));
            }
            $_SESSION['hq_edge_new_token'] = (string) ($result['token'] ?? '');
            accFlash('Nuovo token generato. Aggiorna la config dell’Edge.');
        } elseif ($action === 'off') {
            if (!hqEdgeDeviceSetActive($pdo, $id, false)) {
                throw new InvalidArgumentException('Device non trovato.');
            }
            accFlash('Antenna disattivata.');
        } elseif ($action === 'on') {
            if (!hqEdgeDeviceSetActive($pdo, $id, true)) {
                throw new InvalidArgumentException('Device non trovato.');
            }
            accFlash('Antenna riattivata.');
        } elseif ($action === 'delete') {
            if (!hqEdgeDeviceDelete($pdo, $id)) {
                throw new InvalidArgumentException('Device non trovato.');
            }
            accFlash('Antenna eliminata.');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'save') {
            accRedirect($id > 0 ? ('admin/edge_devices.php?edit=' . $id) : 'admin/edge_devices.php?new=1');
        }
    }
    accRedirect('admin/edge_devices.php');
}

$devices = hqEdgeDevicesList($pdo);
$apiUrl = hqEdgeEmergencyApiUrl();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart($editing ? 'Modifica antenna Edge' : 'Antenne Edge', 'admin/edge_devices.php');
hqSitesHubRenderTabs('edge');
?>
<p class="lead">
    Ogni antenna outdoor al punto di raccolta ha un <strong>token proprio</strong> legato a una sola sede.
    L’Edge invia letture RFID a HostIQ cloud in HTTPS: non serve VPN e non esiste più un token globale condiviso.
</p>

<?php if ($flashToken !== ''): ?>
    <p class="banner is-ok">
        Token device (copialo nella config Edge):
        <code data-hq-copy="<?php echo e($flashToken); ?>"><?php echo e($flashToken); ?></code>
        <button type="button" class="btn" data-hq-copy="<?php echo e($flashToken); ?>">Copia</button>
    </p>
<?php endif; ?>

<?php if (!$branches): ?>
    <p class="banner is-err">
        Nessuna sede: crea prima una sede in
        <a href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Sedi</a>
        (con punto di raccolta).
    </p>
<?php endif; ?>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Collocazione</h2>
            <p>Azienda, sede e posizione in cui va montata l’antenna.</p>
        </div>
    </header>
    <p class="hq-edge-place-company"><span>Azienda</span> <strong><?php echo e($companyName); ?></strong></p>
    <?php if (!$placements): ?>
        <p class="note">Nessuna sede attiva: la posizione si definisce sulla sede.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Sede</th>
                    <th>Indirizzo</th>
                    <th>Posizione</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($placements as $place): ?>
                    <tr>
                        <td><strong><?php echo e($place['name']); ?></strong></td>
                        <td><?php echo e($place['address'] !== '' ? $place['address'] : '—'); ?></td>
                        <td>
                            <?php if ($place['assembly_point'] !== ''): ?>
                                <?php echo e($place['assembly_point']); ?>
                            <?php else: ?>
                                <span class="hq-muted">Da indicare in</span>
                                <a href="<?php echo e(accAppUrl('admin/branches.php?edit=' . (int) $place['id'])); ?>">Sedi</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Antenne / Edge</h2>
            <p><?php echo count($devices); ?> device · API <code><?php echo e($apiUrl); ?></code></p>
        </div>
        <?php if ($branches): ?>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/edge_devices.php?new=1')); ?>">Nuova</a>
        <?php endif; ?>
    </header>
    <?php if (!$devices): ?>
        <p class="note">Nessuna antenna Edge ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Azienda</th>
                    <th>Nome</th>
                    <th>Sede</th>
                    <th>Posizione</th>
                    <th>Token</th>
                    <th>Ultimo segnale</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($devices as $d): ?>
                    <?php
                    $tok = (string) ($d['token'] ?? '');
                    $tokMask = strlen($tok) > 10
                        ? (substr($tok, 0, 6) . '…' . substr($tok, -4))
                        : '—';
                    ?>
                    <tr>
                        <td><?php echo e((string) (($d['company_name'] ?? '') !== '' ? $d['company_name'] : $companyName)); ?></td>
                        <td>
                            <strong><?php echo e((string) $d['name']); ?></strong>
                            <?php if (!(int) $d['active']): ?>
                                <div class="hq-muted">Disattivata</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo e((string) ($d['branch_name'] ?? accBranchName((int) $d['branch_id']))); ?>
                            <?php if (trim((string) ($d['branch_address'] ?? '')) !== ''): ?>
                                <div class="hq-muted"><?php echo e((string) $d['branch_address']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e((string) ($d['muster_point'] ?? '') ?: '—'); ?></td>
                        <td><code><?php echo e($tokMask); ?></code></td>
                        <td><?php echo e((string) ($d['last_seen_at'] ?? '') ?: 'mai'); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('admin/edge_devices.php?edit=' . (int) $d['id'])); ?>">Modifica</a>
                            <form method="post" onsubmit="return confirm('Generare un nuovo token? L’Edge andrà riconfigurato.');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="rotate">
                                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                                <button class="btn" type="submit">Nuovo token</button>
                            </form>
                            <?php if ((int) $d['active']): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="off">
                                    <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                                    <button class="btn" type="submit">Off</button>
                                </form>
                            <?php else: ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="on">
                                    <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                                    <button class="btn" type="submit">On</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" onsubmit="return confirm('Eliminare questo device?');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                                <button class="btn" type="submit">Elimina</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($branches && ($editing || isset($_GET['new']))): ?>
<div class="hq-glass-overlay" id="edge-form" data-hq-dialog data-hq-dialog-open-on-load>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="edge-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="edge-form-title"><?php echo $editing ? 'Modifica antenna Edge' : 'Nuova antenna Edge'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) ($editing['id'] ?? 0); ?>">
                <div class="hq-form-grid">
                    <label>Azienda
                        <input value="<?php echo e($companyName); ?>" readonly>
                    </label>
                    <label>Nome<?php echo hqFieldHelp('Es. Antenna raccolta nord, Cancello cantiere A.'); ?>
                        <input name="name" required maxlength="120"
                               value="<?php echo e((string) ($editing['name'] ?? '')); ?>"
                               placeholder="Antenna punto raccolta">
                    </label>
                    <label>Sede<?php echo hqFieldHelp('Il token agirà solo su questa sede in emergenza.'); ?>
                        <select name="branch_id" required>
                            <option value="">— scegli —</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?php echo (int) $b['id']; ?>"
                                    <?php echo ((int) ($editing['branch_id'] ?? 0) === (int) $b['id']) ? 'selected' : ''; ?>>
                                    <?php echo e((string) $b['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php
                    $edgeBranchId = (int) ($editing['branch_id'] ?? 0);
                    $edgePointId = (int) ($editing['assembly_point_id'] ?? 0);
                    $edgePointsByBranch = [];
                    foreach ($branches as $b) {
                        $edgePointsByBranch[(int) $b['id']] = hqAssemblyPoints($pdo, (int) $b['id']);
                    }
                    $edgePoints = $edgeBranchId > 0 ? ($edgePointsByBranch[$edgeBranchId] ?? []) : [];
                    ?>
                    <label>Punto di raccolta<?php echo hqFieldHelp('L’antenna sta su questo punto e conferma chi arriva qui.'); ?>
                        <select name="assembly_point_id" id="edge-assembly-point" required>
                            <option value="">Scegli il punto</option>
                            <?php foreach ($edgePoints as $point): ?>
                                <option value="<?php echo (int) $point['id']; ?>" <?php echo $edgePointId === (int) $point['id'] || ($edgePointId <= 0 && !empty($point['is_default'])) ? 'selected' : ''; ?>>
                                    <?php echo e((string) $point['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Note interne
                        <input name="note" maxlength="255"
                               value="<?php echo e((string) ($editing['note'] ?? '')); ?>">
                    </label>
                </div>
                <?php if ($editing): ?>
                    <label class="choice">
                        <input type="checkbox" name="active" value="1"
                            <?php echo !empty($editing['active']) ? 'checked' : ''; ?>>
                        <span>Device attivo</span>
                    </label>
                <?php endif; ?>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $editing ? 'Salva' : 'Crea e genera token'; ?></button>
                    <a class="btn" href="<?php echo e(accAppUrl('admin/edge_devices.php')); ?>">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<section class="hq-panel">
    <header class="hq-panel-head">
        <h2>Test rapido (curl)</h2>
    </header>
    <pre class="hq-code">curl -sS -X POST "<?php echo e($apiUrl); ?>" \
  -H "Content-Type: application/json" \
  -H "X-Edge-Token: TOKEN_DEVICE" \
  -d "{\"action\":\"rfid_read\",\"rfid_code\":\"CODICE_BADGE\"}"</pre>
    <p class="note">Agent di esempio: cartella <code>edge/</code> nel repo (config + script PHP).</p>
</section>
<script>
(function () {
    var points = <?php
        $edgeJsPoints = [];
        foreach ($branches as $b) {
            $edgeJsPoints[(int) $b['id']] = hqAssemblyPoints($pdo, (int) $b['id']);
        }
        echo json_encode($edgeJsPoints, JSON_UNESCAPED_UNICODE);
    ?>;
    var branch = document.querySelector('#edge-form select[name="branch_id"]');
    var select = document.getElementById('edge-assembly-point');
    if (!branch || !select) return;
    function fill() {
        var list = points[branch.value] || [];
        var current = select.value;
        select.innerHTML = '<option value="">Scegli il punto</option>';
        list.forEach(function (point) {
            var opt = document.createElement('option');
            opt.value = String(point.id);
            opt.textContent = point.name;
            if (String(point.id) === current || (!current && point.is_default)) opt.selected = true;
            select.appendChild(opt);
        });
        select.required = list.length > 0;
    }
    branch.addEventListener('change', function () {
        select.value = '';
        fill();
    });
    fill();
})();
</script>
<?php accLayoutEnd(); ?>
