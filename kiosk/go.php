<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/layout.php';
accKioskHeaders();

$gateToken = (string) ($_GET['g'] ?? '');
$gate = $gateToken !== '' ? accGateByToken($pdo, $gateToken) : null;
$visitToken = strtolower(trim((string) ($_GET['t'] ?? '')));
$badgeToken = strtolower(trim((string) ($_GET['b'] ?? '')));
$inviteCode = accNormalizeInviteCode((string) ($_GET['c'] ?? ''));

if ($inviteCode !== '' && $visitToken === '') {
    $byCode = accVisitByInviteCode($pdo, $inviteCode);
    if ($byCode) {
        $visitToken = strtolower((string) $byCode['token']);
    }
}

if (!$gate) {
    if ($visitToken !== '') {
        header('Location: ' . accAppUrl('pass.php?t=' . urlencode($visitToken)));
        exit;
    }
    http_response_code(404);
    exit('Mostra questo QR al totem dell\'ingresso.');
}

$g = urlencode((string) $gate['token']);
if ($badgeToken !== '') {
    $badge = accBadgeByToken($pdo, $badgeToken);
    $open = $badge ? accOpenVisitForPerson($pdo, (int) ($badge['person_id'] ?? 0)) : null;
    if ($open && (($_GET['mode'] ?? '') === 'out')) {
        header('Location: ' . accAppUrl('kiosk/out.php?g=' . $g . '&t=' . urlencode((string) $open['token'])));
        exit;
    }
    header('Location: ' . accAppUrl('kiosk/consulente.php?g=' . $g . '&b=' . urlencode($badgeToken)));
    exit;
}
$visit = accVisitByToken($pdo, $visitToken);
if (!$visit) {
    http_response_code(404);
    accKioskStart($pdo, $gate, 'QR non riconosciuto', false, true);
    $playlist = accKioskStageBegin($pdo, 'QR non riconosciuto');
    echo '<div class="stage-panel">';
    echo '<p class="stage-kicker">Check-in</p>';
    echo '<h1 class="stage-title">Codice non riconosciuto</h1>';
    echo '<p class="stage-lead">Verifica il QR o il codice invito, oppure registrati senza invito.</p>';
    echo '<button type="button" class="welcome-cta welcome-cta-in stage-cta-single" data-kiosk-nav="' . e(accAppUrl('kiosk/index.php?g=' . $g)) . '">'
        . accIcon('in') . '<span>Torna all\'ingresso</span></button>';
    echo '</div>';
    accKioskStageEnd($playlist);
    accKioskEnd($gate);
    exit;
}
if (($visit['status'] ?? '') === 'in') {
    header('Location: ' . accAppUrl('kiosk/out.php?g=' . $g . '&t=' . urlencode($visitToken)));
    exit;
}
header('Location: ' . accAppUrl('kiosk/invito.php?g=' . $g . '&t=' . urlencode($visitToken)));
exit;
