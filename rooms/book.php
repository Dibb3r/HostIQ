<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
$user = accUser();
if (!$user) {
    accRedirect('login.php');
}
if (!accIsAdmin() && !accCan('meetings')) {
    http_response_code(403);
    exit(__('rooms.need_meetings'));
}

hqEnsureRoomsSchema($pdo);
$rooms = hqRooms($pdo, 0, true);
$branchId = accWorkingBranchId();
$companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
$internalPicker = hqMeetingInternalPicker($pdo, $companyId, $user);
$mailNotice = hqRoomsMailNotice($pdo);
$onlineKind = hqOnlineMeetingKind($pdo);
$onlineLabel = $onlineKind === 'meet' ? __('rooms.meet_add') : __('rooms.teams_add');
$onlineHelp = $onlineKind === 'meet' ? __('rooms.meet_help') : __('rooms.teams_help');

$defaultWhen = hqBookingDefaultWhen();
$form = [
    'room_id' => 0,
    'title' => '',
    'starts_at' => $defaultWhen['starts_at'],
    'ends_at' => $defaultWhen['ends_at'],
    'notes' => '',
    'external_emails' => '',
    'attendee_keys' => [],
    'invite_badge' => 1,
    'teams_enabled' => 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $keys = $_POST['attendee_keys'] ?? [];
    if (!is_array($keys)) {
        $keys = [];
    }
    $when = hqBookingWhenFromPost($_POST);
    $form = [
        'room_id' => (int) ($_POST['room_id'] ?? 0),
        'title' => trim((string) ($_POST['title'] ?? '')),
        'starts_at' => $when['starts_at'],
        'ends_at' => $when['ends_at'],
        'notes' => trim((string) ($_POST['notes'] ?? '')),
        'external_emails' => trim((string) ($_POST['external_emails'] ?? '')),
        'attendee_keys' => array_map('strval', $keys),
        'invite_badge' => !empty($_POST['invite_badge']) ? 1 : 0,
        'teams_enabled' => ($onlineKind !== '' && !empty($_POST['teams_enabled'])) ? 1 : 0,
    ];
    $attendees = hqParseBookingAttendeesFromPost($pdo, $_POST, $companyId, $user);
    $result = hqCreateBooking($pdo, [
        'room_id' => $form['room_id'],
        'title' => $form['title'],
        'starts_at' => $form['starts_at'],
        'ends_at' => $form['ends_at'],
        'notes' => $form['notes'],
        'invite_badge' => !empty($form['invite_badge']),
        'teams_enabled' => !empty($form['teams_enabled']),
    ], $attendees, (int) $user['id']);
    if ($result['ok']) {
        [$flash, $kind] = hqBookingCreatedFlash($result);
        accFlash($flash, $kind);
        accRedirect('rooms/view.php?id=' . (int) $result['id']);
    }
    accFlash((string) ($result['error'] ?? __('rooms.error')), 'err');
}

$selectedKeys = array_fill_keys($form['attendee_keys'], true);
$whenUi = hqBookingSplitWhen((string) $form['starts_at'], (string) $form['ends_at']);
$timeSlots = hqBookingTimeSlots();
$endOptions = hqBookingEndOptions($whenUi['start_time']);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart(__('rooms.book_title'), 'rooms/book.php');
?>
<?php if ($mailNotice): ?>
    <p class="<?php echo e($mailNotice['kind']); ?>"><?php echo $mailNotice['html']; ?></p>
