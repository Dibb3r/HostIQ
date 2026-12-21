<?php

declare(strict_types=1);

/** @return list<string> */
function accRfidHolderKinds(): array
{
    return ['pool', 'employee', 'consultant', 'supplier', 'client'];
}

function accRfidHolderKindLabel(string $kind): string
{
    return match ($kind) {
        'pool' => 'Ospite',
        'employee' => 'Dipendente',
        'consultant' => 'Consulente',
        'supplier' => 'Fornitore',
        'client' => 'Cliente',
        default => $kind,
    };
}

function accRfidEnsureGateAclSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $aclCol = $pdo->query("SHOW COLUMNS FROM rfid_badges LIKE 'gate_acl'")->fetch();
        if (!$aclCol) {
            $pdo->exec(
                'ALTER TABLE rfid_badges ADD COLUMN gate_acl TINYINT(1) NOT NULL DEFAULT 0 AFTER notes'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS rfid_badge_gates (
              badge_id INT UNSIGNED NOT NULL,
              gate_id INT UNSIGNED NOT NULL,
              PRIMARY KEY (badge_id, gate_id),
              INDEX idx_rbg_gate (gate_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Badge già in archivio senza ACL: abilita tutti gli ingressi dell’azienda,
 * così i test già fatti restano validi finché non si restringe il badge.
 */
function accRfidBackfillGateAcl(PDO $pdo): void
{
    accRfidEnsureGateAclSchema($pdo);
    try {
        $pdo->exec(
            'UPDATE rfid_badges r
             INNER JOIN people p ON p.id = r.person_id
             SET r.company_id = p.company_id
             WHERE r.company_id IS NULL AND p.company_id IS NOT NULL'
        );
        $pdo->exec(
            'UPDATE rfid_badges r
             INNER JOIN people p ON p.email <> \'\' AND p.email = r.holder_email
             SET r.company_id = p.company_id,
                 r.person_id = COALESCE(r.person_id, p.id)
             WHERE r.company_id IS NULL AND p.company_id IS NOT NULL'
        );
        $pdo->exec(
            'UPDATE rfid_badges r
             INNER JOIN companies c ON c.name = r.holder_company
             SET r.company_id = c.id
             WHERE r.company_id IS NULL AND r.holder_company <> \'\''
        );
        $pdo->exec(
            'UPDATE rfid_badges r
             INNER JOIN visits v ON v.id = r.visit_id
             INNER JOIN branches b ON b.id = v.sd_branch_id
             SET r.company_id = b.company_id
             WHERE r.company_id IS NULL AND b.company_id IS NOT NULL'
        );
        $pdo->exec(
            'UPDATE rfid_badges r
             INNER JOIN visits v ON v.rfid_badge_id = r.id
             INNER JOIN branches b ON b.id = v.sd_branch_id
             SET r.company_id = b.company_id
             WHERE r.company_id IS NULL AND b.company_id IS NOT NULL'
        );
        $pdo->exec(
            'INSERT IGNORE INTO rfid_badge_gates (badge_id, gate_id)
             SELECT r.id, g.id
             FROM rfid_badges r
             INNER JOIN branches b ON b.company_id = r.company_id
             INNER JOIN gates g ON g.sd_branch_id = b.id
             WHERE r.gate_acl = 0 AND r.company_id IS NOT NULL'
        );
        $pdo->exec(
            'UPDATE rfid_badges r
             SET r.gate_acl = 1
             WHERE r.gate_acl = 0
               AND EXISTS (SELECT 1 FROM rfid_badge_gates x WHERE x.badge_id = r.id)'
        );
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Ingressi dell’azienda, raggruppabili per sede.
 *
 * @return list<array<string,mixed>>
 */
function accRfidCompanyGates(PDO $pdo, int $companyId = 0): array
{
    $companyId = $companyId > 0 ? $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    if ($companyId <= 0) {
        return [];
    }
    try {
        $st = $pdo->prepare(
            'SELECT g.id, g.name, g.active, g.sd_branch_id, b.name AS branch_name
             FROM gates g
             INNER JOIN branches b ON b.id = g.sd_branch_id
             WHERE b.company_id = ?
             ORDER BY b.name, g.name'
        );
        $st->execute([$companyId]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** @return list<int> */
function accRfidBadgeGateIds(PDO $pdo, int $badgeId): array
{
    if ($badgeId <= 0) {
        return [];
    }
    accRfidEnsureGateAclSchema($pdo);
    try {
        $st = $pdo->prepare('SELECT gate_id FROM rfid_badge_gates WHERE badge_id = ? ORDER BY gate_id');
        $st->execute([$badgeId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $e) {
        return [];
    }
}

function accRfidBadgeGateLabels(PDO $pdo, int $badgeId): string
{
    $ids = accRfidBadgeGateIds($pdo, $badgeId);
    if (!$ids) {
        return 'Nessun ingresso';
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    try {
        $st = $pdo->prepare(
            "SELECT g.name, b.name AS branch_name
             FROM gates g
             LEFT JOIN branches b ON b.id = g.sd_branch_id
             WHERE g.id IN ($in)
             ORDER BY b.name, g.name"
        );
        $st->execute($ids);
        $bits = [];
        foreach ($st->fetchAll() ?: [] as $row) {
            $gate = trim((string) ($row['name'] ?? ''));
            $branch = trim((string) ($row['branch_name'] ?? ''));
            $bits[] = $branch !== '' ? ($branch . ' · ' . $gate) : $gate;
        }
        return $bits ? implode(', ', $bits) : 'Nessun ingresso';
    } catch (Throwable $e) {
        return 'Nessun ingresso';
    }
}

/**
 * @param list<int|string> $gateIds
 * @return array{ok:bool,error?:string,ids?:list<int>}
 */
function accRfidNormalizeGateIds(PDO $pdo, array $gateIds, int $companyId, string $kind): array
{
    $wanted = [];
    foreach ($gateIds as $raw) {
        $id = (int) $raw;
        if ($id > 0) {
            $wanted[$id] = $id;
        }
    }
    $wanted = array_values($wanted);
    if (!$wanted) {
        return ['ok' => false, 'error' => 'Associa il badge ad almeno un ingresso.'];
    }
    $allowed = [];
    foreach (accRfidCompanyGates($pdo, $companyId) as $gate) {
        $allowed[(int) $gate['id']] = $gate;
    }
    $branchIds = [];
    foreach ($wanted as $id) {
        if (!isset($allowed[$id])) {
            return ['ok' => false, 'error' => 'Uno degli ingressi non appartiene a questa azienda.'];
        }
        $branchIds[(int) ($allowed[$id]['sd_branch_id'] ?? 0)] = true;
    }
    if ($kind === 'pool' && count($branchIds) > 1) {
        return ['ok' => false, 'error' => 'Il badge ospite vale su una sola sede: scegli gli ingressi di quella sede.'];
    }
    return ['ok' => true, 'ids' => $wanted];
}

/** @param list<int> $gateIds */
function accRfidSaveBadgeGates(PDO $pdo, int $badgeId, array $gateIds): void
{
    accRfidEnsureGateAclSchema($pdo);
    $pdo->prepare('DELETE FROM rfid_badge_gates WHERE badge_id = ?')->execute([$badgeId]);
    $ins = $pdo->prepare('INSERT INTO rfid_badge_gates (badge_id, gate_id) VALUES (?, ?)');
    foreach ($gateIds as $gateId) {
        $ins->execute([$badgeId, (int) $gateId]);
    }
    $pdo->prepare('UPDATE rfid_badges SET gate_acl = 1 WHERE id = ?')->execute([$badgeId]);
}

function accRfidBadgeAllowsGate(PDO $pdo, array $badge, array $gate): bool
{
    $badgeId = (int) ($badge['id'] ?? 0);
    $gateId = (int) ($gate['id'] ?? 0);
    if ($badgeId <= 0 || $gateId <= 0) {
        return false;
    }
    accRfidBackfillGateAcl($pdo);
    $ids = accRfidBadgeGateIds($pdo, $badgeId);
    return in_array($gateId, $ids, true);
}

/**
 * Ospite in visita: entra/esce solo dall’ingresso (o dalla sede) del check-in.
 */
function accRfidGuestVisitAllowsGate(array $visit, array $gate): bool
{
    $visitGate = (int) ($visit['gate_id'] ?? 0);
    $gateId = (int) ($gate['id'] ?? 0);
    if ($visitGate > 0 && $gateId > 0) {
        return $visitGate === $gateId;
    }
    $visitBranch = (int) ($visit['sd_branch_id'] ?? 0);
    $gateBranch = (int) ($gate['sd_branch_id'] ?? 0);
    return $visitBranch > 0 && $visitBranch === $gateBranch;
}

function accRfidByDigitalBadgeId(PDO $pdo, int $digitalId): ?array
{
    if ($digitalId <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM rfid_badges WHERE digital_badge_id = ? LIMIT 1');
    $st->execute([$digitalId]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Categoria anagrafica people collegata al tipo badge. */
function accRfidHolderKindToPersonCategory(string $kind): string
{
    return match ($kind) {
        'employee' => 'employee',
        'supplier' => 'supplier',
        'client' => 'client',
        'consultant' => 'consultant',
        default => 'visitor',
    };
}

/**
 * Stock badge del tenant: acquistati (billing) vs registrati RFID.
 *
 * @return array{purchased:int,registered:int,slots_free:int,pool_available:int,assigned:int,in_use:int}
 */
function accRfidStockSummary(PDO $pdo, int $companyId = 0): array
{
    $companyId = $companyId > 0 ? $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $purchased = 0;
    if ($companyId > 0 && function_exists('hqCompanyById')) {
        $co = hqCompanyById($pdo, $companyId);
        $purchased = (int) ($co['badges_qty'] ?? 0);
    }
    $registered = 0;
    $poolAvailable = 0;
    $assigned = 0;
    $inUse = 0;
    try {
        $sql = "SELECT holder_kind, status, COUNT(*) AS n FROM rfid_badges
                WHERE status <> 'retired'";
        $args = [];
        if ($companyId > 0) {
            $sql .= ' AND (company_id = ? OR company_id IS NULL)';
            $args[] = $companyId;
        }
        $sql .= ' GROUP BY holder_kind, status';
        $st = $pdo->prepare($sql);
        $st->execute($args);
        foreach ($st->fetchAll() ?: [] as $row) {
            $n = (int) ($row['n'] ?? 0);
            $registered += $n;
            $kind = (string) ($row['holder_kind'] ?? '');
            $status = (string) ($row['status'] ?? '');
            if ($kind === 'pool' && $status === 'available') {
                $poolAvailable += $n;
            }
            if ($status === 'assigned') {
                $assigned += $n;
            }
            if ($status === 'in_use') {
                $inUse += $n;
            }
        }
    } catch (Throwable $e) {
        // ignore
    }
    return [
        'purchased' => $purchased,
        'registered' => $registered,
        'slots_free' => max(0, $purchased - $registered),
        'pool_available' => $poolAvailable,
        'assigned' => $assigned,
        'in_use' => $inUse,
    ];
}

function accRfidStatusLabel(string $status): string
{
    return match ($status) {
        'available' => 'Disponibile',
        'in_use' => 'In uso (ospite)',
        'assigned' => 'Assegnato',
        'retired' => 'Disattivo',
        default => $status,
    };
}

/** Token QR univoco per badge digitali. */
function accRfidUniqueDigitalToken(PDO $pdo): string
{
    for ($i = 0; $i < 16; $i++) {
        $token = function_exists('accToken') ? accToken() : bin2hex(random_bytes(24));
        $st = $pdo->prepare('SELECT id FROM badges WHERE token = ? LIMIT 1');
        $st->execute([$token]);
        if (!$st->fetch()) {
            return $token;
        }
    }
    return bin2hex(random_bytes(24));
}

/**
 * Codice digitale univoco (B-00012) collegato al numero RFID.
 * Se già usato da un altro badge digitale, aggiunge suffisso -R{id}.
 */
function accRfidUniqueDigitalCode(PDO $pdo, int $badgeNumber, int $excludeDigitalId = 0, int $rfidId = 0): string
{
    $base = 'B-' . str_pad((string) max(0, $badgeNumber), 4, '0', STR_PAD_LEFT);
    $candidates = [$base];
    if ($rfidId > 0) {
        $candidates[] = $base . '-R' . $rfidId;
    }
    $candidates[] = $base . '-' . strtoupper(bin2hex(random_bytes(2)));
    foreach ($candidates as $code) {
        $st = $pdo->prepare('SELECT id FROM badges WHERE code = ? AND id <> ? LIMIT 1');
        $st->execute([$code, $excludeDigitalId]);
        if (!$st->fetch()) {
            return $code;
        }
    }
    return $base . '-' . strtoupper(bin2hex(random_bytes(4)));
}

/**
 * Controlli di unicità: numeri badge, RFID, token QR digitali.
 *
 * @return list<string> messaggi di avviso (vuoto = ok)
 */
function accRfidIntegrityWarnings(PDO $pdo, int $companyId = 0): array
{
    $companyId = $companyId > 0 ? $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $warnings = [];
    $scopeSql = '';
    $scopeArgs = [];
    if ($companyId > 0) {
        $scopeSql = ' AND (company_id = ? OR company_id IS NULL)';
        $scopeArgs[] = $companyId;
    }

    try {
        $st = $pdo->prepare(
            "SELECT badge_number, COUNT(*) AS c, GROUP_CONCAT(id ORDER BY id) AS ids
             FROM rfid_badges WHERE 1=1{$scopeSql}
             GROUP BY badge_number HAVING c > 1"
        );
        $st->execute($scopeArgs);
        foreach ($st->fetchAll() ?: [] as $row) {
            $warnings[] = 'Numero badge duplicato in azienda: n° ' . (int) $row['badge_number']
                . ' usato da ' . (int) $row['c'] . ' badge (id ' . (string) $row['ids']
                . '). Vale per tutte le sedi/cantieri.';
        }

        $st = $pdo->prepare(
            "SELECT rfid_code, COUNT(*) AS c, GROUP_CONCAT(id ORDER BY id) AS ids
             FROM rfid_badges WHERE 1=1{$scopeSql}
             GROUP BY rfid_code HAVING c > 1"
        );
        $st->execute($scopeArgs);
        foreach ($st->fetchAll() ?: [] as $row) {
            $warnings[] = 'Codice RFID duplicato in azienda: «' . (string) $row['rfid_code'] . '»'
                . ' su ' . (int) $row['c'] . ' badge (id ' . (string) $row['ids']
                . '). Vale per tutte le sedi/cantieri.';
        }

        // Stessa persona con più badge RFID attivi nella stessa azienda
        $st = $pdo->prepare(
            "SELECT person_id, COUNT(*) AS c, GROUP_CONCAT(id ORDER BY id) AS ids
             FROM rfid_badges
             WHERE person_id IS NOT NULL AND status <> 'retired'{$scopeSql}
             GROUP BY person_id HAVING c > 1"
        );
        $st->execute($scopeArgs);
        foreach ($st->fetchAll() ?: [] as $row) {
            $warnings[] = 'La stessa persona (anagrafica id ' . (int) $row['person_id']
                . ') ha ' . (int) $row['c'] . ' badge RFID attivi (id ' . (string) $row['ids']
                . '). Un solo badge per persona in azienda (vale per tutte le sedi).';
        }

        // Stesso badge digitale (stesso QR) collegato a più RFID
        $st = $pdo->prepare(
            "SELECT digital_badge_id, COUNT(*) AS c, GROUP_CONCAT(id ORDER BY id) AS ids
             FROM rfid_badges
             WHERE digital_badge_id IS NOT NULL{$scopeSql}
             GROUP BY digital_badge_id HAVING c > 1"
        );
        $st->execute($scopeArgs);
        foreach ($st->fetchAll() ?: [] as $row) {
            $warnings[] = 'Stesso QR digitale collegato a ' . (int) $row['c']
                . ' badge RFID (digital id ' . (int) $row['digital_badge_id']
                . ', rfid id ' . (string) $row['ids'] . ').';
        }

        // Token QR duplicati nella tabella badges (payload QR = t.php?b=token)
        $sql = "SELECT d.token, COUNT(*) AS c, GROUP_CONCAT(d.id ORDER BY d.id) AS ids
                FROM badges d
                INNER JOIN rfid_badges r ON r.digital_badge_id = d.id
                WHERE d.token <> ''";
        $args = [];
        if ($companyId > 0) {
            $sql .= ' AND (r.company_id = ? OR r.company_id IS NULL)';
            $args[] = $companyId;
        }
        $sql .= ' GROUP BY d.token HAVING c > 1';
        $st = $pdo->prepare($sql);
        $st->execute($args);
        foreach ($st->fetchAll() ?: [] as $row) {
            $warnings[] = 'Codice QR (token) duplicato: stesso token su ' . (int) $row['c']
                . ' badge digitali (id ' . (string) $row['ids'] . ').';
        }

        // Anche token duplicati globali in badges (tutti i permanenti)
        $st = $pdo->query(
            "SELECT token, COUNT(*) AS c, GROUP_CONCAT(id ORDER BY id) AS ids
             FROM badges WHERE token <> '' GROUP BY token HAVING c > 1 LIMIT 20"
        );
        foreach ($st ? ($st->fetchAll() ?: []) : [] as $row) {
            $msg = 'Codice QR duplicato nel sistema: token ripetuto su badge digitali id '
                . (string) $row['ids'] . '.';
            if (!in_array($msg, $warnings, true)) {
                $warnings[] = $msg;
            }
        }
    } catch (Throwable $e) {
        // ignore soft
    }

    return $warnings;
}

/** @return list<array<string,mixed>> */
function accRfidBadgeList(PDO $pdo, string $status = '', string $kind = '', int $companyId = 0): array
{
    $companyId = $companyId > 0 ? $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $sql = 'SELECT b.*, v.visitor_name, v.token AS visit_token, d.token AS digital_token
            FROM rfid_badges b
            LEFT JOIN visits v ON v.id = b.visit_id
            LEFT JOIN badges d ON d.id = b.digital_badge_id
            WHERE 1=1';
    $args = [];
    if ($companyId > 0) {
        $sql .= ' AND (b.company_id = ? OR b.company_id IS NULL)';
        $args[] = $companyId;
    }
    if (in_array($status, ['available', 'in_use', 'assigned', 'retired'], true)) {
        $sql .= ' AND b.status = ?';
        $args[] = $status;
    }
    if (in_array($kind, accRfidHolderKinds(), true)) {
        $sql .= ' AND b.holder_kind = ?';
        $args[] = $kind;
    }
    $sql .= ' ORDER BY b.badge_number ASC, b.id ASC';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

function accRfidBadgeById(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM rfid_badges WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function accRfidNormalizeCode(string $code): string
{
    return strtoupper(preg_replace('/\s+/', '', trim($code)) ?? '');
}

function accRfidBadgeByCode(PDO $pdo, string $code): ?array
{
    $code = accRfidNormalizeCode($code);
    if ($code === '' || strlen($code) < 3) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM rfid_badges WHERE rfid_code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Assicura il badge digitale (QR/token totem) per un RFID permanente.
 * @return array{ok:bool,error?:string,rfid?:array,badge?:array}
 */
function accRfidEnsureDigital(PDO $pdo, int $rfidId): array
{
    $row = accRfidBadgeById($pdo, $rfidId);
    if (!$row) {
        return ['ok' => false, 'error' => 'Badge RFID non trovato.'];
    }
    $kind = (string) ($row['holder_kind'] ?? 'pool');
    if ($kind === 'pool') {
        return ['ok' => false, 'error' => 'I badge ospite temporanei non hanno QR permanente.'];
    }
    if (($row['status'] ?? '') === 'retired') {
        return ['ok' => false, 'error' => 'Questo badge è disattivo.'];
    }
    if ((int) ($row['digital_badge_id'] ?? 0) <= 0) {
        accRfidSyncDigitalBadge($pdo, $rfidId);
        $row = accRfidBadgeById($pdo, $rfidId) ?: $row;
    }
    $digitalId = (int) ($row['digital_badge_id'] ?? 0);
    if ($digitalId <= 0) {
        return ['ok' => false, 'error' => 'Impossibile collegare il badge digitale.'];
    }
    $st = $pdo->prepare(
        "SELECT b.*, p.full_name, p.company, p.email, p.phone, p.category AS person_category
         FROM badges b
         LEFT JOIN people p ON p.id = b.person_id
         WHERE b.id = ? AND b.status = 'issued'
         LIMIT 1"
    );
    $st->execute([$digitalId]);
    $badge = $st->fetch() ?: null;
    if (!$badge) {
        return ['ok' => false, 'error' => 'Badge digitale non disponibile.'];
    }
    return ['ok' => true, 'rfid' => $row, 'badge' => $badge];
}

/** Primo badge ospite libero (solo stock temporaneo). */
function accRfidNextAvailable(PDO $pdo, int $companyId = 0, int $gateId = 0, int $branchId = 0): ?array
{
    accRfidBackfillGateAcl($pdo);
    $companyId = $companyId > 0 ? $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $sql = "SELECT rfid_badges.* FROM rfid_badges
            WHERE rfid_badges.status = 'available' AND rfid_badges.holder_kind = 'pool'";
    $args = [];
    if ($companyId > 0) {
        $sql .= ' AND (rfid_badges.company_id = ? OR rfid_badges.company_id IS NULL)';
        $args[] = $companyId;
    }
    if ($gateId > 0) {
        $sql .= ' AND EXISTS (
            SELECT 1 FROM rfid_badge_gates rbg
            WHERE rbg.badge_id = rfid_badges.id AND rbg.gate_id = ?
        )';
        $args[] = $gateId;
    } elseif ($branchId > 0) {
        $sql .= ' AND EXISTS (
            SELECT 1 FROM rfid_badge_gates rbg
            INNER JOIN gates g ON g.id = rbg.gate_id
            WHERE rbg.badge_id = rfid_badges.id AND g.sd_branch_id = ?
        )';
        $args[] = $branchId;
    }
    $sql .= ' ORDER BY rfid_badges.badge_number ASC, rfid_badges.id ASC LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * @return array{ok:bool,error?:string,badge?:array}
 */
function accRfidAssignToVisit(PDO $pdo, int $visitId, int $companyId = 0): array
{
    if ($visitId <= 0) {
        return ['ok' => false, 'error' => 'Visita non valida.'];
    }
    $own = $pdo->inTransaction();
    if (!$own) {
        $pdo->beginTransaction();
    }
    try {
        if ($companyId <= 0) {
            $companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
        }
        if ($companyId <= 0 && function_exists('hqTenantCompanyIdFromVisit')) {
            $stVisit = $pdo->prepare('SELECT sd_branch_id FROM visits WHERE id = ? LIMIT 1');
            $stVisit->execute([$visitId]);
            $branchId = (int) ($stVisit->fetchColumn() ?: 0);
            if ($branchId > 0 && function_exists('hqCompanyIdFromBranchId')) {
                $companyId = hqCompanyIdFromBranchId($pdo, $branchId);
            }
        }
        $stVisitGate = $pdo->prepare('SELECT gate_id, sd_branch_id FROM visits WHERE id = ? LIMIT 1');
        $stVisitGate->execute([$visitId]);
        $visitGate = $stVisitGate->fetch() ?: [];
        $gateId = (int) ($visitGate['gate_id'] ?? 0);
        $branchId = (int) ($visitGate['sd_branch_id'] ?? 0);
        accRfidBackfillGateAcl($pdo);
        $sql = "SELECT * FROM rfid_badges
                WHERE status = 'available' AND holder_kind = 'pool'";
        $args = [];
        if ($companyId > 0) {
            $sql .= ' AND (company_id = ? OR company_id IS NULL)';
            $args[] = $companyId;
        }
        if ($gateId > 0) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM rfid_badge_gates rbg
                WHERE rbg.badge_id = rfid_badges.id AND rbg.gate_id = ?
            )';
            $args[] = $gateId;
        } elseif ($branchId > 0) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM rfid_badge_gates rbg
                INNER JOIN gates g ON g.id = rbg.gate_id
                WHERE rbg.badge_id = rfid_badges.id AND g.sd_branch_id = ?
            )';
            $args[] = $branchId;
        }
        $sql .= ' ORDER BY badge_number ASC, id ASC LIMIT 1 FOR UPDATE';
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $badge = $st->fetch();
        if (!$badge) {
            if (!$own) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'Nessun badge ospite disponibile su questo ingresso. Aggiungine in Sedi → Badge.'];
        }
        $pdo->prepare(
            "UPDATE rfid_badges SET status = 'in_use', visit_id = ? WHERE id = ? AND status = 'available'"
        )->execute([$visitId, (int) $badge['id']]);
        $label = (string) (int) $badge['badge_number'];
        $pdo->prepare(
            'UPDATE visits SET rfid_badge_id = ?, badge_code = ? WHERE id = ?'
        )->execute([(int) $badge['id'], $label, $visitId]);
        if (!$own) {
            $pdo->commit();
        }
        $badge['status'] = 'in_use';
        $badge['visit_id'] = $visitId;
        return ['ok' => true, 'badge' => $badge];
    } catch (Throwable $e) {
        if (!$own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Assegnazione badge non riuscita.'];
    }
}

function accRfidReleaseFromVisit(PDO $pdo, int $visitId): void
{
    if ($visitId <= 0) {
        return;
    }
    $st = $pdo->prepare('SELECT id, rfid_badge_id FROM visits WHERE id = ? LIMIT 1');
    $st->execute([$visitId]);
    $visit = $st->fetch() ?: null;
    $rfidId = (int) ($visit['rfid_badge_id'] ?? 0);
    if ($rfidId <= 0) {
        $st2 = $pdo->prepare("SELECT id FROM rfid_badges WHERE visit_id = ? AND status = 'in_use' LIMIT 1");
        $st2->execute([$visitId]);
        $rfidId = (int) ($st2->fetchColumn() ?: 0);
    }
    if ($rfidId > 0) {
        $pdo->prepare(
            "UPDATE rfid_badges SET status = 'available', visit_id = NULL,
                person_id = NULL, holder_name = '', holder_email = '', holder_phone = '', holder_company = '',
                host_person_id = NULL, host_name = '', host_email = '', host_phone = ''
             WHERE id = ? AND holder_kind = 'pool'"
        )->execute([$rfidId]);
    }
    $pdo->prepare('UPDATE visits SET rfid_badge_id = NULL WHERE id = ?')->execute([$visitId]);
}

/**
 * Sincronizza badge digitale (QR totem) per tipi permanenti.
 */
function accRfidSyncDigitalBadge(PDO $pdo, int $rfidId): void
{
    $row = accRfidBadgeById($pdo, $rfidId);
    if (!$row) {
        return;
    }
    $kind = (string) ($row['holder_kind'] ?? 'pool');
    if ($kind === 'pool') {
        return;
    }
    $name = trim((string) ($row['holder_name'] ?? ''));
    $email = strtolower(trim((string) ($row['holder_email'] ?? '')));
    $company = trim((string) ($row['holder_company'] ?? ''));
    $digitalId = (int) ($row['digital_badge_id'] ?? 0);
    $code = accRfidUniqueDigitalCode($pdo, (int) $row['badge_number'], $digitalId, $rfidId);

    // Un solo RFID per badge digitale (stesso QR)
    if ($digitalId > 0) {
        $shared = $pdo->prepare(
            'SELECT id FROM rfid_badges WHERE digital_badge_id = ? AND id <> ? LIMIT 1'
        );
        $shared->execute([$digitalId, $rfidId]);
        if ($shared->fetch()) {
            // Distacca e ricrea un QR dedicato
            $digitalId = 0;
            $pdo->prepare('UPDATE rfid_badges SET digital_badge_id = NULL WHERE id = ?')->execute([$rfidId]);
            $code = accRfidUniqueDigitalCode($pdo, (int) $row['badge_number'], 0, $rfidId);
        }
    }

    if ($kind === 'consultant') {
        $hostIn = [
            'host_user_id' => '',
            'host_formazione_id' => '',
            'host_name' => (string) ($row['host_name'] ?? ''),
            'host_email' => (string) ($row['host_email'] ?? ''),
            'host_phone' => (string) ($row['host_phone'] ?? ''),
        ];
        if ($digitalId > 0 && function_exists('accUpdateConsultantBadge')) {
            $updated = accUpdateConsultantBadge(
                $pdo,
                $digitalId,
                $name,
                $company,
                $email,
                '',
                $code,
                ($row['status'] ?? '') === 'retired' ? 'retired' : 'issued',
                $hostIn
            );
            if (empty($updated['ok'])) {
                // codice già usato → riprova con codice univoco forzato
                $code = accRfidUniqueDigitalCode($pdo, (int) $row['badge_number'], $digitalId, $rfidId);
                accUpdateConsultantBadge(
                    $pdo,
                    $digitalId,
                    $name,
                    $company,
                    $email,
                    '',
                    $code,
                    ($row['status'] ?? '') === 'retired' ? 'retired' : 'issued',
                    $hostIn
                );
            }
            return;
        }
        if (function_exists('accCreateConsultantBadge')) {
            $created = accCreateConsultantBadge($pdo, $name, $company, $email, '', $code, $hostIn);
            if (empty($created['ok'])) {
                $code = accRfidUniqueDigitalCode($pdo, (int) $row['badge_number'], 0, $rfidId);
                $created = accCreateConsultantBadge($pdo, $name, $company, $email, '', $code, $hostIn);
            }
            if (!empty($created['ok']) && !empty($created['badge']['id'])) {
                $pdo->prepare('UPDATE rfid_badges SET digital_badge_id = ? WHERE id = ?')
                    ->execute([(int) $created['badge']['id'], $rfidId]);
            }
        }
        return;
    }

    // Dipendente / fornitore / cliente: stesso canale QR totem dei consulenti
    if ($digitalId > 0) {
        try {
            $pdo->prepare(
                'UPDATE badges SET code = ?, status = ? WHERE id = ?'
            )->execute([
                $code,
                ($row['status'] ?? '') === 'retired' ? 'retired' : 'issued',
                $digitalId,
            ]);
        } catch (Throwable $e) {
            $code = accRfidUniqueDigitalCode($pdo, (int) $row['badge_number'], $digitalId, $rfidId);
            $pdo->prepare(
                'UPDATE badges SET code = ?, status = ? WHERE id = ?'
            )->execute([
                $code,
                ($row['status'] ?? '') === 'retired' ? 'retired' : 'issued',
                $digitalId,
            ]);
        }
        if ($name !== '') {
            $st = $pdo->prepare('SELECT person_id FROM badges WHERE id = ?');
            $st->execute([$digitalId]);
            $pid = (int) ($st->fetchColumn() ?: 0);
            if ($pid > 0) {
                $pdo->prepare('UPDATE people SET full_name = ?, company = ?, email = ? WHERE id = ?')
                    ->execute([$name, $company, $email, $pid]);
            }
        }
        return;
    }
    $kind = (string) ($row['holder_kind'] ?? 'consultant');
    $personCategory = accRfidHolderKindToPersonCategory($kind);
    $personId = (int) ($row['person_id'] ?? 0);
    if ($personId <= 0) {
        $personId = accSavePerson($pdo, $name !== '' ? $name : $code, $company, $email, '', $personCategory);
    }
    if (function_exists('hqRefuseIfPersonBlocked')) {
        $blockedMsg = hqRefuseIfPersonBlocked($pdo, $personId);
        if ($blockedMsg !== null) {
            return;
        }
    }
    $token = accRfidUniqueDigitalToken($pdo);
    try {
        $pdo->prepare(
            "INSERT INTO badges (code, token, category, person_id, status, host_name, host_email, host_phone)
             VALUES (?, ?, ?, ?, 'issued', ?, ?, ?)"
        )->execute([
            $code,
            $token,
            in_array($personCategory, ['consultant', 'employee', 'supplier', 'client'], true) ? $personCategory : 'consultant',
            $personId,
            (string) ($row['host_name'] ?? ''),
            strtolower(trim((string) ($row['host_email'] ?? ''))),
            (string) ($row['host_phone'] ?? ''),
        ]);
    } catch (Throwable $e) {
        $code = accRfidUniqueDigitalCode($pdo, (int) $row['badge_number'], 0, $rfidId);
        $token = accRfidUniqueDigitalToken($pdo);
        $pdo->prepare(
            "INSERT INTO badges (code, token, category, person_id, status, host_name, host_email, host_phone)
             VALUES (?, ?, ?, ?, 'issued', ?, ?, ?)"
        )->execute([
            $code,
            $token,
            in_array($personCategory, ['consultant', 'employee', 'supplier', 'client'], true) ? $personCategory : 'consultant',
            $personId,
            (string) ($row['host_name'] ?? ''),
            strtolower(trim((string) ($row['host_email'] ?? ''))),
            (string) ($row['host_phone'] ?? ''),
        ]);
    }
    $pdo->prepare('UPDATE rfid_badges SET digital_badge_id = ? WHERE id = ?')
        ->execute([(int) $pdo->lastInsertId(), $rfidId]);
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function accRfidBadgeSave(PDO $pdo, array $in, int $id = 0): array
{
    $companyId = (int) ($in['company_id'] ?? 0);
    if ($companyId <= 0 && function_exists('accWorkingCompanyId')) {
        $companyId = accWorkingCompanyId();
    }
    $number = (int) ($in['badge_number'] ?? 0);
    $rfid = accRfidNormalizeCode((string) ($in['rfid_code'] ?? ''));
    $notes = mb_substr(trim((string) ($in['notes'] ?? '')), 0, 255);
    $kind = (string) ($in['holder_kind'] ?? 'pool');
    if (!in_array($kind, accRfidHolderKinds(), true)) {
        $kind = 'pool';
    }

    $personId = (int) ($in['person_id'] ?? 0);
    $holderName = trim((string) ($in['holder_name'] ?? ''));
    $holderEmail = strtolower(trim((string) ($in['holder_email'] ?? '')));
    $holderPhone = trim((string) ($in['holder_phone'] ?? ''));
    $holderCompany = trim((string) ($in['holder_company'] ?? ''));

    // Anagrafica selezionata → completa i campi titolare
    if ($personId > 0 && function_exists('hqPeople')) {
        $stP = $pdo->prepare('SELECT * FROM people WHERE id = ? LIMIT 1');
        $stP->execute([$personId]);
        $person = $stP->fetch() ?: null;
        if ($person) {
            if ($companyId > 0 && (int) ($person['company_id'] ?? 0) > 0 && (int) $person['company_id'] !== $companyId) {
                return ['ok' => false, 'error' => 'Anagrafica non appartenente a questa azienda.'];
            }
            $holderName = trim((string) ($person['full_name'] ?? '')) ?: $holderName;
            $holderEmail = strtolower(trim((string) ($person['email'] ?? ''))) ?: $holderEmail;
            $holderPhone = trim((string) ($person['phone'] ?? '')) ?: $holderPhone;
            $holderCompany = trim((string) ($person['company'] ?? '')) ?: $holderCompany;
        } else {
            $personId = 0;
        }
    }

    $hostPersonId = (int) ($in['host_person_id'] ?? 0);
    $hostName = trim((string) ($in['host_name'] ?? ''));
    $hostEmail = strtolower(trim((string) ($in['host_email'] ?? '')));
    $hostPhone = trim((string) ($in['host_phone'] ?? ''));
    if ($hostPersonId > 0) {
        $stH = $pdo->prepare('SELECT * FROM people WHERE id = ? LIMIT 1');
        $stH->execute([$hostPersonId]);
        $host = $stH->fetch() ?: null;
        if ($host) {
            $hostName = trim((string) ($host['full_name'] ?? ''));
            $hostEmail = strtolower(trim((string) ($host['email'] ?? '')));
            $hostPhone = trim((string) ($host['phone'] ?? ''));
        } else {
            $hostPersonId = 0;
        }
    }

    $needsHost = in_array($kind, ['consultant', 'supplier', 'client'], true);

    if ($number <= 0 || $number > 999999) {
        return ['ok' => false, 'error' => 'Indica un numero badge valido (1–999999).'];
    }
    if ($rfid === '' || strlen($rfid) < 3) {
        return ['ok' => false, 'error' => 'Indica il codice RFID del badge.'];
    }
    if ($kind === 'pool') {
        // Pool visitatori: badge riutilizzabile, senza titolare.
        // Nome/referente dell’ospite si registrano al check-in sulla visita.
        $personId = 0;
        $holderName = '';
        $holderEmail = '';
        $holderPhone = '';
        $holderCompany = '';
        $hostPersonId = 0;
        $hostName = '';
        $hostEmail = '';
        $hostPhone = '';
    } elseif ($kind === 'employee') {
        if ($holderName === '' && $personId <= 0) {
            return ['ok' => false, 'error' => 'Seleziona un dipendente dall’anagrafica.'];
        }
    } elseif ($needsHost) {
        if ($holderName === '' && $personId <= 0) {
            return ['ok' => false, 'error' => 'Seleziona il titolare dall’anagrafica.'];
        }
        if ($hostName === '') {
            return ['ok' => false, 'error' => 'Referente interno obbligatorio per ' . accRfidHolderKindLabel($kind) . '.'];
        }
    }

    $gateIdsIn = null;
    if (array_key_exists('gate_ids', $in)) {
        $rawGates = $in['gate_ids'];
        $gateIdsIn = is_array($rawGates) ? $rawGates : [];
    } elseif ($id <= 0) {
        $gateIdsIn = [];
    }
    $normalizedGates = null;
    if ($gateIdsIn !== null) {
        $normalizedGates = accRfidNormalizeGateIds($pdo, $gateIdsIn, $companyId, $kind);
        if (empty($normalizedGates['ok'])) {
            return ['ok' => false, 'error' => (string) ($normalizedGates['error'] ?? 'Ingressi non validi.')];
        }
    }

    if ($id <= 0 && $companyId > 0) {
        $stock = accRfidStockSummary($pdo, $companyId);
        if ($stock['slots_free'] <= 0) {
            return [
                'ok' => false,
                'error' => 'Stock badge esaurito: acquistati ' . $stock['purchased']
                    . ', già registrati ' . $stock['registered'] . '. Richiedi un add-on badge.',
            ];
        }
    }

    // Unicità per azienda (tutte le sedi/filiali/cantieri condividono lo stesso stock)
    if ($companyId > 0) {
        $dupN = $pdo->prepare(
            'SELECT id, badge_number FROM rfid_badges
             WHERE badge_number = ? AND id <> ? AND (company_id = ? OR company_id IS NULL)
             LIMIT 1'
        );
        $dupN->execute([$number, $id, $companyId]);
    } else {
        $dupN = $pdo->prepare(
            'SELECT id, badge_number FROM rfid_badges WHERE badge_number = ? AND id <> ? LIMIT 1'
        );
        $dupN->execute([$number, $id]);
    }
    $dupNumber = $dupN->fetch();
    if ($dupNumber) {
        return [
            'ok' => false,
            'error' => 'Numero badge già assegnato in questa azienda: il n° ' . $number
                . ' è già usato da un altro badge (id ' . (int) $dupNumber['id']
                . '). Vale per tutte le sedi e i cantieri: scegli un numero diverso.',
        ];
    }

    if ($companyId > 0) {
        $dupR = $pdo->prepare(
            'SELECT id, rfid_code FROM rfid_badges
             WHERE rfid_code = ? AND id <> ? AND (company_id = ? OR company_id IS NULL)
             LIMIT 1'
        );
        $dupR->execute([$rfid, $id, $companyId]);
    } else {
        $dupR = $pdo->prepare(
            'SELECT id, rfid_code FROM rfid_badges WHERE rfid_code = ? AND id <> ? LIMIT 1'
        );
        $dupR->execute([$rfid, $id]);
    }
    $dupRfid = $dupR->fetch();
    if ($dupRfid) {
        return [
            'ok' => false,
            'error' => 'Codice RFID già assegnato in questa azienda: «' . $rfid
                . '» è già usato da un altro badge (id ' . (int) $dupRfid['id']
                . '). Ogni chip deve essere univoco per l’azienda (tutte le sedi/cantieri).',
        ];
    }

    // Una sola persona → un solo badge RFID attivo in azienda (indipendente dalla sede)
    if ($personId > 0 && $kind !== 'pool') {
        if ($companyId > 0) {
            $dupP = $pdo->prepare(
                "SELECT id, badge_number FROM rfid_badges
                 WHERE person_id = ? AND id <> ? AND status <> 'retired'
                   AND (company_id = ? OR company_id IS NULL)
                 LIMIT 1"
            );
            $dupP->execute([$personId, $id, $companyId]);
        } else {
            $dupP = $pdo->prepare(
                "SELECT id, badge_number FROM rfid_badges
                 WHERE person_id = ? AND id <> ? AND status <> 'retired'
                 LIMIT 1"
            );
            $dupP->execute([$personId, $id]);
        }
        $dupPerson = $dupP->fetch();
        if ($dupPerson) {
            return [
                'ok' => false,
                'error' => 'Questa persona ha già un badge RFID attivo in azienda (n° '
                    . (int) $dupPerson['badge_number'] . ', id ' . (int) $dupPerson['id']
                    . '). Un solo badge per persona: vale per uffici, filiali e cantieri.',
            ];
        }
    }

    // QR digitale: se in modifica e già collegato, il token deve restare univoco
    if ($id > 0) {
        $existing = accRfidBadgeById($pdo, $id);
        $digitalId = (int) ($existing['digital_badge_id'] ?? 0);
        if ($digitalId > 0) {
            $tokSt = $pdo->prepare('SELECT token FROM badges WHERE id = ? LIMIT 1');
            $tokSt->execute([$digitalId]);
            $tok = strtolower(trim((string) ($tokSt->fetchColumn() ?: '')));
            if ($tok !== '') {
                $dupTok = $pdo->prepare(
                    'SELECT id FROM badges WHERE token = ? AND id <> ? LIMIT 1'
                );
                $dupTok->execute([$tok, $digitalId]);
                if ($dupTok->fetch()) {
                    return [
                        'ok' => false,
                        'error' => 'Codice QR già in uso: lo stesso token QR risulta su più badge digitali. '
                            . 'Salvataggio bloccato: contatta assistenza o ricrea il badge digitale.',
                    ];
                }
            }
            $sharedDig = $pdo->prepare(
                'SELECT id FROM rfid_badges WHERE digital_badge_id = ? AND id <> ? LIMIT 1'
            );
            $sharedDig->execute([$digitalId, $id]);
            if ($sharedDig->fetch()) {
                return [
                    'ok' => false,
                    'error' => 'Codice QR già collegato: lo stesso badge digitale (QR) è associato a più badge RFID. '
                        . 'Ogni badge deve avere un QR distinto.',
                ];
            }
        }
    }

    $statusIn = (string) ($in['status'] ?? '');
    $storeHost = ($kind !== 'employee' && $kind !== 'pool') || $hostName !== '';
    // Dipendente: referente opzionale; pool ospite: nessuno (check-in); esterni: sì
    if (($kind === 'employee' || $kind === 'pool') && $hostName === '') {
        $storeHost = false;
        $hostPersonId = 0;
    }

    if ($id > 0) {
        $row = accRfidBadgeById($pdo, $id);
        if (!$row) {
            return ['ok' => false, 'error' => 'Badge non trovato.'];
        }
        $status = (string) ($row['status'] ?? 'available');
        if ($status === 'in_use' && $statusIn === 'available') {
            accRfidReleaseFromVisit($pdo, (int) ($row['visit_id'] ?? 0));
            $status = 'available';
        } elseif ($statusIn === 'retired') {
            if ($status === 'in_use') {
                return ['ok' => false, 'error' => 'Prima libera il badge (uscita ospite), poi disattivalo.'];
            }
            $status = 'retired';
        } elseif ($statusIn === 'available' && $kind === 'pool' && $status !== 'in_use') {
            $status = 'available';
        } elseif ($kind === 'pool' && $status !== 'in_use' && $status !== 'retired') {
            $status = 'available';
        } elseif ($kind !== 'pool' && $status !== 'retired') {
            $status = 'assigned';
        }

        try {
            $pdo->prepare(
                'UPDATE rfid_badges SET company_id = ?, badge_number = ?, rfid_code = ?, holder_kind = ?, status = ?, notes = ?,
                    person_id = ?, holder_name = ?, holder_email = ?, holder_phone = ?, holder_company = ?,
                    host_person_id = ?, host_name = ?, host_email = ?, host_phone = ?
                 WHERE id = ?'
            )->execute([
                $companyId > 0 ? $companyId : null,
                $number, $rfid, $kind, $status, $notes,
                $personId > 0 ? $personId : null,
                $holderName,
                $holderEmail,
                $holderPhone,
                $holderCompany,
                $storeHost && $hostPersonId > 0 ? $hostPersonId : null,
                $storeHost ? $hostName : '',
                $storeHost ? $hostEmail : '',
                $storeHost ? $hostPhone : '',
                $id,
            ]);
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'uq_rfid_company_number') !== false || stripos($msg, 'uq_rfid_number') !== false || stripos($msg, 'badge_number') !== false) {
                return ['ok' => false, 'error' => 'Numero badge già assegnato in questa azienda (vale per tutte le sedi/cantieri). Scegli un numero diverso.'];
            }
            if (stripos($msg, 'uq_rfid_company_code') !== false || stripos($msg, 'uq_rfid_code') !== false || stripos($msg, 'rfid_code') !== false) {
                return ['ok' => false, 'error' => 'Codice RFID già assegnato in questa azienda (vale per tutte le sedi/cantieri). Ogni chip deve essere univoco.'];
            }
            throw $e;
        }
        if ($kind !== 'pool') {
            accRfidSyncDigitalBadge($pdo, $id);
        }
        if (is_array($normalizedGates) && !empty($normalizedGates['ids'])) {
            accRfidSaveBadgeGates($pdo, $id, $normalizedGates['ids']);
        }
        return ['ok' => true, 'id' => $id];
    }

    $status = $kind === 'pool' ? 'available' : 'assigned';
    try {
        $pdo->prepare(
            "INSERT INTO rfid_badges (
                company_id, badge_number, rfid_code, holder_kind, status, notes,
                person_id, holder_name, holder_email, holder_phone, holder_company,
                host_person_id, host_name, host_email, host_phone
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute([
            $companyId > 0 ? $companyId : null,
            $number, $rfid, $kind, $status, $notes,
            $personId > 0 ? $personId : null,
            $holderName,
            $holderEmail,
            $holderPhone,
            $holderCompany,
            $storeHost && $hostPersonId > 0 ? $hostPersonId : null,
            $storeHost ? $hostName : '',
            $storeHost ? $hostEmail : '',
            $storeHost ? $hostPhone : '',
        ]);
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (stripos($msg, 'uq_rfid_company_number') !== false || stripos($msg, 'uq_rfid_number') !== false || stripos($msg, 'badge_number') !== false) {
            return ['ok' => false, 'error' => 'Numero badge già assegnato in questa azienda (vale per tutte le sedi/cantieri). Scegli un numero diverso.'];
        }
        if (stripos($msg, 'uq_rfid_company_code') !== false || stripos($msg, 'uq_rfid_code') !== false || stripos($msg, 'rfid_code') !== false) {
            return ['ok' => false, 'error' => 'Codice RFID già assegnato in questa azienda (vale per tutte le sedi/cantieri). Ogni chip deve essere univoco.'];
        }
        throw $e;
    }
    $newId = (int) $pdo->lastInsertId();
    if ($kind !== 'pool') {
        accRfidSyncDigitalBadge($pdo, $newId);
    }
    if (is_array($normalizedGates) && !empty($normalizedGates['ids'])) {
        accRfidSaveBadgeGates($pdo, $newId, $normalizedGates['ids']);
    }
    return ['ok' => true, 'id' => $newId];
}

function accRfidBadgeDelete(PDO $pdo, int $id): array
{
    $row = accRfidBadgeById($pdo, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Badge non trovato.'];
    }
    if (($row['status'] ?? '') === 'in_use') {
        return ['ok' => false, 'error' => 'Non puoi eliminare un badge in uso.'];
    }
    try {
        $pdo->prepare('DELETE FROM rfid_badge_gates WHERE badge_id = ?')->execute([$id]);
    } catch (Throwable $e) {
        // ignore
    }
    $pdo->prepare('DELETE FROM rfid_badges WHERE id = ?')->execute([$id]);
    return ['ok' => true];
}
