<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/layout.php';
accKioskHeaders();

$gateToken = (string) ($_GET['g'] ?? '');
$gate = $gateToken !== '' ? accGateByToken($pdo, $gateToken) : null;
if ($gate) {
    $GLOBALS['hq_kiosk_gate'] = $gate;
}
$visitToken = strtolower(trim((string) ($_GET['t'] ?? '')));
$badgeToken = strtolower(trim((string) ($_GET['b'] ?? '')));
$inviteCode = accNormalizeInviteCode((string) ($_GET['c'] ?? ''));
$rfidCode = accRfidNormalizeCode((string) ($_GET['r'] ?? ''));
$mode = (string) ($_GET['mode'] ?? 'in');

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
    exit(__('kiosk.show_qr'));
}

$g = urlencode((string) $gate['token']);

/**
 * Schermata errore kiosk riusabile.
 */
$kioskFail = static function (PDO $pdo, array $gate, string $g, string $title, string $lead) use ($mode): void {
    http_response_code(404);
    accKioskStart($pdo, $gate, $title, false, true);
    $playlist = accKioskStageBegin($pdo, $title);
    echo '<div class="stage-panel">';
    echo '<p class="stage-kicker">' . e(__('kiosk.checkin_title')) . '</p>';
    echo '<h1 class="stage-title">' . e($title) . '</h1>';
    echo '<p class="stage-lead">' . e($lead) . '</p>';
    $back = $mode === 'out'
        ? accAppUrl('kiosk/index.php?g=' . $g)
        : accAppUrl('kiosk/scan.php?g=' . $g);
    echo '<button type="button" class="welcome-cta welcome-cta-in stage-cta-single" data-kiosk-nav="' . e($back) . '">'
        . accIcon('in') . '<span>' . e(__('kiosk.retry')) . '</span></button>';
    echo '</div>';
    accKioskStageEnd($playlist);
    accKioskEnd($gate);
};

// Badge RFID fisico (dipendente / fornitore / consulente / ospite in uso)
if ($rfidCode !== '' && $badgeToken === '' && $visitToken === '') {
    $rfid = accRfidBadgeByCode($pdo, $rfidCode);
    if (!$rfid) {
        $kioskFail($pdo, $gate, $g, __('kiosk.badge_unknown'), __('kiosk.badge_unknown_lead'));
        exit;
    }
    if (($rfid['status'] ?? '') === 'retired') {
        $kioskFail($pdo, $gate, $g, __('kiosk.badge_retired'), __('kiosk.badge_retired_lead'));
        exit;
    }

    $kind = (string) ($rfid['holder_kind'] ?? 'pool');
    if ($kind === 'employee') {
        $kioskFail(
            $pdo,
            $gate,
            $g,
            __('kiosk.badge_employee'),
            __('kiosk.badge_employee_lead')
        );
        exit;
    }
    if ($kind === 'pool') {
        $visitId = (int) ($rfid['visit_id'] ?? 0);
        if (($rfid['status'] ?? '') === 'in_use' && $visitId > 0) {
            $visit = accVisitById($pdo, $visitId);
            if ($visit && ($visit['status'] ?? '') === 'in') {
                if (!accRfidGuestVisitAllowsGate($visit, $gate)) {
                    $kioskFail($pdo, $gate, $g, __('kiosk.gate_denied'), __('kiosk.gate_denied_guest'));
                    exit;
                }
                if (function_exists('hqKioskApplyVisitLocale')) {
                    hqKioskApplyVisitLocale($pdo, $visit);
                }
                header('Location: ' . accAppUrl('kiosk/out.php?g=' . $g . '&t=' . urlencode((string) $visit['token'])));
                exit;
            }
        }
        $kioskFail(
            $pdo,
            $gate,
            $g,
            __('kiosk.pool_free'),
            __('kiosk.pool_free_lead')
        );
        exit;
    }

    $ensured = accRfidEnsureDigital($pdo, (int) $rfid['id']);
    if (empty($ensured['ok']) || empty($ensured['badge']['token'])) {
        $kioskFail(
            $pdo,
            $gate,
            $g,
            __('kiosk.badge_unavailable'),
            (string) ($ensured['error'] ?? __('kiosk.badge_unavailable_lead'))
        );
        exit;
    }
    if (!accRfidBadgeAllowsGate($pdo, $rfid, $gate)) {
        $kioskFail($pdo, $gate, $g, __('kiosk.gate_denied'), __('kiosk.gate_denied_badge'));
        exit;
    }
    $badgeToken = strtolower((string) $ensured['badge']['token']);
}

