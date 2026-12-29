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
$mailNotice = hqRoomsMailNotice($pdo);
$hasBranches = (bool) accBranches();

// Sync badge inviti da booking locali
hqSyncLocalBookings($pdo);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart(__('rooms.title'), 'rooms/index.php');
?>
<?php if (!$hasBranches): ?>
    <p class="banner is-err"><?php echo e(__('rooms.need_setup')); ?> <a href="<?php echo e(accAppUrl('admin/branches.php')); ?>"><?php echo e(__('nav.sites')); ?></a> · <a href="<?php echo e(accAppUrl('admin/rooms.php')); ?>"><?php echo e(__('rooms.rooms')); ?></a></p>
<?php elseif ($mailNotice): ?>
    <p class="<?php echo e($mailNotice['kind']); ?>"><?php echo $mailNotice['html']; ?></p>
<?php endif; ?>

<section class="hq-panel hq-compact">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2><?php echo e(__('rooms.next_days')); ?></h2>
            <p><?php echo e(__('rooms.confirmed', ['count' => (string) count($bookings)])); ?></p>
        </div>
        <form class="filters" method="get">
            <label>
                <span class="hq-label"><?php echo e(__('rooms.branch')); ?></span>
                <select name="branch" onchange="this.form.submit()">
                    <option value="0"><?php echo e(__('rooms.all_branches')); ?></option>
                    <?php foreach (accBranches() as $b): ?>
                        <option value="<?php echo (int) $b['id']; ?>" <?php echo $branchId === (int) $b['id'] ? 'selected' : ''; ?>><?php echo e($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
        <div class="btn-row">
            <?php if ($hasBranches): ?>
                <a class="btn btn-primary" href="<?php echo e(accAppUrl('rooms/book.php')); ?>"><?php echo e(__('rooms.new')); ?></a>
            <?php endif; ?>
            <?php if (accIsAdmin() || accCan('meetings')): ?>
                <a class="btn" href="<?php echo e(accAppUrl('admin/rooms.php')); ?>"><?php echo e(__('rooms.rooms')); ?></a>
                <a class="btn" href="<?php echo e(accAppUrl('admin/auth_mail.php')); ?>"><?php echo e(__('rooms.auth')); ?></a>
            <?php endif; ?>
        </div>
    </header>
    <?php if (!$bookings): ?>
        <p class="note"><?php echo e(__('rooms.empty')); ?></p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th><?php echo e(__('rooms.when')); ?></th><th><?php echo e(__('rooms.subject')); ?></th><th><?php echo e(__('rooms.room')); ?></th><th><?php echo e(__('rooms.branch')); ?></th><th><?php echo e(__('rooms.organizer')); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td><?php echo e(accFormatWhen((string) $b['starts_at'])); ?>–<?php echo e(accFormatTime((string) $b['ends_at'])); ?></td>
                        <td><strong><?php echo e((string) $b['title']); ?></strong><?php if (!empty($b['invite_badge'])): ?> <span class="hq-chip"><?php echo e(__('rooms.badge')); ?></span><?php endif; ?><?php if (!empty($b['teams_enabled'])): ?> <span class="hq-chip"><?php echo hqOnlineMeetingKind($pdo) === 'meet' ? 'Meet' : 'Teams'; ?></span><?php endif; ?></td>
                        <td><?php echo e((string) $b['room_name']); ?></td>
                        <td><?php echo e((string) $b['branch_name']); ?></td>
                        <td><?php echo e((string) $b['creator_name']); ?></td>
                        <td><a class="btn" href="<?php echo e(accAppUrl('rooms/view.php?id=' . (int) $b['id'])); ?>"><?php echo e(__('rooms.open')); ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php accLayoutEnd(); ?>
