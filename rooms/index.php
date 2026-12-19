<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accUser()) {
    accRedirect('login.php');
}
if (!accIsAdmin() && !accCan('meetings')) {
    // reception può vedere le riunioni della sede di lavoro
}

hqEnsureRoomsSchema($pdo);
$branchId = accWorkingBranchId(isset($_GET['branch']) ? (int) $_GET['branch'] : null);
$bookings = hqBookingsUpcoming($pdo, $branchId > 0 ? $branchId : 0, 21);
$mailStatus = hqMailProviderStatus($pdo);
$hasBranches = (bool) accBranches();

// Sync badge inviti da booking locali
hqSyncLocalBookings($pdo);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Prenotazione sale', 'rooms/index.php');
?>
<section class="hq-hero rooms-hero">
    <div>
        <p class="hq-kicker">Sale riunioni</p>
        <h2 class="hq-title">Prenotazioni</h2>
        <p class="hq-lead">Crea incontri, invita partecipanti e opzionalmente genera il badge QR per gli esterni. La posta usa il provider aziendale configurato.</p>
    </div>
    <div class="btn-row">
        <?php if ($hasBranches): ?>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('rooms/book.php')); ?>">Nuova riunione</a>
        <?php endif; ?>
        <?php if (accIsAdmin() || accCan('meetings')): ?>
            <a class="btn" href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">Sale</a>
            <a class="btn" href="<?php echo e(accAppUrl('admin/auth_mail.php')); ?>">Autenticazione</a>
        <?php endif; ?>
    </div>
</section>

<?php if (!$hasBranches): ?>
    <p class="banner is-err">Configura almeno una sede e una sala. <a href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Sedi</a> · <a href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">Sale</a></p>
<?php elseif (!$mailStatus['ready']): ?>
    <p class="banner">Posta aziendale non attiva: puoi prenotare in locale, ma gli inviti partono solo dopo aver collegato Microsoft 365, Google Workspace o SMTP. <a href="<?php echo e(accAppUrl('admin/auth_mail.php')); ?>">Configura autenticazione</a></p>
<?php endif; ?>

<form class="filters" method="get">
    <label>Sede
        <select name="branch" onchange="this.form.submit()">
            <option value="0">Tutte le sedi</option>
            <?php foreach (accBranches() as $b): ?>
                <option value="<?php echo (int) $b['id']; ?>" <?php echo $branchId === (int) $b['id'] ? 'selected' : ''; ?>><?php echo e($b['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
</form>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Prossimi 21 giorni</h2>
            <p><?php echo count($bookings); ?> riunione/i confermate</p>
        </div>
    </header>
    <?php if (!$bookings): ?>
        <p class="note">Nessuna riunione in agenda.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Quando</th><th>Titolo</th><th>Sala</th><th>Sede</th><th>Organizzatore</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td><?php echo e(accFormatWhen((string) $b['starts_at'])); ?><div class="hq-muted">fino alle <?php echo e(accFormatTime((string) $b['ends_at'])); ?></div></td>
                        <td><strong><?php echo e((string) $b['title']); ?></strong><?php if (!empty($b['invite_badge'])): ?> <span class="hq-chip">badge</span><?php endif; ?><?php if (!empty($b['teams_enabled'])): ?> <span class="hq-chip"><?php echo hqOnlineMeetingKind($pdo) === 'meet' ? 'Meet' : 'Teams'; ?></span><?php endif; ?></td>
                        <td><?php echo e((string) $b['room_name']); ?></td>
                        <td><?php echo e((string) $b['branch_name']); ?></td>
                        <td><?php echo e((string) $b['creator_name']); ?></td>
                        <td><a class="btn" href="<?php echo e(accAppUrl('rooms/view.php?id=' . (int) $b['id'])); ?>">Apri</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php accLayoutEnd(); ?>
