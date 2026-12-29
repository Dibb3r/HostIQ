<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accUser()) {
    accRedirect('login.php');
}

$id = (int) ($_GET['id'] ?? 0);
$booking = $id > 0 ? hqBookingById($pdo, $id) : null;
if (!$booking) {
    accFlash(__('rooms.not_found'), 'err');
    accRedirect('rooms/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'cancel' && (accIsAdmin() || accCan('meetings') || (int) $booking['created_by'] === (int) (accUser()['id'] ?? 0))) {
        $res = hqCancelBooking($pdo, $id);
        accFlash($res['ok'] ? __('rooms.cancelled_ok') : (string) ($res['error'] ?? __('rooms.error')), $res['ok'] ? 'ok' : 'err');
        accRedirect('rooms/view.php?id=' . $id);
    }
    if ($action === 'resend' && (accIsAdmin() || accCan('meetings'))) {
        if (!empty($booking['invite_badge'])) {
            hqSyncBookingToVisits($pdo, $booking, false);
            $booking = hqBookingById($pdo, $id) ?: $booking;
        }
        $inv = hqSendBookingInvites($pdo, $booking);
        $sent = (int) ($inv['sent'] ?? 0);
        $failed = (int) ($inv['failed'] ?? 0);
        if ($sent > 0 && $failed > 0) {
            $detail = (string) ($inv['error'] ?? '') !== '' ? (' ' . (string) $inv['error']) : '';
            accFlash(__('rooms.resend_partial', ['sent' => (string) $sent, 'failed' => (string) $failed]) . $detail, 'err');
        } elseif ($failed > 0 || empty($inv['ok'])) {
            accFlash(__('rooms.resend_fail_detail', ['error' => ((string) ($inv['error'] ?? '') !== '' ? (string) $inv['error'] : __('rooms.invite_fail'))]), 'err');
        } elseif ($sent > 0) {
            $msg = __('rooms.resend_ok');
            if (!empty($inv['fallback'])) {
                $msg .= ' ' . __('rooms.resend_fallback');
            }
            accFlash($msg);
        } else {
            accFlash(__('rooms.resend_none'));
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
accLayoutStart(__('rooms.view_title'), 'rooms/view.php');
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
        <a class="btn" href="<?php echo e(accAppUrl('rooms/index.php')); ?>"><?php echo e(__('rooms.agenda')); ?></a>
    </header>

    <dl class="hq-meta-row">
        <div>
            <dt><?php echo e(__('rooms.room')); ?></dt>
            <dd><?php echo e((string) $booking['room_name']); ?><?php if (!empty($booking['room_location'])): ?> · <?php echo e((string) $booking['room_location']); ?><?php endif; ?></dd>
        </div>
        <div>
            <dt><?php echo e(__('rooms.branch')); ?></dt>
            <dd><?php echo e((string) $booking['branch_name']); ?></dd>
        </div>
        <div>
            <dt><?php echo e(__('rooms.organizer')); ?></dt>
            <dd><?php echo e((string) $booking['creator_name']); ?></dd>
        </div>
        <div>
            <dt><?php echo e(__('rooms.badge')); ?></dt>
            <dd><?php echo !empty($booking['invite_badge']) ? e(__('common.yes')) : e(__('common.no')); ?></dd>
        </div>
        <?php if ($joinUrl !== '' || !empty($booking['teams_enabled'])): ?>
        <div>
            <dt><?php echo e($joinLabel); ?></dt>
            <dd>
            <?php if ($joinUrl !== ''): ?>
                <a href="<?php echo e($joinUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo e(__('rooms.join', ['label' => $joinLabel])); ?></a>
            <?php else: ?>
                <?php echo e(__('rooms.join_pending')); ?>
            <?php endif; ?>
            </dd>
        </div>
        <?php endif; ?>
    </dl>

    <?php if (!empty($booking['notes'])): ?>
        <p class="note"><?php echo nl2br(e((string) $booking['notes'])); ?></p>
    <?php endif; ?>

    <h3><?php echo e(__('rooms.attendees')); ?></h3>
    <?php if (empty($booking['attendees'])): ?>
        <p class="note"><?php echo e(__('rooms.no_attendees')); ?></p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th><?php echo e(__('rooms.col_name')); ?></th><th><?php echo e(__('rooms.col_email')); ?></th><th><?php echo e(__('rooms.col_kind')); ?></th></tr></thead>
                <tbody>
                <?php foreach ($booking['attendees'] as $a): ?>
                    <tr>
                        <td><?php echo e((string) ($a['display_name'] ?: '—')); ?></td>
                        <td><?php echo e((string) $a['email']); ?></td>
                        <td><?php echo (($a['kind'] ?? '') === 'user') ? e(__('rooms.internal_kind')) : e(__('rooms.external_kind')); ?></td>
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
                <button class="btn" type="submit" name="action" value="resend"><?php echo e(__('rooms.resend')); ?></button>
            <?php endif; ?>
            <?php if (accIsAdmin() || accCan('meetings') || (int) $booking['created_by'] === (int) (accUser()['id'] ?? 0)): ?>
                <button class="btn" type="submit" name="action" value="cancel" onclick="return confirm(<?php echo json_encode(__('rooms.confirm_cancel'), JSON_UNESCAPED_UNICODE); ?>);"><?php echo e(__('rooms.cancel')); ?></button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</section>
<?php accLayoutEnd(); ?>
