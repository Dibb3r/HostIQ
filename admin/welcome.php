<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('media')) {
    http_response_code(403);
    exit('Permesso schermo welcome / admin richiesto.');
}
hqRequireTenantOps();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentLen = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postMax = accParseIniBytes((string) ini_get('post_max_size'));
    if ($contentLen > 0 && $_POST === [] && $_FILES === [] && $postMax > 0 && $contentLen > $postMax) {
        accFlash(accUploadTooLargeMessage(), 'err');
        accRedirect('admin/welcome.php');
    }
    if (accVerifyCsrf($_POST['csrf'] ?? null)) {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        try {
            if ($action === 'upload') {
                $result = accKioskMediaUpload($pdo, $_FILES['media'] ?? []);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Upload non riuscito.'));
                }
                accFlash('Media caricato.');
            } elseif ($action === 'youtube') {
                $ownOk = !empty($_POST['youtube_own_content']);
                if (!$ownOk) {
                    throw new InvalidArgumentException(
                        'Per aggiungere YouTube conferma che il video è pubblicato esclusivamente dal canale della tua azienda.'
                    );
                }
                $result = accKioskMediaAddYoutube($pdo, (string) ($_POST['youtube_url'] ?? ''));
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Link non aggiunto.'));
                }
                accAudit($pdo, 'kiosk.youtube_add', 'kiosk_media', (int) ($result['id'] ?? 0), [
                    'own_content_ack' => 1,
                ]);
                accFlash('Video YouTube aggiunto (confermato contenuto aziendale).');
            } elseif ($action === 'off') {
                accKioskMediaSetActive($pdo, $id, false);
                accFlash('Media disattivato.');
            } elseif ($action === 'on') {
                accKioskMediaSetActive($pdo, $id, true);
                accFlash('Media attivato.');
            } elseif ($action === 'delete') {
                accKioskMediaDelete($pdo, $id);
                accFlash('Media eliminato.');
            } elseif ($action === 'optimize') {
                $result = accKioskMediaOptimizeById($pdo, $id);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Ottimizzazione non riuscita.'));
                }
                $method = (string) ($result['method'] ?? '');
                accFlash($method === 'already'
                    ? 'Video già ottimizzato per lo streaming.'
                    : 'Video ottimizzato: sul totem dovrebbe partire subito.');
            }
        } catch (Throwable $e) {
            accFlash($e->getMessage(), 'err');
        }
        accRedirect('admin/welcome.php');
    }
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Schermo welcome', 'admin/welcome.php');
$rows = accKioskMediaList($pdo, false);
$playlist = accKioskWelcomePlaylist($pdo);
$welcomeCompany = function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null;
$welcomeCompanyName = trim((string) ($welcomeCompany['name'] ?? ''));
$phpUploadMb = (int) floor(min(
    accParseIniBytes((string) ini_get('upload_max_filesize')) ?: PHP_INT_MAX,
    accParseIniBytes((string) ini_get('post_max_size')) ?: PHP_INT_MAX
) / (1024 * 1024));
$videoMaxMb = min(250, $phpUploadMb > 0 ? $phpUploadMb : 250);
?>
<p class="lead"><?php if ($welcomeCompanyName !== ''): ?>Playlist di <strong><?php echo e($welcomeCompanyName); ?></strong>. <?php endif; ?>Foto, video file o link YouTube sullo schermo di ingresso. Tutti i <strong>video file e YouTube attivi</strong> entrano nella stessa playlist e ruotano in sequenza a fine clip (ordine della tabella). Se non ci sono motion, le foto scorrono in slideshow.</p>
<p class="hint">Per sedi di tipo <strong>Cantiere</strong> il totem usa un tema dedicato: carica qui foto reali del cantiere (non stock generiche) per rafforzare il contesto RSPP/accoglienza.</p>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Media playlist</h2>
            <p>
                In uso ora:
                <?php if ($playlist['mode'] === 'video'): ?>
                    rotazione di <?php echo count($playlist['items']); ?> video/YouTube
                <?php elseif ($playlist['mode'] === 'images'): ?>
                    slideshow di <?php echo count($playlist['items']); ?> foto
                <?php else: ?>
                    nessuno (sfondo di default + pulsante Check in)
                <?php endif; ?>
            </p>
        </div>
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/welcome.php?new=1')); ?>">Nuovo</a>
    </header>
    <?php if (!$rows): ?>
        <p class="note">Nessun media ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Anteprima</th><th>File / link</th><th>Tipo</th><th>Stato</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $kind = (string) ($row['kind'] ?? '');
                    $ytId = $kind === 'youtube' ? accKioskYoutubeIdFromRow($row) : '';
                    ?>
                    <tr>
                        <td style="width:140px">
                            <?php if ($kind === 'image' && (int) $row['active']): ?>
                                <img src="<?php echo e(accKioskMediaUrl((int) $row['id'])); ?>" alt="" style="width:120px;height:72px;object-fit:cover;border-radius:10px">
                            <?php elseif ($kind === 'image'): ?>
                                <img src="<?php echo e(accAppUrl('media.php?id=' . (int) $row['id'])); ?>" alt="" style="width:120px;height:72px;object-fit:cover;border-radius:10px;opacity:.45">
                            <?php elseif ($kind === 'youtube' && $ytId !== ''): ?>
                                <img src="https://i.ytimg.com/vi/<?php echo e($ytId); ?>/hqdefault.jpg" alt="" style="width:120px;height:72px;object-fit:cover;border-radius:10px<?php echo (int) $row['active'] ? '' : ';opacity:.45'; ?>">
                            <?php else: ?>
                                <span class="hint">Video</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e((string) ($row['original_name'] ?: $row['stored_name'])); ?></td>
                        <td><?php echo $kind === 'youtube' ? 'YouTube' : ($kind === 'video' ? 'Video file' : 'Foto'); ?></td>
                        <td><?php echo (int) $row['active'] ? 'Attivo' : 'Disattivo'; ?></td>
                        <td class="btn-row">
                            <?php if ((int) $row['active']): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="off">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button class="btn" type="submit">Disattiva</button>
                                </form>
                            <?php else: ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="on">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button class="btn" type="submit">Attiva</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($kind === 'video'): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="optimize">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button class="btn" type="submit" title="Sposta i metadati in testa così il totem parte subito">Ottimizza streaming</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" onsubmit="return confirm('Eliminare questo media?');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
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

