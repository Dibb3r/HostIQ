<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$visit = accVisitById($pdo, $id);
if (!$visit || ($visit['status'] ?? '') !== 'in') {
    accFlash('Questa presenza non è aperta.', 'err');
    accRedirect('index.php');
}

$isConsultant = ($visit['category'] ?? '') === 'consultant';
$badgeHost = null;
$badgeRow = null;
if ($isConsultant && !empty($visit['badge_id'])) {
    $badgeRow = accGetConsultantBadge($pdo, (int) $visit['badge_id']);
    $badgeHost = $badgeRow ? accBadgeHost($badgeRow) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!accVerifyCsrf($_POST['csrf'] ?? null)) {
        accFlash('Richiesta non valida.', 'err');
        accRedirect('move.php?id=' . $id);
    }
    $_POST['visitor_name'] = $visit['visitor_name'];
    $_POST['relocate'] = '1';
    $_POST['category'] = $visit['category'];
    if ($isConsultant && $badgeHost) {
        $_POST['host_name'] = $badgeHost['host_name'];
        $_POST['host_email'] = $badgeHost['host_email'];
        $_POST['host_phone'] = $badgeHost['host_phone'];
        $_POST['host_user_id'] = $badgeHost['host_user_id'] ?? '';
        $_POST['host_formazione_id'] = $badgeHost['host_formazione_id'] ?? '';
        if (!empty($badgeRow['token'])) {
            $_POST['badge_token'] = (string) $badgeRow['token'];
        }
    }
    $result = accOpenWalkIn($pdo, $_POST, null, (string) $visit['source']);
    accFlash(!empty($result['ok']) ? 'Posizione aggiornata.' : (string) ($result['error'] ?? 'Errore'), !empty($result['ok']) ? 'ok' : 'err');
    accRedirect('index.php');
}

$branchId = (int) ($visit['sd_branch_id'] ?? 0);
$hostPreset = $badgeHost ?: [
    'host_name' => $visit['host_name'],
    'host_email' => $visit['host_email'],
    'host_phone' => $visit['host_phone'],
    'host_user_id' => $visit['host_user_id'],
    'host_formazione_id' => $visit['host_formazione_id'],
];
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/visit_form.php';
accLayoutStart('Aggiorna posizione', 'index.php');
?>
<?php $siteLexMove = function_exists('hqSiteLexiconForVisit') ? hqSiteLexiconForVisit($pdo, $visit) : hqSiteLexicon('office'); ?>
<p class="lead"><?php echo e((string) $visit['visitor_name']); ?> è <?php echo e($siteLexMove['in_place']); ?>.
    <?php echo $isConsultant
        ? ' Aggiorna solo il luogo: il referente è fisso sul badge consulente.'
        : ' Aggiorna referente e luogo: la scheda emergenza usa questi dati.'; ?>
</p>
<?php
accRenderVisitForm(
    accAppUrl('move.php?id=' . $id),
    accMeetingRooms($branchId),
    accZones($pdo, $branchId),
    [
        'visitor_name' => $visit['visitor_name'],
        'company' => $visit['company'],
        'visitor_email' => $visit['visitor_email'],
        'visitor_phone' => $visit['visitor_phone'],
        'category' => $visit['category'],
        'host_name' => $hostPreset['host_name'] ?? '',
        'host_email' => $hostPreset['host_email'] ?? '',
        'host_phone' => $hostPreset['host_phone'] ?? '',
        'host_user_id' => $hostPreset['host_user_id'] ?? '',
        'host_formazione_id' => $hostPreset['host_formazione_id'] ?? '',
        'area' => $visit['area'],
        'place_label' => $visit['place_label'],
        'zone_id' => $visit['zone_id'] ?? 0,
        'place_ref' => accOfficePlaceRefFromVisit($visit),
        'relocate' => '1',
        'badge_token' => $badgeRow['token'] ?? '',
    ],
    '',
    true,
    'Salva la nuova posizione',
    true,
    $isConsultant,
    $isConsultant,
    accOffices($pdo, $branchId),
    accZones($pdo, $branchId, true, false, 'cantiere')
);
accLayoutEnd();
