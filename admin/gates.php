<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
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
                (string) ($_POST['camera_facing'] ?? 'environment')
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
        if ($action === 'save' && $id > 0) {
            accRedirect('admin/gates.php?edit=' . $id);
        }
    }
    accRedirect('admin/gates.php');
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart($editing ? 'Modifica ingresso' : 'Ingressi', 'admin/gates.php');
$gates = accGates($pdo);
?>
<p class="lead">Ogni tablet appartiene a una sola sede. Puoi creare, modificare, disattivare o eliminare gli ingressi.</p>
<?php if (!$branches): ?>
    <p class="banner is-err">Nessuna sede configurata: crea le sedi in <a href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Impostazioni → Sedi</a> prima di gestire gli ingressi.</p>
<?php else: ?>
<form class="stack" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="save">
    <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>">
        <p class="hint">Stai modificando «<?php echo e((string) $editing['name']); ?>». Il link del tablet non cambia.</p>
    <?php endif; ?>
    <label>Nome ingresso
        <input name="name" required maxlength="120" value="<?php echo e((string) ($editing['name'] ?? '')); ?>">
    </label>
    <label>Sede
        <select name="sd_branch_id" required>
            <option value="">Scegli la sede</option>
            <?php foreach ($branches as $branch): ?>
                <option value="<?php echo (int) $branch['id']; ?>" <?php echo (int) ($editing['sd_branch_id'] ?? 0) === (int) $branch['id'] ? 'selected' : ''; ?>>
                    <?php echo e($branch['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php $cameraFacing = accGateCameraFacing($editing ?? []); ?>
    <label>Fotocamera del tablet
        <select name="camera_facing" required>
            <option value="environment" <?php echo $cameraFacing === 'environment' ? 'selected' : ''; ?>>Posteriore</option>
            <option value="user" <?php echo $cameraFacing === 'user' ? 'selected' : ''; ?>>Frontale</option>
        </select>
    </label>
    <p class="hint">Si applica a check-in e check-out QR di questo ingresso. Di solito i tablet di portineria usano la posteriore; i PC di prova la frontale.</p>
    <p class="btn-row">
        <button class="btn btn-primary" type="submit"><?php echo $editing ? 'Salva modifiche' : 'Crea ingresso'; ?></button>
        <?php if ($editing): ?>
            <a class="btn" href="<?php echo e(accAppUrl('admin/gates.php')); ?>">Annulla</a>
        <?php endif; ?>
    </p>
</form>
<?php endif; ?>

<div class="table-wrap" style="margin-top:18px">
<table>
    <thead><tr><th>Ingresso</th><th>Sede</th><th>Fotocamera</th><th>Tablet</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($gates as $gate): ?>
        <tr>
            <td>
                <strong><?php echo e((string) $gate['name']); ?></strong>
                <?php if (!(int) $gate['active']): ?>
                    <br><span class="hint">Disattivato</span>
                <?php endif; ?>
            </td>
            <td><?php echo e(accBranchName((int) $gate['sd_branch_id'])); ?></td>
            <td><?php echo accGateCameraFacing($gate) === 'user' ? 'Frontale' : 'Posteriore'; ?></td>
            <td>
                <a href="<?php echo e(accAppUrl('kiosk/index.php?g=' . urlencode((string) $gate['token']))); ?>">
                    <?php echo e(accAppUrl('kiosk/index.php?g=' . $gate['token'])); ?>
                </a>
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
    <?php if (!$gates): ?>
        <tr><td colspan="5">Nessun ingresso ancora.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
<?php accLayoutEnd(); ?>
