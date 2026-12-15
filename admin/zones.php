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
$zones = accZones($pdo, 0, false, true, 'warehouse');
$activeZones = array_filter($zones, static fn ($z) => (int) $z['active']);
?>
<p class="lead">Quando un ospite entra in magazzino deve indicare una di queste zone. Servono alla scheda emergenza.</p>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Zone magazzino</h2>
            <p><?php echo count($activeZones); ?> zona/e attive</p>
        </div>
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/zones.php?new=1')); ?>">Nuovo</a>
    </header>
    <?php if (!$activeZones): ?>
        <p class="note">Nessuna zona ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Zona</th><th>Sede</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($zones as $zone): ?>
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
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="zone-form" hidden data-hq-dialog>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="zone-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="zone-form-title">Nuova zona</h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="add">
                <div class="hq-form-grid">
                    <label>Zona<?php echo hqFieldHelp('Nome della zona di accesso o sicurezza (es. Produzione, Parcheggio).'); ?>
                        <input name="name" required maxlength="120">
                    </label>
                    <label>Sede<?php echo hqFieldHelp('Sede a cui appartiene la zona.'); ?>
                        <select name="sd_branch_id" required>
                            <option value="">Scegli la sede</option>
                            <?php foreach (accBranches() as $branch): ?>
                                <option value="<?php echo (int) $branch['id']; ?>"><?php echo e($branch['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Aggiungi zona</button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php accLayoutEnd(); ?>