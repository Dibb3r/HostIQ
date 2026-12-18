<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePartner();
hqPartnersEnsureSchema($pdo);
hqOfficeRentEnsureSchema($pdo);

$partnerId = hqCurrentPartnerId();
if (accIsPlatform() && $partnerId <= 0) {
    accFlash('Gli spazi Office Rent si gestiscono dalla console partner.', 'err');
    accRedirect('platform/partners.php');
}
$partner = hqPartnerById($pdo, $partnerId);
if (!$partner || !hqPartnerIsOfficeRent($partner)) {
    accFlash('Questa sezione è riservata ai partner Office Rent.', 'err');
    accRedirect('partner/index.php');
}

$companies = hqPartnerCompanies($pdo, $partnerId);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save_space') {
            $id = (int) ($_POST['id'] ?? 0);
            $result = hqOrSpaceSave($pdo, $partnerId, $_POST, $id);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Salvataggio non riuscito.'));
            }
            $spaceId = (int) ($result['id'] ?? 0);
            $assignCid = (int) ($_POST['assigned_company_id'] ?? 0);
            $assign = hqOrSpaceAssign($pdo, $partnerId, $spaceId, $assignCid);
            if (empty($assign['ok'])) {
                throw new InvalidArgumentException((string) ($assign['error'] ?? 'Assegnazione non riuscita.'));
            }
            accFlash($id > 0 ? 'Spazio aggiornato.' : 'Spazio creato.');
            accRedirect('partner/spaces.php');
        }
        if ($action === 'assign_space') {
            $spaceId = (int) ($_POST['space_id'] ?? 0);
            $cid = (int) ($_POST['assigned_company_id'] ?? 0);
            $assign = hqOrSpaceAssign($pdo, $partnerId, $spaceId, $cid);
            if (empty($assign['ok'])) {
                throw new InvalidArgumentException((string) ($assign['error'] ?? 'Assegnazione non riuscita.'));
            }
            accFlash($cid > 0 ? 'Spazio assegnato all’affittuario.' : 'Assegnazione rimossa.');
            accRedirect('partner/spaces.php');
        }
        if ($action === 'save_gate') {
            $gid = (int) ($_POST['gate_id'] ?? 0);
            $name = trim((string) ($_POST['gate_name'] ?? 'Reception building'));
            $result = hqOrBuildingGateSave($pdo, $partnerId, $name, $gid);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Totem non salvato.'));
            }
            accFlash($gid > 0 ? 'Totem aggiornato.' : 'Totem building creato.');
            accRedirect('partner/spaces.php#totem');
        }
        if ($action === 'media_upload') {
            $result = accKioskMediaUpload($pdo, $_FILES['media'] ?? [], $partnerId);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Upload non riuscito.'));
            }
            accFlash('Media welcome caricato sul totem building.');
            accRedirect('partner/spaces.php#welcome');
        }
        if ($action === 'media_youtube') {
            if (empty($_POST['youtube_own_content'])) {
                throw new InvalidArgumentException('Conferma che il video YouTube è contenuto del tuo building.');
            }
            $result = accKioskMediaAddYoutube($pdo, (string) ($_POST['youtube_url'] ?? ''), $partnerId);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Link non aggiunto.'));
            }
            accFlash('Video YouTube aggiunto alla playlist building.');
            accRedirect('partner/spaces.php#welcome');
        }
        if (in_array($action, ['media_on', 'media_off', 'media_delete'], true)) {
            $mid = (int) ($_POST['id'] ?? 0);
            $owned = false;
            foreach (hqOrPartnerMediaList($pdo, $partnerId, false) as $row) {
                if ((int) ($row['id'] ?? 0) === $mid) {
                    $owned = true;
                    break;
                }
            }
            if (!$owned) {
                throw new InvalidArgumentException('Media non trovato.');
            }
            if ($action === 'media_delete') {
                accKioskMediaDelete($pdo, $mid);
                accFlash('Media eliminato.');
            } else {
                accKioskMediaSetActive($pdo, $mid, $action === 'media_on');
                accFlash($action === 'media_on' ? 'Media attivato.' : 'Media disattivato.');
            }
            accRedirect('partner/spaces.php#welcome');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'save_space') {
            $failId = (int) ($_POST['id'] ?? 0);
            accRedirect($failId > 0 ? ('partner/spaces.php?edit=' . $failId) : 'partner/spaces.php?new=1');
        }
    }
    accRedirect('partner/spaces.php');
}

