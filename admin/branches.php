<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/sites_hub.php';
if (!accIsAdmin()) {
    if (accCan('gates')) {
        accRedirect('admin/gates.php');
    }
    if (accCan('badges')) {
        accRedirect('admin/rfid_badges.php');
    }
    http_response_code(403);
    exit('Solo l’amministratore azienda può gestire le sedi.');
}
hqRequireTenantOps();

hqEnsureRoomsSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0) ?: null;
            $savedId = hqSaveBranch($pdo, [
                'name' => $_POST['name'] ?? '',
                'code' => $_POST['code'] ?? '',
                'address' => $_POST['address'] ?? '',
                'is_hq' => !empty($_POST['is_hq']),
                'status' => $_POST['status'] ?? 'active',
                'site_kind' => $_POST['site_kind'] ?? 'office',
                'assembly_point' => $_POST['assembly_point'] ?? '',
                'alert_message' => $_POST['alert_message'] ?? '',
                'alert_mode' => $_POST['alert_mode'] ?? 'button',
            ], $id);
            if ($savedId > 0 && function_exists('hqAssemblyApplyBranchForm')) {
                hqAssemblyApplyBranchForm($pdo, $savedId, $_POST);
            }
            if (!empty($_POST['clear_muster_photo'])) {
                hqBranchClearMusterPhoto($pdo, $savedId);
            } elseif (!empty($_FILES['muster_photo']) && is_array($_FILES['muster_photo'])) {
                $up = hqBranchSaveMusterPhoto($pdo, $savedId, $_FILES['muster_photo']);
                if (empty($up['ok'])) {
                    throw new InvalidArgumentException((string) ($up['error'] ?? 'Upload foto fallito.'));
                }
            }
            accFlash($id ? 'Sede aggiornata.' : 'Sede creata.');
            // Chiudi il dialog: non reindirizzare a ?edit=
            accRedirect('admin/branches.php');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        $failId = (int) ($_POST['id'] ?? 0);
        if ($failId > 0) {
            accRedirect('admin/branches.php?edit=' . $failId);
        }
        accRedirect('admin/branches.php?new=1');
    }
    accRedirect('admin/branches.php');
}

