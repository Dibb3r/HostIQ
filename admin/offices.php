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
$offices = accOffices($pdo, 0, false, true);
$activeOffices = array_filter($offices, static fn ($o) => (int) $o['active']);
?>
<p class="lead">Elenco uffici della sede. In ingresso (soprattutto i consulenti) si sceglie l’ufficio preciso, oltre alle sale riunioni.</p>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Uffici</h2>
            <p><?php echo count($activeOffices); ?> ufficio/i attivi</p>
        </div>
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/offices.php?new=1')); ?>">Nuovo</a>
    </header>
    <?php if (!$activeOffices): ?>
        <p class="note">Nessun ufficio ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Ufficio</th><th>Sede</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($offices as $office): ?>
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
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="office-form" hidden data-hq-dialog>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="office-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="office-form-title">Nuovo ufficio</h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="add">
                <div class="hq-form-grid">
                    <label>Nome ufficio<?php echo hqFieldHelp('Nome dell’ufficio o area interna (es. Amministrazione).'); ?>
                        <input name="name" required maxlength="120" placeholder="es. Ufficio Amministrazione">
                    </label>
                    <label>Sede<?php echo hqFieldHelp('Sede a cui appartiene l’ufficio.'); ?>
                        <select name="sd_branch_id" required>
                            <option value="">Scegli la sede</option>
                            <?php foreach (accBranches() as $branch): ?>
                                <option value="<?php echo (int) $branch['id']; ?>"><?php echo e($branch['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Aggiungi ufficio</button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php accLayoutEnd(); ?>