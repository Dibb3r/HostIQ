<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEdgeDevicesEnsureSchema($pdo);

$flashToken = (string) ($_SESSION['hq_edge_new_token'] ?? '');
unset($_SESSION['hq_edge_new_token']);

$companies = $pdo->query(
    "SELECT id, name FROM companies WHERE status = 'active' ORDER BY name ASC"
)->fetchAll() ?: [];

$branchRows = $pdo->query(
    'SELECT id, company_id, name, assembly_point FROM branches ORDER BY name ASC'
)->fetchAll() ?: [];
$branchesByCompany = [];
foreach ($branchRows as $b) {
    $cid = (int) ($b['company_id'] ?? 0);
    $branchesByCompany[$cid][] = $b;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'save') {
            // Platform: nessun tenant scope → company da sede.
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
                accFlash('Device creato. Copia il token nell’Edge.');
            } else {
                accFlash('Device aggiornato.');
            }
        } elseif ($action === 'rotate') {
            $result = hqEdgeDeviceRotateToken($pdo, $id);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Rotazione fallita.'));
            }
            $_SESSION['hq_edge_new_token'] = (string) ($result['token'] ?? '');
            accFlash('Nuovo token generato.');
        } elseif ($action === 'off') {
            if (!hqEdgeDeviceSetActive($pdo, $id, false)) {
                throw new InvalidArgumentException('Device non trovato.');
            }
            accFlash('Device disattivato.');
        } elseif ($action === 'on') {
            if (!hqEdgeDeviceSetActive($pdo, $id, true)) {
                throw new InvalidArgumentException('Device non trovato.');
            }
            accFlash('Device riattivato.');
        } elseif ($action === 'delete') {
            if (!hqEdgeDeviceDelete($pdo, $id)) {
                throw new InvalidArgumentException('Device non trovato.');
            }
            accFlash('Device eliminato.');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'save') {
            accRedirect($id > 0 ? ('platform/edge_devices.php?edit=' . $id) : 'platform/edge_devices.php?new=1');
        }
    }
    accRedirect('platform/edge_devices.php');
}

$devices = hqEdgeDevicesList($pdo, 0); // tutti
$editId = (int) ($_GET['edit'] ?? 0);
$editing = $editId > 0 ? hqEdgeDeviceById($pdo, $editId) : null;
$apiUrl = hqEdgeEmergencyApiUrl();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Antenne Edge', 'platform/edge_devices.php');
?>
<p class="lead">
    Token <strong>per device / sede</strong> per le antenne outdoor al punto di raccolta.
    Un token compromesso non può agire su altri tenant.
</p>

<?php if ($flashToken !== ''): ?>
    <p class="banner is-ok">
        Token:
        <code><?php echo e($flashToken); ?></code>
        <button type="button" class="btn" data-hq-copy="<?php echo e($flashToken); ?>">Copia</button>
    </p>
