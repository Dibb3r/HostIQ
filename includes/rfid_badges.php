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
function accRfidNextAvailable(PDO $pdo, int $companyId = 0): ?array
{
    $companyId = $companyId > 0 ? $companyId : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $sql = "SELECT * FROM rfid_badges
            WHERE status = 'available' AND holder_kind = 'pool'";
    $args = [];
    if ($companyId > 0) {
        $sql .= ' AND (company_id = ? OR company_id IS NULL)';
        $args[] = $companyId;
    }
    $sql .= ' ORDER BY badge_number ASC, id ASC LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * @return array{ok:bool,error?:string,badge?:array}
 */
function accRfidAssignToVisit(PDO $pdo, int $visitId): array
{
    if ($visitId <= 0) {
        return ['ok' => false, 'error' => 'Visita non valida.'];
    }
    $own = $pdo->inTransaction();
    if (!$own) {
        $pdo->beginTransaction();
    }
    try {
        $companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
        $sql = "SELECT * FROM rfid_badges
                WHERE status = 'available' AND holder_kind = 'pool'";
        $args = [];
        if ($companyId > 0) {
            $sql .= ' AND (company_id = ? OR company_id IS NULL)';
            $args[] = $companyId;
        }
        $sql .= ' ORDER BY badge_number ASC, id ASC LIMIT 1 FOR UPDATE';
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $badge = $st->fetch();
        if (!$badge) {
            if (!$own) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'Nessun badge ospite disponibile. Aggiungine in Impostazioni → Badge.'];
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
            "UPDATE rfid_badges SET status = 'available', visit_id = NULL WHERE id = ? AND holder_kind = 'pool'"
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
    $code = 'B-' . str_pad((string) (int) $row['badge_number'], 4, '0', STR_PAD_LEFT);
    $digitalId = (int) ($row['digital_badge_id'] ?? 0);

    if ($kind === 'consultant') {
        $hostIn = [
            'host_user_id' => '',
            'host_formazione_id' => '',
            'host_name' => (string) ($row['host_name'] ?? ''),
            'host_email' => (string) ($row['host_email'] ?? ''),
            'host_phone' => (string) ($row['host_phone'] ?? ''),
        ];
        if ($digitalId > 0 && function_exists('accUpdateConsultantBadge')) {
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
            return;
        }
        if (function_exists('accCreateConsultantBadge')) {
            $created = accCreateConsultantBadge($pdo, $name, $company, $email, '', $code, $hostIn);
            if (!empty($created['ok']) && !empty($created['badge']['id'])) {
                $pdo->prepare('UPDATE rfid_badges SET digital_badge_id = ? WHERE id = ?')
                    ->execute([(int) $created['badge']['id'], $rfidId]);
            }
        }
        return;
    }

    // Dipendente / fornitore: stesso canale QR totem dei consulenti
    if ($digitalId > 0) {
        $pdo->prepare(
            "UPDATE badges SET code = ?, status = ?, person_id = COALESCE(person_id, person_id) WHERE id = ?"
        )->execute([
            $code,
            ($row['status'] ?? '') === 'retired' ? 'retired' : 'issued',
            $digitalId,
        ]);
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
    $personId = accSavePerson($pdo, $name !== '' ? $name : $code, $company, $email, '', $personCategory);
    if (function_exists('hqRefuseIfPersonBlocked')) {
        $blockedMsg = hqRefuseIfPersonBlocked($pdo, $personId);
        if ($blockedMsg !== null) {
            return;
        }
    }
    $token = accToken();
    $pdo->prepare(
        "INSERT INTO badges (code, token, category, person_id, status, host_name, host_email, host_phone)
         VALUES (?, ?, 'consultant', ?, 'issued', ?, ?, ?)"
    )->execute([
        $code,
        $token,
        $personId,
        (string) ($row['host_name'] ?? ''),
        strtolower(trim((string) ($row['host_email'] ?? ''))),
        (string) ($row['host_phone'] ?? ''),
    ]);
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
        // Ospite: anagrafica/titolare richiesti in creazione (come da UX)
        if ($holderName === '') {
            return ['ok' => false, 'error' => 'Per l’ospite indica nome e cognome del titolare.'];
        }
        if ($hostName === '') {
            return ['ok' => false, 'error' => 'Per l’ospite indica il referente aziendale.'];
        }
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

    $dupN = $pdo->prepare('SELECT id FROM rfid_badges WHERE badge_number = ? AND id <> ? LIMIT 1');
    $dupN->execute([$number, $id]);
    if ($dupN->fetch()) {
        return ['ok' => false, 'error' => 'Questo numero badge è già in elenco.'];
    }
    $dupR = $pdo->prepare('SELECT id FROM rfid_badges WHERE rfid_code = ? AND id <> ? LIMIT 1');
    $dupR->execute([$rfid, $id]);
    if ($dupR->fetch()) {
        return ['ok' => false, 'error' => 'Questo codice RFID è già in elenco.'];
    }

    $statusIn = (string) ($in['status'] ?? '');
    $storeHost = ($kind !== 'employee') || $hostName !== '';
    // Dipendente: referente opzionale; ospite e esterni: sì
    if ($kind === 'employee' && $hostName === '') {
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
        if ($kind !== 'pool') {
            accRfidSyncDigitalBadge($pdo, $id);
        }
        return ['ok' => true, 'id' => $id];
    }

    $status = $kind === 'pool' ? 'available' : 'assigned';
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
    $newId = (int) $pdo->lastInsertId();
    if ($kind !== 'pool') {
        accRfidSyncDigitalBadge($pdo, $newId);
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
    $pdo->prepare('DELETE FROM rfid_badges WHERE id = ?')->execute([$id]);
    return ['ok' => true];
}
