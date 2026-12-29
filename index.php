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
        accFlash(__('common.invalid'), 'err');
        accRedirect(accIndexUrl(accWorkingBranchId(), $view));
    }
    if (($_POST['action'] ?? '') === 'branch') {
        $keepView = (string) ($_POST['view'] ?? $view);
        if (!in_array($keepView, ['all', 'visitor', 'consultant'], true)) {
            $keepView = 'all';
        }
        $branchId = accWorkingBranchId((int) ($_POST['branch'] ?? 0));
        if ($branchId <= 0) {
            accFlash(__('present.choose_branch_err'), 'err');
        }
        accRedirect(accIndexUrl($branchId, $keepView));
    }
    if (($_POST['action'] ?? '') === 'out') {
        $result = accCheckOut($pdo, (int) ($_POST['id'] ?? 0));
        accFlash($result['ok'] ? __('present.out_ok') : (string) ($result['error'] ?? __('common.invalid')), $result['ok'] ? 'ok' : 'err');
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
    'visitor' => __('present.visitors_in', ['place' => $siteLex['in_place']]),
    'consultant' => __('present.consultants_in', ['place' => $siteLex['in_place']]),
    default => __('present.inside_now'),
};

require __DIR__ . '/includes/layout.php';
accLayoutStart($siteLex['people_title'], 'index.php');
?>
<form class="filters" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="branch">
    <input type="hidden" name="view" value="<?php echo e($view); ?>">
    <label><?php echo e(__('present.branch')); ?>
        <select name="branch" required onchange="this.form.submit()">
            <?php if (!accBranches()): ?>
                <option value=""><?php echo e(__('present.no_branch')); ?></option>
            <?php endif; ?>
            <?php foreach (accBranches() as $branch): ?>
                <option value="<?php echo (int) $branch['id']; ?>" <?php echo $branchId === (int) $branch['id'] ? 'selected' : ''; ?>>
                    <?php echo e($branch['name']); ?><?php
                    $bk = (string) ($branch['site_kind'] ?? '');
                    if ($bk === 'cantiere') {
                        echo ' · ' . e(__('zone.cantiere'));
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
            <?php echo e(__('present.choose_branch')); ?>
        <?php else: ?>
            <?php echo e(__('present.configure_sites')); ?>
        <?php endif; ?>
    </p>
<?php else: ?>
<p class="hint"><?php echo e(__('present.viewing', ['site' => accBranchName($branchId)])); ?></p>
<div class="cards">
    <a class="stat<?php echo $view === 'all' ? ' is-on' : ''; ?>" href="<?php echo e(accAppUrl(accIndexUrl($branchId, 'all'))); ?>">
        <b><?php echo count($inside); ?></b><span><?php echo e(__('present.now', ['place' => ucfirst($siteLex['in_place'])])); ?></span>
    </a>
    <a class="stat<?php echo $view === 'visitor' ? ' is-on' : ''; ?>" href="<?php echo e(accAppUrl(accIndexUrl($branchId, 'visitor'))); ?>">
        <b><?php echo count($visitors); ?></b><span><?php echo e(__('present.visitors')); ?></span>
    </a>
    <a class="stat<?php echo $view === 'consultant' ? ' is-on' : ''; ?>" href="<?php echo e(accAppUrl(accIndexUrl($branchId, 'consultant'))); ?>">
        <b><?php echo count($consultants); ?></b><span><?php echo e(__('present.consultants')); ?></span>
    </a>
</div>
<p class="btn-row">
    <a class="btn btn-primary" href="<?php echo e(accAppUrl('desk.php?branch=' . $branchId)); ?>"><?php echo e(__('present.register')); ?></a>
    <a class="btn" href="<?php echo e(accAppUrl('emergenza.php?branch=' . $branchId)); ?>"><?php echo e(__('present.emergency')); ?></a>
    <a class="btn" href="<?php echo e(accAppUrl('admin/export_presenti.php?branch=' . $branchId . '&view=' . rawurlencode($view))); ?>"><?php echo e(__('present.export')); ?></a>
</p>
<?php if (!$hasLocalRooms && !$sd): ?><p class="hint"><?php echo e(__('present.rooms_missing')); ?></p><?php endif; ?>

<h2 id="elenco"><?php echo e($listTitle); ?></h2>
<?php if (!$filteredInside): ?>
    <p class="note"><?php
        echo $view === 'visitor'
            ? e(__('present.empty_visitor', ['place' => $siteLex['in_place']]))
            : ($view === 'consultant'
                ? e(__('present.empty_consultant', ['place' => $siteLex['in_place']]))
                : e(__('present.empty', ['place' => $siteLex['in_place']])));
    ?></p>
<?php else: ?>
<div class="table-wrap">
<table>
    <thead><tr><th><?php echo e(__('present.col_person')); ?></th><th><?php echo e(__('present.col_where')); ?></th><th><?php echo e(__('present.col_host')); ?></th><th><?php echo e(__('present.col_from')); ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($filteredInside as $row): ?>
        <tr>
            <td>
                <strong><?php echo e((string) $row['visitor_name']); ?></strong><br>
                <span><?php echo e(accCategoryLabel((string) $row['category'])); ?><?php echo $row['company'] ? ' · ' . e((string) $row['company']) : ''; ?></span>
                <?php if (!empty($row['badge_code'])): ?><br><span class="hint"><?php echo e(__('present.badge_n', ['n' => (string) $row['badge_code']])); ?></span><?php endif; ?>
            </td>
            <td><?php echo e(accAreaLabel((string) $row['area'])); ?><br><?php echo e((string) $row['place_label']); ?></td>
            <td>
                <?php echo e((string) $row['host_name']); ?>
                <?php if (!empty($row['host_email'])): ?><br><a href="mailto:<?php echo e((string) $row['host_email']); ?>"><?php echo e((string) $row['host_email']); ?></a><?php endif; ?>
                <?php if (!empty($row['host_phone'])): ?><br><?php echo e((string) $row['host_phone']); ?><?php endif; ?>
            </td>
            <td><?php echo e(accFormatTime((string) $row['checked_in_at'])); ?><?php if (!empty($row['gate_name'])): ?><br><?php echo e((string) $row['gate_name']); ?><?php endif; ?></td>
            <td class="btn-row">
                <a class="btn" href="<?php echo e(accAppUrl('badge.php?id=' . (int) $row['id'])); ?>"><?php echo e(__('present.badge')); ?></a>
                <a class="btn" href="<?php echo e(accAppUrl('move.php?id=' . (int) $row['id'])); ?>"><?php echo e(__('present.move')); ?></a>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                    <input type="hidden" name="action" value="out">
                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                    <button class="btn" type="submit"><?php echo e(__('present.exit')); ?></button>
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
