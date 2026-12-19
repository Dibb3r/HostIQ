<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accUser()) {
    accRedirect('login.php');
}

$id = (int) ($_GET['id'] ?? 0);
$booking = $id > 0 ? hqBookingById($pdo, $id) : null;
if (!$booking) {
    accFlash('Prenotazione non trovata.', 'err');
    accRedirect('rooms/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'cancel' && (accIsAdmin() || accCan('meetings') || (int) $booking['created_by'] === (int) (accUser()['id'] ?? 0))) {
        $res = hqCancelBooking($pdo, $id);
        accFlash($res['ok'] ? 'Riunione annullata.' : (string) ($res['error'] ?? 'Errore'), $res['ok'] ? 'ok' : 'err');
        accRedirect('rooms/view.php?id=' . $id);
    }
    if ($action === 'resend' && (accIsAdmin() || accCan('meetings'))) {
        hqSendBookingInvites($pdo, $booking);
        if (!empty($booking['invite_badge'])) {
            hqSyncBookingToVisits($pdo, $booking, true);
        }
        accFlash('Inviti reinoltrati (se posta configurata).');
        accRedirect('rooms/view.php?id=' . $id);
    }
}

$booking = hqBookingById($pdo, $id);
$status = (string) ($booking['status'] ?? '');
$joinUrl = hqSanitizeJoinUrl((string) ($booking['teams_join_url'] ?? ''));
$onlineKind = hqOnlineMeetingKind($pdo);
$joinLabel = $onlineKind === 'meet' ? 'Meet' : 'Teams';
if ($joinUrl !== '') {
    $host = strtolower((string) (parse_url($joinUrl, PHP_URL_HOST) ?? ''));
    if (str_contains($host, 'meet.google.') || str_contains($host, 'hangouts.google.')) {
        $joinLabel = 'Meet';
    } elseif (str_contains($host, 'teams.microsoft.') || str_contains($host, 'teams.live.') || str_contains($host, 'teams.office.')) {
        $joinLabel = 'Teams';
    }
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Riunione', 'rooms/view.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <p class="hq-kicker"><?php echo e(accStatusLabel($status === 'confirmed' ? 'expected' : ($status === 'cancelled' ? 'cancelled' : $status))); ?></p>
            <h2><?php echo e((string) $booking['title']); ?></h2>
            <p><?php echo e(accFormatWhen((string) $booking['starts_at'])); ?> – <?php echo e(accFormatTime((string) $booking['ends_at'])); ?></p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('rooms/index.php')); ?>">Agenda</a>
    </header>

    <div class="hq-form-grid">
        <div>
            <div class="hq-muted">Sala</div>
            <strong><?php echo e((string) $booking['room_name']); ?></strong>
            <?php if (!empty($booking['room_location'])): ?><div class="hq-muted"><?php echo e((string) $booking['room_location']); ?></div><?php endif; ?>
        </div>
        <div>
            <div class="hq-muted">Sede</div>
            <strong><?php echo e((string) $booking['branch_name']); ?></strong>
        </div>
        <div>
            <div class="hq-muted">Organizzatore</div>
            <strong><?php echo e((string) $booking['creator_name']); ?></strong>
            <?php if (!empty($booking['creator_email'])): ?><div class="hq-muted"><?php echo e((string) $booking['creator_email']); ?></div><?php endif; ?>
        </div>
        <div>
            <div class="hq-muted">Badge invito</div>
            <strong><?php echo !empty($booking['invite_badge']) ? 'Sì' : 'No'; ?></strong>
        </div>
        <?php if ($joinUrl !== '' || !empty($booking['teams_enabled'])): ?>
        <div>
            <div class="hq-muted"><?php echo e($joinLabel); ?></div>
            <?php if ($joinUrl !== ''): ?>
                <a class="btn btn-primary" href="<?php echo e($joinUrl); ?>" target="_blank" rel="noopener noreferrer">Entra in <?php echo e($joinLabel); ?></a>
            <?php else: ?>
                <strong>Link in preparazione</strong>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($booking['notes'])): ?>
        <p class="note"><?php echo nl2br(e((string) $booking['notes'])); ?></p>
    <?php endif; ?>

    <h3>Partecipanti</h3>
    <?php if (empty($booking['attendees'])): ?>
        <p class="note">Nessun partecipante registrato.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Nome</th><th>Email</th><th>Tipo</th></tr></thead>
                <tbody>
                <?php foreach ($booking['attendees'] as $a): ?>
                    <tr>
                        <td><?php echo e((string) ($a['display_name'] ?: '—')); ?></td>
                        <td><?php echo e((string) $a['email']); ?></td>
                        <td><?php echo (($a['kind'] ?? '') === 'user') ? 'Interno' : 'Esterno'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($status === 'confirmed'): ?>
        <form class="btn-row" method="post" style="margin-top:1.2rem">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <?php if (accIsAdmin() || accCan('meetings')): ?>
                <button class="btn" type="submit" name="action" value="resend">Reinvia inviti</button>
            <?php endif; ?>
            <?php if (accIsAdmin() || accCan('meetings') || (int) $booking['created_by'] === (int) (accUser()['id'] ?? 0)): ?>
                <button class="btn" type="submit" name="action" value="cancel" onclick="return confirm('Annullare questa riunione?');">Annulla riunione</button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</section>
<?php accLayoutEnd(); ?>
