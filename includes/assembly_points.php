<?php

declare(strict_types=1);

/**
 * Punti di raccolta per sede.
 * Ogni ingresso indica il punto di chi entra da lì; l’antenna conferma l’arrivo su quel punto.
 */

function hqAssemblyEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS branch_assembly_points (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          company_id INT UNSIGNED NOT NULL,
          branch_id INT UNSIGNED NOT NULL,
          name VARCHAR(255) NOT NULL,
          is_default TINYINT(1) NOT NULL DEFAULT 0,
          sort_order INT NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_branch_assembly_name (branch_id, name),
          INDEX idx_assembly_branch (branch_id, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    hqAssemblyAddColumn($pdo, 'gates', 'assembly_point_id', 'INT UNSIGNED NULL');
    hqAssemblyAddColumn($pdo, 'edge_devices', 'assembly_point_id', 'INT UNSIGNED NULL');
    hqAssemblyAddColumn($pdo, 'emergency_people', 'assigned_instruction', "VARCHAR(900) NOT NULL DEFAULT ''");

    hqAssemblyBackfill($pdo);
}

function hqAssemblyAddColumn(PDO $pdo, string $table, string $column, string $definition): void
{
    try {
        $st = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '` LIKE ' . $pdo->quote($column));
        if ($st && $st->fetch()) {
            return;
        }
        $pdo->exec('ALTER TABLE `' . str_replace('`', '', $table) . '` ADD COLUMN `' . str_replace('`', '', $column) . '` ' . $definition);
    } catch (Throwable $e) {
        // tabella non ancora presente
    }
}

