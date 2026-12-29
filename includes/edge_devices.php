<?php

declare(strict_types=1);

/**
 * Device Edge / antenne muster: token per-sede (non globale).
 * Ogni antenna parla solo la propria branch + punto di raccolta.
 */

function hqEdgeDevicesEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS edge_devices (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          company_id INT UNSIGNED NOT NULL,
          branch_id INT UNSIGNED NOT NULL,
          name VARCHAR(120) NOT NULL,
          muster_point VARCHAR(255) NOT NULL DEFAULT '',
          token CHAR(48) NOT NULL,
          active TINYINT(1) NOT NULL DEFAULT 1,
          last_seen_at DATETIME NULL,
          note VARCHAR(255) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_edge_device_token (token),
          INDEX idx_edge_company (company_id, active),
          INDEX idx_edge_branch (branch_id, active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function hqEdgeDeviceNewToken(): string
{
    return accToken();
}

/**
 * @return array<string,mixed>|null
 */
function hqEdgeDeviceByToken(PDO $pdo, string $token): ?array
{
    hqEdgeDevicesEnsureSchema($pdo);
    $token = strtolower(trim($token));
    if ($token === '' || !preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        return null;
    }
    $st = $pdo->prepare(
        'SELECT d.*, b.name AS branch_name, b.company_id AS branch_company_id
         FROM edge_devices d
         INNER JOIN branches b ON b.id = d.branch_id
         WHERE d.token = ? AND d.active = 1
         LIMIT 1'
    );
    $st->execute([$token]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    // Difesa: company_id sul device deve combaciare con la sede.
    if ((int) ($row['company_id'] ?? 0) !== (int) ($row['branch_company_id'] ?? 0)) {
        return null;
    }
    return $row;
}

/**
 * @return list<array<string,mixed>>
 */
function hqEdgeDevicesList(PDO $pdo, ?int $companyId = null): array
{
    hqEdgeDevicesEnsureSchema($pdo);
    $cid = $companyId;
    if ($cid === null) {
        $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    }
    if ($cid !== null && $cid > 0) {
        $st = $pdo->prepare(
            'SELECT d.*, b.name AS branch_name, b.address AS branch_address,
                    b.assembly_point AS branch_assembly_point, c.name AS company_name
             FROM edge_devices d
             LEFT JOIN branches b ON b.id = d.branch_id
             LEFT JOIN companies c ON c.id = d.company_id
             WHERE d.company_id = ?
             ORDER BY d.active DESC, b.name ASC, d.name ASC'
        );
        $st->execute([$cid]);
        return $st->fetchAll() ?: [];
    }
    // Platform: tutti i device
    return $pdo->query(
        'SELECT d.*, b.name AS branch_name, b.address AS branch_address,
                b.assembly_point AS branch_assembly_point, c.name AS company_name
         FROM edge_devices d
         LEFT JOIN branches b ON b.id = d.branch_id
         LEFT JOIN companies c ON c.id = d.company_id
         ORDER BY d.active DESC, c.name ASC, b.name ASC, d.name ASC'
    )->fetchAll() ?: [];
}

/**
 * @return array<string,mixed>|null
 */
function hqEdgeDeviceById(PDO $pdo, int $id, ?int $companyId = null): ?array
{
    hqEdgeDevicesEnsureSchema($pdo);
    if ($id <= 0) {
        return null;
    }
    $cid = $companyId;
    if ($cid === null && function_exists('accWorkingCompanyId')) {
        $w = accWorkingCompanyId();
        if ($w > 0) {
            $cid = $w;
        }
    }
    if ($cid !== null && $cid > 0) {
        $st = $pdo->prepare('SELECT * FROM edge_devices WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$id, $cid]);
    } else {
        $st = $pdo->prepare('SELECT * FROM edge_devices WHERE id = ? LIMIT 1');
        $st->execute([$id]);
    }
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,id?:int,token?:string}
 */
function hqEdgeDeviceSave(PDO $pdo, array $in, int $id = 0): array
{
    hqEdgeDevicesEnsureSchema($pdo);
    if (function_exists('hqAssemblyEnsureSchema')) {
        hqAssemblyEnsureSchema($pdo);
    }
    $name = trim((string) ($in['name'] ?? ''));
    $branchId = (int) ($in['branch_id'] ?? 0);
    $muster = mb_substr(trim((string) ($in['muster_point'] ?? '')), 0, 255);
    $pointId = (int) ($in['assembly_point_id'] ?? 0);
    $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 255);
    $active = !empty($in['active']) ? 1 : 0;

    if ($name === '') {
        return ['ok' => false, 'error' => 'Nome device obbligatorio.'];
    }
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Seleziona la sede.'];
    }

    $st = $pdo->prepare('SELECT id, company_id, name, assembly_point FROM branches WHERE id = ? LIMIT 1');
    $st->execute([$branchId]);
    $branch = $st->fetch();
    if (!$branch) {
        return ['ok' => false, 'error' => 'Sede non trovata.'];
    }
    $companyId = (int) ($branch['company_id'] ?? 0);
    if ($companyId <= 0) {
        return ['ok' => false, 'error' => 'Sede senza azienda.'];
    }

    $scopeCid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    if ($scopeCid > 0 && $scopeCid !== $companyId) {
        return ['ok' => false, 'error' => 'Sede fuori dal tuo ambiente.'];
    }

    if ($pointId > 0 && function_exists('hqAssemblyPointById')) {
        $point = hqAssemblyPointById($pdo, $pointId, $branchId);
        if (!$point) {
            return ['ok' => false, 'error' => 'Il punto di raccolta non appartiene a questa sede.'];
        }
        $muster = (string) $point['name'];
    } elseif ($muster !== '' && function_exists('hqAssemblyFindByName')) {
        $point = hqAssemblyFindByName($pdo, $branchId, $muster);
        if ($point) {
            $pointId = (int) $point['id'];
        }
    }
    if ($pointId <= 0 && function_exists('hqAssemblyDefaultPoint')) {
        $default = hqAssemblyDefaultPoint($pdo, $branchId);
        if ($default) {
            $pointId = (int) $default['id'];
            if ($muster === '') {
                $muster = (string) $default['name'];
            }
        }
    }
    if ($muster === '') {
        $muster = trim((string) ($branch['assembly_point'] ?? ''));
    }

    if ($id > 0) {
        $existing = hqEdgeDeviceById($pdo, $id, $scopeCid > 0 ? $scopeCid : null);
        if (!$existing) {
            return ['ok' => false, 'error' => 'Device non trovato.'];
        }
        $pdo->prepare(
            'UPDATE edge_devices
             SET company_id=?, branch_id=?, name=?, muster_point=?, assembly_point_id=?, active=?, note=?
             WHERE id=?'
        )->execute([$companyId, $branchId, $name, $muster, $pointId > 0 ? $pointId : null, $active, $note, $id]);
        return ['ok' => true, 'id' => $id];
    }

    $token = hqEdgeDeviceNewToken();
    $pdo->prepare(
        'INSERT INTO edge_devices
         (company_id, branch_id, name, muster_point, assembly_point_id, token, active, note)
         VALUES (?,?,?,?,?,?,?,?)'
    )->execute([$companyId, $branchId, $name, $muster, $pointId > 0 ? $pointId : null, $token, $active, $note]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'token' => $token];
}

/**
 * @return array{ok:bool,error?:string,token?:string}
 */
function hqEdgeDeviceRotateToken(PDO $pdo, int $id): array
{
    $scopeCid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    $existing = hqEdgeDeviceById($pdo, $id, $scopeCid > 0 ? $scopeCid : null);
    if (!$existing) {
        return ['ok' => false, 'error' => 'Device non trovato.'];
    }
    $token = hqEdgeDeviceNewToken();
    $pdo->prepare('UPDATE edge_devices SET token = ? WHERE id = ?')->execute([$token, $id]);
    return ['ok' => true, 'token' => $token];
}

function hqEdgeDeviceSetActive(PDO $pdo, int $id, bool $active): bool
{
    $scopeCid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    $existing = hqEdgeDeviceById($pdo, $id, $scopeCid > 0 ? $scopeCid : null);
    if (!$existing) {
        return false;
    }
    $pdo->prepare('UPDATE edge_devices SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    return true;
}

function hqEdgeDeviceDelete(PDO $pdo, int $id): bool
{
    $scopeCid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
    $existing = hqEdgeDeviceById($pdo, $id, $scopeCid > 0 ? $scopeCid : null);
    if (!$existing) {
        return false;
    }
    $pdo->prepare('DELETE FROM edge_devices WHERE id = ?')->execute([$id]);
    return true;
}

function hqEdgeDeviceTouch(PDO $pdo, int $id): void
{
    if ($id <= 0) {
        return;
    }
    try {
        $pdo->prepare('UPDATE edge_devices SET last_seen_at = ? WHERE id = ?')
            ->execute([accNow(), $id]);
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Endpoint pubblico per Edge (documentazione / agent).
 */
function hqEdgeEmergencyApiUrl(): string
{
    return rtrim(accAppUrl('api/emergency.php'), '/');
}

/**
 * Sedi attive con indirizzo e punto di raccolta, per la collocazione antenna.
 *
 * @return list<array{id:int,name:string,address:string,assembly_point:string}>
 */
function hqEdgeBranchPlacements(PDO $pdo, int $companyId): array
{
    if ($companyId <= 0) {
        return [];
    }
    try {
        $st = $pdo->prepare(
            'SELECT id, name, address, assembly_point
             FROM branches
             WHERE company_id = ? AND status = ?
             ORDER BY is_hq DESC, name ASC'
        );
        $st->execute([$companyId, 'active']);
        $rows = $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'address' => trim((string) ($row['address'] ?? '')),
            'assembly_point' => function_exists('hqAssemblyPointsLabel')
                ? hqAssemblyPointsLabel($pdo, (int) ($row['id'] ?? 0))
                : trim((string) ($row['assembly_point'] ?? '')),
        ];
    }
    return $out;
}
