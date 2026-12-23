<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require dirname(__DIR__) . '/includes/visit_form.php';

$isBuilding = function_exists('hqGateIsBuildingTotem') && hqGateIsBuildingTotem($gate);
$partnerId = (int) ($gate['partner_id'] ?? 0);

if ($isBuilding && $partnerId > 0 && function_exists('hqOrSyncBuildingGateBranches')) {
    hqOrSyncBuildingGateBranches($pdo, $partnerId);
    $gate = accGateByToken($pdo, (string) $gate['token']) ?: $gate;
    $GLOBALS['hq_kiosk_gate'] = $gate;
}

$branchId = (int) ($gate['sd_branch_id'] ?? 0);
if ($branchId <= 0 && $isBuilding && $partnerId > 0 && function_exists('hqOrFirstAssignedBranchId')) {
    $branchId = hqOrFirstAssignedBranchId($pdo, $partnerId);
}

$liveEvent = function_exists('hqEventLiveForGate') ? hqEventLiveForGate($pdo, $gate) : null;

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isBuilding && !$liveEvent) {
    if (!hash_equals((string) $gate['token'], (string) ($_POST['g'] ?? ''))) {
        $error = 'Ingresso non valido.';
    } else {
        $post = $_POST;
        if ($branchId > 0 && empty($post['sd_branch_id'])) {
            $post['sd_branch_id'] = $branchId;
        }
        if (function_exists('accFillKioskHostContacts')) {
            $post = accFillKioskHostContacts($post, $branchId);
        }
        $result = accOpenWalkIn($pdo, $post, $gate, 'walkin');
        if (!empty($result['ok']) && !empty($result['visit'])) {
            header('Location: ' . accAppUrl(
                'kiosk/taken.php?g=' . urlencode((string) $gate['token'])
                . '&t=' . urlencode((string) $result['visit']['token'])
            ));
            exit;
        }
        $error = (string) ($result['error'] ?? 'Registrazione non riuscita.');
        if (!empty($result['visit']['token'])) {
            $error .= ' Puoi aggiornare la posizione dalla reception.';
        }
    }
}

$token = urlencode((string) $gate['token']);
$ready = $branchId > 0 && accIsKnownBranch($branchId);
$rfidCompany = function_exists('hqCompanyIdFromBranchId') ? hqCompanyIdFromBranchId($pdo, $branchId) : 0;
$nextBadge = accRfidNextAvailable($pdo, $rfidCompany, (int) ($gate['id'] ?? 0), $branchId);
$walkCta = $nextBadge
    ? ('Entra e prendi il badge n° ' . (int) $nextBadge['badge_number'])
    : 'Entra (nessun badge disponibile)';

$rooms = ($isBuilding && $partnerId > 0 && function_exists('hqOrBuildingMeetingRooms'))
    ? hqOrBuildingMeetingRooms($pdo, $partnerId)
    : accMeetingRooms($branchId);
$offices = ($isBuilding && $partnerId > 0 && function_exists('hqOrBuildingOffices'))
    ? hqOrBuildingOffices($pdo, $partnerId)
    : accOffices($pdo, $branchId);
$warehouses = accZones($pdo, $branchId);
$cantieri = accZones($pdo, $branchId, true, false, 'cantiere');

accKioskStart($pdo, $gate, 'Registrazione', false, true);
$playlist = accKioskStageBegin($pdo, 'Registrazione', $gate);
?>
        <div class="stage-panel stage-panel-wide">
            <p class="stage-kicker">Registrazione</p>
            <h1 class="stage-title">Registrati</h1>
            <?php if ($isBuilding): ?>
                <p class="stage-banner is-err">Sul totem building non c’è registrazione senza invito. Chiedi in reception: chiamano l’affittuario.</p>
            <?php elseif ($liveEvent): ?>
                <p class="stage-banner is-err">Durante l’evento «<?php echo e((string) ($liveEvent['name'] ?? '')); ?>» l’ingresso è solo con invito (QR o codice).</p>
            <?php elseif (!$ready): ?>
                <p class="stage-banner is-err">Questo ingresso non ha una sede. Chiedi in portineria di assegnarla in Ingressi.</p>
            <?php else: ?>
                <?php
                $walkCompanyName = '';
                if ($rfidCompany > 0 && function_exists('hqCompanyById')) {
                    $walkCo = hqCompanyById($pdo, $rfidCompany);
                    $walkCompanyName = trim((string) ($walkCo['name'] ?? ''));
                }
                if ($walkCompanyName === '') {
                    $walkCompanyName = accCompany($pdo);
                }
                $walkLogo = function_exists('accCompanyLogoUrl') ? accCompanyLogoUrl($pdo, $rfidCompany > 0 ? $rfidCompany : null) : '';
                ?>
                <div class="stage-company">
                    <?php if ($walkLogo !== ''): ?>
                        <img class="stage-company-logo" src="<?php echo e($walkLogo); ?>" alt="">
                    <?php endif; ?>
                    <strong><?php echo e($walkCompanyName); ?></strong>
                </div>
                <p class="stage-lead">Procedi con la compilazione dei seguenti campi.</p>
                <?php if ($error): ?><p class="stage-banner is-err" role="alert"><?php echo e($error); ?></p><?php endif; ?>
                <?php
                accRenderVisitForm(
                    accAppUrl('kiosk/walkin.php?g=' . $token),
                    $rooms,
                    $warehouses,
                    $_SERVER['REQUEST_METHOD'] === 'POST'
                        ? (function_exists('accFillKioskHostContacts') ? accFillKioskHostContacts($_POST, $branchId) : $_POST)
                        : [],
                    (string) $gate['token'],
                    false,
                    $walkCta,
                    false,
                    false,
                    false,
                    $offices,
                    $cantieri
                );
                ?>
            <?php endif; ?>
            <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/menu.php?g=' . $token)); ?>">Indietro</button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
