<?php

declare(strict_types=1);

function accEmergencyKindLabel(string $kind): string
{
    return match ($kind) {
        'visitor' => 'Ospite',
        'consultant' => 'Consulente',
        'employee' => 'Dipendente',
        'supplier' => 'Fornitore / cliente',
        'other' => 'Altro',
        default => $kind,
    };
}

function accEmergencyConfirmLabel(string $source): string
{
    return match ($source) {
        'manual' => 'Confermato a mano',
        'rfid' => 'Rilevato RFID',
        'both' => 'RFID + conferma manuale',
        default => '',
    };
}

function accEmergencyActive(PDO $pdo, int $branchId): ?array
{
    if ($branchId <= 0) {
        return null;
    }
    $st = $pdo->prepare(
        "SELECT * FROM emergency_events
         WHERE status = 'active' AND sd_branch_id = ?
         ORDER BY id DESC LIMIT 1"
    );
    $st->execute([$branchId]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return list<array<string,mixed>> */
function accEmergencyPeople(PDO $pdo, int $eventId, string $status = ''): array
{
    if ($eventId <= 0) {
        return [];
    }
    $sql = 'SELECT * FROM emergency_people WHERE event_id = ?';
    $args = [$eventId];
    if (in_array($status, ['missing', 'safe'], true)) {
        $sql .= ' AND status = ?';
        $args[] = $status;
    }
    $sql .= " ORDER BY FIELD(status, 'missing', 'safe'), display_name ASC, id ASC";
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

/**
 * Snapshot iniziale: ospiti in sede + consulenti/fornitori badge + dipendenti da SW presenze (onsite).
 * I badge employee assigned NON vengono più inclusi tutti: fonte dipendenti = API facciale.
 *
 * @return array{ok:bool,error?:string,event?:array,presenze?:array,warning?:string}
 */
function accEmergencyStart(PDO $pdo, int $branchId, string $startedBy = ''): array
{
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Seleziona una sede.'];
    }
    if (accEmergencyActive($pdo, $branchId)) {
        return ['ok' => false, 'error' => 'C’è già una raccolta attiva per questa sede.'];
    }

    $onsite = accPresenzeOnsite($branchId, true);
    $presenzeMeta = accPresenzeMeta($onsite);
    if (accPresenzeRequire()) {
        if (!$presenzeMeta['configured']) {
            return [
                'ok' => false,
                'error' => 'API SW presenze non configurata: impossibile avviare la raccolta (PRESENZE_REQUIRE).',
                'presenze' => $presenzeMeta,
            ];
        }
        if (empty($onsite['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($onsite['error'] ?? 'SW presenze non disponibile.'),
                'presenze' => $presenzeMeta,
            ];
        }
    }

    $point = accAssemblyPoint($pdo);
    $now = accNow();
    $pdo->prepare(
        'INSERT INTO emergency_events (sd_branch_id, status, assembly_point, started_by, started_at)
         VALUES (?, \'active\', ?, ?, ?)'
    )->execute([$branchId, $point, mb_substr(trim($startedBy), 0, 160), $now]);
    $eventId = (int) $pdo->lastInsertId();

    $seenRfid = [];
    $insert = $pdo->prepare(
        'INSERT INTO emergency_people (
            event_id, person_key, kind, display_name, company, host_name, host_phone,
            place_label, area, badge_number, rfid_code, visit_id, rfid_badge_id
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );

    foreach (accInside($pdo, $branchId) as $visit) {
        $rfidId = (int) ($visit['rfid_badge_id'] ?? 0);
        $rfidCode = '';
        $badgeNo = trim((string) ($visit['badge_code'] ?? ''));
        if ($rfidId > 0) {
            $badge = accRfidBadgeById($pdo, $rfidId);
            if ($badge) {
                $rfidCode = (string) ($badge['rfid_code'] ?? '');
                if ($badgeNo === '') {
                    $badgeNo = (string) (int) ($badge['badge_number'] ?? 0);
                }
                $seenRfid[$rfidId] = true;
            }
        }
        $kind = (($visit['category'] ?? '') === 'consultant') ? 'consultant' : 'visitor';
        $insert->execute([
            $eventId,
            'visit:' . (int) $visit['id'],
            $kind,
            (string) ($visit['visitor_name'] ?? 'Ospite'),
            (string) ($visit['company'] ?? ''),
            (string) ($visit['host_name'] ?? ''),
            (string) ($visit['host_phone'] ?? ''),
            (string) ($visit['place_label'] ?? ''),
            (string) ($visit['area'] ?? ''),
            $badgeNo,
            $rfidCode,
            (int) $visit['id'],
            $rfidId > 0 ? $rfidId : null,
        ]);
    }

    // Permanenti RFID: solo consulenti / fornitori (non dipendenti — quelli dal SW presenze)
    $st = $pdo->query(
        "SELECT * FROM rfid_badges
         WHERE status = 'assigned'
           AND holder_kind IN ('consultant','supplier')
         ORDER BY holder_name ASC, badge_number ASC"
    );
    $permanents = $st ? ($st->fetchAll() ?: []) : [];
    foreach ($permanents as $badge) {
        $rfidId = (int) $badge['id'];
        if (isset($seenRfid[$rfidId])) {
            continue;
        }
        $kind = (string) ($badge['holder_kind'] ?? 'consultant');
        if (!in_array($kind, ['consultant', 'supplier'], true)) {
            $kind = 'consultant';
        }
        $insert->execute([
            $eventId,
            'rfid:' . $rfidId,
            $kind,
            trim((string) ($badge['holder_name'] ?? '')) !== ''
                ? (string) $badge['holder_name']
                : ('Badge n° ' . (int) $badge['badge_number']),
            (string) ($badge['holder_company'] ?? ''),
            (string) ($badge['host_name'] ?? ''),
            (string) ($badge['host_phone'] ?? ''),
            '',
            '',
            (string) (int) $badge['badge_number'],
            (string) ($badge['rfid_code'] ?? ''),
            null,
            $rfidId,
        ]);
        $seenRfid[$rfidId] = true;
    }

    $employeeBadges = accPresenzeEmployeeBadges($pdo);
    $warning = '';
    if (!empty($onsite['configured']) && !empty($onsite['ok'])) {
        foreach (($onsite['people'] ?? []) as $person) {
            $badge = accPresenzeMatchRfidBadge($person, $employeeBadges);
            $rfidId = $badge ? (int) $badge['id'] : 0;
            if ($rfidId > 0 && isset($seenRfid[$rfidId])) {
                continue;
            }
            $extId = mb_substr((string) ($person['external_id'] ?? ''), 0, 48);
            if ($extId === '') {
                continue;
            }
            $place = '';
            if (($person['last_entry'] ?? '') !== '') {
                $place = 'Ingresso ' . (string) $person['last_entry'];
            }
            if (($person['site'] ?? '') !== '') {
                $place = $place !== ''
                    ? $place . ' · ' . (string) $person['site']
                    : (string) $person['site'];
            }
            $company = (string) ($person['matricola'] ?? '');
            if ($company === '' && ($person['email'] ?? '') !== '') {
                $company = (string) $person['email'];
            }
            $insert->execute([
                $eventId,
                'presenze:' . $extId,
                'employee',
                (string) ($person['display_name'] ?? 'Dipendente'),
                mb_substr($company, 0, 160),
                '',
                '',
                mb_substr($place, 0, 191),
                '',
                $badge ? (string) (int) $badge['badge_number'] : '',
                $badge ? (string) ($badge['rfid_code'] ?? '') : '',
                null,
                $rfidId > 0 ? $rfidId : null,
            ]);
            if ($rfidId > 0) {
                $seenRfid[$rfidId] = true;
            }
        }
    } elseif (!empty($onsite['configured']) && empty($onsite['ok'])) {
        $warning = (string) ($onsite['error'] ?? 'Dipendenti non caricati dal SW presenze.');
    } elseif (empty($onsite['configured'])) {
        $warning = 'Dipendenti non inclusi: API SW presenze non configurata.';
    }

    $event = accEmergencyActive($pdo, $branchId);
    $out = [
        'ok' => true,
        'event' => $event ?: ['id' => $eventId],
        'presenze' => $presenzeMeta,
    ];
    if ($warning !== '') {
        $out['warning'] = $warning;
    }
    return $out;
}

/**
 * @return array{ok:bool,error?:string}
 */
function accEmergencyClose(PDO $pdo, int $branchId): array
{
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva.'];
    }
    $pdo->prepare(
        "UPDATE emergency_events SET status = 'closed', closed_at = ? WHERE id = ?"
    )->execute([accNow(), (int) $event['id']]);
    return ['ok' => true];
}

/**
 * @return array{ok:bool,error?:string,person?:array}
 */
function accEmergencyMark(
    PDO $pdo,
    int $personId,
    string $source,
    string $by = '',
    string $musterPoint = ''
): array {
    if (!in_array($source, ['manual', 'rfid'], true)) {
        return ['ok' => false, 'error' => 'Origine conferma non valida.'];
    }
    $st = $pdo->prepare('SELECT * FROM emergency_people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'Persona non trovata.'];
    }
    $ev = $pdo->prepare("SELECT id FROM emergency_events WHERE id = ? AND status = 'active' LIMIT 1");
    $ev->execute([(int) $person['event_id']]);
    if (!$ev->fetch()) {
        return ['ok' => false, 'error' => 'La raccolta non è più attiva.'];
    }

    $prev = (string) ($person['confirm_source'] ?? '');
    $next = $source;
    if ($prev === 'both' || ($prev !== '' && $prev !== $source)) {
        $next = 'both';
    }
    $point = trim($musterPoint);
    if ($point === '') {
        $point = (string) ($person['muster_point'] ?? '');
    }
    if ($point === '') {
        $stEv = $pdo->prepare('SELECT assembly_point FROM emergency_events WHERE id = ?');
        $stEv->execute([(int) $person['event_id']]);
        $point = (string) ($stEv->fetchColumn() ?: '');
    }

    $pdo->prepare(
        "UPDATE emergency_people
         SET status = 'safe', confirm_source = ?, confirmed_at = ?, confirmed_by = ?, muster_point = ?
         WHERE id = ?"
    )->execute([
        $next,
        accNow(),
        mb_substr(trim($by), 0, 160),
        mb_substr($point, 0, 255),
        $personId,
    ]);

    $st->execute([$personId]);
    return ['ok' => true, 'person' => $st->fetch() ?: $person];
}

/**
 * @return array{ok:bool,error?:string,person?:array}
 */
function accEmergencyUnmark(PDO $pdo, int $personId): array
{
    $st = $pdo->prepare('SELECT * FROM emergency_people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'Persona non trovata.'];
    }
    $ev = $pdo->prepare("SELECT id FROM emergency_events WHERE id = ? AND status = 'active' LIMIT 1");
    $ev->execute([(int) $person['event_id']]);
    if (!$ev->fetch()) {
        return ['ok' => false, 'error' => 'La raccolta non è più attiva.'];
    }
    $pdo->prepare(
        "UPDATE emergency_people
         SET status = 'missing', confirm_source = '', confirmed_at = NULL, confirmed_by = '', muster_point = ''
         WHERE id = ?"
    )->execute([$personId]);
    $st->execute([$personId]);
    return ['ok' => true, 'person' => $st->fetch() ?: $person];
}

/**
 * Read RFID al punto di raccolta durante emergenza attiva.
 *
 * @return array{ok:bool,error?:string,matched?:bool,person?:array}
 */
function accEmergencyRfidRead(PDO $pdo, int $branchId, string $rfidCode, string $musterPoint = ''): array
{
    $code = accRfidNormalizeCode($rfidCode);
    if ($code === '') {
        return ['ok' => false, 'error' => 'Codice RFID mancante.'];
    }
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva.'];
    }
    $st = $pdo->prepare(
        'SELECT * FROM emergency_people WHERE event_id = ? AND rfid_code = ? LIMIT 1'
    );
    $st->execute([(int) $event['id'], $code]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => true, 'matched' => false, 'error' => 'Badge non in elenco raccolta.'];
    }
    $marked = accEmergencyMark($pdo, (int) $person['id'], 'rfid', 'Antenna RFID', $musterPoint);
    if (empty($marked['ok'])) {
        return $marked;
    }
    return ['ok' => true, 'matched' => true, 'person' => $marked['person'] ?? $person];
}

/**
 * Persona trovata al punto di raccolta ma assente dall’elenco (senza badge / non in sede).
 *
 * @return array{ok:bool,error?:string,person?:array}
 */
function accEmergencyAddExtra(
    PDO $pdo,
    int $branchId,
    string $name,
    string $by = '',
    string $musterPoint = '',
    string $company = ''
): array {
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Indica il nominativo.'];
    }
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva.'];
    }
    $point = trim($musterPoint) !== '' ? trim($musterPoint) : (string) ($event['assembly_point'] ?? '');
    $key = 'extra:' . bin2hex(random_bytes(8));
    $pdo->prepare(
        "INSERT INTO emergency_people (
            event_id, person_key, kind, display_name, company, status, confirm_source,
            muster_point, confirmed_at, confirmed_by
         ) VALUES (?, ?, 'other', ?, ?, 'safe', 'manual', ?, ?, ?)"
    )->execute([
        (int) $event['id'],
        $key,
        $name,
        trim($company),
        mb_substr($point, 0, 255),
        accNow(),
        mb_substr(trim($by), 0, 160),
    ]);
    $id = (int) $pdo->lastInsertId();
    $st = $pdo->prepare('SELECT * FROM emergency_people WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true, 'person' => $st->fetch() ?: null];
}