function hqAssemblyBackfill(PDO $pdo): void
{
    try {
        $branches = $pdo->query('SELECT id, company_id, assembly_point FROM branches')->fetchAll() ?: [];
    } catch (Throwable $e) {
        return;
    }
    foreach ($branches as $branch) {
        $branchId = (int) ($branch['id'] ?? 0);
        $companyId = (int) ($branch['company_id'] ?? 0);
        if ($branchId <= 0 || $companyId <= 0) {
            continue;
        }
        $name = trim((string) ($branch['assembly_point'] ?? ''));
        $points = hqAssemblyPoints($pdo, $branchId);
        if (!$points && $name !== '') {
            hqAssemblyInsertPoint($pdo, $companyId, $branchId, $name, true);
            $points = hqAssemblyPoints($pdo, $branchId);
        }
        $defaultId = 0;
        foreach ($points as $point) {
            if (!empty($point['is_default'])) {
                $defaultId = (int) $point['id'];
                break;
            }
        }
        if ($defaultId <= 0 && $points) {
            $defaultId = (int) $points[0]['id'];
            $pdo->prepare('UPDATE branch_assembly_points SET is_default = 1 WHERE id = ?')->execute([$defaultId]);
        }
        if ($defaultId > 0) {
            try {
                $pdo->prepare(
                    'UPDATE gates SET assembly_point_id = ? WHERE sd_branch_id = ? AND (assembly_point_id IS NULL OR assembly_point_id = 0)'
                )->execute([$defaultId, $branchId]);
            } catch (Throwable $e) {
                // ignore
            }
        }
        try {
            $devices = $pdo->prepare('SELECT id, muster_point, assembly_point_id FROM edge_devices WHERE branch_id = ?');
            $devices->execute([$branchId]);
            foreach ($devices->fetchAll() ?: [] as $device) {
                if ((int) ($device['assembly_point_id'] ?? 0) > 0) {
                    continue;
                }
                $muster = trim((string) ($device['muster_point'] ?? ''));
                $pointId = $defaultId;
                if ($muster !== '') {
                    $found = hqAssemblyFindByName($pdo, $branchId, $muster);
                    if ($found) {
                        $pointId = (int) $found['id'];
                    } else {
                        $pointId = hqAssemblyInsertPoint($pdo, $companyId, $branchId, $muster, false);
                    }
                }
                if ($pointId > 0) {
                    $pdo->prepare('UPDATE edge_devices SET assembly_point_id = ? WHERE id = ?')
                        ->execute([$pointId, (int) $device['id']]);
                }
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
}

/** @return list<array{id:int,name:string,is_default:bool,sort_order:int}> */
function hqAssemblyPoints(PDO $pdo, int $branchId): array
{
    if ($branchId <= 0) {
        return [];
    }
    try {
        $st = $pdo->prepare(
            'SELECT id, name, is_default, sort_order
             FROM branch_assembly_points
             WHERE branch_id = ?
             ORDER BY is_default DESC, sort_order ASC, id ASC'
        );
        $st->execute([$branchId]);
        $rows = $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'is_default' => !empty($row['is_default']),
            'sort_order' => (int) $row['sort_order'],
        ];
    }
    return $out;
}

function hqAssemblyFindByName(PDO $pdo, int $branchId, string $name): ?array
{
    $name = trim($name);
    if ($branchId <= 0 || $name === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT id, name, is_default FROM branch_assembly_points WHERE branch_id = ? AND name = ? LIMIT 1');
    $st->execute([$branchId, $name]);
    $row = $st->fetch();
    return $row ?: null;
}

function hqAssemblyPointById(PDO $pdo, int $pointId, int $branchId = 0): ?array
{
    if ($pointId <= 0) {
        return null;
    }
    $sql = 'SELECT id, company_id, branch_id, name, is_default FROM branch_assembly_points WHERE id = ?';
    $args = [$pointId];
    if ($branchId > 0) {
        $sql .= ' AND branch_id = ?';
        $args[] = $branchId;
    }
    $st = $pdo->prepare($sql . ' LIMIT 1');
    $st->execute($args);
    $row = $st->fetch();
    return $row ?: null;
}

function hqAssemblyInsertPoint(PDO $pdo, int $companyId, int $branchId, string $name, bool $default): int
{
    $name = mb_substr(trim($name), 0, 255);
    if ($companyId <= 0 || $branchId <= 0 || $name === '') {
        return 0;
    }
    $existing = hqAssemblyFindByName($pdo, $branchId, $name);
    if ($existing) {
        return (int) $existing['id'];
    }
    $st = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM branch_assembly_points WHERE branch_id = ?');
    $st->execute([$branchId]);
    $order = (int) $st->fetchColumn() + 1;
    if ($default) {
        $pdo->prepare('UPDATE branch_assembly_points SET is_default = 0 WHERE branch_id = ?')->execute([$branchId]);
    }
    $pdo->prepare(
        'INSERT INTO branch_assembly_points (company_id, branch_id, name, is_default, sort_order) VALUES (?,?,?,?,?)'
    )->execute([$companyId, $branchId, $name, $default ? 1 : 0, $order]);
    $id = (int) $pdo->lastInsertId();
    hqAssemblySyncBranchColumn($pdo, $branchId);
    return $id;
}

function hqAssemblyDefaultPoint(PDO $pdo, int $branchId): ?array
{
    foreach (hqAssemblyPoints($pdo, $branchId) as $point) {
        if (!empty($point['is_default'])) {
            return $point;
        }
    }
    $points = hqAssemblyPoints($pdo, $branchId);
    return $points[0] ?? null;
}

function hqAssemblySyncBranchColumn(PDO $pdo, int $branchId): void
{
    $default = hqAssemblyDefaultPoint($pdo, $branchId);
    $name = $default ? (string) $default['name'] : '';
    try {
        $pdo->prepare('UPDATE branches SET assembly_point = ? WHERE id = ?')->execute([$name, $branchId]);
    } catch (Throwable $e) {
        // ignore
    }
}

function hqAssemblyEnsureDefault(PDO $pdo, int $branchId, string $name): void
{
    hqAssemblyEnsureSchema($pdo);
    $branch = function_exists('hqBranchById') ? hqBranchById($pdo, $branchId) : null;
    $companyId = (int) ($branch['company_id'] ?? 0);
    if ($branchId <= 0 || $companyId <= 0) {
        return;
    }
    $name = trim($name);
    $points = hqAssemblyPoints($pdo, $branchId);
    if (!$points) {
        if ($name !== '') {
            hqAssemblyInsertPoint($pdo, $companyId, $branchId, $name, true);
        }
        return;
    }
    if ($name === '') {
        return;
    }
    $default = hqAssemblyDefaultPoint($pdo, $branchId);
    if ($default && (string) $default['name'] !== $name) {
        $clash = hqAssemblyFindByName($pdo, $branchId, $name);
        if ($clash && (int) $clash['id'] !== (int) $default['id']) {
            $pdo->prepare('UPDATE branch_assembly_points SET is_default = 0 WHERE branch_id = ?')->execute([$branchId]);
            $pdo->prepare('UPDATE branch_assembly_points SET is_default = 1 WHERE id = ?')->execute([(int) $clash['id']]);
        } else {
            $pdo->prepare('UPDATE branch_assembly_points SET name = ? WHERE id = ?')
                ->execute([mb_substr($name, 0, 255), (int) $default['id']]);
        }
        hqAssemblySyncBranchColumn($pdo, $branchId);
    }
}

/**
 * @param array<string,mixed> $post
 */
function hqAssemblyApplyBranchForm(PDO $pdo, int $branchId, array $post): void
{
    hqAssemblyEnsureSchema($pdo);
    $branch = function_exists('hqBranchById') ? hqBranchById($pdo, $branchId) : null;
    $companyId = (int) ($branch['company_id'] ?? 0);
    if ($branchId <= 0 || $companyId <= 0) {
        return;
    }

    $ids = $post['point_id'] ?? [];
    $names = $post['point_name'] ?? [];
    $remove = $post['point_remove'] ?? [];
    if (!is_array($ids)) {
        $ids = [];
    }
    if (!is_array($names)) {
        $names = [];
    }
    if (!is_array($remove)) {
        $remove = [];
    }
    $defaultId = (int) ($post['point_default'] ?? 0);
    $kept = [];

    foreach ($ids as $i => $rawId) {
        $id = (int) $rawId;
        if ($id <= 0) {
            continue;
        }
        $point = hqAssemblyPointById($pdo, $id, $branchId);
        if (!$point) {
            continue;
        }
        if (!empty($remove[$id]) || !empty($remove[(string) $id])) {
            continue;
        }
        $name = mb_substr(trim((string) ($names[$i] ?? $point['name'])), 0, 255);
        if ($name === '') {
            throw new InvalidArgumentException('Ogni punto di raccolta deve avere un nome.');
        }
        $clash = hqAssemblyFindByName($pdo, $branchId, $name);
        if ($clash && (int) $clash['id'] !== $id) {
            throw new InvalidArgumentException('Il punto «' . $name . '» esiste già in questa sede.');
        }
        $pdo->prepare('UPDATE branch_assembly_points SET name = ? WHERE id = ? AND branch_id = ?')
            ->execute([$name, $id, $branchId]);
        $pdo->prepare('UPDATE edge_devices SET muster_point = ? WHERE assembly_point_id = ?')
            ->execute([$name, $id]);
        $kept[$id] = true;
    }

    $newName = mb_substr(trim((string) ($post['point_new'] ?? '')), 0, 255);
    if ($newName !== '') {
        $newId = hqAssemblyInsertPoint($pdo, $companyId, $branchId, $newName, false);
        if ($newId > 0) {
            $kept[$newId] = true;
            if ($defaultId <= 0 && !hqAssemblyPoints($pdo, $branchId)) {
                $defaultId = $newId;
            }
        }
    }

    foreach (hqAssemblyPoints($pdo, $branchId) as $point) {
        $id = (int) $point['id'];
        if (isset($kept[$id])) {
            continue;
        }
        if (!$ids && !$remove) {
            $kept[$id] = true;
            continue;
        }
        hqAssemblyDeletePoint($pdo, $branchId, $id);
    }

    $points = hqAssemblyPoints($pdo, $branchId);
    if (!$points) {
        $fallback = trim((string) ($post['assembly_point'] ?? ''));
        if ($fallback !== '') {
            hqAssemblyInsertPoint($pdo, $companyId, $branchId, $fallback, true);
        }
        return;
    }
    if ($defaultId <= 0 || !hqAssemblyPointById($pdo, $defaultId, $branchId)) {
        $defaultId = (int) $points[0]['id'];
    }
    $pdo->prepare('UPDATE branch_assembly_points SET is_default = 0 WHERE branch_id = ?')->execute([$branchId]);
    $pdo->prepare('UPDATE branch_assembly_points SET is_default = 1 WHERE id = ? AND branch_id = ?')
        ->execute([$defaultId, $branchId]);
    hqAssemblySyncBranchColumn($pdo, $branchId);

    $default = hqAssemblyDefaultPoint($pdo, $branchId);
    if ($default) {
        $pdo->prepare(
            'UPDATE gates SET assembly_point_id = ? WHERE sd_branch_id = ? AND (assembly_point_id IS NULL OR assembly_point_id = 0)'
        )->execute([(int) $default['id'], $branchId]);
    }
}

function hqAssemblyDeletePoint(PDO $pdo, int $branchId, int $pointId): void
{
    $point = hqAssemblyPointById($pdo, $pointId, $branchId);
    if (!$point) {
        return;
    }
    $others = array_values(array_filter(
        hqAssemblyPoints($pdo, $branchId),
        static fn (array $row): bool => (int) $row['id'] !== $pointId
    ));
    if (!$others) {
        throw new InvalidArgumentException('La sede deve avere almeno un punto di raccolta.');
    }
    $fallback = (int) $others[0]['id'];
    foreach ($others as $row) {
        if (!empty($row['is_default'])) {
            $fallback = (int) $row['id'];
            break;
        }
    }
    $pdo->prepare('UPDATE gates SET assembly_point_id = ? WHERE assembly_point_id = ?')->execute([$fallback, $pointId]);
    $fallbackPoint = hqAssemblyPointById($pdo, $fallback, $branchId);
    $pdo->prepare('UPDATE edge_devices SET assembly_point_id = ?, muster_point = ? WHERE assembly_point_id = ?')
        ->execute([$fallback, (string) ($fallbackPoint['name'] ?? ''), $pointId]);
    $pdo->prepare('DELETE FROM branch_assembly_points WHERE id = ? AND branch_id = ?')->execute([$pointId, $branchId]);
}

function hqAssemblyAssignGate(PDO $pdo, int $gateId, int $branchId, int $pointId): void
{
    hqAssemblyEnsureSchema($pdo);
    if ($gateId <= 0 || $branchId <= 0) {
        return;
    }
    if ($pointId <= 0 || !hqAssemblyPointById($pdo, $pointId, $branchId)) {
        $default = hqAssemblyDefaultPoint($pdo, $branchId);
        $pointId = $default ? (int) $default['id'] : 0;
    }
    if ($pointId <= 0) {
        return;
    }
    $pdo->prepare('UPDATE gates SET assembly_point_id = ? WHERE id = ? AND sd_branch_id = ?')
        ->execute([$pointId, $gateId, $branchId]);
}

function hqAssemblyGateIdByName(PDO $pdo, int $branchId, string $name): int
{
    $name = trim($name);
    if ($branchId <= 0 || $name === '') {
        return 0;
    }
    try {
        $st = $pdo->prepare(
            'SELECT id FROM gates WHERE sd_branch_id = ? AND LOWER(name) = LOWER(?) ORDER BY active DESC, id ASC LIMIT 1'
        );
        $st->execute([$branchId, $name]);
        return (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function hqAssemblyGatePointName(PDO $pdo, int $gateId, int $branchId): string
{
    hqAssemblyEnsureSchema($pdo);
    if ($gateId > 0) {
        try {
            $st = $pdo->prepare('SELECT assembly_point_id, sd_branch_id FROM gates WHERE id = ? LIMIT 1');
            $st->execute([$gateId]);
            $gate = $st->fetch();
            if ($gate && ($branchId <= 0 || (int) $gate['sd_branch_id'] === $branchId)) {
                $point = hqAssemblyPointById($pdo, (int) ($gate['assembly_point_id'] ?? 0), (int) $gate['sd_branch_id']);
                if ($point) {
                    return (string) $point['name'];
                }
                $branchId = (int) $gate['sd_branch_id'];
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    $default = hqAssemblyDefaultPoint($pdo, $branchId);
    if ($default) {
        return (string) $default['name'];
    }
    return function_exists('hqBranchAssemblyPoint') ? hqBranchAssemblyPoint($pdo, $branchId) : '';
}

function hqAssemblyInstruction(PDO $pdo, int $branchId, int $gateId): string
{
    hqAssemblyEnsureSchema($pdo);
    $primary = hqAssemblyGatePointName($pdo, $gateId, $branchId);
    $others = [];
    foreach (hqAssemblyPoints($pdo, $branchId) as $point) {
        $name = trim((string) $point['name']);
        if ($name === '' || strcasecmp($name, $primary) === 0) {
            continue;
        }
        $others[] = $name;
    }
    if ($primary === '') {
        return $others ? implode('; ', $others) : '';
    }
    if (!$others) {
        return $primary;
    }
    return $primary . '. Altri punti: ' . implode('; ', $others);
}

function hqAssemblyAssignEmergencyPerson(PDO $pdo, int $personId, int $branchId, int $gateId): void
{
    if ($personId <= 0) {
        return;
    }
    $text = hqAssemblyInstruction($pdo, $branchId, $gateId);
    try {
        $pdo->prepare('UPDATE emergency_people SET assigned_instruction = ? WHERE id = ?')
            ->execute([mb_substr($text, 0, 900), $personId]);
    } catch (Throwable $e) {
        // colonna non ancora presente
    }
}

function hqAssemblyPointsLabel(PDO $pdo, int $branchId): string
{
    $names = [];
    foreach (hqAssemblyPoints($pdo, $branchId) as $point) {
        $name = trim((string) $point['name']);
        if ($name !== '') {
            $names[] = $name;
        }
    }
    if ($names) {
        return implode(' · ', $names);
    }
    return function_exists('hqBranchAssemblyPoint') ? hqBranchAssemblyPoint($pdo, $branchId) : '';
}
