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
            accFlash('Visita anonimizzata.');
        } else {
            accFlash((string) ($res['error'] ?? 'Anonimizzazione non riuscita.'), 'err');
        }
        $qs = http_build_query(['from' => $from, 'to' => $to, 'q' => $q, 'status' => $status]);
        accRedirect('history.php' . ($qs !== '' ? '?' . $qs : ''));
    }
}

$until = (new DateTimeImmutable($to, accTimezone()))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
$rows = accHistory($pdo, $from . ' 00:00:00', $until, $q, $status);

require __DIR__ . '/includes/layout.php';
accLayoutStart('Storico accessi', 'history.php');
?>
<form class="filters" method="get">
    <label>Dal <input type="date" name="from" value="<?php echo e($from); ?>"></label>
    <label>Al <input type="date" name="to" value="<?php echo e($to); ?>"></label>
    <label>Stato
        <select name="status">
            <option value="">Tutti</option>
            <?php foreach (['expected' => 'Attesi', 'in' => 'In sede', 'out' => 'Usciti', 'cancelled' => 'Annullati'] as $key => $label): ?>
                <option value="<?php echo e($key); ?>" <?php echo $status === $key ? 'selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Cerca <input name="q" value="<?php echo e($q); ?>"></label>
    <button class="btn btn-primary" type="submit">Filtra</button>
</form>
<div class="table-wrap">
<table>
    <thead><tr><th>Persona</th><th>Tipo</th><th>Dove</th><th>Referente</th><th>Entrata</th><th>Uscita</th><th>Stato</th><?php if ($canPrivacy): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><strong><?php echo e((string) $row['visitor_name']); ?></strong><br><?php echo e((string) $row['company']); ?>
                <?php if (!empty($row['privacy_ack_at'])): ?>
                    <div class="hq-muted">Privacy: <?php echo e(accFormatWhen((string) $row['privacy_ack_at'])); ?></div>
                <?php endif; ?>
            </td>
            <td><?php echo e(accCategoryLabel((string) $row['category'])); ?><br><?php echo e((string) $row['badge_code']); ?></td>
            <td><?php echo e(accAreaLabel((string) $row['area'])); ?><br><?php echo e((string) $row['place_label']); ?></td>
            <td><?php echo e((string) $row['host_name']); ?></td>
            <td><?php echo e(accFormatWhen((string) $row['checked_in_at'])); ?></td>
            <td><?php echo e(accFormatWhen((string) $row['checked_out_at'])); ?></td>
            <td><?php echo e(accStatusLabel((string) $row['status'])); ?>
                <?php if (!empty($row['anonymized_at'])): ?><div class="hq-muted">Anonimizzata</div><?php endif; ?>
            </td>
            <?php if ($canPrivacy): ?>
                <td>
                    <?php if (($row['status'] ?? '') !== 'in' && empty($row['anonymized_at'])): ?>
                        <form method="post" onsubmit="return confirm('Anonimizzare i dati personali di questa visita?');">
                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                            <input type="hidden" name="action" value="anonymize_visit">
                            <input type="hidden" name="visit_id" value="<?php echo (int) $row['id']; ?>">
                            <button class="btn" type="submit">Anonimizza</button>
                        </form>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
        <tr><td colspan="<?php echo $canPrivacy ? '8' : '7'; ?>">Nessun accesso in questo periodo.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
<?php accLayoutEnd(); ?>