if ($badgeToken !== '') {
    $badge = accBadgeByToken($pdo, $badgeToken);
    if (!$badge) {
        $st = $pdo->prepare(
            "SELECT b.*, p.full_name, p.company, p.email, p.phone
             FROM badges b
             LEFT JOIN people p ON p.id = b.person_id
             WHERE b.token = ? AND b.status = 'issued'
             LIMIT 1"
        );
        $st->execute([$badgeToken]);
        $badge = $st->fetch() ?: null;
    }
    if ($badge && function_exists('hqKioskApplyBadgeLocale')) {
        hqKioskApplyBadgeLocale($pdo, $badge);
    }
    $open = $badge ? accOpenVisitForPerson($pdo, (int) ($badge['person_id'] ?? 0)) : null;
    if ($open && $mode === 'out') {
        if (function_exists('hqKioskApplyVisitLocale')) {
            hqKioskApplyVisitLocale($pdo, $open);
        }
        header('Location: ' . accAppUrl('kiosk/out.php?g=' . $g . '&t=' . urlencode((string) $open['token'])));
        exit;
    }
    if (!$badge) {
        $kioskFail($pdo, $gate, $g, __('kiosk.badge_unknown'), __('kiosk.digital_invalid'));
        exit;
    }
    $stEmp = $pdo->prepare(
        "SELECT holder_kind FROM rfid_badges WHERE digital_badge_id = ? LIMIT 1"
    );
    $stEmp->execute([(int) $badge['id']]);
    if ((string) ($stEmp->fetchColumn() ?: '') === 'employee'
        || (string) ($badge['person_category'] ?? '') === 'employee') {
        $kioskFail(
            $pdo,
            $gate,
            $g,
            __('kiosk.badge_employee'),
            __('kiosk.badge_employee_lead')
        );
        exit;
    }
    $rfidDigital = accRfidByDigitalBadgeId($pdo, (int) $badge['id']);
    if ($rfidDigital && !accRfidBadgeAllowsGate($pdo, $rfidDigital, $gate)) {
        $kioskFail($pdo, $gate, $g, __('kiosk.gate_denied'), __('kiosk.gate_denied_badge'));
        exit;
    }
    header('Location: ' . accAppUrl('kiosk/consulente.php?g=' . $g . '&b=' . urlencode($badgeToken)));
    exit;
}

$visit = accVisitByToken($pdo, $visitToken);
if (!$visit) {
    $kioskFail(
        $pdo,
        $gate,
        $g,
        __('kiosk.code_unknown'),
        __('kiosk.code_unknown_lead')
    );
    exit;
}
if (function_exists('hqKioskApplyVisitLocale')) {
    hqKioskApplyVisitLocale($pdo, $visit);
}
if (($visit['status'] ?? '') === 'in') {
    if (($visit['category'] ?? '') === 'visitor' && !accRfidGuestVisitAllowsGate($visit, $gate)) {
        $kioskFail($pdo, $gate, $g, __('kiosk.gate_denied'), __('kiosk.guest_exit_visit'));
        exit;
    }
    header('Location: ' . accAppUrl('kiosk/out.php?g=' . $g . '&t=' . urlencode($visitToken)));
    exit;
}
header('Location: ' . accAppUrl('kiosk/invito.php?g=' . $g . '&t=' . urlencode($visitToken)));
exit;
