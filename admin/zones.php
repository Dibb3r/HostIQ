<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/sites_hub.php';
if (!accIsAdmin()) {
    http_response_code(403);
    exit('Solo un amministratore può gestire le zone.');
}
hqRequireTenantOps();

$kindLabels = [
    'office' => 'Ufficio',
    'warehouse' => 'Magazzino',
    'cantiere' => 'Cantiere',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    if (($_POST['action'] ?? '') === 'add') {
        try {
            $kind = (string) ($_POST['kind'] ?? 'office');
            if (!isset($kindLabels[$kind])) {
                $kind = 'office';
            }
            accSaveZone($pdo, (string) ($_POST['name'] ?? ''), (int) ($_POST['sd_branch_id'] ?? 0), $kind);
            accFlash('Zona ' . strtolower($kindLabels[$kind]) . ' aggiunta.');
        } catch (Throwable $e) {
            accFlash($e->getMessage() !== '' ? $e->getMessage() : 'Nome zona obbligatorio.', 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'off') {
        $res = accDeactivateZone($pdo, (int) ($_POST['id'] ?? 0));
        if (empty($res['ok'])) {
            accFlash((string) ($res['error'] ?? 'Zona non disattivata.'), 'err');
        } else {
            accFlash('Zona disattivata.');
        }
    }
    $redir = 'admin/zones.php';
    $fk = (string) ($_POST['filter_kind'] ?? '');
    if (isset($kindLabels[$fk])) {
        $redir .= '?kind=' . $fk;
    }
    accRedirect($redir);
}

$filter = (string) ($_GET['kind'] ?? '');
if ($filter !== '' && !isset($kindLabels[$filter])) {
    $filter = '';
}
$openNew = isset($_GET['new']);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Zone', 'admin/zones.php');
hqSitesHubRenderTabs('zones');
$zones = accZones($pdo, 0, false, true, $filter);
$activeZones = array_values(array_filter($zones, static fn ($z) => (int) $z['active']));
?>
<p class="lead">
    Le zone dicono <strong>dove</strong> si trova un ospite dentro la sede o il cantiere:
    in check-in / spostamento e sulla scheda emergenza. Tipo: <strong>ufficio</strong>, <strong>magazzino</strong> o <strong>cantiere</strong>.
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
                        <?php foreach ($kindLabels as $k => $lab): ?>
                            <option value="<?php echo e($k); ?>" <?php echo $filter === $k ? 'selected' : ''; ?>><?php echo e($lab); ?></option>
                        <?php endforeach; ?>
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
                    <?php $zk = (string) ($zone['kind'] ?? 'office'); ?>
                    <tr>
                        <td><strong><?php echo e((string) $zone['name']); ?></strong></td>
                        <td><span class="hq-chip"><?php echo e($kindLabels[$zk] ?? hqZoneKindLabel($zk)); ?></span></td>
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
                <p class="hq-muted">Ufficio, magazzino o area di cantiere.</p>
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
                    <label>Nome zona<?php echo hqFieldHelp('Es. Amministrazione, Corsia A, Lotto 2, Prefabbricati.'); ?>
                        <input name="name" required maxlength="120" placeholder="es. Lotto 2">
                    </label>
                    <label>Tipo<?php echo hqFieldHelp('Ufficio = aree interne/sale; Magazzino = logistica; Cantiere = aree operative di cantiere.'); ?>
                        <select name="kind" required>
                            <?php
                            $defaultKind = isset($kindLabels[$filter]) ? $filter : 'office';
                            foreach ($kindLabels as $k => $lab):
                                ?>
                                <option value="<?php echo e($k); ?>" <?php echo $defaultKind === $k ? 'selected' : ''; ?>><?php echo e($lab); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Sede<?php echo hqFieldHelp('Sede (ufficio o cantiere) a cui appartiene la zona.'); ?>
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
