<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

header('Content-Type: application/json; charset=UTF-8');

$gate = accGateByToken($pdo, (string) ($_GET['g'] ?? $_POST['g'] ?? ''));
$user = accUser();

$givenToken = trim((string) ($_SERVER['HTTP_X_EDGE_TOKEN']
    ?? $_SERVER['HTTP_X_EMERGENCY_TOKEN']
    ?? $_POST['token']
    ?? $_GET['token']
    ?? ''));

$edgeDevice = $givenToken !== '' ? hqEdgeDeviceByToken($pdo, $givenToken) : null;
$deviceOk = $edgeDevice !== null;

// Niente token globale: solo sessione, totem (gate) o device Edge per-sede.
if (!$user && !$gate && !$deviceOk) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Accesso negato'], JSON_UNESCAPED_UNICODE);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$branchId = (int) ($_GET['branch'] ?? $_POST['branch'] ?? 0);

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

// Device Edge / totem: branch forzato dal record (mai dal client → evita IDOR cross-sede).
$musterOverride = '';
if ($deviceOk && $edgeDevice) {
    $branchId = (int) ($edgeDevice['branch_id'] ?? 0);
    $musterOverride = trim((string) ($edgeDevice['muster_point'] ?? ''));
    hqEdgeDeviceTouch($pdo, (int) ($edgeDevice['id'] ?? 0));
} elseif ($gate && !$user) {
    $branchId = (int) ($gate['sd_branch_id'] ?? 0);
} elseif ($branchId <= 0 && $user) {
    $branchId = accWorkingBranchId(null);
}

$action = (string) ($in['action'] ?? $_GET['action'] ?? 'state');
$actor = $user
    ? (string) ($user['full_name'] ?? $user['username'] ?? 'Operatore')
    : ($gate
        ? ('Totem ' . (string) ($gate['name'] ?? ''))
        : ($deviceOk
            ? ('Edge ' . (string) ($edgeDevice['name'] ?? 'antenna'))
            : 'RFID'));

try {
    if ($method === 'GET' || $action === 'state') {
        if ($branchId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Sede mancante'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['ok' => true, 'state' => accEmergencyState($pdo, $branchId)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'rfid_read') {
        // Solo device per-sede o utente loggato (board). Niente token globale.
        if (!$deviceOk && !$user) {
            http_response_code(403);
            echo json_encode([
                'ok' => false,
                'error' => 'Serve token device Edge (per sede) oppure sessione operatore.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($branchId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Sede mancante'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $muster = $musterOverride !== ''
            ? $musterOverride
            : (string) ($in['muster_point'] ?? '');
        $result = accEmergencyRfidRead(
            $pdo,
            $branchId,
            (string) ($in['rfid_code'] ?? ''),
            $muster
        );
        if ($deviceOk) {
            $result['device'] = [
                'id' => (int) ($edgeDevice['id'] ?? 0),
                'name' => (string) ($edgeDevice['name'] ?? ''),
                'branch_id' => $branchId,
                'muster_point' => $muster,
            ];
        }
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
            if (empty($result['warning']) && empty($result['message'])) {
                $n = (int) ($result['sent'] ?? 0);
                $result['message'] = $n === 1
                    ? 'Email inviata a 1 responsabile.'
                    : ('Email inviata a ' . $n . ' responsabili.');
            }
        } elseif (!empty($result['last_error']) && empty($result['error'])) {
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
