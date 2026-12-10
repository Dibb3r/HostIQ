<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin()) {
    http_response_code(403);
    exit('Solo un amministratore può gestire le zone.');
}
hqRequireTenantOps();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    if (($_POST['action'] ?? '') === 'add') {
        try {
            accSaveZone($pdo, (string) ($_POST['name'] ?? ''), (int) ($_POST['sd_branch_id'] ?? 0), 'warehouse');
            accFlash('Zona aggiunta.');
        } catch (Throwable $e) {
            accFlash($e->getMessage() !== '' ? $e->getMessage() : 'Nome zona obbligatorio.', 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'off') {
        $pdo->prepare("UPDATE zones SET active = 0 WHERE id = ? AND kind = 'warehouse'")
            ->execute([(int) ($_POST['id'] ?? 0)]);
        accFlash('Zona disattivata.');
    }
    accRedirect('admin/zones.php');
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Zone magazzino', 'admin/zones.php');
?>
<p class="lead">Quando un ospite entra in magazzino deve indicare una di queste zone. Servono alla scheda emergenza.</p>
<form class="stack" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="add">
    <div class="grid-2">
        <label>Zona
            <input name="name" required maxlength="120">
        </label>
        <label>Sede
            <select name="sd_branch_id" required>
                <option value="">Scegli la sede</option>
                <?php foreach (accBranches() as $branch): ?>
                    <option value="<?php echo (int) $branch['id']; ?>"><?php echo e($branch['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <button class="btn btn-primary" type="submit">Aggiungi zona</button>
</form>
<div class="table-wrap" style="margin-top:18px">
<table>
    <thead><tr><th>Zona</th><th>Sede</th><th></th></tr></thead>
    <tbody>
    <?php foreach (accZones($pdo, 0, false, true, 'warehouse') as $zone): ?>
        <?php if (!(int) $zone['active']) { continue; } ?>
        <tr>
            <td><?php echo e((string) $zone['name']); ?></td>
            <td><?php echo e(accBranchName((int) $zone['sd_branch_id'])); ?></td>
            <td>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                    <input type="hidden" name="action" value="off">
                    <input type="hidden" name="id" value="<?php echo (int) $zone['id']; ?>">
                    <button class="btn" type="submit">Disattiva</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php accLayoutEnd(); ?>
