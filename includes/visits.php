<?php

declare(strict_types=1);

function accVisitByToken(PDO $pdo, string $token): ?array
{
    $token = strtolower(trim($token));
    if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM visits WHERE token = ? LIMIT 1');
    $st->execute([$token]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Codice breve digitabile al totem (senza 0/O/1/I/L). */
function accNormalizeInviteCode(string $code): string
{
    return strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($code)) ?? '');
}

function accVisitByInviteCode(PDO $pdo, string $code): ?array
{
    $code = accNormalizeInviteCode($code);
    if (!preg_match('/^[A-Z0-9]{6,8}$/', $code)) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM visits WHERE invite_code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

function accNewInviteCode(PDO $pdo): string
{
    $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    for ($attempt = 0; $attempt < 24; $attempt++) {
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $st = $pdo->prepare('SELECT id FROM visits WHERE invite_code = ? LIMIT 1');
        $st->execute([$code]);
        if (!$st->fetch()) {
            return $code;
        }
    }
    return strtoupper(bin2hex(random_bytes(4)));
}

/** @param array<string,mixed> $visit */
function accEnsureInviteCode(PDO $pdo, array $visit): array
{
    $existing = accNormalizeInviteCode((string) ($visit['invite_code'] ?? ''));
    if (preg_match('/^[A-Z0-9]{6,8}$/', $existing)) {
        $visit['invite_code'] = $existing;
        return $visit;
    }
    $id = (int) ($visit['id'] ?? 0);
    if ($id <= 0) {
        return $visit;
    }
    $code = accNewInviteCode($pdo);
    $pdo->prepare('UPDATE visits SET invite_code = ? WHERE id = ? AND (invite_code IS NULL OR invite_code = \'\')')
        ->execute([$code, $id]);
    $fresh = accVisitById($pdo, $id);
    return $fresh ?: array_merge($visit, ['invite_code' => $code]);
}

function accVisitById(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM visits WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function accBadgeByToken(PDO $pdo, string $token): ?array
{
    $token = strtolower(trim($token));
    if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        return null;
    }
    // Badge permanenti (consulente / sync da RFID dipendente-fornitore)
    $st = $pdo->prepare(
        "SELECT b.*, p.full_name, p.company, p.email, p.phone, p.category AS person_category
         FROM badges b
         LEFT JOIN people p ON p.id = b.person_id
         WHERE b.token = ? AND b.status = 'issued'
         LIMIT 1"
    );
    $st->execute([$token]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Referente permanente del badge consulente.
 * @return array{host_user_id:?int,host_formazione_id:?int,host_name:string,host_email:string,host_phone:string}|null
 */
function accBadgeHost(array $badge): ?array
{
    $name = trim((string) ($badge['host_name'] ?? ''));
    if ($name === '') {
        return null;
    }
    return [
        'host_user_id' => !empty($badge['host_user_id']) ? (int) $badge['host_user_id'] : null,
        'host_formazione_id' => !empty($badge['host_formazione_id']) ? (int) $badge['host_formazione_id'] : null,
        'host_name' => $name,
        'host_email' => strtolower(trim((string) ($badge['host_email'] ?? ''))),
        'host_phone' => trim((string) ($badge['host_phone'] ?? '')),
    ];
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,host?:array}
 */
function accResolveHostInput(array $in): array
{
    $hostId = (int) ($in['host_user_id'] ?? 0);
    $formId = (int) ($in['host_formazione_id'] ?? 0);
    $host = accLookupHost($hostId, $formId);
    if (($hostId > 0 || $formId > 0) && !$host) {
        return ['ok' => false, 'error' => 'Il referente scelto non è più attivo.'];
    }
    if (!$host) {
        $hostName = trim((string) ($in['host_name'] ?? ''));
        if ($hostName === '') {
            return ['ok' => false, 'error' => 'Ogni accesso deve avere un referente interno.'];
        }
        $host = [
            'host_user_id' => null,
            'host_formazione_id' => null,
            'host_name' => $hostName,
            'host_email' => strtolower(trim((string) ($in['host_email'] ?? ''))),
        ];
    }
    $host['host_phone'] = trim((string) ($in['host_phone'] ?? ''));
    return ['ok' => true, 'host' => $host];
}

function accGateByToken(PDO $pdo, string $token): ?array
{
    $token = strtolower(trim($token));
    if ($token === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM gates WHERE token = ? AND active = 1 LIMIT 1');
    $st->execute([$token]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return list<array<string,mixed>> */
function accGates(PDO $pdo): array
{
    $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    if ($cid > 0) {
        try {
            $st = $pdo->prepare(
                'SELECT g.* FROM gates g
                 INNER JOIN branches b ON b.id = g.sd_branch_id
                 WHERE b.company_id = ?
                 ORDER BY g.active DESC, g.name'
            );
            $st->execute([$cid]);
            return $st->fetchAll() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
    return $pdo->query('SELECT * FROM gates ORDER BY active DESC, name')->fetchAll() ?: [];
}

function accGetGate(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    if ($cid > 0) {
        try {
            $st = $pdo->prepare(
                'SELECT g.* FROM gates g
                 INNER JOIN branches b ON b.id = g.sd_branch_id
                 WHERE g.id = ? AND b.company_id = ?
                 LIMIT 1'
            );
            $st->execute([$id, $cid]);
            $row = $st->fetch();
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }
    $st = $pdo->prepare('SELECT * FROM gates WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function accNormalizeCameraFacing(string $facing): string
{
    return $facing === 'user' ? 'user' : 'environment';
}

function accGateCameraFacing(array $gate): string
{
    return accNormalizeCameraFacing((string) ($gate['camera_facing'] ?? 'environment'));
}

function accSaveGate(PDO $pdo, string $name, int $branchId, ?int $id = null, string $cameraFacing = 'environment', int $assemblyPointId = 0): int
{
    $name = trim($name);
    if ($name === '') {
        throw new InvalidArgumentException('Nome ingresso obbligatorio.');
    }
    if (!accIsKnownBranch($branchId)) {
        throw new InvalidArgumentException('Scegli la sede di questo ingresso.');
    }
    $cameraFacing = accNormalizeCameraFacing($cameraFacing);
    if ($id) {
        if (!accGetGate($pdo, $id)) {
            throw new InvalidArgumentException('Ingresso non trovato.');
        }
        $pdo->prepare('UPDATE gates SET name = ?, sd_branch_id = ?, camera_facing = ? WHERE id = ?')
            ->execute([$name, $branchId, $cameraFacing, $id]);
        if (function_exists('hqAssemblyAssignGate')) {
            hqAssemblyAssignGate($pdo, $id, $branchId, $assemblyPointId);
        }
        return $id;
    }
    $pdo->prepare('INSERT INTO gates (name, sd_branch_id, token, camera_facing) VALUES (?, ?, ?, ?)')
        ->execute([$name, $branchId, accToken(), $cameraFacing]);
    $newId = (int) $pdo->lastInsertId();
    if ($newId > 0 && function_exists('hqAssemblyAssignGate')) {
        hqAssemblyAssignGate($pdo, $newId, $branchId, $assemblyPointId);
    }
    return $newId;
}

function accSetGateActive(PDO $pdo, int $id, bool $active): void
{
    if (!accGetGate($pdo, $id)) {
        throw new InvalidArgumentException('Ingresso non trovato.');
    }
    $pdo->prepare('UPDATE gates SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
}

function accDeleteGate(PDO $pdo, int $id): void
{
    if (!accGetGate($pdo, $id)) {
        throw new InvalidArgumentException('Ingresso non trovato.');
    }
    $pdo->prepare('UPDATE visits SET gate_id = NULL WHERE gate_id = ?')->execute([$id]);
    try {
        $pdo->prepare('DELETE FROM rfid_badge_gates WHERE gate_id = ?')->execute([$id]);
    } catch (Throwable $e) {
        // ignore
    }
    $pdo->prepare('DELETE FROM gates WHERE id = ?')->execute([$id]);
}

/**
 * Zone del tenant corrente (via branches.company_id).
 * Mai elenco cross-azienda: con allBranches=true restano solo le sedi del working company.
 *
 * @param 'warehouse'|'office'|'cantiere'|'' $kind
 * @param bool $allBranches Admin: tutte le sedi del tenant (non di altri clienti).
 * @return list<array<string,mixed>>
 */
function accZones(
    PDO $pdo,
    int $branchId = 0,
    bool $activeOnly = true,
    bool $allBranches = false,
    string $kind = 'warehouse'
): array {
    $cid = function_exists('hqScopeCompanyId') ? hqScopeCompanyId() : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    if ($allBranches && $cid <= 0) {
        // Senza tenant attivo non si espongono zone di tutti i clienti.
        return [];
    }
    if (!$allBranches && $branchId <= 0) {
        // Senza sede non si mescolano le zone di tutte le filiali.
        return [];
    }

    $sql = 'SELECT z.* FROM zones z
            INNER JOIN branches b ON b.id = z.sd_branch_id';
    $args = [];
    if ($cid > 0) {
        $sql .= ' AND b.company_id = ?';
        $args[] = $cid;
    }
    $sql .= ' WHERE 1=1';
    if (in_array($kind, ['warehouse', 'office', 'cantiere'], true)) {
        $sql .= ' AND z.kind = ?';
        $args[] = $kind;
    }
    if ($activeOnly) {
        $sql .= ' AND z.active = 1';
    }
    if (!$allBranches) {
        $sql .= ' AND z.sd_branch_id = ?';
        $args[] = $branchId;
        // Kiosk senza sessione company: la sede è già dello scope del gate.
        // Con company: il JOIN company_id esclude sedi altrui.
    }
    $sql .= ' ORDER BY z.sort_order, z.name';
    try {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** @return list<array<string,mixed>> */
function accOffices(PDO $pdo, int $branchId = 0, bool $activeOnly = true, bool $allBranches = false): array
{
    return accZones($pdo, $branchId, $activeOnly, $allBranches, 'office');
}

/**
 * Luoghi del totem: tutte le zone e sale attive dell’azienda del varco.
 * Il filtro sulla sola sede del gate nascondeva uffici creati su un’altra sede della stessa azienda.
 *
 * @return array{rooms:list<array{id:int,name:string,location:string}>,offices:list<array<string,mixed>>,warehouses:list<array<string,mixed>>,cantieri:list<array<string,mixed>>}
 */
function accKioskPlaceLists(PDO $pdo, int $branchId): array
{
    $companyWide = !empty($GLOBALS['hq_kiosk_gate'])
        && function_exists('hqScopeCompanyId')
        && hqScopeCompanyId() > 0;
    if (!$companyWide) {
        return [
            'rooms' => accMeetingRooms($branchId),
            'offices' => accOffices($pdo, $branchId),
            'warehouses' => accZones($pdo, $branchId),
            'cantieri' => accZones($pdo, $branchId, true, false, 'cantiere'),
        ];
    }

    $rooms = [];
    if (function_exists('hqRooms')) {
        foreach (hqRooms($pdo, 0, true) as $row) {
            $label = (string) ($row['name'] ?? '');
            if (!empty($row['location'])) {
                $label .= ' — ' . $row['location'];
            }
            $rooms[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => $label,
                'location' => (string) ($row['location'] ?? ''),
            ];
        }
    }

    return [
        'rooms' => $rooms,
        'offices' => accOffices($pdo, 0, true, true),
        'warehouses' => accZones($pdo, 0, true, true, 'warehouse'),
        'cantieri' => accZones($pdo, 0, true, true, 'cantiere'),
    ];
}

function accZone(PDO $pdo, int $id, ?string $kind = null): ?array
{
    if ($id <= 0) {
        return null;
    }
    $cid = function_exists('hqScopeCompanyId') ? hqScopeCompanyId() : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $sql = 'SELECT z.* FROM zones z
            INNER JOIN branches b ON b.id = z.sd_branch_id';
    $args = [];
    if ($cid > 0) {
        $sql .= ' AND b.company_id = ?';
        $args[] = $cid;
    }
    $sql .= ' WHERE z.id = ? AND z.active = 1';
    $args[] = $id;
    if (in_array((string) $kind, ['warehouse', 'office', 'cantiere'], true)) {
        $sql .= ' AND z.kind = ?';
        $args[] = $kind;
    }
    $sql .= ' LIMIT 1';
    try {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $row = $st->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function accSaveZone(PDO $pdo, string $name, int $branchId, string $kind = 'warehouse'): void
{
    $name = trim($name);
    if ($name === '') {
        throw new InvalidArgumentException($kind === 'office' ? 'Nome ufficio obbligatorio.' : 'Nome zona obbligatorio.');
    }
    if (!in_array($kind, ['warehouse', 'office', 'cantiere'], true)) {
        throw new InvalidArgumentException('Tipo luogo non valido.');
    }
    if (!accIsKnownBranch($branchId)) {
        throw new InvalidArgumentException('Scegli la sede.');
    }
    $pdo->prepare('INSERT INTO zones (name, sd_branch_id, kind) VALUES (?, ?, ?)')
        ->execute([$name, $branchId, $kind]);
}

/**
 * Disattiva una zona solo se appartiene al tenant corrente.
 *
 * @return array{ok:bool,error?:string}
 */
function accDeactivateZone(PDO $pdo, int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Zona non valida.'];
    }
    $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    if ($cid <= 0) {
        return ['ok' => false, 'error' => 'Azienda non selezionata.'];
    }
    try {
        $st = $pdo->prepare(
            'UPDATE zones z
             INNER JOIN branches b ON b.id = z.sd_branch_id AND b.company_id = ?
             SET z.active = 0
             WHERE z.id = ?'
        );
        $st->execute([$cid, $id]);
        if ($st->rowCount() < 1) {
            // MySQL può riportare 0 anche se già inactive: verifica ownership
            $chk = $pdo->prepare(
                'SELECT z.id FROM zones z
                 INNER JOIN branches b ON b.id = z.sd_branch_id AND b.company_id = ?
                 WHERE z.id = ? LIMIT 1'
            );
            $chk->execute([$cid, $id]);
            if (!$chk->fetch()) {
                return ['ok' => false, 'error' => 'Zona non trovata per questa azienda.'];
            }
        }
        return ['ok' => true];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Impossibile disattivare la zona.'];
    }
}

/** Valore select "dove si trova" in area uffici: o:ID oppure r:NomeSala */
function accOfficePlaceRefFromVisit(array $visit): string
{
    $zoneId = (int) ($visit['zone_id'] ?? 0);
    $label = trim((string) ($visit['place_label'] ?? ''));
    if (($visit['area'] ?? '') === 'office' && $zoneId > 0) {
        return 'o:' . $zoneId;
    }
    if ($label !== '') {
        return 'r:' . $label;
    }
    return '';
}

function accOpenVisitForPerson(PDO $pdo, int $personId): ?array
{
    if ($personId <= 0) {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM visits WHERE person_id = ? AND status = 'in' ORDER BY checked_in_at DESC LIMIT 1");
    $st->execute([$personId]);
    $row = $st->fetch();
    return $row ?: null;
}

function accFindPerson(PDO $pdo, string $email, string $name): ?array
{
    $email = strtolower(trim($email));
    if ($email !== '') {
        $st = $pdo->prepare('SELECT * FROM people WHERE email = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$email]);
        $row = $st->fetch();
        if ($row) {
            return $row;
        }
    }
    $name = trim($name);
    if ($name === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM people WHERE full_name = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$name]);
    $row = $st->fetch();
    return $row ?: null;
}

function accSavePerson(PDO $pdo, string $name, string $company, string $email, string $phone, string $category): int
{
    $email = strtolower(trim($email));
    if (!in_array($category, ['visitor', 'consultant', 'employee', 'supplier', 'client'], true)) {
        $category = 'visitor';
    }
    $companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    $existing = accFindPerson($pdo, $email, $name);
    $locale = (function_exists('hqI18nIsKiosk') && hqI18nIsKiosk() && function_exists('currentLocale'))
        ? currentLocale()
        : 'it';
    if ($existing) {
        $pdo->prepare(
            'UPDATE people SET company_id = COALESCE(company_id, ?), full_name = ?, company = ?, email = ?, phone = ?, category = ? WHERE id = ?'
        )->execute([$companyId > 0 ? $companyId : null, $name, $company, $email, $phone, $category, (int) $existing['id']]);
        $savedId = (int) $existing['id'];
        $cid = (int) ($existing['company_id'] ?? 0) ?: $companyId;
    } else {
        $pdo->prepare(
            'INSERT INTO people (company_id, full_name, company, email, phone, locale, category) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$companyId > 0 ? $companyId : null, $name, $company, $email, $phone, $locale, $category]);
        $savedId = (int) $pdo->lastInsertId();
        $cid = $companyId;
    }
    // Soft alert solo per categorie billabili (non visitatori kiosk).
    if (
        $cid > 0
        && function_exists('hqPeopleBillableCategories')
        && in_array($category, hqPeopleBillableCategories(), true)
        && function_exists('hqNotifyUsersOverageIfNeeded')
    ) {
        try {
            hqNotifyUsersOverageIfNeeded($pdo, $cid);
        } catch (Throwable $e) {
            // soft alert: non fallire il salvataggio
        }
    }
    return $savedId;
}

function accNextBadgeCode(PDO $pdo, string $category): string
{
    $prefix = $category === 'consultant' ? 'C-' : 'V-' . date('ymd') . '-';
    $st = $pdo->prepare('SELECT code FROM badges WHERE code LIKE ? ORDER BY id DESC LIMIT 1');
    $st->execute([$prefix . '%']);
    $last = (string) ($st->fetchColumn() ?: '');
    $n = 1;
    if ($last !== '' && preg_match('/(\d+)$/', $last, $m)) {
        $n = (int) $m[1] + 1;
    }
    return $prefix . str_pad((string) $n, $category === 'consultant' ? 4 : 3, '0', STR_PAD_LEFT);
}

function accIssueBadge(PDO $pdo, string $category, int $personId, ?int $reuseBadgeId = null): array
{
    if ($category === 'consultant') {
        if ($reuseBadgeId) {
            $st = $pdo->prepare("SELECT * FROM badges WHERE id = ? AND category = 'consultant' AND status = 'issued'");
            $st->execute([$reuseBadgeId]);
            $badge = $st->fetch();
            if ($badge) {
                return $badge;
            }
        }
        $st = $pdo->prepare(
            "SELECT * FROM badges WHERE person_id = ? AND category = 'consultant' AND status = 'issued' ORDER BY id DESC LIMIT 1"
        );
        $st->execute([$personId]);
        $badge = $st->fetch();
        if ($badge) {
            return $badge;
        }
    }
    $code = accNextBadgeCode($pdo, $category);
    $token = accToken();
    $pdo->prepare(
        'INSERT INTO badges (code, token, category, person_id, status) VALUES (?, ?, ?, ?, \'issued\')'
    )->execute([$code, $token, $category, $personId > 0 ? $personId : null]);
    $id = (int) $pdo->lastInsertId();
    return [
        'id' => $id,
        'code' => $code,
        'token' => $token,
        'category' => $category,
        'person_id' => $personId,
        'status' => 'issued',
    ];
}

/** @return list<array<string,mixed>> */
function accInside(PDO $pdo, int $branchId = 0): array
{
    if ($branchId <= 0) {
        return [];
    }
    $sql = "SELECT v.*, g.name AS gate_name
            FROM visits v
            LEFT JOIN gates g ON g.id = v.gate_id
            WHERE v.status = 'in'
              AND v.sd_branch_id = ?
            ORDER BY v.area, v.place_label, v.visitor_name";
    $st = $pdo->prepare($sql);
    $st->execute([$branchId]);
    return $st->fetchAll() ?: [];
}

/** @return list<array<string,mixed>> */
function accExpectedToday(PDO $pdo, int $branchId = 0): array
{
    if ($branchId <= 0) {
        return [];
    }
    $start = (new DateTimeImmutable('today', accTimezone()))->format('Y-m-d H:i:s');
    $end = (new DateTimeImmutable('tomorrow', accTimezone()))->format('Y-m-d H:i:s');
    $sql = "SELECT * FROM visits
            WHERE status = 'expected'
              AND sd_branch_id = ?
              AND expected_from IS NOT NULL
              AND expected_from < ?
              AND (expected_until IS NULL OR expected_until >= ?)
            ORDER BY expected_from, visitor_name";
    $st = $pdo->prepare($sql);
    $st->execute([$branchId, $end, $start]);
    return $st->fetchAll() ?: [];
}

/** @return list<array<string,mixed>> */
function accHistory(PDO $pdo, string $from, string $to, string $q, string $status): array
{
    $sql = 'SELECT * FROM visits WHERE created_at >= ? AND created_at < ?';
    $args = [$from, $to];
    if (in_array($status, ['expected', 'in', 'out', 'cancelled'], true)) {
        $sql .= ' AND status = ?';
        $args[] = $status;
    }
    if ($q !== '') {
        $sql .= ' AND (visitor_name LIKE ? OR company LIKE ? OR host_name LIKE ? OR place_label LIKE ? OR badge_code LIKE ?)';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($args, $like, $like, $like, $like, $like);
    }
    $sql .= ' ORDER BY COALESCE(checked_in_at, expected_from, created_at) DESC LIMIT 200';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

function accNotifyHost(PDO $pdo, array $visit): void
{
    if (accSetting($pdo, 'notify_host', '1') !== '1') {
        return;
    }
    $email = strtolower(trim((string) ($visit['host_email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    $lex = function_exists('hqSiteLexiconForVisit') ? hqSiteLexiconForVisit($pdo, $visit) : hqSiteLexicon('office');
    $where = trim((string) ($visit['place_label'] ?? ''));
    $area = accAreaLabel((string) ($visit['area'] ?? 'office'));
    $when = accFormatTime((string) ($visit['checked_in_at'] ?? accNow()));
    $name = accVisitorDisplayName($visit);
    $company = trim((string) ($visit['company'] ?? ''));
    $badgeNo = trim((string) ($visit['badge_code'] ?? ''));
    $subject = $lex['guest_mail_title'] . ': ' . $name;
    $text = $name
        . ($company !== '' ? ' (' . $company . ')' : '')
        . " è entrato.\n"
        . 'Dove: ' . $area . ($where !== '' ? ' — ' . $where : '') . "\n"
        . 'Ingresso registrato alle ' . $when . '.'
        . ($badgeNo !== '' ? "\nBadge n° " . $badgeNo : '');

    $intro = '<p style="margin:0 0 10px"><strong>' . e($name) . '</strong>'
        . ($company !== '' ? ' <span style="color:#545857">(' . e($company) . ')</span>' : '')
        . ' è entrato ' . e($lex['in_place']) . '.</p>'
        . '<p style="margin:0 0 14px;color:#545857">Ingresso registrato alle <strong style="color:#1a1f1c">' . e($when) . '</strong>.</p>';
    if ($badgeNo !== '') {
        $intro .= '<div style="margin:0 0 8px;padding:14px 16px;border-radius:12px;background:#eef8ea;border:1px solid #cfe9c4">'
            . '<p style="margin:0;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#545857;font-weight:700">Operatore reception</p>'
            . '<p style="margin:6px 0 0;font-size:16px;line-height:1.4;color:#1a1f1c;font-weight:700">'
            . 'Conferma ingresso e prendi il badge n° ' . e($badgeNo) . '</p>'
            . '</div>';
    }

    $details = [
        ['label' => 'Dove', 'value' => $area . ($where !== '' ? ' — ' . $where : '')],
        ['label' => 'Referente', 'value' => (string) ($visit['host_name'] ?? '')],
    ];
    if ($badgeNo !== '') {
        $details[] = ['label' => 'Badge fisico', 'value' => 'n° ' . $badgeNo];
    }
    if (!empty($visit['title'])) {
        $details[] = ['label' => 'Appuntamento', 'value' => (string) $visit['title']];
    }

    $html = accMailBrandedHtml($lex['guest_mail_title'], $intro, $details, 'Ricevi questa mail perché sei il referente dell’ingresso.');
    $inline = [];
    $logo = accMailLogoPath();
    if ($logo !== '') {
        $cidName = accMailLogoCidName($logo);
        $inline[] = [
            'path' => $logo,
            'name' => $cidName,
            'mime' => accCompanyLogoMime($logo),
            'inline' => true,
            'contentId' => $cidName,
        ];
    }
    accSendMailRich($email, $subject, $text, $html, [], $inline);

    // WhatsApp al referente se Meta è collegato e c’è un cellulare host.
    if (function_exists('hqWhatsAppIsReady') && hqWhatsAppIsReady($pdo) && function_exists('hqWhatsAppSendHostAlert')) {
        $hostPhone = trim((string) ($visit['host_phone'] ?? ''));
        if ($hostPhone !== '') {
            $waGuest = $name
                . ($company !== '' ? ' (' . $company . ')' : '')
                . ' è arrivato in reception.';
            $waPlace = $area . ($where !== '' ? ' — ' . $where : '');
            if ($badgeNo !== '') {
                $waPlace .= ' · Badge n° ' . $badgeNo;
            }
            try {
                hqWhatsAppSendHostAlert($pdo, $hostPhone, $waGuest, $waPlace !== '' ? $waPlace : 'Vai in reception.');
            } catch (Throwable $e) {
                // non bloccare il check-in
            }
        }
    }
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,warning?:string,visit?:array}
 */
function accOpenWalkIn(PDO $pdo, array $in, ?array $gate, string $source): array
{
    $name = trim((string) ($in['visitor_name'] ?? ''));
    $company = trim((string) ($in['company'] ?? ''));
    $email = strtolower(trim((string) ($in['visitor_email'] ?? '')));
    $phone = trim((string) ($in['visitor_phone'] ?? ''));
    $categoryIn = (string) ($in['category'] ?? 'visitor');
    $category = in_array($categoryIn, ['consultant', 'employee', 'supplier', 'client'], true)
        ? $categoryIn
        : 'visitor';
    $areaIn = (string) ($in['area'] ?? 'office');
    $area = in_array($areaIn, ['office', 'warehouse', 'cantiere'], true) ? $areaIn : 'office';
    $notes = trim((string) ($in['notes'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'error' => 'Indica nome e cognome dell\'ospite.'];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email dell\'ospite non valida.'];
    }

    $reuse = null;
    $rfidPermanentId = null;
    $badgeToken = strtolower(trim((string) ($in['badge_token'] ?? '')));
    if ($badgeToken !== '') {
        $reuse = accBadgeByToken($pdo, $badgeToken);
        if (!$reuse) {
            return ['ok' => false, 'error' => 'Badge permanente non riconosciuto.'];
        }
        $personCat = (string) ($reuse['person_category'] ?? '');
        if (in_array($personCat, ['consultant', 'employee', 'supplier', 'client'], true)) {
            $category = $personCat;
        } elseif ($category === 'visitor') {
            $category = 'consultant';
        }
        if (!empty($reuse['full_name'])) {
            $name = (string) $reuse['full_name'];
            $company = $company !== '' ? $company : (string) ($reuse['company'] ?? '');
            $email = $email !== '' ? $email : strtolower((string) ($reuse['email'] ?? ''));
            $phone = $phone !== '' ? $phone : (string) ($reuse['phone'] ?? '');
        }
        $stRfid = $pdo->prepare(
            "SELECT id FROM rfid_badges WHERE digital_badge_id = ? AND status <> 'retired' LIMIT 1"
        );
        $stRfid->execute([(int) $reuse['id']]);
        $rfidPermanentId = (int) ($stRfid->fetchColumn() ?: 0) ?: null;
    }

    // Badge permanente: referente fisso se configurato, altrimenti scelto al totem.
    if ($reuse) {
        $badgeHost = accBadgeHost($reuse);
        if ($badgeHost) {
            $host = $badgeHost;
            $hostPhone = (string) $badgeHost['host_phone'];
        } else {
            $resolved = accResolveHostInput($in);
            if (empty($resolved['ok'])) {
                return ['ok' => false, 'error' => (string) ($resolved['error'] ?? 'Referente obbligatorio.')];
            }
            $host = $resolved['host'];
            $hostPhone = (string) ($host['host_phone'] ?? '');
        }
    } else {
        $resolved = accResolveHostInput($in);
        if (empty($resolved['ok'])) {
            return ['ok' => false, 'error' => (string) ($resolved['error'] ?? 'Referente obbligatorio.')];
        }
        $host = $resolved['host'];
        $hostPhone = (string) ($host['host_phone'] ?? '');
    }

    $zoneId = null;
    if ($area === 'warehouse' || $area === 'cantiere') {
        $zoneKey = $area === 'cantiere' ? 'cantiere_zone_id' : 'zone_id';
        $zid = (int) ($in[$zoneKey] ?? ($in['zone_id'] ?? 0));
        $zone = accZone($pdo, $zid, $area);
        if (!$zone) {
            return [
                'ok' => false,
                'error' => $area === 'cantiere'
                    ? 'Indica la zona di cantiere.'
                    : 'Indica la zona del magazzino.',
            ];
        }
        $place = (string) $zone['name'];
        $zoneId = (int) $zone['id'];
    } else {
        $placeRef = trim((string) ($in['place_ref'] ?? ''));
        $place = '';
        if (preg_match('/^o:(\d+)$/', $placeRef, $m)) {
            $zone = accZone($pdo, (int) $m[1], 'office');
            if (!$zone) {
                return ['ok' => false, 'error' => 'Indica l\'ufficio.'];
            }
            $place = (string) $zone['name'];
            $zoneId = (int) $zone['id'];
        } elseif (preg_match('/^r:(.+)$/u', $placeRef, $m)) {
            $place = trim($m[1]);
        } else {
            // Retrocompatibilità form precedenti.
            $place = trim((string) ($in['room_name'] ?? ''));
            if ($place === '') {
                $place = trim((string) ($in['place_office'] ?? ''));
            }
            $officeId = (int) ($in['office_id'] ?? 0);
            if ($officeId > 0) {
                $zone = accZone($pdo, $officeId, 'office');
                if ($zone) {
                    $place = (string) $zone['name'];
                    $zoneId = (int) $zone['id'];
                }
            }
        }
        if ($place === '') {
            return ['ok' => false, 'error' => 'Indica la sala riunioni o l\'ufficio.'];
        }
    }

    $isRelocate = !empty($in['relocate']);
    $privacy = accRequirePrivacyAck($in, !$isRelocate);
    if (empty($privacy['ok'])) {
        return ['ok' => false, 'error' => (string) ($privacy['error'] ?? 'Informativa privacy non confermata.')];
    }

    $personId = accSavePerson($pdo, $name, $company, $email, $phone, $category);
    if (function_exists('hqRefuseIfPersonBlocked')) {
        $blockedMsg = hqRefuseIfPersonBlocked($pdo, $personId);
        if ($blockedMsg !== null) {
            return ['ok' => false, 'error' => $blockedMsg];
        }
    }
    $open = accOpenVisitForPerson($pdo, $personId);
    if ($open && !$isRelocate) {
        $lexOpen = function_exists('hqSiteLexiconForVisit') ? hqSiteLexiconForVisit($pdo, $open) : hqSiteLexicon('office');
        return ['ok' => false, 'error' => 'Questa persona risulta già ' . $lexOpen['in_place'] . '.', 'visit' => $open];
    }
    if ($open && $isRelocate) {
        return accRelocate($pdo, (int) $open['id'], [
            'host_user_id' => $host['host_user_id'],
            'host_formazione_id' => $host['host_formazione_id'],
            'host_name' => $host['host_name'],
            'host_email' => $host['host_email'],
            'host_phone' => $hostPhone,
            'area' => $area,
            'place_label' => $place,
            'zone_id' => $zoneId,
            'gate_id' => $gate['id'] ?? $open['gate_id'],
        ]);
    }

    $branchId = (int) ($gate['sd_branch_id'] ?? 0);
    if ($branchId <= 0) {
        $branchId = (int) ($in['sd_branch_id'] ?? 0);
    }
    // Totem building: sede tecnica dal partner se ancora 0
    if (
        $branchId <= 0
        && function_exists('hqGateIsBuildingTotem')
        && is_array($gate)
        && hqGateIsBuildingTotem($gate)
        && function_exists('hqOrFirstAssignedBranchId')
    ) {
        $branchId = hqOrFirstAssignedBranchId($pdo, (int) ($gate['partner_id'] ?? 0));
    }
    if (!accIsKnownBranch($branchId)) {
        return ['ok' => false, 'error' => 'Indica la sede di questo ingresso.'];
    }
    $rfidCompanyId = function_exists('hqCompanyIdFromBranchId')
        ? hqCompanyIdFromBranchId($pdo, $branchId)
        : 0;
    $needsRfid = !$reuse; // ospiti senza badge personale prendono badge RFID dal pool
    $rfidGateId = is_array($gate) ? (int) ($gate['id'] ?? 0) : 0;
    if ($needsRfid && !accRfidNextAvailable($pdo, $rfidCompanyId, $rfidGateId, $branchId)) {
        return ['ok' => false, 'error' => 'Nessun badge fisico disponibile su questo ingresso. Aggiungine in Sedi → Badge.'];
    }
    // Badge permanente già emesso (anche sync da RFID dipendente/fornitore).
    $badge = $reuse
        ? $reuse
        : ['id' => null, 'code' => ''];
    $token = accToken();
    $now = accNow();
    $until = trim((string) ($in['expected_until'] ?? ''));
    $untilSql = null;
    if (preg_match('/^\d{2}:\d{2}$/', $until)) {
        $untilSql = (new DateTimeImmutable('today', accTimezone()))->format('Y-m-d') . ' ' . $until . ':00';
    }
    $pdo->prepare(
        'INSERT INTO visits (
            person_id, badge_id, badge_code, category, source, status, gate_id, sd_branch_id, branch_name,
            host_user_id, host_formazione_id, host_name, host_email, host_phone,
            area, place_label, zone_id, title, visitor_name, visitor_email, company, visitor_phone,
            expected_until, token, checked_in_at, notes, rfid_badge_id
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $personId,
        !empty($badge['id']) ? (int) $badge['id'] : null,
        (string) ($badge['code'] ?? ''),
        $category,
        $source,
        'in',
        isset($gate['id']) ? (int) $gate['id'] : null,
        $branchId,
        accBranchName($branchId),
        $host['host_user_id'],
        $host['host_formazione_id'],
        $host['host_name'],
        $host['host_email'],
        $hostPhone,
        $area,
        $place,
        $zoneId,
        '',
        $name,
        $email,
        $company,
        $phone,
        $untilSql,
        $token,
        $now,
        mb_substr($notes, 0, 500),
        $rfidPermanentId,
    ]);
    $visitId = (int) $pdo->lastInsertId();
    $rfidBadge = null;
    if ($needsRfid) {
        $assigned = accRfidAssignToVisit($pdo, $visitId, $rfidCompanyId);
        if (empty($assigned['ok'])) {
            $pdo->prepare('DELETE FROM visits WHERE id = ?')->execute([$visitId]);
            return ['ok' => false, 'error' => (string) ($assigned['error'] ?? 'Badge RFID non assegnato.')];
        }
        $rfidBadge = $assigned['badge'] ?? null;
    } elseif ($rfidPermanentId) {
        $rfidBadge = accRfidBadgeById($pdo, $rfidPermanentId);
    }
    $visit = accVisitById($pdo, $visitId);
    if ($visit) {
        $ackSource = $source === 'reception' ? 'reception' : 'kiosk';
        accRecordPrivacyAck(
            $pdo,
            $visitId,
            $name,
            $ackSource,
            isset($gate['id']) ? (int) $gate['id'] : null,
            $personId
        );
        $visit = accVisitById($pdo, $visitId) ?: $visit;
        accNotifyHost($pdo, $visit);
    }
    $warning = accWarehouseShiftNote((string) $host['host_email']);
    return ['ok' => true, 'visit' => $visit, 'warning' => $warning, 'rfid_badge' => $rfidBadge];
}

/** @param array<string,mixed> $fields */
function accRelocate(PDO $pdo, int $visitId, array $fields): array
{
    $visit = accVisitById($pdo, $visitId);
    if (!$visit || ($visit['status'] ?? '') !== 'in') {
        return ['ok' => false, 'error' => 'Visita non più aperta.'];
    }
    $pdo->prepare(
        'UPDATE visits SET host_user_id = ?, host_formazione_id = ?, host_name = ?, host_email = ?, host_phone = ?,
            area = ?, place_label = ?, zone_id = ?, gate_id = COALESCE(?, gate_id) WHERE id = ?'
    )->execute([
        $fields['host_user_id'],
        $fields['host_formazione_id'],
        $fields['host_name'],
        $fields['host_email'],
        $fields['host_phone'],
        $fields['area'],
        $fields['place_label'],
        $fields['zone_id'],
        $fields['gate_id'] ?? null,
        $visitId,
    ]);
    $fresh = accVisitById($pdo, $visitId);
    return ['ok' => true, 'visit' => $fresh, 'warning' => accWarehouseShiftNote((string) ($fresh['host_email'] ?? ''))];
}

/** @return array{ok:bool,error?:string,warning?:string,visit?:array} */
function accCheckInInvite(PDO $pdo, array $visit, ?array $gate, array $in): array
{
    if (($visit['status'] ?? '') === 'cancelled') {
        return ['ok' => false, 'error' => 'Questo invito è stato annullato.'];
    }
    if (($visit['status'] ?? '') === 'out') {
        return ['ok' => false, 'error' => 'Questa visita è già chiusa.'];
    }
    if (($visit['status'] ?? '') === 'in') {
        $lexHere = function_exists('hqSiteLexiconForVisit') ? hqSiteLexiconForVisit($pdo, $visit) : hqSiteLexicon('office');
        return ['ok' => true, 'visit' => $visit, 'warning' => 'Sei già registrato ' . $lexHere['in_place'] . '.'];
    }
    $privacy = accRequirePrivacyAck($in, true);
    if (empty($privacy['ok'])) {
        return ['ok' => false, 'error' => (string) ($privacy['error'] ?? 'Informativa privacy non confermata.')];
    }
    $name = trim((string) ($in['visitor_name'] ?? ''));
    if ($name === '' || accLooksLikeEmail($name)) {
        $fallback = trim((string) ($visit['visitor_name'] ?? ''));
        if ($name === '' && $fallback !== '' && !accLooksLikeEmail($fallback)) {
            $name = $fallback;
        }
    }
    if ($name === '' || accLooksLikeEmail($name)) {
        return ['ok' => false, 'error' => 'Indica nome e cognome dell\'ospite (non l\'email).'];
    }
    $company = trim((string) ($in['company'] ?? ''));
    if ($company === '') {
        $company = (string) ($visit['company'] ?? '');
    }
    $phone = trim((string) ($in['visitor_phone'] ?? ''));
    $email = strtolower((string) ($visit['visitor_email'] ?? ''));
    $category = (string) ($visit['category'] ?? 'visitor');
    $person = accFindPerson($pdo, $email, $name);
    if ($person && ($person['category'] ?? '') === 'consultant') {
        $category = 'consultant';
    }
    $personId = accSavePerson($pdo, $name, $company, $email, $phone !== '' ? $phone : (string) ($visit['visitor_phone'] ?? ''), $category);
    if (function_exists('hqRefuseIfPersonBlocked')) {
        $blockedMsg = hqRefuseIfPersonBlocked($pdo, $personId);
        if ($blockedMsg !== null) {
            return ['ok' => false, 'error' => $blockedMsg];
        }
    }
    $rfidCompanyId = 0;
    if (function_exists('hqTenantCompanyIdFromVisit')) {
        $rfidCompanyId = hqTenantCompanyIdFromVisit($pdo, $visit);
    }
    $inviteGateId = is_array($gate) ? (int) ($gate['id'] ?? 0) : 0;
    $inviteBranchId = is_array($gate) ? (int) ($gate['sd_branch_id'] ?? 0) : (int) ($visit['sd_branch_id'] ?? 0);
    if (!accRfidNextAvailable($pdo, $rfidCompanyId, $inviteGateId, $inviteBranchId)) {
        return ['ok' => false, 'error' => 'Nessun badge fisico disponibile su questo ingresso. Aggiungine in Sedi → Badge.'];
    }
    $now = accNow();
    $pdo->prepare(
        "UPDATE visits SET person_id = ?, category = ?, status = 'in',
            gate_id = ?, visitor_name = ?, company = ?, visitor_phone = ?, checked_in_at = ?
         WHERE id = ? AND status = 'expected'"
    )->execute([
        $personId,
        $category,
        $gate['id'] ?? null,
        $name,
        $company,
        $phone,
        $now,
        (int) $visit['id'],
    ]);
    $fresh = accVisitById($pdo, (int) $visit['id']);
    if (!$fresh || ($fresh['status'] ?? '') !== 'in') {
        return ['ok' => false, 'error' => 'Check-in non riuscito.'];
    }
    $assigned = accRfidAssignToVisit($pdo, (int) $fresh['id'], $rfidCompanyId);
    if (empty($assigned['ok'])) {
        $pdo->prepare(
            "UPDATE visits SET status = 'expected', checked_in_at = NULL, person_id = NULL WHERE id = ?"
        )->execute([(int) $fresh['id']]);
        return ['ok' => false, 'error' => (string) ($assigned['error'] ?? 'Badge RFID non assegnato.')];
    }
    $fresh = accVisitById($pdo, (int) $fresh['id']);
    if ($fresh) {
        accRecordPrivacyAck(
            $pdo,
            (int) $fresh['id'],
            $name,
            'kiosk',
            isset($gate['id']) ? (int) $gate['id'] : null,
            $personId
        );
        $fresh = accVisitById($pdo, (int) $fresh['id']) ?: $fresh;
        accNotifyHost($pdo, $fresh);
    }
    $warning = accVisitWindowWarning($visit);
    $shift = accWarehouseShiftNote((string) ($visit['host_email'] ?? ''), (string) ($visit['expected_from'] ?? ''));
    if ($shift !== '') {
        $warning = trim($warning . ' ' . $shift);
    }
    if (function_exists('hqEventCapacityWarning') && $fresh) {
        $capWarn = hqEventCapacityWarning($pdo, $fresh);
        if ($capWarn !== '') {
            $warning = trim($warning . ' ' . $capWarn);
        }
    }
    return ['ok' => true, 'visit' => $fresh, 'warning' => $warning, 'rfid_badge' => $assigned['badge'] ?? null];
}

function accVisitWindowWarning(array $visit): string
{
    $now = new DateTimeImmutable('now', accTimezone());
    $from = !empty($visit['expected_from']) ? new DateTimeImmutable((string) $visit['expected_from'], accTimezone()) : null;
    $until = !empty($visit['expected_until']) ? new DateTimeImmutable((string) $visit['expected_until'], accTimezone()) : null;
    if ($from && $now < $from->modify('-90 minutes')) {
        return 'Sei in anticipo rispetto all\'appuntamento.';
    }
    if ($until && $now > $until->modify('+30 minutes')) {
        return 'L\'orario dell\'appuntamento è passato. Il referente è comunque avvisato.';
    }
    return '';
}

/** @return array{ok:bool,error?:string,visit?:array} */
function accCheckOut(PDO $pdo, int $visitId): array
{
    $visit = accVisitById($pdo, $visitId);
    if (!$visit || ($visit['status'] ?? '') !== 'in') {
        return ['ok' => false, 'error' => 'Nessuna presenza aperta da chiudere.'];
    }
    $pdo->prepare("UPDATE visits SET status = 'out', checked_out_at = ? WHERE id = ?")->execute([accNow(), $visitId]);
    accRfidReleaseFromVisit($pdo, $visitId);
    if (($visit['category'] ?? '') === 'visitor' && !empty($visit['badge_id'])) {
        $pdo->prepare("UPDATE badges SET status = 'returned' WHERE id = ? AND category = 'visitor'")
            ->execute([(int) $visit['badge_id']]);
    }
    $fresh = accVisitById($pdo, $visitId);
    return ['ok' => true, 'visit' => $fresh];
}

function accSyncFromSd(PDO $acc, PDO $sd): int
{
    try {
        $st = $sd->query(
            "SELECT b.id AS booking_id, b.branch_id, b.title, b.starts_at, b.ends_at, b.status,
                    b.invite_badge,
                    r.name AS room_name, br.name AS branch_name,
                    u.id AS host_user_id, u.full_name AS host_name, u.email AS host_email,
                    a.id AS attendee_id, a.email, a.display_name, a.kind
             FROM meeting_bookings b
             INNER JOIN meeting_rooms r ON r.id = b.room_id
             INNER JOIN branches br ON br.id = b.branch_id
             INNER JOIN users u ON u.id = b.created_by
             INNER JOIN meeting_booking_attendees a ON a.booking_id = b.id
             WHERE b.ends_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
               AND b.starts_at < DATE_ADD(NOW(), INTERVAL 14 DAY)
               AND b.status IN ('confirmed','cancelled','rejected','pending_approval')"
        );
        $rows = $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        // Colonna invite_badge assente (SD non migrato): nessun sync forzato.
        return 0;
    }
    $byBooking = [];
    foreach ($rows as $row) {
        $id = (int) $row['booking_id'];
        if (!isset($byBooking[$id])) {
            $byBooking[$id] = [
                'id' => $id,
                'branch_id' => (int) $row['branch_id'],
                'branch_name' => (string) $row['branch_name'],
                'title' => (string) $row['title'],
                'starts_at' => (string) $row['starts_at'],
                'ends_at' => (string) $row['ends_at'],
                'status' => (string) $row['status'],
                'invite_badge' => (int) ($row['invite_badge'] ?? 0),
                'room_name' => (string) $row['room_name'],
                'created_by' => (int) $row['host_user_id'],
                'creator_name' => (string) $row['host_name'],
                'creator_email' => (string) $row['host_email'],
                'attendees' => [],
            ];
        }
        $byBooking[$id]['attendees'][] = [
            'id' => (int) $row['attendee_id'],
            'email' => (string) $row['email'],
            'display_name' => (string) $row['display_name'],
            'kind' => (string) $row['kind'],
        ];
    }
    $n = 0;
    foreach ($byBooking as $booking) {
        accSyncBooking($acc, $booking, $booking['attendees'], null);
        $n++;
    }
    return $n;
}

/**
 * @param array<string,mixed> $booking
 * @param list<array<string,mixed>> $attendees
 */
/** @return array{qr_sent:int,qr_failed:int} */
function accSyncBooking(PDO $acc, array $booking, array $attendees, ?PDO $mailPdo): array
{
    $qrSent = 0;
    $qrFailed = 0;
    $bookingId = (int) ($booking['id'] ?? 0);
    if ($bookingId <= 0) {
        return ['qr_sent' => 0, 'qr_failed' => 0];
    }
    $confirmed = (($booking['status'] ?? '') === 'confirmed');
    // Opzionale: solo se in Prenotazione sale è spuntato "Crea badge di invito".
    $wantBadge = !empty($booking['invite_badge']);
    $kept = [];
    if ($confirmed && $wantBadge) {
        foreach ($attendees as $attendee) {
            if (($attendee['kind'] ?? '') !== 'external') {
                continue;
            }
            $email = strtolower(trim((string) ($attendee['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $attendeeId = (int) ($attendee['id'] ?? 0);
            if ($attendeeId <= 0) {
                continue;
            }
            $kept[] = $attendeeId;
            $visit = accUpsertInvite($acc, $booking, $attendee, $email);
            // Con $mailPdo (hook da Prenotazione sale / Reinvia inviti) si (ri)invia sempre il QR
            // se il badge è attivo. Il sync periodico passa mailPdo=null e non manda posta.
            if ($mailPdo && $visit && ($visit['status'] ?? '') === 'expected') {
                $visit = accEnsureInviteCode($acc, $visit);
                if (accSendInviteMail($mailPdo, $visit)) {
                    $acc->prepare('UPDATE visits SET qr_sent_at = ? WHERE id = ?')->execute([accNow(), (int) $visit['id']]);
                    $qrSent++;
                } else {
                    $qrFailed++;
                }
            }
        }
    }
    $st = $acc->prepare("SELECT id, sd_attendee_id, status FROM visits WHERE sd_booking_id = ? AND status = 'expected'");
    $st->execute([$bookingId]);
    foreach ($st->fetchAll() ?: [] as $row) {
        $attendeeId = (int) ($row['sd_attendee_id'] ?? 0);
        if (!$confirmed || !$wantBadge || !in_array($attendeeId, $kept, true)) {
            $acc->prepare("UPDATE visits SET status = 'cancelled', qr_sent_at = NULL WHERE id = ? AND status = 'expected'")
                ->execute([(int) $row['id']]);
        }
    }
    return ['qr_sent' => $qrSent, 'qr_failed' => $qrFailed];
}

/** @param array<string,mixed> $booking @param array<string,mixed> $attendee */
function accUpsertInvite(PDO $acc, array $booking, array $attendee, string $email): ?array
{
    $attendeeId = (int) $attendee['id'];
    $bookingId = (int) $booking['id'];
    $st = $acc->prepare('SELECT * FROM visits WHERE sd_booking_id = ? AND sd_attendee_id = ? LIMIT 1');
    $st->execute([$bookingId, $attendeeId]);
    $existing = $st->fetch() ?: null;
    $name = trim((string) ($attendee['display_name'] ?? ''));
    if ($name === '' || accLooksLikeEmail($name) || strcasecmp($name, $email) === 0) {
        $kept = is_array($existing) ? trim((string) ($existing['visitor_name'] ?? '')) : '';
        if ($kept !== '' && !accLooksLikeEmail($kept) && strcasecmp($kept, $email) !== 0) {
            $name = $kept;
        } else {
            // L’email resta in visitor_email; il nome reale si chiede al ritiro badge.
            $name = '';
        }
    }
    $person = accFindPerson($acc, $email, $name);
    $category = ($person && ($person['category'] ?? '') === 'consultant') ? 'consultant' : 'visitor';
    $fields = [
        (int) ($booking['branch_id'] ?? 0),
        (string) ($booking['branch_name'] ?? ''),
        (int) ($booking['created_by'] ?? 0) ?: null,
        (string) ($booking['creator_name'] ?? ''),
        strtolower(trim((string) ($booking['creator_email'] ?? ''))),
        (string) ($booking['room_name'] ?? 'Sala riunioni'),
        (string) ($booking['title'] ?? ''),
        $name,
        $email,
        $category,
        $booking['starts_at'] ?? null,
        $booking['ends_at'] ?? null,
    ];
    if ($existing) {
        if (in_array($existing['status'], ['in', 'out'], true)) {
            return accEnsureInviteCode($acc, $existing);
        }
        $acc->prepare(
            "UPDATE visits SET sd_branch_id = ?, branch_name = ?, host_user_id = ?, host_name = ?, host_email = ?,
                place_label = ?, title = ?, visitor_name = ?, visitor_email = ?, category = ?,
                expected_from = ?, expected_until = ?, status = 'expected', area = 'office'
             WHERE id = ?"
        )->execute([...$fields, (int) $existing['id']]);
        $fresh = accVisitById($acc, (int) $existing['id']);
        return $fresh ? accEnsureInviteCode($acc, $fresh) : null;
    }
    $token = accToken();
    $inviteCode = accNewInviteCode($acc);
    $acc->prepare(
        "INSERT INTO visits (
            sd_branch_id, branch_name, host_user_id, host_name, host_email, place_label, title,
            visitor_name, visitor_email, category, expected_from, expected_until,
            token, invite_code, sd_booking_id, sd_attendee_id, source, status, area
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'invite','expected','office')"
    )->execute([...$fields, $token, $inviteCode, $bookingId, $attendeeId]);
    return accVisitById($acc, (int) $acc->lastInsertId());
}

function accSendInviteMail(PDO $mailPdo, array $visit): bool
{
    // Inviti evento: template dedicato (conferma registrazione + sede/orario).
    if (!empty($visit['event_id']) && function_exists('hqEventSendInviteMail')) {
        return hqEventSendInviteMail($mailPdo, $visit);
    }

    $url = function_exists('hqMailAppUrl')
        ? hqMailAppUrl($mailPdo, 'pass.php?t=' . $visit['token'])
        : accAppUrl('pass.php?t=' . $visit['token']);
    $code = accNormalizeInviteCode((string) ($visit['invite_code'] ?? ''));
    $when = accFormatWhen((string) ($visit['expected_from'] ?? ''));
    if (!empty($visit['expected_until'])) {
        $when .= ' – ' . date('H:i', strtotime((string) $visit['expected_until']));
    }
    $lexInvite = function_exists('hqSiteLexiconForVisit') ? hqSiteLexiconForVisit($mailPdo, $visit) : hqSiteLexicon('office');
    $subject = $lexInvite['entry_mail_title'] . ' — ' . ($visit['title'] !== '' ? $visit['title'] : 'appuntamento');
    $greet = accVisitorDisplayName($visit, '');
    $hello = $greet !== '' ? ('Ciao ' . $greet) : 'Ciao';
    $text = "{$hello},\n\n"
        . "ti aspettiamo" . ($when !== '—' ? " il {$when}" : '') . ".\n"
        . "Sala: {$visit['place_label']}\n"
        . "Referente: {$visit['host_name']}\n\n"
        . "All'ingresso " . $lexInvite['in_place'] . ":\n"
        . "- Pass (apri sul telefono e mostra il QR):\n{$url}\n"
        . ($code !== '' ? "- Codice invito (se il QR non si legge, digitalo al totem): {$code}\n" : '')
        . "- In alternativa usa l'allegato ingresso-qr.png\n";
    $intro = '<p style="margin:0 0 10px">' . e($hello) . ',</p>'
        . '<p style="margin:0 0 10px">All\'ingresso puoi:</p><ul style="margin:0 0 12px;padding-left:18px">'
        . '<li>aprire il <a href="' . e($url) . '">pass sul telefono</a> e mostrare il QR al totem;</li>'
        . ($code !== ''
            ? '<li>digitare al totem il <strong>codice invito</strong>: '
              . '<span style="font-size:1.2em;letter-spacing:.12em;font-weight:700">' . e($code) . '</span>;</li>'
            : '')
        . '<li>oppure usare l\'allegato <em>ingresso-qr.png</em>.</li></ul>'
        . '<p style="margin:0 0 6px"><a href="' . e($url) . '">' . e($url) . '</a></p>';
    $pngPath = null;
    $qrPayload = function_exists('hqMailAppUrl')
        ? hqMailAppUrl($mailPdo, 't.php?t=' . rawurlencode((string) $visit['token']))
        : accQrVisitPayload((string) $visit['token']);
    $png = accQrPng($qrPayload);
    $attachments = [];
    if ($png) {
        $pngPath = tempnam(sys_get_temp_dir(), 'accqr');
        if ($pngPath !== false) {
            $file = $pngPath . '.png';
            file_put_contents($file, $png);
            $attachments[] = [
                'path' => $file,
                'name' => 'ingresso-qr.png',
                'mime' => 'image/png',
                'inline' => true,
                'contentId' => 'hostiq-qr',
            ];
            $intro .= '<p style="text-align:center;margin:18px 0">'
                . '<img src="cid:hostiq-qr" alt="QR ingresso" width="280" height="280" '
                . 'style="width:280px;height:280px;max-width:92%;border:8px solid #fff;background:#fff;display:inline-block"/></p>';
        }
    }
    $details = [
        ['label' => 'Ospite', 'value' => $greet !== '' ? $greet : (string) ($visit['visitor_email'] ?? '')],
        ['label' => 'Referente', 'value' => (string) $visit['host_name']],
        ['label' => 'Sala', 'value' => (string) $visit['place_label']],
        ['label' => 'Quando', 'value' => $when],
    ];
    if ($code !== '') {
        $details[] = ['label' => 'Codice invito', 'value' => $code];
    }
    $details[] = ['label' => 'Link pass', 'value' => $url];
    $companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    $html = function_exists('accMailBrandedHtml')
        ? accMailBrandedHtml('QR e codice per l\'ingresso', $intro, $details, 'Pass di ingresso automatico.', true, $companyId > 0 ? $companyId : null)
        : $intro;
    $ok = false;
    if (function_exists('accSendMailRich')) {
        $ok = !empty(accSendMailRich((string) $visit['visitor_email'], $subject, $text, $html, $attachments, [], null, 'booking_qr')['ok']);
    } else {
        $ok = accSendMail((string) $visit['visitor_email'], $subject, $text, $html, $attachments)['ok'] ?? false;
    }
    if ($pngPath) {
        @unlink($pngPath);
        @unlink($pngPath . '.png');
    }
    return $ok;
}

/** @return list<array<string,mixed>> */
function accConsultantBadges(PDO $pdo): array
{
    return $pdo->query(
        "SELECT b.*, p.full_name, p.company, p.email, p.phone
         FROM badges b
         LEFT JOIN people p ON p.id = b.person_id
         WHERE b.category = 'consultant'
         ORDER BY FIELD(b.status, 'issued', 'returned', 'retired'), p.full_name, b.code"
    )->fetchAll() ?: [];
}

function accGetConsultantBadge(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare(
        "SELECT b.*, p.full_name, p.company, p.email, p.phone
         FROM badges b
         LEFT JOIN people p ON p.id = b.person_id
         WHERE b.id = ? AND b.category = 'consultant'
         LIMIT 1"
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function accNormalizeBadgeCode(string $code): string
{
    $code = strtoupper(trim($code));
    $code = preg_replace('/\s+/', '', $code) ?? '';
    return $code;
}

/**
 * @param array<string,mixed> $hostIn
 * @return array{ok:bool,error?:string,badge?:array}
 */
function accCreateConsultantBadge(
    PDO $pdo,
    string $name,
    string $company,
    string $email,
    string $phone,
    string $code,
    array $hostIn
): array {
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Nome e cognome obbligatori.'];
    }
    $email = strtolower(trim($email));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email non valida.'];
    }
    $resolved = accResolveHostInput($hostIn);
    if (empty($resolved['ok'])) {
        return ['ok' => false, 'error' => 'Imposta il referente interno del consulente.'];
    }
    $host = $resolved['host'];
    $code = accNormalizeBadgeCode($code);
    if ($code === '') {
        $code = accNextBadgeCode($pdo, 'consultant');
    } elseif (!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,30}$/', $code)) {
        return ['ok' => false, 'error' => 'Codice badge non valido.'];
    } else {
        $st = $pdo->prepare('SELECT id FROM badges WHERE code = ? LIMIT 1');
        $st->execute([$code]);
        if ($st->fetch()) {
            return ['ok' => false, 'error' => 'Questo codice badge è già in uso.'];
        }
    }

    $personId = accSavePerson($pdo, $name, trim($company), $email, trim($phone), 'consultant');
    if (function_exists('hqRefuseIfPersonBlocked')) {
        $blockedMsg = hqRefuseIfPersonBlocked($pdo, $personId);
        if ($blockedMsg !== null) {
            return ['ok' => false, 'error' => $blockedMsg];
        }
    }
    $open = $pdo->prepare(
        "SELECT id FROM badges WHERE person_id = ? AND category = 'consultant' AND status = 'issued' LIMIT 1"
    );
    $open->execute([$personId]);
    if ($open->fetch()) {
        return ['ok' => false, 'error' => 'Questa persona ha già un badge consulente attivo.'];
    }

    $token = accToken();
    $pdo->prepare(
        "INSERT INTO badges (
            code, token, category, person_id, status,
            host_user_id, host_formazione_id, host_name, host_email, host_phone
         ) VALUES (?, ?, 'consultant', ?, 'issued', ?, ?, ?, ?, ?)"
    )->execute([
        $code,
        $token,
        $personId,
        $host['host_user_id'],
        $host['host_formazione_id'],
        $host['host_name'],
        $host['host_email'],
        $host['host_phone'],
    ]);
    $badge = accGetConsultantBadge($pdo, (int) $pdo->lastInsertId());
    return ['ok' => true, 'badge' => $badge ?: []];
}

/**
 * @param array<string,mixed> $hostIn
 * @return array{ok:bool,error?:string,badge?:array}
 */
function accUpdateConsultantBadge(
    PDO $pdo,
    int $id,
    string $name,
    string $company,
    string $email,
    string $phone,
    string $code,
    string $status,
    array $hostIn
): array {
    $badge = accGetConsultantBadge($pdo, $id);
    if (!$badge) {
        return ['ok' => false, 'error' => 'Badge non trovato.'];
    }
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Nome e cognome obbligatori.'];
    }
    $email = strtolower(trim($email));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email non valida.'];
    }
    if (!in_array($status, ['issued', 'retired'], true)) {
        return ['ok' => false, 'error' => 'Stato non valido.'];
    }
    $resolved = accResolveHostInput($hostIn);
    if (empty($resolved['ok'])) {
        return ['ok' => false, 'error' => 'Imposta il referente interno del consulente.'];
    }
    $host = $resolved['host'];
    $code = accNormalizeBadgeCode($code);
    if ($code === '') {
        $code = (string) $badge['code'];
    } elseif (!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,30}$/', $code)) {
        return ['ok' => false, 'error' => 'Codice badge non valido.'];
    } else {
        $st = $pdo->prepare('SELECT id FROM badges WHERE code = ? AND id <> ? LIMIT 1');
        $st->execute([$code, $id]);
        if ($st->fetch()) {
            return ['ok' => false, 'error' => 'Questo codice badge è già in uso.'];
        }
    }

    if ($status === 'issued') {
        $personId = (int) ($badge['person_id'] ?? 0);
        $open = $pdo->prepare(
            "SELECT id FROM badges
             WHERE person_id = ? AND category = 'consultant' AND status = 'issued' AND id <> ?
             LIMIT 1"
        );
        $open->execute([$personId, $id]);
        if ($open->fetch()) {
            return ['ok' => false, 'error' => 'Questa persona ha già un altro badge attivo.'];
        }
    }

    $personId = (int) ($badge['person_id'] ?? 0);
    if ($personId > 0) {
        $pdo->prepare(
            "UPDATE people SET full_name = ?, company = ?, email = ?, phone = ?, category = 'consultant' WHERE id = ?"
        )->execute([$name, trim($company), $email, trim($phone), $personId]);
    } else {
        $personId = accSavePerson($pdo, $name, trim($company), $email, trim($phone), 'consultant');
        $pdo->prepare('UPDATE badges SET person_id = ? WHERE id = ?')->execute([$personId, $id]);
    }
    if (function_exists('hqRefuseIfPersonBlocked')) {
        $blockedMsg = hqRefuseIfPersonBlocked($pdo, $personId);
        if ($blockedMsg !== null) {
            return ['ok' => false, 'error' => $blockedMsg];
        }
    }

    $pdo->prepare(
        'UPDATE badges SET code = ?, status = ?,
            host_user_id = ?, host_formazione_id = ?, host_name = ?, host_email = ?, host_phone = ?
         WHERE id = ?'
    )->execute([
        $code,
        $status,
        $host['host_user_id'],
        $host['host_formazione_id'],
        $host['host_name'],
        $host['host_email'],
        $host['host_phone'],
        $id,
    ]);
    return ['ok' => true, 'badge' => accGetConsultantBadge($pdo, $id) ?: []];
}

/** @return array<string,mixed> */
function accBadgeHostInputFromRow(array $badge): array
{
    return [
        'host_user_id' => $badge['host_user_id'] ?? '',
        'host_formazione_id' => $badge['host_formazione_id'] ?? '',
        'host_name' => $badge['host_name'] ?? '',
        'host_email' => $badge['host_email'] ?? '',
        'host_phone' => $badge['host_phone'] ?? '',
    ];
}

function accDeleteConsultantBadge(PDO $pdo, int $id): void
{
    $badge = accGetConsultantBadge($pdo, $id);
    if (!$badge) {
        throw new InvalidArgumentException('Badge non trovato.');
    }
    $open = $pdo->prepare("SELECT id FROM visits WHERE badge_id = ? AND status = 'in' LIMIT 1");
    $open->execute([$id]);
    if ($open->fetch()) {
        throw new InvalidArgumentException('Non puoi eliminare un badge di un consulente ancora in sede. Registra prima l\'uscita.');
    }
    $pdo->prepare('UPDATE visits SET badge_id = NULL WHERE badge_id = ?')->execute([$id]);
    $pdo->prepare("DELETE FROM badges WHERE id = ? AND category = 'consultant'")->execute([$id]);
}

function accBadgeStatusLabel(string $status): string
{
    return [
        'issued' => 'Attivo',
        'returned' => 'Restituito',
        'retired' => 'Disattivo',
    ][$status] ?? $status;
}