/**
 * Payload JSON per tablet / antenne.
 *
 * @return array<string,mixed>
 */
function accEmergencyState(PDO $pdo, int $branchId): array
{
    $event = accEmergencyActive($pdo, $branchId);
    $people = $event ? accEmergencyPeople($pdo, (int) $event['id']) : [];
    $missing = [];
    $safe = [];
    foreach ($people as $p) {
        if (($p['status'] ?? '') === 'safe') {
            $safe[] = $p;
        } else {
            $missing[] = $p;
        }
    }
    $preview = [];
    $previewBreakdown = ['inside' => 0, 'permanent_badges' => 0, 'employees' => 0];
    $presenzeMeta = accPresenzeMeta();
    if (!$event) {
        foreach (accInside($pdo, $branchId) as $visit) {
            $preview[] = [
                'display_name' => (string) ($visit['visitor_name'] ?? ''),
                'kind' => (($visit['category'] ?? '') === 'consultant') ? 'consultant' : 'visitor',
                'company' => (string) ($visit['company'] ?? ''),
                'place_label' => (string) ($visit['place_label'] ?? ''),
                'host_name' => (string) ($visit['host_name'] ?? ''),
                'source' => 'inside',
            ];
            $previewBreakdown['inside']++;
        }
        $st = $pdo->query(
            "SELECT holder_name, holder_company, holder_kind, badge_number FROM rfid_badges
             WHERE status = 'assigned' AND holder_kind IN ('consultant','supplier')
             ORDER BY holder_name ASC LIMIT 200"
        );
        foreach (($st ? $st->fetchAll() : []) ?: [] as $b) {
            $preview[] = [
                'display_name' => (string) ($b['holder_name'] ?? ''),
                'kind' => (string) ($b['holder_kind'] ?? 'consultant'),
                'company' => (string) ($b['holder_company'] ?? ''),
                'place_label' => '',
                'host_name' => '',
                'badge_number' => (string) (int) ($b['badge_number'] ?? 0),
                'source' => 'permanent_badge',
            ];
            $previewBreakdown['permanent_badges']++;
        }

        $onsite = accPresenzeOnsite($branchId);
        $presenzeMeta = accPresenzeMeta($onsite);
        if (!empty($onsite['ok']) && !empty($onsite['configured'])) {
            foreach (array_slice($onsite['people'] ?? [], 0, 200) as $p) {
                $preview[] = [
                    'display_name' => (string) ($p['display_name'] ?? ''),
                    'kind' => 'employee',
                    'company' => (string) (($p['matricola'] ?? '') !== '' ? $p['matricola'] : ($p['email'] ?? '')),
                    'place_label' => (string) ($p['last_entry'] ?? ''),
                    'host_name' => '',
                    'badge_number' => '',
                    'source' => 'presenze',
                ];
                $previewBreakdown['employees']++;
            }
        }
    }

    return [
        'branch_id' => $branchId,
        'branch_name' => $branchId > 0 ? accBranchName($branchId) : '',
        'assembly_point' => $event
            ? (string) ($event['assembly_point'] ?? '')
            : accAssemblyPoint($pdo),
        'active' => (bool) $event,
        'event' => $event,
        'counts' => [
            'missing' => count($missing),
            'safe' => count($safe),
            'total' => count($people),
            'preview' => count($preview),
            'preview_inside' => $previewBreakdown['inside'],
            'preview_badges' => $previewBreakdown['permanent_badges'],
            'preview_employees' => $previewBreakdown['employees'],
        ],
        'missing' => $missing,
        'safe' => $safe,
        'preview' => $preview,
        'presenze' => $presenzeMeta,
        'server_time' => date('H:i:s'),
    ];
}