<?php endif; ?>
<section class="hq-panel hq-compact">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2><?php echo e(__('rooms.book_heading')); ?></h2>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('rooms/index.php')); ?>"><?php echo e(__('rooms.agenda')); ?></a>
    </header>

    <?php if (!$rooms): ?>
        <p class="banner is-err"><?php echo e(__('rooms.no_rooms')); ?> <a href="<?php echo e(accAppUrl('admin/rooms.php')); ?>"><?php echo e(__('rooms.configure_rooms')); ?></a></p>
    <?php else: ?>
    <form class="stack hq-book-form" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <div class="hq-form-grid">
            <label>
                <span class="hq-label"><?php echo e(__('rooms.subject')); ?><?php echo hqFieldHelp(__('rooms.title_help')); ?></span>
                <input name="title" required maxlength="255" value="<?php echo e($form['title']); ?>" placeholder="<?php echo e(__('rooms.title_ph')); ?>">
            </label>
            <label>
                <span class="hq-label"><?php echo e(__('rooms.room')); ?><?php echo hqFieldHelp(__('rooms.room_help')); ?></span>
                <select name="room_id" required>
                    <option value="">—</option>
                    <?php foreach ($rooms as $r): ?>
                        <option value="<?php echo (int) $r['id']; ?>" <?php echo ((int) $form['room_id'] === (int) $r['id'] || ((int) $form['room_id'] === 0 && $branchId === (int) $r['branch_id'])) ? 'selected' : ''; ?>>
                            <?php echo e((string) $r['branch_name'] . ' — ' . (string) $r['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="hq-when-grid">
            <label>
                <span class="hq-label"><?php echo e(__('rooms.date')); ?><?php echo hqFieldHelp(__('rooms.date_help')); ?></span>
                <input name="book_date" id="book-date" type="date" required value="<?php echo e($whenUi['date']); ?>">
            </label>
            <label>
                <span class="hq-label"><?php echo e(__('rooms.start')); ?><?php echo hqFieldHelp(__('rooms.start_help')); ?></span>
                <select name="start_time" id="book-start" required>
                    <?php foreach ($timeSlots as $slot): ?>
                        <option value="<?php echo e($slot); ?>" <?php echo $whenUi['start_time'] === $slot ? 'selected' : ''; ?>><?php echo e($slot); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span class="hq-label"><?php echo e(__('rooms.end')); ?><?php echo hqFieldHelp(__('rooms.end_help')); ?></span>
                <select name="end_time" id="book-end" required>
                    <?php foreach ($endOptions as $opt): ?>
                        <option value="<?php echo e($opt['value']); ?>" <?php echo $whenUi['end_time'] === $opt['value'] ? 'selected' : ''; ?>><?php echo e($opt['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <fieldset class="stack">
            <legend><span class="hq-label"><?php echo e(__('rooms.internal')); ?><?php echo hqFieldHelp(__('rooms.internal_help')); ?></span></legend>
            <?php if (!$internalPicker): ?>
                <p class="hint"><?php echo e(__('rooms.no_colleagues')); ?></p>
            <?php else: ?>
                <input type="search" id="rooms-attendee-search" class="hq-people-search" placeholder="<?php echo e(__('rooms.search_people')); ?>" autocomplete="off">
                <div id="rooms-attendee-list" class="hq-people-box">
                    <?php foreach ($internalPicker as $row): ?>
                        <label class="hq-people-row" data-search="<?php echo e($row['search']); ?>">
                            <input type="checkbox" name="attendee_keys[]" value="<?php echo e($row['key']); ?>"
                                <?php echo isset($selectedKeys[$row['key']]) ? 'checked' : ''; ?>>
                            <span>
                                <?php echo e($row['full_name']); ?>
                                <span class="hq-muted"><?php echo e($row['email']); ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <p id="rooms-attendee-empty" class="hq-muted" hidden><?php echo e(__('rooms.no_match')); ?></p>
                </div>
            <?php endif; ?>
        </fieldset>

        <div class="hq-form-grid">
            <label>
                <span class="hq-label"><?php echo e(__('rooms.external')); ?><?php echo hqFieldHelp(__('rooms.external_help')); ?></span>
                <textarea name="external_emails" rows="2" placeholder="<?php echo e(__('rooms.external_ph')); ?>"><?php echo e($form['external_emails']); ?></textarea>
            </label>
            <label>
                <span class="hq-label"><?php echo e(__('rooms.notes')); ?><?php echo hqFieldHelp(__('rooms.notes_help')); ?></span>
                <textarea name="notes" rows="2" maxlength="2000" placeholder="<?php echo e(__('common.optional')); ?>"><?php echo e($form['notes']); ?></textarea>
            </label>
        </div>
        <div class="hq-book-flags">
            <label class="choice">
                <input type="checkbox" name="invite_badge" value="1" <?php echo !empty($form['invite_badge']) ? 'checked' : ''; ?>>
                <span><?php echo e(__('rooms.invite_qr')); ?><?php echo hqFieldHelp(__('rooms.invite_qr_help')); ?></span>
            </label>
            <?php if ($onlineKind !== ''): ?>
            <label class="choice">
                <input type="checkbox" name="teams_enabled" value="1" <?php echo !empty($form['teams_enabled']) ? 'checked' : ''; ?>>
                <span><?php echo e($onlineLabel); ?><?php echo hqFieldHelp($onlineHelp); ?></span>
            </label>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit"><?php echo e(__('rooms.book_invite')); ?></button>
        </div>
    </form>
    <?php endif; ?>
</section>
<script src="<?php echo e(accAppUrl('js/rooms-book-time.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/rooms-book-time.js')); ?>"></script>
<script>
(function () {
    var search = document.getElementById('rooms-attendee-search');
    var list = document.getElementById('rooms-attendee-list');
    var empty = document.getElementById('rooms-attendee-empty');
    if (!search || !list) return;
    search.addEventListener('input', function () {
        var q = (search.value || '').toLowerCase().trim();
        var shown = 0;
        list.querySelectorAll('.hq-people-row').forEach(function (row) {
            var blob = (row.getAttribute('data-search') || '');
            var ok = q === '' || blob.indexOf(q) !== -1;
            row.hidden = !ok;
            if (ok) shown++;
        });
        if (empty) empty.hidden = shown > 0;
    });
})();
</script>
<?php accLayoutEnd(); ?>
