<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('meetings') && !accCan('company')) {
    http_response_code(403);
    exit('Permesso insufficiente.');
}
hqRequireTenantOps();

hqEnsureRoomsSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0) ?: null;
            hqSaveBranch($pdo, [
                'name' => $_POST['name'] ?? '',
                'code' => $_POST['code'] ?? '',
                'address' => $_POST['address'] ?? '',
                'is_hq' => !empty($_POST['is_hq']),
                'status' => $_POST['status'] ?? 'active',
                'site_kind' => $_POST['site_kind'] ?? 'office',
            ], $id);
            accFlash($id ? 'Sede aggiornata.' : 'Sede creata.');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('admin/branches.php');
}

$branches = hqLocalBranches($pdo, false);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
foreach ($branches as $b) {
    if ((int) $b['id'] === $editId) {
        $edit = $b;
        break;
    }
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Sedi', 'admin/branches.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Sedi configurate</h2>
            <p>Ufficio o cantiere: stesso motore (RFID, riunioni, notify, emergenza), lessico e grafica kiosk diversi. <?php echo count($branches); ?> sede/i</p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('admin/auth_mail.php')); ?>">Autenticazione</a>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/branches.php?new=1')); ?>">Nuovo</a>
        </div>
    </header>
    <?php if (!$branches): ?>
        <p class="note">Nessuna sede: creane una per sbloccare presenti e ingressi.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Nome</th><th>Tipo</th><th>Codice</th><th>HQ</th><th>Stato</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($branches as $b):
                    $kindLabel = hqSiteLexicon((string) ($b['site_kind'] ?? 'office'))['branch_label'];
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo e($b['name']); ?></strong>
                            <?php if ($b['address'] !== ''): ?><div class="hq-muted"><?php echo e($b['address']); ?></div><?php endif; ?>
                        </td>
                        <td><?php echo e($kindLabel); ?></td>
                        <td><?php echo e($b['code'] !== '' ? $b['code'] : '—'); ?></td>
                        <td><?php echo !empty($b['is_hq']) ? 'Sì' : '—'; ?></td>
                        <td><?php echo e($b['status']); ?></td>
                        <td><a class="btn" href="<?php echo e(accAppUrl('admin/branches.php?edit=' . (int) $b['id'])); ?>">Modifica</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="branch-form" hidden data-hq-dialog<?php echo $edit ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="branch-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="branch-form-title"><?php echo $edit ? 'Modifica sede' : 'Nuova sede'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
                <div class="hq-form-grid">
                    <label>Nome<?php echo hqFieldHelp('Nome della sede o dello stabilimento.'); ?>
                        <input name="name" required maxlength="160" value="<?php echo e((string) ($edit['name'] ?? '')); ?>" placeholder="Es. Sede Milano">
                    </label>
                    <label>Codice<?php echo hqFieldHelp('Sigla breve opzionale (es. MI) per elenchi e report.'); ?>
                        <input name="code" maxlength="32" value="<?php echo e((string) ($edit['code'] ?? '')); ?>" placeholder="Opzionale, es. MI">
                    </label>
                    <label>Indirizzo<?php echo hqFieldHelp('Indirizzo completo della sede (opzionale).'); ?>
                        <input name="address" maxlength="255" value="<?php echo e((string) ($edit['address'] ?? '')); ?>" placeholder="Opzionale">
                    </label>
                    <label>Tipo sede<?php echo hqFieldHelp('Ufficio = reception classica. Cantiere = stessi flussi con lessico e grafica totem dedicati.'); ?>
                        <select name="site_kind">
                            <?php $sk = (string) ($edit['site_kind'] ?? 'office'); ?>
                            <option value="office" <?php echo $sk === 'office' ? 'selected' : ''; ?>>Ufficio</option>
                            <option value="cantiere" <?php echo $sk === 'cantiere' ? 'selected' : ''; ?>>Cantiere</option>
                        </select>
                    </label>
                    <label>Stato<?php echo hqFieldHelp('Se non attiva, la sede non è usabile per nuovi ingressi o operazioni.'); ?>
                        <select name="status">
                            <option value="active" <?php echo (($edit['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>Attiva</option>
                            <option value="inactive" <?php echo (($edit['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Non attiva</option>
                        </select>
                    </label>
                </div>
                <label class="choice">
                    <input type="checkbox" name="is_hq" value="1" <?php echo !empty($edit['is_hq']) ? 'checked' : ''; ?>>
                    <span>Sede principale (HQ)<?php echo hqFieldHelp('Indica la sede principale dell’azienda. Di solito ne esiste una sola.'); ?></span>
                </label>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva modifiche' : 'Crea sede'; ?></button>
                    <?php if ($edit): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>
<?php accLayoutEnd(); ?>