<?php endif; ?>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Device Edge</h2>
            <p><?php echo count($devices); ?> · API <code><?php echo e($apiUrl); ?></code></p>
        </div>
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('platform/edge_devices.php?new=1')); ?>">Nuovo</a>
    </header>
    <div class="hq-table-wrap">
        <table class="hq-table">
            <thead>
            <tr>
                <th>Azienda</th>
                <th>Nome</th>
                <th>Sede</th>
                <th>Posizione</th>
                <th>Token</th>
                <th>Seen</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$devices): ?>
                <tr><td colspan="7" class="note">Nessun device.</td></tr>
            <?php endif; ?>
            <?php foreach ($devices as $d): ?>
                <?php
                $tok = (string) ($d['token'] ?? '');
                $tokMask = strlen($tok) > 10 ? (substr($tok, 0, 6) . '…' . substr($tok, -4)) : '—';
                ?>
                <tr>
                    <td><?php echo e((string) ($d['company_name'] ?? ('#' . (int) $d['company_id']))); ?></td>
                    <td>
                        <strong><?php echo e((string) $d['name']); ?></strong>
                        <?php if (!(int) $d['active']): ?><div class="hq-muted">off</div><?php endif; ?>
                    </td>
                    <td>
                        <?php echo e((string) ($d['branch_name'] ?? '')); ?>
                        <?php if (trim((string) ($d['branch_address'] ?? '')) !== ''): ?>
                            <div class="hq-muted"><?php echo e((string) $d['branch_address']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e((string) ($d['muster_point'] ?? '') ?: '—'); ?></td>
                    <td><code><?php echo e($tokMask); ?></code></td>
                    <td><?php echo e((string) ($d['last_seen_at'] ?? '') ?: '—'); ?></td>
                    <td class="btn-row">
                        <a class="btn" href="<?php echo e(accAppUrl('platform/edge_devices.php?edit=' . (int) $d['id'])); ?>">Modifica</a>
                        <form method="post" onsubmit="return confirm('Nuovo token?');">
                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                            <input type="hidden" name="action" value="rotate">
                            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                            <button class="btn" type="submit">Token</button>
                        </form>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                            <input type="hidden" name="action" value="<?php echo (int) $d['active'] ? 'off' : 'on'; ?>">
                            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                            <button class="btn" type="submit"><?php echo (int) $d['active'] ? 'Off' : 'On'; ?></button>
                        </form>
                        <form method="post" onsubmit="return confirm('Eliminare?');">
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
</section>

<?php if ($editing || isset($_GET['new'])): ?>
<div class="hq-glass-overlay" data-hq-dialog data-hq-dialog-open-on-load>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <h2><?php echo $editing ? 'Modifica device' : 'Nuovo device Edge'; ?></h2>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) ($editing['id'] ?? 0); ?>">
                <label>Nome
                    <input name="name" required maxlength="120"
                           value="<?php echo e((string) ($editing['name'] ?? '')); ?>">
                </label>
                <label>Sede (azienda)
                    <select name="branch_id" required>
                        <option value="">—</option>
                        <?php foreach ($companies as $c): ?>
                            <?php $cid = (int) $c['id']; ?>
                            <optgroup label="<?php echo e((string) $c['name']); ?>">
                                <?php foreach ($branchesByCompany[$cid] ?? [] as $b): ?>
                                    <option value="<?php echo (int) $b['id']; ?>"
                                        <?php echo ((int) ($editing['branch_id'] ?? 0) === (int) $b['id']) ? 'selected' : ''; ?>>
                                        <?php echo e((string) $b['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php
                $platformPoints = [];
                foreach ($branchRows as $b) {
                    $platformPoints[(int) $b['id']] = hqAssemblyPoints($pdo, (int) $b['id']);
                }
                $platformBranchId = (int) ($editing['branch_id'] ?? 0);
                $platformPointId = (int) ($editing['assembly_point_id'] ?? 0);
                $platformBranchPoints = $platformBranchId > 0 ? ($platformPoints[$platformBranchId] ?? []) : [];
                ?>
                <label>Punto di raccolta
                    <select name="assembly_point_id" id="platform-edge-point" required>
                        <option value="">Scegli il punto</option>
                        <?php foreach ($platformBranchPoints as $point): ?>
                            <option value="<?php echo (int) $point['id']; ?>" <?php echo $platformPointId === (int) $point['id'] || ($platformPointId <= 0 && !empty($point['is_default'])) ? 'selected' : ''; ?>>
                                <?php echo e((string) $point['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Note
                    <input name="note" maxlength="255"
                           value="<?php echo e((string) ($editing['note'] ?? '')); ?>">
                </label>
                <?php if ($editing): ?>
                    <label class="choice">
                        <input type="checkbox" name="active" value="1"
                            <?php echo !empty($editing['active']) ? 'checked' : ''; ?>>
                        <span>Attivo</span>
                    </label>
                <?php endif; ?>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Salva</button>
                    <a class="btn" href="<?php echo e(accAppUrl('platform/edge_devices.php')); ?>">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
(function () {
    var points = <?php
        $platformJs = [];
        foreach ($branchRows as $b) {
            $platformJs[(int) $b['id']] = hqAssemblyPoints($pdo, (int) $b['id']);
        }
        echo json_encode($platformJs, JSON_UNESCAPED_UNICODE);
    ?>;
    var branch = document.querySelector('select[name="branch_id"]');
    var select = document.getElementById('platform-edge-point');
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
