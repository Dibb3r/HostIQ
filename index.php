<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

// Platform senza «ambiente cliente» resta sulla SaaS, non sul desk operativo.
if (accIsPlatform() && !accInTenantConsole()) {
    accRedirect('platform/index.php');
}

$view = (string) ($_GET['view'] ?? 'all');
if (!in_array($view, ['all', 'visitor', 'consultant'], true)) {
    $view = 'all';
}

function accIndexUrl(int $branchId, string $view = 'all'): string
{
    $query = 'view=' . rawurlencode($view);
    if ($branchId > 0) {
        $query .= '&branch=' . $branchId;
    }
    return 'index.php?' . $query;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!accVerifyCsrf($_POST['csrf'] ?? null)) {
        accFlash('Richiesta non valida.', 'err');
        accRedirect(accIndexUrl(accWorkingBranchId(), $view));
    }
    if (($_POST['action'] ?? '') === 'branch') {
        $keepView = (string) ($_POST['view'] ?? $view);
        if (!in_array($keepView, ['all', 'visitor', 'consultant'], true)) {
            $keepView = 'all';
        }
        $branchId = accWorkingBranchId((int) ($_POST['branch'] ?? 0));
        if ($branchId <= 0) {
            accFlash('Scegli la sede in cui ti trovi.', 'err');
        }
        accRedirect(accIndexUrl($branchId, $keepView));
    }
    if (($_POST['action'] ?? '') === 'out') {
        $result = accCheckOut($pdo, (int) ($_POST['id'] ?? 0));
        accFlash($result['ok'] ? 'Uscita registrata.' : (string) ($result['error'] ?? 'Errore'), $result['ok'] ? 'ok' : 'err');
        accRedirect(accIndexUrl(accWorkingBranchId(), $view));
    }
    accRedirect(accIndexUrl(accWorkingBranchId(), $view));
}

$branchId = accWorkingBranchId(isset($_GET['branch']) ? (int) $_GET['branch'] : null);
hqSyncLocalBookings($pdo);
$sd = accSdPdo();
if ($sd) {
    accSyncFromSd($pdo, $sd);
}
$hasLocalRooms = (bool) hqLocalBranches($pdo, true);
$inside = accInside($pdo, $branchId);
$visitors = [];
$consultants = [];
foreach ($inside as $row) {
    if (($row['category'] ?? '') === 'consultant') {
        $consultants[] = $row;
    } else {
        $visitors[] = $row;
    }
}

$filteredInside = match ($view) {
    'visitor' => $visitors,
    'consultant' => $consultants,
    default => $inside,
};
$siteLex = function_exists('hqSiteLexicon')
    ? hqSiteLexicon(hqSiteKindFromBranchId($pdo, $branchId))
    : hqSiteLexicon('office');
$listTitle = match ($view) {
    'visitor' => 'Visitatori ' . $siteLex['in_place'],
    'consultant' => 'Consulenti ' . $siteLex['in_place'],
    default => 'Dentro adesso',
};

require __DIR__ . '/includes/layout.php';
accLayoutStart($siteLex['people_title'], 'index.php');
?>
<form class="filters" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="branch">
    <input type="hidden" name="view" value="<?php echo e($view); ?>">
    <label>Sede / cantiere in cui ti trovi
        <select name="branch" required onchange="this.form.submit()">
            <?php if (!accBranches()): ?>
                <option value="">Nessuna sede configurata</option>
            <?php endif; ?>
            <?php foreach (accBranches() as $branch): ?>
                <option value="<?php echo (int) $branch['id']; ?>" <?php echo $branchId === (int) $branch['id'] ? 'selected' : ''; ?>>
                    <?php echo e($branch['name']); ?><?php
                    $bk = (string) ($branch['site_kind'] ?? '');
                    if ($bk === 'cantiere') {
                        echo ' · Cantiere';
                    }
                    ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
</form>
<?php if ($branchId <= 0): ?>
    <p class="banner is-err">
        <?php if ($hasLocalRooms): ?>
            Scegli la sede in cui ti trovi: i presenti sono sempre di una sola sede.
        <?php else: ?>
            Configura le sedi in <a href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Impostazioni → Sedi</a> (Prenotazione sale HostIQ), poi scegli la sede: i presenti sono sempre di una sola sede.
        <?php endif; ?>
    </p>
