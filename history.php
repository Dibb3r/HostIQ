<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$from = (string) ($_GET['from'] ?? (new DateTimeImmutable('-7 days', accTimezone()))->format('Y-m-d'));
$to = (string) ($_GET['to'] ?? (new DateTimeImmutable('today', accTimezone()))->format('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = (new DateTimeImmutable('-7 days', accTimezone()))->format('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = (new DateTimeImmutable('today', accTimezone()))->format('Y-m-d');
}
$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$canPrivacy = accIsAdmin() || (function_exists('accIsCompanyAdmin') && accIsCompanyAdmin());

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canPrivacy && accVerifyCsrf($_POST['csrf'] ?? null)) {
    if ((string) ($_POST['action'] ?? '') === 'anonymize_visit') {
        $vid = (int) ($_POST['visit_id'] ?? 0);
        $res = accAnonymizeVisit($pdo, $vid);
        if (!empty($res['ok'])) {
            if (function_exists('accAudit')) {
                accAudit($pdo, 'visit.anonymize', 'visit', $vid, []);
            }
            accFlash(__('history.anon_ok'));
        } else {
            accFlash((string) ($res['error'] ?? __('history.anon_fail')), 'err');
        }
        $qs = http_build_query(['from' => $from, 'to' => $to, 'q' => $q, 'status' => $status]);
        accRedirect('history.php' . ($qs !== '' ? '?' . $qs : ''));
    }
}

$until = (new DateTimeImmutable($to, accTimezone()))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
$rows = accHistory($pdo, $from . ' 00:00:00', $until, $q, $status);

require __DIR__ . '/includes/layout.php';
accLayoutStart(__('history.title'), 'history.php');
?>
<form class="filters" method="get">
    <label><?php echo e(__('history.from')); ?> <input type="date" name="from" value="<?php echo e($from); ?>"></label>
    <label><?php echo e(__('history.to')); ?> <input type="date" name="to" value="<?php echo e($to); ?>"></label>
    <label><?php echo e(__('history.status')); ?>
        <select name="status">
            <option value=""><?php echo e(__('history.all')); ?></option>
            <?php foreach (['expected' => __('history.expected'), 'in' => __('history.in'), 'out' => __('history.out'), 'cancelled' => __('history.cancelled')] as $key => $label): ?>
                <option value="<?php echo e($key); ?>" <?php echo $status === $key ? 'selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label><?php echo e(__('common.search')); ?> <input name="q" value="<?php echo e($q); ?>"></label>
    <button class="btn btn-primary" type="submit"><?php echo e(__('history.filter')); ?></button>
</form>
<div class="table-wrap">
<table>
    <thead><tr><th><?php echo e(__('history.col_person')); ?></th><th><?php echo e(__('history.col_type')); ?></th><th><?php echo e(__('history.col_where')); ?></th><th><?php echo e(__('history.col_host')); ?></th><th><?php echo e(__('history.col_in')); ?></th><th><?php echo e(__('history.col_out')); ?></th><th><?php echo e(__('history.col_status')); ?></th><?php if ($canPrivacy): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><strong><?php echo e((string) $row['visitor_name']); ?></strong><br><?php echo e((string) $row['company']); ?>
                <?php if (!empty($row['privacy_ack_at'])): ?>
                    <div class="hq-muted"><?php echo e(__('history.privacy', ['when' => accFormatWhen((string) $row['privacy_ack_at'])])); ?></div>
                <?php endif; ?>
            </td>
            <td><?php echo e(accCategoryLabel((string) $row['category'])); ?><br><?php echo e((string) $row['badge_code']); ?></td>
            <td><?php echo e(accAreaLabel((string) $row['area'])); ?><br><?php echo e((string) $row['place_label']); ?></td>
            <td><?php echo e((string) $row['host_name']); ?></td>
            <td><?php echo e(accFormatWhen((string) $row['checked_in_at'])); ?></td>
            <td><?php echo e(accFormatWhen((string) $row['checked_out_at'])); ?></td>
            <td><?php echo e(accStatusLabel((string) $row['status'])); ?>
                <?php if (!empty($row['anonymized_at'])): ?><div class="hq-muted"><?php echo e(__('history.anonymized')); ?></div><?php endif; ?>
            </td>
            <?php if ($canPrivacy): ?>
                <td>
                    <?php if (($row['status'] ?? '') !== 'in' && empty($row['anonymized_at'])): ?>
                        <form method="post" onsubmit="return confirm(<?php echo json_encode(__('history.confirm_anonymize'), JSON_UNESCAPED_UNICODE); ?>);">
                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                            <input type="hidden" name="action" value="anonymize_visit">
                            <input type="hidden" name="visit_id" value="<?php echo (int) $row['id']; ?>">
                            <button class="btn" type="submit"><?php echo e(__('history.anonymize')); ?></button>
                        </form>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
        <tr><td colspan="<?php echo $canPrivacy ? '8' : '7'; ?>"><?php echo e(__('history.empty')); ?></td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
<?php accLayoutEnd(); ?>
