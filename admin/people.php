<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequireCompanyAdmin();
hqRequireTenantOps();

$companyId = accWorkingCompanyId();
if ($companyId <= 0 && !accIsPlatform()) {
    accFlash('Nessuna azienda assegnata al tuo utente.', 'err');
    accRedirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    try {
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        $_POST['company_id'] = $companyId > 0 ? $companyId : (int) ($_POST['company_id'] ?? 0);
        hqSavePerson($pdo, $_POST, $id);
        accFlash($id ? 'Persona aggiornata.' : 'Persona creata.');
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('admin/people.php');
}

$filter = (string) ($_GET['cat'] ?? '');
if (!in_array($filter, ['', 'employee', 'supplier', 'client', 'consultant', 'visitor'], true)) {
    $filter = '';
}
$people = hqPeople($pdo, $companyId, $filter);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
foreach ($people as $p) {
    if ((int) $p['id'] === $editId) {
        $edit = $p;
        break;
    }
}
if ($editId > 0 && !$edit) {
    $st = $pdo->prepare('SELECT * FROM people WHERE id = ?');
    $st->execute([$editId]);
    $edit = $st->fetch() ?: null;
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Anagrafiche', 'admin/people.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2><?php echo $edit ? 'Modifica persona' : 'Nuova persona'; ?></h2>
            <p>Dipendenti, fornitori, clienti e ospiti dell’azienda attiva.</p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
        <div class="hq-form-grid">
            <label>Nome completo
                <input name="full_name" required maxlength="160" value="<?php echo e((string) ($edit['full_name'] ?? '')); ?>">
            </label>
            <label>Tipologia
                <select name="category">
                    <?php foreach (['employee','supplier','client','consultant','visitor'] as $c): ?>
                        <option value="<?php echo $c; ?>" <?php echo (($edit['category'] ?? 'employee') === $c) ? 'selected' : ''; ?>>
                            <?php echo e(hqPersonCategoryLabel($c)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Azienda / ente
                <input name="company" maxlength="160" value="<?php echo e((string) ($edit['company'] ?? '')); ?>" placeholder="Opzionale">
            </label>
            <label>Email
                <input name="email" type="email" maxlength="190" value="<?php echo e((string) ($edit['email'] ?? '')); ?>">
            </label>
            <label>Telefono
                <input name="phone" maxlength="60" value="<?php echo e((string) ($edit['phone'] ?? '')); ?>">
            </label>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva' : 'Aggiungi'; ?></button>
            <?php if ($edit): ?><a class="btn" href="<?php echo e(accAppUrl('admin/people.php')); ?>">Annulla</a><?php endif; ?>
        </div>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Elenco</h2>
            <p><?php echo count($people); ?> record</p>
        </div>
        <form class="filters" method="get">
            <label>Filtro
                <select name="cat" onchange="this.form.submit()">
                    <option value="">Tutti</option>
                    <?php foreach (['employee','supplier','client','consultant','visitor'] as $c): ?>
                        <option value="<?php echo $c; ?>" <?php echo $filter === $c ? 'selected' : ''; ?>><?php echo e(hqPersonCategoryLabel($c)); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
    </header>
    <?php if (!$people): ?>
        <p class="note">Nessuna anagrafica.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Nome</th><th>Tipo</th><th>Ente</th><th>Contatti</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($people as $p): ?>
                    <tr>
                        <td><strong><?php echo e((string) $p['full_name']); ?></strong></td>
                        <td><span class="hq-chip"><?php echo e(hqPersonCategoryLabel((string) $p['category'])); ?></span></td>
                        <td><?php echo e((string) ($p['company'] ?: '—')); ?></td>
                        <td>
                            <?php echo e((string) ($p['email'] ?: '—')); ?>
                            <?php if (!empty($p['phone'])): ?><div class="hq-muted"><?php echo e((string) $p['phone']); ?></div><?php endif; ?>
                        </td>
                        <td><a class="btn" href="<?php echo e(accAppUrl('admin/people.php?edit=' . (int) $p['id'] . ($filter !== '' ? '&cat=' . rawurlencode($filter) : ''))); ?>">Modifica</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php accLayoutEnd(); ?>
