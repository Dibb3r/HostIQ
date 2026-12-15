<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

header('Content-Type: application/json; charset=UTF-8');

$gate = accGateByToken($pdo, (string) ($_GET['g'] ?? $_POST['g'] ?? ''));
$user = accUser();
$cfgToken = trim((string) accCfg('EMERGENCY_RFID_TOKEN', ''));
$givenToken = trim((string) ($_SERVER['HTTP_X_EMERGENCY_TOKEN'] ?? $_POST['token'] ?? $_GET['token'] ?? ''));
$tokenOk = $cfgToken !== '' && $givenToken !== '' && hash_equals($cfgToken, $givenToken);

if (!$user && !$gate && !$tokenOk) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Accesso negato'], JSON_UNESCAPED_UNICODE);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$branchId = (int) ($_GET['branch'] ?? $_POST['branch'] ?? 0);
if ($branchId <= 0 && $gate) {
    $branchId = (int) ($gate['sd_branch_id'] ?? 0);
}
if ($branchId <= 0 && $user) {
    $branchId = accWorkingBranchId(null);
}

$input = [];
$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
if (str_contains($contentType, 'application/json')) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string) $raw, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}
$in = array_merge($_POST, $input);
if ($branchId <= 0) {
    $branchId = (int) ($in['branch'] ?? 0);
}

$action = (string) ($in['action'] ?? $_GET['action'] ?? 'state');
$actor = $user
    ? (string) ($user['full_name'] ?? $user['username'] ?? 'Operatore')
    : ($gate ? ('Totem ' . (string) ($gate['name'] ?? '')) : 'RFID');

try {
    if ($method === 'GET' || $action === 'state') {
        echo json_encode(['ok' => true, 'state' => accEmergencyState($pdo, $branchId)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'rfid_read') {
        if (!$tokenOk && !$user) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token RFID richiesto'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $result = accEmergencyRfidRead(
            $pdo,
            $branchId,
            (string) ($in['rfid_code'] ?? ''),
            (string) ($in['muster_point'] ?? '')
        );
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!$user && !$gate) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Solo operatore o totem'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (in_array($action, ['start', 'close', 'mark', 'unmark', 'add_extra', 'notify_managers', 'notify_onsite_whatsapp'], true)) {
        $csrf = (string) ($in['csrf'] ?? '');
        if ($user && !accVerifyCsrf($csrf)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'CSRF non valido'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    if ($action === 'start') {
        $result = accEmergencyStart($pdo, $branchId, $actor);
        if (!empty($result['ok'])) {
            $result['state'] = accEmergencyState($pdo, $branchId);
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'close') {
        $result = accEmergencyClose($pdo, $branchId);
        if (!empty($result['ok'])) {
            $result['state'] = accEmergencyState($pdo, $branchId);
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'notify_managers') {
        $result = accEmergencyNotifyManagers($pdo, $branchId, $actor);
        if (!empty($result['ok'])) {
            $result['state'] = accEmergencyState($pdo, $branchId);
            if (empty($result['warning'])) {
                $n = (int) ($result['sent'] ?? 0);
                $result['message'] = $n === 1
                    ? 'Email inviata a 1 responsabile.'
                    : ('Email inviata a ' . $n . ' responsabili.');
            }
        } elseif (!empty($result['last_error']) && empty($result['error'])) {
            // Difesa: last_error provider sempre visibile in UI board / auth_mail.
            $result['error'] = (string) $result['last_error'];
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'notify_onsite_whatsapp') {
        $result = accEmergencyNotifyOnsiteWhatsApp($pdo, $branchId, $actor);
        if (!empty($result['ok'])) {
            $result['state'] = accEmergencyState($pdo, $branchId);
        } elseif (!empty($result['last_error']) && empty($result['error'])) {
            $result['error'] = (string) $result['last_error'];
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'mark') {
        $result = accEmergencyMark(
            $pdo,
            (int) ($in['person_id'] ?? 0),
            'manual',
            $actor,
            (string) ($in['muster_point'] ?? '')
        );
        if (!empty($result['ok'])) {
            $result['state'] = accEmergencyState($pdo, $branchId);
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'unmark') {
        $result = accEmergencyUnmark($pdo, (int) ($in['person_id'] ?? 0));
        if (!empty($result['ok'])) {
            $result['state'] = accEmergencyState($pdo, $branchId);
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'add_extra') {
        $result = accEmergencyAddExtra(
            $pdo,
            $branchId,
            (string) ($in['name'] ?? ''),
            $actor,
            (string) ($in['muster_point'] ?? ''),
            (string) ($in['company'] ?? '')
        );
        if (!empty($result['ok'])) {
            $result['state'] = accEmergencyState($pdo, $branchId);
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Azione non riconosciuta'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Errore interno'], JSON_UNESCAPED_UNICODE);
}
