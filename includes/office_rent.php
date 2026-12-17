<?php

declare(strict_types=1);

/**
 * Office Rent: partner landlord → spazi assegnati agli affittuari (tenant).
 */

function hqOfficeRentEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (function_exists('hqPartnersEnsureSchema')) {
        hqPartnersEnsureSchema($pdo);
    }

    try {
        $col = $pdo->query("SHOW COLUMNS FROM partners LIKE 'kind'")->fetch();
        if (!$col) {
            $pdo->exec(
                "ALTER TABLE partners
                 ADD COLUMN kind ENUM('reseller','office_rent') NOT NULL DEFAULT 'reseller' AFTER status"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS or_spaces (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          partner_id INT UNSIGNED NOT NULL,
          code VARCHAR(32) NOT NULL DEFAULT '',
          name VARCHAR(160) NOT NULL,
          space_kind ENUM('office','meeting_room') NOT NULL DEFAULT 'office',
          floor_label VARCHAR(64) NOT NULL DEFAULT '',
          notes VARCHAR(255) NOT NULL DEFAULT '',
          assigned_company_id INT UNSIGNED NULL,
          tenant_branch_id INT UNSIGNED NULL,
          tenant_room_id INT UNSIGNED NULL,
          status ENUM('active','inactive') NOT NULL DEFAULT 'active',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          INDEX idx_or_spaces_partner (partner_id, status),
          INDEX idx_or_spaces_company (assigned_company_id),
          UNIQUE KEY uq_or_spaces_partner_code (partner_id, code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $col = $pdo->query("SHOW COLUMNS FROM gates LIKE 'partner_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE gates ADD COLUMN partner_id INT UNSIGNED NULL AFTER sd_branch_id');
            $pdo->exec('ALTER TABLE gates ADD INDEX idx_gates_partner (partner_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    hqOrEnsureKioskMediaPartnerColumn($pdo);
}

function hqPartnerKind(array|string|null $partnerOrKind): string
{
    if (is_string($partnerOrKind)) {
        return $partnerOrKind === 'office_rent' ? 'office_rent' : 'reseller';
    }
    if (is_array($partnerOrKind)) {
        return (($partnerOrKind['kind'] ?? '') === 'office_rent') ? 'office_rent' : 'reseller';
    }
    return 'reseller';
}

function hqPartnerIsOfficeRent(array|null $partner): bool
{
    return hqPartnerKind($partner) === 'office_rent';
}

function hqGateIsBuildingTotem(array $gate): bool
{
    return (int) ($gate['partner_id'] ?? 0) > 0;
}

/**
 * @return list<array<string,mixed>>
 */
function hqOrSpaces(PDO $pdo, int $partnerId, bool $activeOnly = true): array
{
    hqOfficeRentEnsureSchema($pdo);
    if ($partnerId <= 0) {
        return [];
    }
    $sql = 'SELECT s.*, c.name AS company_name
            FROM or_spaces s
            LEFT JOIN companies c ON c.id = s.assigned_company_id
            WHERE s.partner_id = ?';
    $args = [$partnerId];
    if ($activeOnly) {
        $sql .= " AND s.status = 'active'";
    }
    $sql .= ' ORDER BY s.name ASC';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

/**
 * Spazi assegnati per company_id (solo attivi con assegnazione).
 *
 * @return array<int, list<array<string,mixed>>>
 */
function hqOrSpacesByCompany(PDO $pdo, int $partnerId): array
{
    $map = [];
    foreach (hqOrSpaces($pdo, $partnerId, true) as $s) {
        $cid = (int) ($s['assigned_company_id'] ?? 0);
        if ($cid <= 0) {
            continue;
        }
        if (!isset($map[$cid])) {
            $map[$cid] = [];
        }
        $map[$cid][] = $s;
    }
    return $map;
}

/**
 * KPI rapidi console landlord.
 *
 * @return array{tenants:int,spaces:int,assigned:int,free:int,gates:int}
 */
function hqOrLandlordStats(PDO $pdo, int $partnerId, int $tenantCount = 0): array
{
    $spaces = hqOrSpaces($pdo, $partnerId, true);
    $assigned = 0;
    foreach ($spaces as $s) {
        if ((int) ($s['assigned_company_id'] ?? 0) > 0) {
            $assigned++;
        }
    }
    $n = count($spaces);
    return [
        'tenants' => $tenantCount,
        'spaces' => $n,
        'assigned' => $assigned,
        'free' => max(0, $n - $assigned),
        'gates' => count(hqOrBuildingGates($pdo, $partnerId)),
    ];
}

function hqOrSpaceById(PDO $pdo, int $id, int $partnerId = 0): ?array
{
    hqOfficeRentEnsureSchema($pdo);
    if ($id <= 0) {
        return null;
    }
    if ($partnerId > 0) {
        $st = $pdo->prepare('SELECT * FROM or_spaces WHERE id = ? AND partner_id = ? LIMIT 1');
        $st->execute([$id, $partnerId]);
    } else {
        $st = $pdo->prepare('SELECT * FROM or_spaces WHERE id = ? LIMIT 1');
        $st->execute([$id]);
    }
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,id?:int}
 */
function hqOrSpaceSave(PDO $pdo, int $partnerId, array $in, int $id = 0): array
{
    hqOfficeRentEnsureSchema($pdo);
    if ($partnerId <= 0) {
        return ['ok' => false, 'error' => 'Partner non valido.'];
    }
    $name = trim((string) ($in['name'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'error' => 'Nome spazio obbligatorio.'];
    }
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    if ($code === '') {
        $code = preg_replace('/[^A-Z0-9]+/', '', strtoupper(substr($name, 0, 12))) ?: ('S' . time());
    }
    $kind = (($in['space_kind'] ?? '') === 'meeting_room') ? 'meeting_room' : 'office';
    $floor = mb_substr(trim((string) ($in['floor_label'] ?? '')), 0, 64);
    $notes = mb_substr(trim((string) ($in['notes'] ?? '')), 0, 255);
    $status = (($in['status'] ?? '') === 'inactive') ? 'inactive' : 'active';

    try {
        if ($id > 0) {
            $row = hqOrSpaceById($pdo, $id, $partnerId);
            if (!$row) {
                return ['ok' => false, 'error' => 'Spazio non trovato.'];
            }
            $pdo->prepare(
                'UPDATE or_spaces SET code=?, name=?, space_kind=?, floor_label=?, notes=?, status=?
                 WHERE id=? AND partner_id=?'
            )->execute([$code, $name, $kind, $floor, $notes, $status, $id, $partnerId]);
            return ['ok' => true, 'id' => $id];
        }
        $pdo->prepare(
            'INSERT INTO or_spaces (partner_id, code, name, space_kind, floor_label, notes, status)
             VALUES (?,?,?,?,?,?,?)'
        )->execute([$partnerId, $code, $name, $kind, $floor, $notes, $status]);
        return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
    } catch (Throwable $e) {
        if (str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), 'uq_or_spaces')) {
            return ['ok' => false, 'error' => 'Codice spazio già usato.'];
        }
        return ['ok' => false, 'error' => 'Salvataggio spazio non riuscito.'];
    }
}

/**
 * Assegna (o toglie) uno spazio a un affittuario: sincronizza sede/sala nel tenant.
 *
 * @return array{ok:bool,error?:string}
 */
function hqOrSpaceAssign(PDO $pdo, int $partnerId, int $spaceId, int $companyId): array
{
    hqOfficeRentEnsureSchema($pdo);
    $space = hqOrSpaceById($pdo, $spaceId, $partnerId);
    if (!$space) {
        return ['ok' => false, 'error' => 'Spazio non trovato.'];
    }
    if ($companyId > 0) {
        if (!function_exists('hqPartnerOwnsCompany') || !hqPartnerOwnsCompany($pdo, $partnerId, $companyId)) {
            return ['ok' => false, 'error' => 'Azienda non nel tuo canale.'];
        }
    }

    $prevCompany = (int) ($space['assigned_company_id'] ?? 0);
    $branchId = (int) ($space['tenant_branch_id'] ?? 0);
    $roomId = (int) ($space['tenant_room_id'] ?? 0);

    if ($companyId <= 0) {
        $pdo->prepare(
            'UPDATE or_spaces SET assigned_company_id = NULL WHERE id = ? AND partner_id = ?'
        )->execute([$spaceId, $partnerId]);
        return ['ok' => true];
    }

    if (!function_exists('hqSaveBranch')) {
        return ['ok' => false, 'error' => 'Modulo sedi non disponibile.'];
    }

    $branchName = (string) $space['name'];
    $floor = trim((string) ($space['floor_label'] ?? ''));
    $addr = $floor !== '' ? ('Piano/zona: ' . $floor) : '';

    try {
        if ($branchId > 0 && $prevCompany === $companyId) {
            hqSaveBranch($pdo, [
                'company_id' => $companyId,
                'name' => $branchName,
                'code' => (string) $space['code'],
                'address' => $addr,
                'status' => ((string) ($space['status'] ?? '') === 'inactive') ? 'inactive' : 'active',
                'site_kind' => 'office',
            ], $branchId);
        } else {
            $branchId = hqSaveBranch($pdo, [
                'company_id' => $companyId,
                'name' => $branchName,
                'code' => (string) $space['code'],
                'address' => $addr,
                'status' => 'active',
                'site_kind' => 'office',
                'is_hq' => false,
            ], null);
        }

        $roomIdOut = null;
        if (($space['space_kind'] ?? '') === 'meeting_room' && function_exists('hqSaveRoom')) {
            if ($roomId > 0 && $prevCompany === $companyId) {
                hqSaveRoom($pdo, [
                    'branch_id' => $branchId,
                    'name' => $branchName,
                    'location' => $floor,
                    'is_active' => 1,
                ], $roomId);
                $roomIdOut = $roomId;
            } else {
                $roomIdOut = hqSaveRoom($pdo, [
                    'branch_id' => $branchId,
                    'name' => $branchName,
                    'location' => $floor,
                    'is_active' => 1,
                ], null);
            }
        }

        $pdo->prepare(
            'UPDATE or_spaces SET assigned_company_id = ?, tenant_branch_id = ?, tenant_room_id = ?
             WHERE id = ? AND partner_id = ?'
        )->execute([
            $companyId,
            $branchId,
            $roomIdOut,
            $spaceId,
            $partnerId,
        ]);
        hqOrSyncBuildingGateBranches($pdo, $partnerId);
        return ['ok' => true];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Prima sede tenant disponibile tra gli spazi assegnati del landlord.
 */
function hqOrFirstAssignedBranchId(PDO $pdo, int $partnerId): int
{
    if ($partnerId <= 0) {
        return 0;
    }
    foreach (hqOrSpaces($pdo, $partnerId, true) as $s) {
        $bid = (int) ($s['tenant_branch_id'] ?? 0);
        if ($bid > 0) {
            return $bid;
        }
    }
    return 0;
}

/**
 * Collega i totem building senza sede alla prima sede tenant disponibile.
 */
function hqOrSyncBuildingGateBranches(PDO $pdo, int $partnerId): void
{
    $branchId = hqOrFirstAssignedBranchId($pdo, $partnerId);
    if ($branchId <= 0) {
        return;
    }
    try {
        $pdo->prepare(
            'UPDATE gates SET sd_branch_id = ?
             WHERE partner_id = ? AND (sd_branch_id IS NULL OR sd_branch_id = 0)'
        )->execute([$branchId, $partnerId]);
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Sale/uffici di tutti gli spazi assegnati (walk-in totem building).
 *
 * @return list<array{id:int,name:string,location?:string}>
 */
function hqOrBuildingMeetingRooms(PDO $pdo, int $partnerId): array
{
    $out = [];
    $seen = [];
    foreach (hqOrSpaces($pdo, $partnerId, true) as $s) {
        $bid = (int) ($s['tenant_branch_id'] ?? 0);
        if ($bid <= 0 || !function_exists('accMeetingRooms')) {
            continue;
        }
        $coName = trim((string) ($s['company_name'] ?? ''));
        foreach (accMeetingRooms($bid) as $room) {
            $rid = (int) ($room['id'] ?? 0);
            if ($rid <= 0 || isset($seen[$rid])) {
                continue;
            }
            $seen[$rid] = true;
            $label = (string) ($room['name'] ?? '');
            if ($coName !== '') {
                $label .= ' · ' . $coName;
            }
            $out[] = [
                'id' => $rid,
                'name' => $label,
                'location' => (string) ($room['location'] ?? ''),
            ];
        }
    }
    return $out;
}

/**
 * @return list<array<string,mixed>>
 */
function hqOrBuildingOffices(PDO $pdo, int $partnerId): array
{
    $out = [];
    $seen = [];
    foreach (hqOrSpaces($pdo, $partnerId, true) as $s) {
        $bid = (int) ($s['tenant_branch_id'] ?? 0);
        if ($bid <= 0 || !function_exists('accOffices')) {
            continue;
        }
        $coName = trim((string) ($s['company_name'] ?? ''));
        foreach (accOffices($pdo, $bid) as $zone) {
            $zid = (int) ($zone['id'] ?? 0);
            if ($zid <= 0 || isset($seen[$zid])) {
                continue;
            }
            $seen[$zid] = true;
            if ($coName !== '' && empty($zone['company_label'])) {
                $zone['name'] = (string) ($zone['name'] ?? '') . ' · ' . $coName;
            }
            $out[] = $zone;
        }
    }
    return $out;
}

/**
 * @return list<array<string,mixed>>
 */
function hqOrBuildingGates(PDO $pdo, int $partnerId): array
{
    hqOfficeRentEnsureSchema($pdo);
    if ($partnerId <= 0) {
        return [];
    }
    try {
        $st = $pdo->prepare(
            'SELECT * FROM gates WHERE partner_id = ? ORDER BY active DESC, name ASC'
        );
        $st->execute([$partnerId]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Crea/aggiorna totem building del partner (gate con partner_id).
 *
 * @return array{ok:bool,error?:string,id?:int,token?:string}
 */
function hqOrBuildingGateSave(PDO $pdo, int $partnerId, string $name, int $gateId = 0): array
{
    hqOfficeRentEnsureSchema($pdo);
    $name = trim($name);
    if ($name === '') {
        $name = 'Reception building';
    }
    // Sede tecnica: primo spazio assegnato (opzionale: building resta usabile anche a 0)
    $branchId = 0;
    foreach (hqOrSpaces($pdo, $partnerId, true) as $s) {
        if ((int) ($s['tenant_branch_id'] ?? 0) > 0) {
            $branchId = (int) $s['tenant_branch_id'];
            break;
        }
    }
    try {
        if ($gateId > 0) {
            $st = $pdo->prepare('SELECT * FROM gates WHERE id = ? AND partner_id = ? LIMIT 1');
            $st->execute([$gateId, $partnerId]);
            $row = $st->fetch();
            if (!$row) {
                return ['ok' => false, 'error' => 'Totem non trovato.'];
            }
            // Non azzerare una sede già impostata se ancora non ci sono spazi assegnati
            $useBranch = $branchId > 0 ? $branchId : (int) ($row['sd_branch_id'] ?? 0);
            $pdo->prepare(
                'UPDATE gates SET name = ?, sd_branch_id = ?, partner_id = ?, active = 1 WHERE id = ?'
            )->execute([$name, $useBranch, $partnerId, $gateId]);
            return ['ok' => true, 'id' => $gateId, 'token' => (string) $row['token']];
        }
        $token = function_exists('accToken') ? accToken() : bin2hex(random_bytes(24));
        $pdo->prepare(
            'INSERT INTO gates (name, sd_branch_id, partner_id, token, camera_facing, active)
             VALUES (?,?,?,?,\'environment\',1)'
        )->execute([$name, $branchId, $partnerId, $token]);
        return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'token' => $token];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Totem non creato: ' . $e->getMessage()];
    }
}

function hqCompanyIdFromBranchId(PDO $pdo, int $branchId): int
{
    if ($branchId <= 0) {
        return 0;
    }
    try {
        $st = $pdo->prepare('SELECT company_id FROM branches WHERE id = ? LIMIT 1');
        $st->execute([$branchId]);
        return (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Partner landlord del gate building, se presente.
 */
function hqPartnerForGate(PDO $pdo, array $gate): ?array
{
    $pid = (int) ($gate['partner_id'] ?? 0);
    if ($pid <= 0 || !function_exists('hqPartnerById')) {
        return null;
    }
    return hqPartnerById($pdo, $pid);
}

/**
 * Company affittuaria dalla visita (branch della visita).
 */
function hqTenantCompanyIdFromVisit(PDO $pdo, array $visit): int
{
    return hqCompanyIdFromBranchId($pdo, (int) ($visit['sd_branch_id'] ?? 0));
}

/**
 * Brand testuale landlord per totem idle.
 */
function hqOrPartnerDisplayName(array $partner): string
{
    $brand = trim((string) ($partner['brand_label'] ?? ''));
    if ($brand !== '') {
        return $brand;
    }
    return trim((string) ($partner['firm_name'] ?? 'Office Rent'));
}

/**
 * Assicura colonna partner_id su kiosk_media (playlist landlord).
 */
function hqOrEnsureKioskMediaPartnerColumn(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM kiosk_media LIKE 'partner_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE kiosk_media ADD COLUMN partner_id INT UNSIGNED NULL AFTER id');
            $pdo->exec('ALTER TABLE kiosk_media ADD INDEX idx_kiosk_media_partner (partner_id, active, sort_order)');
        }
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * @return list<array<string,mixed>>
 */
function hqOrPartnerMediaList(PDO $pdo, int $partnerId, bool $activeOnly = true): array
{
    hqOrEnsureKioskMediaPartnerColumn($pdo);
    if ($partnerId <= 0) {
        return [];
    }
    $sql = 'SELECT * FROM kiosk_media WHERE partner_id = ?';
    $args = [$partnerId];
    if ($activeOnly) {
        $sql .= ' AND active = 1';
    }
    $sql .= ' ORDER BY sort_order, id';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

/**
 * Playlist welcome per totem building (media partner) oppure fallback tenant/global.
 *
 * @return array{mode:string,items:list<array<string,mixed>>}
 */
function hqOrKioskWelcomePlaylist(PDO $pdo, array $gate): array
{
    $partnerId = (int) ($gate['partner_id'] ?? 0);
    if ($partnerId > 0) {
        hqOrEnsureKioskMediaPartnerColumn($pdo);
        $rows = hqOrPartnerMediaList($pdo, $partnerId, true);
        $motion = array_values(array_filter(
            $rows,
            static fn (array $r): bool => in_array(($r['kind'] ?? ''), ['video', 'youtube'], true)
        ));
        $images = array_values(array_filter($rows, static fn (array $r): bool => ($r['kind'] ?? '') === 'image'));
        if ($motion) {
            return ['mode' => 'video', 'items' => $motion];
        }
        if ($images) {
            return ['mode' => 'images', 'items' => $images];
        }
        return ['mode' => 'none', 'items' => []];
    }
    return function_exists('accKioskWelcomePlaylist')
        ? accKioskWelcomePlaylist($pdo)
        : ['mode' => 'none', 'items' => []];
}
