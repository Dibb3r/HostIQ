<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin()) {
    http_response_code(403);
    exit('Solo un amministratore può gestire gli uffici.');
}
hqRequireTenantOps();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    if (($_POST['action'] ?? '') === 'add') {
        try {
            accSaveZone($pdo, (string) ($_POST['name'] ?? ''), (int) ($_POST['sd_branch_id'] ?? 0), 'office');
            accFlash('Ufficio aggiunto.');
        } catch (Throwable $e) {
            accFlash($e->getMessage() !== '' ? $e->getMessage() : 'Nome ufficio obbligatorio.', 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'off') {
        $pdo->prepare("UPDATE zones SET active = 0 WHERE id = ? AND kind = 'office'")
            ->execute([(int) ($_POST['id'] ?? 0)]);
        accFlash('Ufficio disattivato.');
    }
    accRedirect('admin/offices.php');
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Zone uffici', 'admin/offices.php');
?>
<p class="lead">Elenco uffici della sede. In ingresso (soprattutto i consulenti) si sceglie l’ufficio preciso, oltre alle sale riunioni.</p>
<form class="stack" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="add">
    <div class="grid-2">
        <label>Nome ufficio
            <input name="name" required maxlength="120" placeholder="es. Ufficio Amministrazione">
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
    <button class="btn btn-primary" type="submit">Aggiungi ufficio</button>
</form>
<div class="table-wrap" style="margin-top:18px">
<table>
    <thead><tr><th>Ufficio</th><th>Sede</th><th></th></tr></thead>
    <tbody>
    <?php foreach (accOffices($pdo, 0, false, true) as $office): ?>
        <?php if (!(int) $office['active']) { continue; } ?>
        <tr>
            <td><?php echo e((string) $office['name']); ?></td>
            <td><?php echo e(accBranchName((int) $office['sd_branch_id'])); ?></td>
            <td>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                    <input type="hidden" name="action" value="off">
                    <input type="hidden" name="id" value="<?php echo (int) $office['id']; ?>">
                    <button class="btn" type="submit">Disattiva</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!accOffices($pdo, 0, true, true)): ?>
        <tr><td colspan="3">Nessun ufficio ancora. Aggiungili sopra.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
<?php accLayoutEnd(); ?>