<?php else: ?>
<p class="hint">Stai vedendo solo <?php echo e(accBranchName($branchId)); ?>. Clicca un numero per filtrare l’elenco.</p>
<div class="cards">
    <a class="stat<?php echo $view === 'all' ? ' is-on' : ''; ?>" href="<?php echo e(accAppUrl(accIndexUrl($branchId, 'all'))); ?>">
        <b><?php echo count($inside); ?></b><span><?php echo e(ucfirst($siteLex['in_place'])); ?> adesso</span>
    </a>
    <a class="stat<?php echo $view === 'visitor' ? ' is-on' : ''; ?>" href="<?php echo e(accAppUrl(accIndexUrl($branchId, 'visitor'))); ?>">
        <b><?php echo count($visitors); ?></b><span>Visitatori</span>
    </a>
    <a class="stat<?php echo $view === 'consultant' ? ' is-on' : ''; ?>" href="<?php echo e(accAppUrl(accIndexUrl($branchId, 'consultant'))); ?>">
        <b><?php echo count($consultants); ?></b><span>Consulenti</span>
    </a>
</div>
<p class="btn-row">
    <a class="btn btn-primary" href="<?php echo e(accAppUrl('desk.php?branch=' . $branchId)); ?>">Registra un ingresso</a>
    <a class="btn" href="<?php echo e(accAppUrl('emergenza.php?branch=' . $branchId)); ?>">Apri scheda emergenza</a>
    <a class="btn" href="<?php echo e(accAppUrl('admin/export_presenti.php?branch=' . $branchId . '&view=' . rawurlencode($view))); ?>">Esporta CSV presenti</a>
</p>
<?php if (!$hasLocalRooms && !$sd): ?><p class="hint">Prenotazione sale non configurata: crea sedi/sale oppure collega Autenticazione aziendale.</p><?php endif; ?>

<h2 id="elenco"><?php echo e($listTitle); ?></h2>
<?php if (!$filteredInside): ?>
    <p class="note"><?php
        echo $view === 'visitor'
            ? ('Nessun visitatore ' . $siteLex['in_place'] . '.')
            : ($view === 'consultant'
                ? ('Nessun consulente ' . $siteLex['in_place'] . '.')
                : ('Nessun ospite ' . $siteLex['in_place'] . ' in questa sede.'));
    ?></p>
<?php else: ?>
<div class="table-wrap">
<table>
    <thead><tr><th>Persona</th><th>Dove</th><th>Referente</th><th>Dalle</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($filteredInside as $row): ?>
        <tr>
            <td>
                <strong><?php echo e((string) $row['visitor_name']); ?></strong><br>
                <span><?php echo e(accCategoryLabel((string) $row['category'])); ?><?php echo $row['company'] ? ' · ' . e((string) $row['company']) : ''; ?></span>
                <?php if (!empty($row['badge_code'])): ?><br><span class="hint">Badge n° <?php echo e((string) $row['badge_code']); ?></span><?php endif; ?>
            </td>
            <td><?php echo e(accAreaLabel((string) $row['area'])); ?><br><?php echo e((string) $row['place_label']); ?></td>
            <td>
                <?php echo e((string) $row['host_name']); ?>
                <?php if (!empty($row['host_email'])): ?><br><a href="mailto:<?php echo e((string) $row['host_email']); ?>"><?php echo e((string) $row['host_email']); ?></a><?php endif; ?>
                <?php if (!empty($row['host_phone'])): ?><br><?php echo e((string) $row['host_phone']); ?><?php endif; ?>
            </td>
            <td><?php echo e(accFormatTime((string) $row['checked_in_at'])); ?><?php if (!empty($row['gate_name'])): ?><br><?php echo e((string) $row['gate_name']); ?><?php endif; ?></td>
            <td class="btn-row">
                <a class="btn" href="<?php echo e(accAppUrl('badge.php?id=' . (int) $row['id'])); ?>">Badge</a>
                <a class="btn" href="<?php echo e(accAppUrl('move.php?id=' . (int) $row['id'])); ?>">Sposta</a>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                    <input type="hidden" name="action" value="out">
                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                    <button class="btn" type="submit">Uscita</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php endif; ?>
<?php accLayoutEnd(); ?>
