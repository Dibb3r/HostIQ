<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require dirname(__DIR__) . '/includes/visit_form.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $gate['token'], (string) ($_POST['g'] ?? ''))) {
        $error = 'Ingresso non valido.';
    } else {
        $result = accOpenWalkIn($pdo, $_POST, $gate, 'walkin');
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
$branchId = (int) $gate['sd_branch_id'];
$token = urlencode((string) $gate['token']);
$isBuilding = function_exists('hqGateIsBuildingTotem') && hqGateIsBuildingTotem($gate);
if ($isBuilding && $branchId <= 0 && function_exists('hqOrSyncBuildingGateBranches')) {
    $pid = (int) ($gate['partner_id'] ?? 0);
    if ($pid > 0) {
        hqOrSyncBuildingGateBranches($pdo, $pid);
        $gate = accGateByToken($pdo, (string) $gate['token']) ?: $gate;
        $GLOBALS['hq_kiosk_gate'] = $gate;
        $branchId = (int) ($gate['sd_branch_id'] ?? 0);
    }
}
$ready = $branchId > 0 && accIsKnownBranch($branchId);
$nextBadge = accRfidNextAvailable($pdo);
$walkCta = $nextBadge
    ? ('Entra e prendi il badge n° ' . (int) $nextBadge['badge_number'])
    : 'Entra (nessun badge disponibile)';

accKioskStart($pdo, $gate, 'Registrazione', false, true);
$playlist = accKioskStageBegin($pdo, 'Registrazione');
?>
        <div class="stage-panel stage-panel-wide">
            <p class="stage-kicker">Registrazione</p>
            <h1 class="stage-title">Registrati</h1>
            <?php if (!$ready): ?>
                <p class="stage-banner is-err"><?php echo $isBuilding
                    ? 'Registrazione senza invito non disponibile sul totem building. Usa il QR ricevuto dall’affittuario.'
                    : 'Questo ingresso non ha una sede. Chiedi in portineria di assegnarla in Ingressi.'; ?></p>
            <?php else: ?>
                <p class="stage-lead"><?php echo e(accBranchName($branchId)); ?> — serve un referente interno. Indica ufficio/sala, magazzino o zona cantiere.</p>
                <?php if ($error): ?><p class="stage-banner is-err" role="alert"><?php echo e($error); ?></p><?php endif; ?>
                <?php
                accRenderVisitForm(
                    accAppUrl('kiosk/walkin.php?g=' . $token),
                    accMeetingRooms($branchId),
                    accZones($pdo, $branchId),
                    $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [],
                    (string) $gate['token'],
                    false,
                    $walkCta,
                    false,
                    false,
                    false,
                    accOffices($pdo, $branchId),
                    accZones($pdo, $branchId, true, false, 'cantiere')
                );
                ?>
            <?php endif; ?>
            <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/menu.php?g=' . $token)); ?>">Indietro</button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