<div class="hq-glass-overlay" id="welcome-form" hidden data-hq-dialog<?php echo isset($_GET['new']) ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="welcome-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="welcome-form-title">Aggiungi media</h2>
                <p class="hq-muted">Carica un file o incolla un link YouTube.</p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="upload">
                <label>Carica foto o video<?php echo hqFieldHelp('Media mostrato sul totem in idle: foto JPG/PNG/WEBP o video MP4/WEBM.'); ?>
                    <input type="file" name="media" required accept="image/jpeg,image/png,image/webp,video/mp4,video/webm">
                </label>
                <p class="hint">Foto JPG/PNG/WEBP fino a 12 MB. Video MP4/WEBM fino a <?php echo (int) $videoMaxMb; ?> MB. Limite PHP: <?php echo (int) $phpUploadMb; ?> MB. Per i file MP4: se restano neri a lungo, usa <strong>Ottimizza streaming</strong> in elenco.</p>
                <button class="btn btn-primary" type="submit">Carica file</button>
            </form>

            <form class="stack" method="post" style="margin-top:18px;border-top:1px solid var(--line);padding-top:18px">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="youtube">
                <label>Oppure aggiungi un link YouTube<?php echo hqFieldHelp('URL YouTube riprodotto in autoplay muto sul totem (serve internet). Solo video del canale aziendale.'); ?>
                    <input name="youtube_url" type="text" required inputmode="url" autocomplete="off" placeholder="https://www.youtube.com/watch?v=… oppure https://youtu.be/…">
                </label>
                <label class="choice">
                    <input type="checkbox" name="youtube_own_content" value="1" required>
                    <span>Dichiaro che il video è pubblicato <strong>solo ed esclusivamente</strong> dal canale della mia azienda (nessun contenuto di terzi).</span>
                </label>
                <p class="hint">Parte in autoplay muto. Serve internet sul tablet. YouTube implica contatto con servizi Google: preferisci file locali quando possibile. Vedi <a href="<?php echo e(accAppUrl('legal/privacy.php')); ?>" target="_blank" rel="noopener">informativa privacy</a>.</p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Aggiungi YouTube</button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php accLayoutEnd(); ?>