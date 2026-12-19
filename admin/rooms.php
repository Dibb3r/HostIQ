<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('meetings')) {
    http_response_code(403);
    exit('Permesso riunioni richiesto.');
}
hqRequireTenantOps();

hqEnsureRoomsSchema($pdo);
$branches = hqLocalBranches($pdo, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    try {
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        $save = [
            'branch_id' => $_POST['branch_id'] ?? 0,
            'name' => $_POST['name'] ?? '',
            'location' => $_POST['location'] ?? '',
            'capacity' => $_POST['capacity'] ?? 0,
            'is_active' => !empty($_POST['is_active']),
        ];
        if (array_key_exists('o365_email', $_POST)) {
            $save['o365_email'] = $_POST['o365_email'];
        }
        if (array_key_exists('google_email', $_POST)) {
            $save['google_email'] = $_POST['google_email'];
        }
        hqSaveRoom($pdo, $save, $id);
        accFlash($id ? 'Sala aggiornata.' : 'Sala creata.');
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        $failId = (int) ($_POST['id'] ?? 0);
        accRedirect($failId > 0 ? ('admin/rooms.php?edit=' . $failId) : 'admin/rooms.php?new=1');
    }
    accRedirect('admin/rooms.php');
}

$rooms = hqRooms($pdo, 0, false);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId > 0 ? hqRoomById($pdo, $editId) : null;
$openRoomForm = (bool) $edit || isset($_GET['new']);
$o365 = hqO365Config($pdo);
$provider = hqMailProvider($pdo);
$showO365Cal = $provider === 'microsoft' || $provider === '' || $provider === 'smtp';
$showGoogleCal = $provider === 'google' || $provider === '' || $provider === 'smtp';
$graphRooms = [];
if ($showO365Cal && $o365['enabled'] && $o365['configured'] && isset($_GET['sync_o365'])) {
    $graphRooms = hqO365ListRoomResources($pdo);
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Sale riunioni', 'admin/rooms.php');
?>
<?php if ($graphRooms): ?>
<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Sale trovate in Microsoft 365</h2><p>Copia l’email nel campo della sala HostIQ.</p></div></header>
    <ul class="o365-list">
        <?php foreach ($graphRooms as $gr): ?>
            <li><strong><?php echo e($gr['name']); ?></strong> — <code><?php echo e($gr['email']); ?></code></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Sale</h2>
            <p><?php
            if ($provider === 'google') {
                echo 'Collega l’email del calendario risorsa Google se la sala esiste già in Workspace.';
            } elseif ($provider === 'microsoft') {
                echo 'Collega l’email della resource mailbox Office 365 se la sala esiste già in Microsoft 365.';
            } else {
                echo 'Collega il calendario della sala (Microsoft 365 o Google) se esiste già sul provider posta.';
            }
            ?></p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Sedi</a>
            <a class="btn" href="<?php echo e(accAppUrl('rooms/index.php')); ?>">Prenotazioni</a>
            <?php if ($branches): ?>
                <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/rooms.php?new=1')); ?>">Nuovo</a>
            <?php endif; ?>
        </div>
    </header>
    <?php if (!$branches): ?>
        <p class="banner is-err">Crea almeno una sede prima di aggiungere sale. <a href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Vai alle sedi</a></p>
    <?php elseif (!$rooms): ?>
        <p class="note">Nessuna sala ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Sala</th><th>Sede</th><th>Capienza</th><th>Calendario</th><th>Stato</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rooms as $r): ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $r['name']); ?></strong>
                            <?php if (!empty($r['location'])): ?><div class="hq-muted"><?php echo e((string) $r['location']); ?></div><?php endif; ?>
                        </td>
                        <td><?php echo e((string) $r['branch_name']); ?></td>
                        <td><?php echo !empty($r['capacity']) ? e((string) $r['capacity']) : '—'; ?></td>
                        <td><?php
                            $cal = '';
                            if ($provider === 'google') {
                                $cal = trim((string) ($r['google_email'] ?? ''));
                            } elseif ($provider === 'microsoft') {
                                $cal = trim((string) ($r['o365_email'] ?? ''));
                            } else {
                                $bits = array_filter([
                                    trim((string) ($r['o365_email'] ?? '')),
                                    trim((string) ($r['google_email'] ?? '')),
                                ]);
                                $cal = implode(' · ', $bits);
                            }
                            echo $cal !== '' ? e($cal) : '—';
                        ?></td>
                        <td><?php echo !empty($r['is_active']) ? 'Attiva' : 'Off'; ?></td>
                        <td><a class="btn" href="<?php echo e(accAppUrl('admin/rooms.php?edit=' . (int) $r['id'])); ?>">Modifica</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($branches): ?>
<div class="hq-glass-overlay" id="room-form" hidden data-hq-dialog<?php echo $openRoomForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="room-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="room-form-title"><?php echo $edit ? 'Modifica sala' : 'Nuova sala'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
                <div class="hq-form-grid">
                    <label>Sede<?php echo hqFieldHelp('Sede in cui si trova la sala.'); ?>
                        <select name="branch_id" required>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?php echo (int) $b['id']; ?>" <?php echo (int) ($edit['branch_id'] ?? 0) === (int) $b['id'] ? 'selected' : ''; ?>>
                                    <?php echo e($b['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Nome sala<?php echo hqFieldHelp('Nome visualizzato negli elenchi e nelle prenotazioni.'); ?>
                        <input name="name" required maxlength="191" value="<?php echo e((string) ($edit['name'] ?? '')); ?>" placeholder="Es. Sala Board">
                    </label>
                    <label>Ubicazione<?php echo hqFieldHelp('Dove si trova la sala (piano, ala, edificio).'); ?>
                        <input name="location" maxlength="255" value="<?php echo e((string) ($edit['location'] ?? '')); ?>" placeholder="Es. Piano 2">
                    </label>
                    <label>Capienza<?php echo hqFieldHelp('Numero massimo di posti (opzionale).'); ?>
                        <input name="capacity" type="number" min="0" max="500" value="<?php echo e((string) ($edit['capacity'] ?? '')); ?>" placeholder="Opzionale">
                    </label>
                    <?php if ($showO365Cal): ?>
                    <label>Email calendario O365<?php echo hqFieldHelp('Casella della resource room su Microsoft 365, per sincronizzare il calendario.'); ?>
                        <input name="o365_email" type="email" maxlength="191" value="<?php echo e((string) ($edit['o365_email'] ?? '')); ?>" placeholder="sala.board@azienda.it">
                    </label>
                    <?php endif; ?>
                    <?php if ($showGoogleCal): ?>
                    <label>Email calendario Google<?php echo hqFieldHelp('Calendario risorsa Google Workspace della sala. Se vuoto, l’evento va sul calendario dell’organizzatore.'); ?>
                        <input name="google_email" type="email" maxlength="191" value="<?php echo e((string) ($edit['google_email'] ?? '')); ?>" placeholder="sala.board@azienda.it">
                    </label>
                    <?php endif; ?>
                </div>
                <label class="choice">
                    <input type="checkbox" name="is_active" value="1" <?php echo !isset($edit['is_active']) || !empty($edit['is_active']) ? 'checked' : ''; ?>>
                    <span>Sala attiva<?php echo hqFieldHelp('Se disattiva, la sala non compare nelle scelte operative.'); ?></span>
                </label>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva' : 'Crea sala'; ?></button>
                    <?php if ($edit): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                    <?php if ($showO365Cal && $o365['enabled']): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('admin/rooms.php?sync_o365=1')); ?>">Elenca sale da Microsoft 365</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<?php accLayoutEnd(); ?>