$branches = hqLocalBranches($pdo, false);
$wantNew = isset($_GET['new']);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
    $row = hqBranchById($pdo, $editId);
    $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    if ($row && ($cid <= 0 || (int) ($row['company_id'] ?? 0) === $cid)) {
        $edit = $row;
    }
}
$openBranchForm = $edit !== null || $wantNew;

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Sedi', 'admin/branches.php');
hqSitesHubRenderTabs('sites');
?>
<p class="lead">Sequenza: crea la sede, poi gli ingressi e le zone, poi i badge associati agli ingressi. Il badge apre solo i varchi abilitati.</p>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Sedi configurate</h2>
            <p>Ufficio, magazzino o cantiere: stesso motore (RFID, riunioni, notify, emergenza), lessico e grafica kiosk diversi. <?php echo count($branches); ?> sede/i</p>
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
                <thead><tr><th>Nome</th><th>Tipo</th><th>Allerta WA</th><th>HQ</th><th>Stato</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($branches as $b):
                    $kindLabel = hqSiteLexicon((string) ($b['site_kind'] ?? 'office'))['branch_label'];
                    $mode = (($b['alert_mode'] ?? '') === 'auto') ? 'Automatico' : 'Con tasto';
                    $hasPhoto = trim((string) ($b['assembly_photo_path'] ?? '')) !== '';
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo e($b['name']); ?></strong>
                            <?php if ($b['address'] !== ''): ?><div class="hq-muted"><?php echo e($b['address']); ?></div><?php endif; ?>
                            <?php if (trim((string) ($b['assembly_point'] ?? '')) !== ''): ?>
                                <div class="hq-muted">Raccolta: <?php echo e((string) $b['assembly_point']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e($kindLabel); ?></td>
                        <td><?php echo e($mode); ?><?php echo $hasPhoto ? ' · foto' : ''; ?></td>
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

<div class="hq-glass-overlay" id="branch-form" hidden data-hq-dialog<?php echo $openBranchForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="branch-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="branch-form-title"><?php echo $edit ? 'Modifica sede' : 'Nuova sede'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post" enctype="multipart/form-data">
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
                    <label>Tipo sede<?php echo hqFieldHelp('Ufficio = reception. Magazzino = logistica. Cantiere = cantiere RSPP. Stessi flussi, lessico e grafica totem diversi.'); ?>
                        <select name="site_kind">
                            <?php $sk = hqNormalizeSiteKind((string) ($edit['site_kind'] ?? 'office')); ?>
                            <option value="office" <?php echo $sk === 'office' ? 'selected' : ''; ?>>Ufficio</option>
                            <option value="warehouse" <?php echo $sk === 'warehouse' ? 'selected' : ''; ?>>Magazzino</option>
                            <option value="cantiere" <?php echo $sk === 'cantiere' ? 'selected' : ''; ?>>Cantiere</option>
                        </select>
                    </label>
                    <label>Stato<?php echo hqFieldHelp('Se non attiva, la sede non è usabile per nuovi ingressi o operazioni.'); ?>
                        <select name="status">
                            <option value="active" <?php echo (($edit['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>Attiva</option>
                            <option value="inactive" <?php echo (($edit['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Non attiva</option>
                        </select>
                    </label>
                    <label>Allerta WhatsApp<?php echo hqFieldHelp('Automatico = invio all’avvio raccolta. Con tasto = solo dalla board emergenza (consigliato per i test).'); ?>
                        <?php $am = (string) ($edit['alert_mode'] ?? 'button'); ?>
                        <select name="alert_mode">
                            <option value="button" <?php echo $am !== 'auto' ? 'selected' : ''; ?>>Con tasto (manuale)</option>
                            <option value="auto" <?php echo $am === 'auto' ? 'selected' : ''; ?>>Automatico all’avvio</option>
                        </select>
                    </label>
                </div>
                <?php
                $editPoints = $edit ? hqAssemblyPoints($pdo, (int) $edit['id']) : [];
                if ($edit && !$editPoints && trim((string) ($edit['assembly_point'] ?? '')) !== '') {
                    hqAssemblyEnsureDefault($pdo, (int) $edit['id'], (string) $edit['assembly_point']);
                    $editPoints = hqAssemblyPoints($pdo, (int) $edit['id']);
                }
                ?>
                <?php if ($editPoints): ?>
                    <fieldset class="hq-point-list">
                        <legend>Punti di raccolta<?php echo hqFieldHelp('Una sede può avere più punti. Il punto predefinito vale per chi non ha un ingresso. Ogni ingresso sceglie il proprio punto.'); ?></legend>
                        <?php foreach ($editPoints as $point): ?>
                            <div class="hq-point-row">
                                <input type="hidden" name="point_id[]" value="<?php echo (int) $point['id']; ?>">
                                <label>Nome
                                    <input name="point_name[]" required maxlength="255" value="<?php echo e((string) $point['name']); ?>">
                                </label>
                                <label class="choice">
                                    <input type="radio" name="point_default" value="<?php echo (int) $point['id']; ?>" <?php echo !empty($point['is_default']) ? 'checked' : ''; ?>>
                                    <span>Predefinito</span>
                                </label>
                                <label class="choice">
                                    <input type="checkbox" name="point_remove[<?php echo (int) $point['id']; ?>]" value="1">
                                    <span>Togli</span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                        <label>Aggiungi un punto<?php echo hqFieldHelp('Lascia vuoto se non serve un altro punto.'); ?>
                            <input name="point_new" maxlength="255" placeholder="Es. Parcheggio sud">
                        </label>
                    </fieldset>
                <?php else: ?>
                    <label>Primo punto di raccolta<?php echo hqFieldHelp('Punto predefinito di questa sede. Dopo potrai aggiungerne altri e assegnarli agli ingressi.'); ?>
                        <input name="assembly_point" maxlength="255" value="<?php echo e((string) ($edit['assembly_point'] ?? '')); ?>" placeholder="Es. Parcheggio nord">
                    </label>
                    <?php if ($edit): ?>
                        <label>Aggiungi un punto
                            <input name="point_new" maxlength="255" placeholder="Es. Parcheggio sud">
                        </label>
                    <?php endif; ?>
                <?php endif; ?>
                <label>Messaggio di pericolo<?php echo hqFieldHelp('Testo inviato via WhatsApp ai presenti in questa sede (variabile template {{1}}).'); ?>
                    <textarea name="alert_message" rows="3" maxlength="900" placeholder="ALLERTA — Evacuare subito. Raggiungere il punto di raccolta indicato."><?php echo e((string) ($edit['alert_message'] ?? '')); ?></textarea>
                </label>
                <label>Foto di tutti i punti di raccolta<?php echo hqFieldHelp('Una mappa o foto con tutti i punti della sede. Viene inviata come header del template WhatsApp (JPG/PNG/WebP, max 5 MB).'); ?>
                    <input type="file" name="muster_photo" accept="image/jpeg,image/png,image/webp">
                </label>
                <?php
                $editId = (int) ($edit['id'] ?? 0);
                $photoUrl = $editId > 0 ? hqBranchMusterPhotoPublicUrl($pdo, $editId) : '';
                if ($photoUrl !== ''):
                    ?>
                    <p class="hq-muted">Foto attuale: <a href="<?php echo e($photoUrl); ?>" target="_blank" rel="noopener">anteprima</a></p>
                    <label class="choice">
                        <input type="checkbox" name="clear_muster_photo" value="1">
                        <span>Rimuovi foto dei punti di raccolta</span>
                    </label>
                <?php endif; ?>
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