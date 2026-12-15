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
            $kind = (string) ($_POST['kind'] ?? 'office');
            if ($kind !== 'office' && $kind !== 'warehouse') {
                $kind = 'office';
            }
            accSaveZone($pdo, (string) ($_POST['name'] ?? ''), (int) ($_POST['sd_branch_id'] ?? 0), $kind);
            accFlash($kind === 'office' ? 'Zona ufficio aggiunta.' : 'Zona magazzino aggiunta.');
        } catch (Throwable $e) {
            accFlash($e->getMessage() !== '' ? $e->getMessage() : 'Nome zona obbligatorio.', 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'off') {
        $pdo->prepare('UPDATE zones SET active = 0 WHERE id = ?')
            ->execute([(int) ($_POST['id'] ?? 0)]);
        accFlash('Zona disattivata.');
    }
    $redir = 'admin/zones.php';
    $fk = (string) ($_POST['filter_kind'] ?? '');
    if ($fk === 'office' || $fk === 'warehouse') {
        $redir .= '?kind=' . $fk;
    }
    accRedirect($redir);
}

$filter = (string) ($_GET['kind'] ?? '');
if ($filter !== '' && $filter !== 'office' && $filter !== 'warehouse') {
    $filter = '';
}
$openNew = isset($_GET['new']);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Zone', 'admin/zones.php');
$zones = accZones($pdo, 0, false, true, $filter);
$activeZones = array_values(array_filter($zones, static fn ($z) => (int) $z['active']));
?>
<p class="lead">
    Le zone dicono <strong>dove</strong> si trova un ospite (cliente, fornitore, consulente, visitatore) dentro la sede:
    in check-in / spostamento e sulla scheda emergenza. Scegli se è un’area <strong>uffici</strong> o <strong>magazzino</strong>.
</p>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Elenco zone</h2>
            <p><?php echo count($activeZones); ?> zona/e attive</p>
        </div>
        <div class="btn-row">
            <form class="filters" method="get">
                <label>Filtro
                    <select name="kind" onchange="this.form.submit()">
                        <option value="">Tutte</option>
                        <option value="office" <?php echo $filter === 'office' ? 'selected' : ''; ?>>Uffici</option>
                        <option value="warehouse" <?php echo $filter === 'warehouse' ? 'selected' : ''; ?>>Magazzino</option>
                    </select>
                </label>
            </form>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/zones.php?new=1' . ($filter !== '' ? '&kind=' . rawurlencode($filter) : ''))); ?>">Nuova</a>
        </div>
    </header>
    <?php if (!$activeZones): ?>
        <p class="note">Nessuna zona attiva<?php echo $filter !== '' ? ' per questo filtro' : ''; ?>.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Zona</th><th>Tipo</th><th>Sede</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($zones as $zone): ?>
                    <?php if (!(int) $zone['active']) { continue; } ?>
                    <tr>
                        <td><strong><?php echo e((string) $zone['name']); ?></strong></td>
                        <td>
                            <span class="hq-chip">
                                <?php echo ((string) ($zone['kind'] ?? '') === 'warehouse') ? 'Magazzino' : 'Ufficio'; ?>
                            </span>
                        </td>
                        <td><?php echo e(accBranchName((int) $zone['sd_branch_id'])); ?></td>
                        <td>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="off">
                                <input type="hidden" name="id" value="<?php echo (int) $zone['id']; ?>">
                                <?php if ($filter !== ''): ?>
                                    <input type="hidden" name="filter_kind" value="<?php echo e($filter); ?>">
                                <?php endif; ?>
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

<div class="hq-glass-overlay" id="zone-form" hidden data-hq-dialog<?php echo $openNew ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="zone-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="zone-form-title">Nuova zona</h2>
                <p class="hq-muted">Indica se è un’area uffici o magazzino della sede.</p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="add">
                <?php if ($filter !== ''): ?>
                    <input type="hidden" name="filter_kind" value="<?php echo e($filter); ?>">
                <?php endif; ?>
                <div class="hq-form-grid">
                    <label>Nome zona<?php echo hqFieldHelp('Es. Amministrazione, Meeting Hub, Corsia A, Spedizioni.'); ?>
                        <input name="name" required maxlength="120" placeholder="es. Amministrazione">
                    </label>
                    <label>Tipo<?php echo hqFieldHelp('Ufficio = aree interne/sale; Magazzino = aree logistiche. In check-in l’ospite sceglie tra le zone del tipo coerente con l’area.'); ?>
                        <select name="kind" required>
                            <option value="office" <?php echo ($filter === '' || $filter === 'office') ? 'selected' : ''; ?>>Ufficio</option>
                            <option value="warehouse" <?php echo $filter === 'warehouse' ? 'selected' : ''; ?>>Magazzino</option>
                        </select>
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