$spaces = hqOrSpaces($pdo, $partnerId, false);
$gates = hqOrBuildingGates($pdo, $partnerId);
$media = hqOrPartnerMediaList($pdo, $partnerId, false);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId > 0 ? hqOrSpaceById($pdo, $editId, $partnerId) : null;
$wantNew = isset($_GET['new']);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Spazi e totem', 'partner/spaces.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker">Office Rent · Landlord</p>
        <h2 class="hq-title">Spazi del building</h2>
        <p class="hq-lead">
            Crei e riassegni uffici/sale agli affittuari. Il totem in idle mostra il brand
            <?php echo e(hqOrPartnerDisplayName($partner)); ?>; dopo il QR compare il logo del tenant.
        </p>
    </div>
    <div class="btn-row">
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('partner/spaces.php?new=1')); ?>">Nuovo spazio</a>
        <a class="btn" href="<?php echo e(accAppUrl('partner/index.php')); ?>">Affittuari</a>
    </div>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <h2>Inventario spazi</h2>
        <p>Solo tu (landlord) crei e riassegni. L’affittuario usa lo spazio assegnato nel proprio tenant.</p>
    </header>
    <?php if (!$spaces): ?>
        <p class="note">Nessuno spazio ancora. Crea il primo ufficio o sala riunioni.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr><th>Spazio</th><th>Tipo</th><th>Piano</th><th>Affittuario</th><th>Stato</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($spaces as $s): ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $s['name']); ?></strong>
                            <div class="hq-muted"><code><?php echo e((string) $s['code']); ?></code></div>
                        </td>
                        <td><?php echo (($s['space_kind'] ?? '') === 'meeting_room') ? 'Sala' : 'Ufficio'; ?></td>
                        <td><?php echo e((string) ($s['floor_label'] ?: '—')); ?></td>
                        <td><?php echo e((string) ($s['company_name'] ?: 'Libero')); ?></td>
                        <td><?php echo e((string) $s['status']); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('partner/spaces.php?edit=' . (int) $s['id'])); ?>">Modifica</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="space-form" hidden data-hq-dialog<?php echo ($edit || $wantNew) ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="space-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="space-form-title"><?php echo $edit ? 'Modifica spazio' : 'Nuovo spazio'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save_space">
                <input type="hidden" name="id" value="<?php echo (int) ($edit['id'] ?? 0); ?>">
                <div class="hq-form-grid">
                    <label>Nome<?php echo hqFieldHelp('Es. Ufficio 3B, Sala Meeting Nord.'); ?>
                        <input name="name" required maxlength="160" value="<?php echo e((string) ($edit['name'] ?? '')); ?>">
                    </label>
                    <label>Codice<?php echo hqFieldHelp('Codice breve univoco nel building. Vuoto = generato.'); ?>
                        <input name="code" maxlength="32" value="<?php echo e((string) ($edit['code'] ?? '')); ?>" placeholder="auto">
                    </label>
                    <label>Tipo<?php echo hqFieldHelp('Ufficio = sede tenant; Sala = sede + meeting room.'); ?>
                        <select name="space_kind">
                            <option value="office" <?php echo (($edit['space_kind'] ?? 'office') === 'office') ? 'selected' : ''; ?>>Ufficio</option>
                            <option value="meeting_room" <?php echo (($edit['space_kind'] ?? '') === 'meeting_room') ? 'selected' : ''; ?>>Sala riunioni</option>
                        </select>
                    </label>
                    <label>Piano / zona<?php echo hqFieldHelp('Etichetta piano o area (es. 2° piano).'); ?>
                        <input name="floor_label" maxlength="64" value="<?php echo e((string) ($edit['floor_label'] ?? '')); ?>">
                    </label>
                    <label>Affittuario<?php echo hqFieldHelp('Azienda a cui è assegnato lo spazio. Vuoto = libero.'); ?>
                        <select name="assigned_company_id">
                            <option value="0">— Libero —</option>
                            <?php foreach ($companies as $c): ?>
                                <option value="<?php echo (int) $c['id']; ?>" <?php echo ((int) ($edit['assigned_company_id'] ?? 0) === (int) $c['id']) ? 'selected' : ''; ?>>
                                    <?php echo e((string) $c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Stato<?php echo hqFieldHelp('inactive nasconde lo spazio dalle assegnazioni operative.'); ?>
                        <select name="status">
                            <option value="active" <?php echo (($edit['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>active</option>
                            <option value="inactive" <?php echo (($edit['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>inactive</option>
                        </select>
                    </label>
                </div>
                <label>Note<?php echo hqFieldHelp('Note interne landlord.'); ?>
                    <input name="notes" maxlength="255" value="<?php echo e((string) ($edit['notes'] ?? '')); ?>">
                </label>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva' : 'Crea spazio'; ?></button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<section class="hq-panel" id="totem">
    <header class="hq-panel-head">
        <h2>Totem building</h2>
        <p>Ingresso multi-tenant: all’idle brand landlord; al QR logo affittuario. Aprilo sul tablet con il link kiosk.</p>
    </header>
    <?php if ($gates): ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Nome</th><th>Link kiosk</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($gates as $g):
                    $kioskUrl = accAppUrl('kiosk/index.php?g=' . (string) $g['token']);
                    ?>
                    <tr>
                        <td><strong><?php echo e((string) $g['name']); ?></strong></td>
                        <td>
                            <div class="hq-kiosk-link">
                                <a href="<?php echo e(accAppUrl('kiosk/index.php?g=' . urlencode((string) $g['token']))); ?>" target="_blank" rel="noopener">
                                    <?php echo e($kioskUrl); ?>
                                </a>
                                <button type="button" class="btn" data-hq-copy="<?php echo e($kioskUrl); ?>">Copia link</button>
                            </div>
                        </td>
                        <td>
                            <form method="post" class="btn-row" style="margin:0">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="save_gate">
                                <input type="hidden" name="gate_id" value="<?php echo (int) $g['id']; ?>">
                                <input name="gate_name" maxlength="120" value="<?php echo e((string) $g['name']); ?>" aria-label="Nome totem">
                                <button class="btn" type="submit">Aggiorna</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="note">Nessun totem building. Creane uno dopo aver assegnato almeno uno spazio (serve una sede tecnica).</p>
    <?php endif; ?>
    <form method="post" class="stack" style="margin-top:14px;max-width:420px">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save_gate">
        <input type="hidden" name="gate_id" value="0">
        <label>Nuovo totem<?php echo hqFieldHelp('Nome visualizzato sul tablet in reception.'); ?>
            <input name="gate_name" maxlength="120" value="Reception building" required>
        </label>
        <button class="btn btn-primary" type="submit">Crea totem</button>
    </form>
</section>

<section class="hq-panel" id="welcome">
    <header class="hq-panel-head">
        <h2>Media welcome building</h2>
        <p>Foto/video in idle sul totem Office Rent. Non mescolati con i media dei singoli affittuari.</p>
    </header>
    <form method="post" enctype="multipart/form-data" class="stack" style="max-width:480px;margin-bottom:16px">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="media_upload">
        <label>Carica foto o video<?php echo hqFieldHelp('JPG/PNG/WEBP/MP4/WEBM.'); ?>
            <input type="file" name="media" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" required>
        </label>
        <button class="btn btn-primary" type="submit">Carica</button>
    </form>
    <form method="post" class="stack" style="max-width:480px;margin-bottom:16px">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="media_youtube">
        <label>YouTube<?php echo hqFieldHelp('Solo video del canale del building.'); ?>
            <input name="youtube_url" type="url" placeholder="https://youtu.be/…">
        </label>
        <label class="hq-check">
            <input type="checkbox" name="youtube_own_content" value="1" required>
            Confermo che è contenuto pubblicato dal building / Office Rent
        </label>
        <button class="btn" type="submit">Aggiungi YouTube</button>
    </form>
    <?php if (!$media): ?>
        <p class="note">Nessun media: in idle resta il brand testuale.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>File</th><th>Tipo</th><th>Attivo</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($media as $m): ?>
                    <tr>
                        <td><?php echo e((string) ($m['original_name'] ?: $m['stored_name'])); ?></td>
                        <td><?php echo e((string) $m['kind']); ?></td>
                        <td><?php echo !empty($m['active']) ? 'sì' : 'no'; ?></td>
                        <td class="btn-row">
                            <form method="post" style="display:inline;margin:0">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                                <input type="hidden" name="action" value="<?php echo !empty($m['active']) ? 'media_off' : 'media_on'; ?>">
                                <button class="btn" type="submit"><?php echo !empty($m['active']) ? 'Off' : 'On'; ?></button>
                            </form>
                            <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Eliminare questo media?');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                                <input type="hidden" name="action" value="media_delete">
                                <button class="btn btn-danger" type="submit">Elimina</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<script>
document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-hq-copy]');
    if (!btn) return;
    var url = btn.getAttribute('data-hq-copy') || '';
    if (!url) return;
    var label = btn.textContent;
    function done(ok) {
        btn.textContent = ok ? 'Copiato' : 'Errore';
        window.setTimeout(function () { btn.textContent = label; }, 1600);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () { done(true); }).catch(function () { done(false); });
        return;
    }
    var ta = document.createElement('textarea');
    ta.value = url;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try { done(document.execCommand('copy')); } catch (e) { done(false); }
    document.body.removeChild(ta);
});
</script>
<?php accLayoutEnd(); ?>
