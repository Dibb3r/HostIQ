<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require dirname(__DIR__) . '/includes/visit_form.php';

$badge = accBadgeByToken($pdo, (string) ($_REQUEST['b'] ?? ''));
if (!$badge) {
    http_response_code(404);
    exit('Badge consulente non riconosciuto.');
}

$host = accBadgeHost($badge);
$error = '';
$branchId = (int) $gate['sd_branch_id'];
$open = accOpenVisitForPerson($pdo, (int) ($badge['person_id'] ?? 0));
$token = urlencode((string) $gate['token']);

if (!$host) {
    accKioskStart($pdo, $gate, 'Consulente', false, true);
    $playlist = accKioskStageBegin($pdo, 'Consulente');
    ?>
        <div class="stage-panel">
            <p class="stage-kicker">Consulente</p>
            <h1 class="stage-title"><?php echo e((string) ($badge['full_name'] ?? 'Consulente')); ?></h1>
            <p class="stage-banner is-err">Questo badge non ha un referente interno. Configuralo in Accoglienza → Badge consulenti, poi riprova.</p>
            <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $token)); ?>">Torna all'ingresso</button>
        </div>
    <?php
    accKioskStageEnd($playlist);
    accKioskEnd($gate);
    exit;
}

$preset = [
    'visitor_name' => (string) ($badge['full_name'] ?? ''),
    'company' => (string) ($badge['company'] ?? ''),
    'visitor_email' => (string) ($badge['email'] ?? ''),
    'visitor_phone' => (string) ($badge['phone'] ?? ''),
    'category' => 'consultant',
    'badge_token' => (string) $badge['token'],
    'host_name' => $host['host_name'],
    'host_email' => $host['host_email'],
    'host_phone' => $host['host_phone'],
    'host_user_id' => $host['host_user_id'] ?? '',
    'host_formazione_id' => $host['host_formazione_id'] ?? '',
];
if ($open) {
    $preset['relocate'] = '1';
    $preset['area'] = (string) $open['area'];
    $preset['place_label'] = (string) $open['place_label'];
    $preset['zone_id'] = (int) ($open['zone_id'] ?? 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_POST['badge_token'] = (string) $badge['token'];
    $_POST['category'] = 'consultant';
    $_POST['visitor_name'] = (string) ($badge['full_name'] ?? '');
    $_POST['host_name'] = $host['host_name'];
    $_POST['host_email'] = $host['host_email'];
    $_POST['host_phone'] = $host['host_phone'];
    $_POST['host_user_id'] = $host['host_user_id'] ?? '';
    $_POST['host_formazione_id'] = $host['host_formazione_id'] ?? '';
    if ($open) {
        $_POST['relocate'] = '1';
    }
    $result = accOpenWalkIn($pdo, $_POST, $gate, 'walkin');
    if (!empty($result['ok'])) {
        header('Location: ' . accAppUrl('kiosk/index.php?g=' . $token));
        exit;
    }
    $error = (string) ($result['error'] ?? 'Ingresso non registrato.');
}

accKioskStart($pdo, $gate, 'Consulente', false, true);
$playlist = accKioskStageBegin($pdo, 'Consulente');
?>
        <div class="stage-panel stage-panel-wide">
            <p class="stage-kicker">Consulente</p>
            <h1 class="stage-title"><?php echo e((string) ($badge['full_name'] ?? 'Consulente')); ?></h1>
            <p class="stage-lead">
                <?php echo $open
                    ? 'Sei già in sede. Aggiorna solo dove ti trovi.'
                    : 'Badge permanente. Indica solo dove ti trovi oggi: il referente è già impostato sul badge.'; ?>
            </p>
            <?php if ($error): ?><p class="stage-banner is-err" role="alert"><?php echo e($error); ?></p><?php endif; ?>
            <?php
            accRenderVisitForm(
                accAppUrl('kiosk/consulente.php?g=' . $token . '&b=' . urlencode((string) $badge['token'])),
                accMeetingRooms($branchId),
                accZones($pdo, $branchId),
                $preset,
                (string) $gate['token'],
                false,
                $open ? 'Aggiorna dove mi trovo' : 'Registra ingresso',
                true,
                true,
                true,
                accOffices($pdo, $branchId)
            );
            ?>
            <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $token)); ?>">Annulla</button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
