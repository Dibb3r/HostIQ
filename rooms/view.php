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
        $qr = ['qr_sent' => 0, 'qr_failed' => 0];
        if (!empty($booking['invite_badge'])) {
            $qr = hqSyncBookingToVisits($pdo, $booking, true);
        }
        $inv = hqSendBookingInvites($pdo, $booking);
        $sent = (int) ($inv['sent'] ?? 0) + (int) ($qr['qr_sent'] ?? 0);
        $failed = (int) ($inv['failed'] ?? 0) + (int) ($qr['qr_failed'] ?? 0);
        if ($sent > 0 && $failed > 0) {
            $detail = (string) ($inv['error'] ?? '') !== '' ? (' ' . (string) $inv['error']) : '';
            accFlash("Inviti inviati: {$sent}. Non partiti: {$failed}." . $detail, 'err');
        } elseif ($failed > 0 || empty($inv['ok'])) {
            accFlash('Inviti non inviati: ' . ((string) ($inv['error'] ?? '') !== '' ? (string) $inv['error'] : 'invio non riuscito.'), 'err');
        } elseif ($sent > 0) {
            $msg = 'Inviti reinoltrati.';
            if (!empty($inv['fallback'])) {
                $msg .= ' Usata la Posta Core-One perché la posta aziendale non è collegata.';
            }
            accFlash($msg);
        } else {
            accFlash('Nessun partecipante da invitare.');
        }
        accRedirect('rooms/view.php?id=' . $id);
    }
}

$booking = hqBookingById($pdo, $id);
$status = (string) ($booking['status'] ?? '');
$joinUrl = hqSanitizeJoinUrl((string) ($booking['teams_join_url'] ?? ''));
$onlineKind = hqOnlineMeetingKind($pdo);
$joinLabel = $onlineKind === 'meet' ? 'Meet' : 'Teams';
$mailNotice = hqRoomsMailNotice($pdo);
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
<?php if ($mailNotice): ?>
    <p class="<?php echo e($mailNotice['kind']); ?>"><?php echo $mailNotice['html']; ?></p>
<?php endif; ?>
<section class="hq-panel hq-compact">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2><?php echo e((string) $booking['title']); ?></h2>
            <p><?php echo e(accStatusLabel($status === 'confirmed' ? 'expected' : ($status === 'cancelled' ? 'cancelled' : $status))); ?>
                · <?php echo e(accFormatWhen((string) $booking['starts_at'])); ?>–<?php echo e(accFormatTime((string) $booking['ends_at'])); ?></p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('rooms/index.php')); ?>">Agenda</a>
    </header>

    <dl class="hq-meta-row">
        <div>
            <dt>Sala</dt>
            <dd><?php echo e((string) $booking['room_name']); ?><?php if (!empty($booking['room_location'])): ?> · <?php echo e((string) $booking['room_location']); ?><?php endif; ?></dd>
        </div>
        <div>
            <dt>Sede</dt>
            <dd><?php echo e((string) $booking['branch_name']); ?></dd>
        </div>
        <div>
            <dt>Organizzatore</dt>
            <dd><?php echo e((string) $booking['creator_name']); ?></dd>
        </div>
        <div>
            <dt>Badge</dt>
            <dd><?php echo !empty($booking['invite_badge']) ? 'Sì' : 'No'; ?></dd>
        </div>
        <?php if ($joinUrl !== '' || !empty($booking['teams_enabled'])): ?>
        <div>
            <dt><?php echo e($joinLabel); ?></dt>
            <dd>
            <?php if ($joinUrl !== ''): ?>
                <a href="<?php echo e($joinUrl); ?>" target="_blank" rel="noopener noreferrer">Entra in <?php echo e($joinLabel); ?></a>
            <?php else: ?>
                Link in preparazione
            <?php endif; ?>
            </dd>
        </div>
        <?php endif; ?>
    </dl>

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
        <form class="btn-row" method="post">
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
