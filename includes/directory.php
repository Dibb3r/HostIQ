<?php

declare(strict_types=1);

function accPdoOptions(): array
{
    return [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
}

function accTryPdo(string $database): ?PDO
{
    if ($database === '') {
        return null;
    }
    try {
        $pdo = new PDO(
            'mysql:host=' . accCfg('DB_HOST', 'localhost') . ';dbname=' . $database . ';charset=utf8mb4',
            accCfg('DB_USER', 'root'),
            accCfg('DB_PASS', ''),
            accPdoOptions()
        );
        $pdo->query('SELECT 1');
        return $pdo;
    } catch (Throwable $e) {
        return null;
    }
}

function accSdPdo(): ?PDO
{
    static $pdo = false;
    if ($pdo === false) {
        $pdo = accTryPdo(accCfg('SD_DB', ''));
    }
    return $pdo instanceof PDO ? $pdo : null;
}

function accFormazionePdo(): ?PDO
{
    static $pdo = false;
    if ($pdo === false) {
        $pdo = accTryPdo(accCfg('FORMAZIONE_DB', ''));
    }
    return $pdo instanceof PDO ? $pdo : null;
}

/** @return list<array{id:int,name:string,code:string,is_hq:bool}> */
function accBranches(): array
{
    // HostIQ: sedi native (Prenotazione sale interna). Fallback SD solo se vuote.
    global $pdo;
    if ($pdo instanceof PDO && function_exists('hqLocalBranches')) {
        $local = hqLocalBranches($pdo, true);
        if ($local) {
            return array_map(static function (array $b): array {
                return [
                    'id' => (int) $b['id'],
                    'code' => (string) ($b['code'] ?? ''),
                    'name' => (string) ($b['name'] ?? ''),
                    'is_hq' => !empty($b['is_hq']),
                    'site_kind' => function_exists('hqNormalizeSiteKind')
                        ? hqNormalizeSiteKind((string) ($b['site_kind'] ?? 'office'))
                        : 'office',
                ];
            }, $local);
        }
    }

    $sd = accSdPdo();
    if (!$sd) {
        return [];
    }
    try {
        $rows = $sd->query("SELECT id, code, name, is_hq FROM branches WHERE status = 'active' ORDER BY name")->fetchAll() ?: [];
    } catch (Throwable $e) {
        try {
            $rows = $sd->query("SELECT id, code, name FROM branches WHERE status = 'active' ORDER BY name")->fetchAll() ?: [];
        } catch (Throwable $e2) {
            return [];
        }
    }
    $out = [];
    foreach ($rows as $row) {
        $code = (string) ($row['code'] ?? '');
        $name = (string) ($row['name'] ?? '');
        $isHq = array_key_exists('is_hq', $row)
            ? (bool) (int) $row['is_hq']
            : (strtoupper($code) === 'HQ' || (int) $row['id'] === 1);
        $out[] = [
            'id' => (int) $row['id'],
            'code' => $code,
            'name' => $name,
            'is_hq' => $isHq,
        ];
    }
    return $out;
}

function accBranchName(int $branchId): string
{
    if ($branchId <= 0) {
        return 'Sede non impostata';
    }
    foreach (accBranches() as $branch) {
        if ($branch['id'] === $branchId) {
            return $branch['name'];
        }
    }
    return 'Sede ' . $branchId;
}

function accBranchIsHq(int $branchId): bool
{
    if ($branchId <= 0) {
        return false;
    }
    foreach (accBranches() as $branch) {
        if ($branch['id'] === $branchId) {
            return !empty($branch['is_hq']);
        }
    }
    return $branchId === accDefaultBranchId();
}

/** Messaggio di benvenuto kiosk in base alla sede dell'ingresso. */
function accKioskWelcomeLead(int $branchId): string
{
    global $pdo;
    $fallback = function_exists('accProductName') ? accProductName() : 'HostIQ';
    $company = $fallback;
    $name = '';
    $isHq = false;
    if ($pdo instanceof PDO && $branchId > 0 && function_exists('hqBranchById')) {
        $branch = hqBranchById($pdo, $branchId);
        if ($branch) {
            $name = trim((string) ($branch['name'] ?? ''));
            $isHq = !empty($branch['is_hq']);
            $cid = (int) ($branch['company_id'] ?? 0);
            $co = $cid > 0 && function_exists('hqCompanyById') ? hqCompanyById($pdo, $cid) : null;
            if ($co && trim((string) ($co['name'] ?? '')) !== '') {
                $company = (string) $co['name'];
            }
        }
    }
    if ($company === $fallback && $pdo instanceof PDO) {
        $company = accCompany($pdo);
    }
    if ($branchId <= 0) {
        return function_exists('__') ? __('kiosk.welcome_in', ['company' => $company]) : ('Benvenuto in ' . $company);
    }
    if ($isHq) {
        return function_exists('__') ? __('kiosk.welcome_in', ['company' => $company]) : ('Benvenuto in ' . $company);
    }
    if ($name === '') {
        $name = function_exists('__') ? __('kiosk.site_n', ['id' => (string) $branchId]) : ('Sede ' . $branchId);
    }
    $kind = ($pdo instanceof PDO && function_exists('hqSiteKindFromBranchId'))
        ? hqSiteKindFromBranchId($pdo, $branchId)
        : 'office';
    $place = function_exists('hqSiteLexicon') ? hqSiteLexicon($kind)['place'] : 'sede';
    return function_exists('__')
        ? __('kiosk.welcome_place', ['company' => $company, 'place' => $place, 'name' => $name])
        : ('Benvenuto in ' . $company . ' - ' . $place . ' di ' . $name);
}

function accDefaultBranchId(): int
{
    $branches = accBranches();
    if (!$branches) {
        return 0;
    }
    foreach ($branches as $branch) {
        if (!empty($branch['is_hq']) || ($branch['code'] ?? '') === 'HQ' || (int) $branch['id'] === 1) {
            return (int) $branch['id'];
        }
    }
    return (int) $branches[0]['id'];
}

function accIsKnownBranch(int $branchId): bool
{
    if ($branchId <= 0) {
        return false;
    }
    foreach (accBranches() as $branch) {
        if ((int) $branch['id'] === $branchId) {
            return true;
        }
    }
    // Kiosk / senza tenant in sessione: accBranches() è vuoto — valida la sede in DB.
    global $pdo;
    if ($pdo instanceof PDO && function_exists('hqBranchById')) {
        $row = hqBranchById($pdo, $branchId);
        if ($row && (($row['status'] ?? 'active') === 'active')) {
            return true;
        }
    }
    return false;
}

/**
 * Sede di lavoro in reception: scelta obbligatoria, tenuta in sessione.
 */
function accWorkingBranchId(?int $requested = null): int
{
    if ($requested !== null && accIsKnownBranch($requested)) {
        $_SESSION['acc_branch_id'] = $requested;
        return $requested;
    }
    $fromSession = (int) ($_SESSION['acc_branch_id'] ?? 0);
    if (accIsKnownBranch($fromSession)) {
        return $fromSession;
    }
    $fallback = accDefaultBranchId();
    if ($fallback > 0) {
        $_SESSION['acc_branch_id'] = $fallback;
    }
    return $fallback;
}

/** @return list<array{id:int,name:string,location:string}> */
function accMeetingRooms(int $branchId): array
{
    global $pdo;
    if ($pdo instanceof PDO && function_exists('hqRooms')) {
        $rows = hqRooms($pdo, $branchId, true);
        if ($rows) {
            $out = [];
            foreach ($rows as $row) {
                $label = (string) $row['name'];
                if (!empty($row['location'])) {
                    $label .= ' — ' . $row['location'];
                }
                $out[] = [
                    'id' => (int) $row['id'],
                    'name' => $label,
                    'location' => (string) ($row['location'] ?? ''),
                ];
            }
            return $out;
        }
    }

    $sd = accSdPdo();
    if (!$sd) {
        return [];
    }
    try {
        if ($branchId > 0) {
            $st = $sd->prepare(
                'SELECT id, name, location FROM meeting_rooms
                 WHERE is_active = 1 AND branch_id = ? ORDER BY name'
            );
            $st->execute([$branchId]);
        } else {
            $st = $sd->query(
                'SELECT id, name, location FROM meeting_rooms WHERE is_active = 1 ORDER BY name'
            );
        }
        $rows = $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        $label = (string) $row['name'];
        if (!empty($row['location'])) {
            $label .= ' — ' . $row['location'];
        }
        $out[] = ['id' => (int) $row['id'], 'name' => $label, 'location' => (string) ($row['location'] ?? '')];
    }
    return $out;
}

/** @return list<array<string,mixed>> */
function accSearchReferents(string $query, int $branchId = 0): array
{
    $query = trim($query);
    if (mb_strlen($query) < 2) {
        return [];
    }
    $like = '%' . addcslashes($query, '%_\\') . '%';
    $found = [];

    $sd = accSdPdo();
    if ($sd) {
        try {
            $sql = "SELECT id, full_name, email, branch_id, role FROM users
                    WHERE status = 'active' AND role <> 'supplier'
                      AND (full_name LIKE ? OR email LIKE ?)
                    ORDER BY full_name LIMIT 20";
            $st = $sd->prepare($sql);
            $st->execute([$like, $like]);
            foreach ($st->fetchAll() ?: [] as $row) {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                $key = $email !== '' ? $email : 'sd-' . (int) $row['id'];
                $found[$key] = [
                    'id' => (int) $row['id'],
                    'formazione_id' => 0,
                    'name' => (string) $row['full_name'],
                    'email' => $email,
                    'phone' => '',
                    'branch_id' => (int) ($row['branch_id'] ?? 0),
                    'hint' => '',
                    'rank' => ($branchId > 0 && (int) ($row['branch_id'] ?? 0) === $branchId) ? 0 : 1,
                ];
            }
        } catch (Throwable $e) {
            // anagrafica non disponibile
        }
    }

    $form = accFormazionePdo();
    if ($form) {
        try {
            $st = $form->prepare(
                "SELECT id, full_name, email, branch_id, role FROM users
                 WHERE status = 'active' AND role <> 'supplier'
                   AND (full_name LIKE ? OR email LIKE ?)
                 ORDER BY full_name LIMIT 20"
            );
            $st->execute([$like, $like]);
            foreach ($st->fetchAll() ?: [] as $row) {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                $key = $email !== '' ? $email : 'fo-' . (int) $row['id'];
                $hint = ($row['role'] ?? '') === 'warehouse' ? 'Magazzino' : '';
                if (isset($found[$key])) {
                    $found[$key]['formazione_id'] = (int) $row['id'];
                    if ($hint !== '') {
                        $found[$key]['hint'] = $hint;
                    }
                    continue;
                }
                $found[$key] = [
                    'id' => 0,
                    'formazione_id' => (int) $row['id'],
                    'name' => (string) $row['full_name'],
                    'email' => $email,
                    'phone' => '',
                    'branch_id' => (int) ($row['branch_id'] ?? 0),
                    'hint' => $hint,
                    'rank' => ($branchId > 0 && (int) ($row['branch_id'] ?? 0) === $branchId) ? 0 : 1,
                ];
            }
        } catch (Throwable $e) {
            // formazione non disponibile
        }
    }

    global $pdo;
    if ($pdo instanceof PDO && function_exists('hqSearchPeople')) {
        $companyId = 0;
        if ($branchId > 0 && function_exists('hqCompanyIdFromBranchId')) {
            $companyId = hqCompanyIdFromBranchId($pdo, $branchId);
        }
        if ($companyId <= 0 && !empty($GLOBALS['hq_kiosk_tenant_company_id'])) {
            $companyId = (int) $GLOBALS['hq_kiosk_tenant_company_id'];
        }
        if ($companyId <= 0 && function_exists('accWorkingCompanyId')) {
            $companyId = accWorkingCompanyId();
        }
        $needle = mb_strtolower($query);
        if ($companyId > 0) {
            foreach (hqSearchPeople($pdo, $query, $companyId, 'employee', 20) as $person) {
                $email = strtolower(trim((string) ($person['email'] ?? '')));
                $phone = trim((string) ($person['phone'] ?? ''));
                $personName = (string) ($person['name'] ?? '');
                $nameHit = $personName !== '' && mb_strpos(mb_strtolower($personName), $needle) !== false;
                $emailHit = $email !== '' && mb_strpos($email, $needle) !== false;
                if (!$nameHit && !$emailHit) {
                    continue;
                }
                $key = $email !== '' ? $email : 'p-' . (int) $person['id'];
                if (isset($found[$key])) {
                    if ($phone !== '' && trim((string) ($found[$key]['phone'] ?? '')) === '') {
                        $found[$key]['phone'] = $phone;
                    }
                    if (trim((string) ($found[$key]['name'] ?? '')) === '') {
                        $found[$key]['name'] = (string) $person['name'];
                    }
                    continue;
                }
                $found[$key] = [
                    'id' => 0,
                    'formazione_id' => 0,
                    'name' => (string) $person['name'],
                    'email' => $email,
                    'phone' => $phone,
                    'branch_id' => $branchId,
                    'hint' => (string) ($person['hint'] ?? 'Dipendente'),
                    'rank' => 0,
                ];
            }
        }
    }

    $rows = array_values($found);
    usort($rows, static function (array $a, array $b): int {
        return [$a['rank'], $a['name']] <=> [$b['rank'], $b['name']];
    });
    return array_slice($rows, 0, 20);
}

/**
 * Sul totem i contatti del referente restano oscurati: se il form non li invia in chiaro,
 * li riprende dall’anagrafica quando il nome corrisponde a una sola persona.
 *
 * @param array<string,mixed> $in
 * @return array<string,mixed>
 */
function accFillKioskHostContacts(array $in, int $branchId = 0): array
{
    $email = trim((string) ($in['host_email'] ?? ''));
    $phone = trim((string) ($in['host_phone'] ?? ''));
    if (str_contains($email, '•')) {
        $email = '';
        $in['host_email'] = '';
    }
    if (str_contains($phone, '•')) {
        $phone = '';
        $in['host_phone'] = '';
    }
    if ($email !== '' && $phone !== '') {
        return $in;
    }
    $name = trim((string) ($in['host_name'] ?? ''));
    if (mb_strlen($name) < 2) {
        return $in;
    }
    $matches = [];
    foreach (accSearchReferents($name, $branchId) as $row) {
        if (mb_strtolower(trim((string) ($row['name'] ?? ''))) === mb_strtolower($name)) {
            $matches[] = $row;
        }
    }
    if (count($matches) !== 1) {
        return $in;
    }
    $row = $matches[0];
    if ($email === '') {
        $in['host_email'] = (string) ($row['email'] ?? '');
    }
    if ($phone === '') {
        $in['host_phone'] = (string) ($row['phone'] ?? '');
    }
    if ((int) ($in['host_user_id'] ?? 0) <= 0 && (int) ($row['id'] ?? 0) > 0) {
        $in['host_user_id'] = (int) $row['id'];
    }
    if ((int) ($in['host_formazione_id'] ?? 0) <= 0 && (int) ($row['formazione_id'] ?? 0) > 0) {
        $in['host_formazione_id'] = (int) $row['formazione_id'];
    }
    return $in;
}

function accLookupHost(int $sdUserId, int $formazioneId): ?array
{
    if ($sdUserId > 0) {
        $sd = accSdPdo();
        if ($sd) {
            try {
                $st = $sd->prepare("SELECT id, full_name, email FROM users WHERE id = ? AND status = 'active'");
                $st->execute([$sdUserId]);
                $row = $st->fetch();
                if ($row) {
                    return [
                        'host_user_id' => (int) $row['id'],
                        'host_formazione_id' => $formazioneId,
                        'host_name' => (string) $row['full_name'],
                        'host_email' => strtolower(trim((string) ($row['email'] ?? ''))),
                    ];
                }
            } catch (Throwable $e) {
                return null;
            }
        }
    }
    if ($formazioneId > 0) {
        $form = accFormazionePdo();
        if ($form) {
            try {
                $st = $form->prepare("SELECT id, full_name, email FROM users WHERE id = ? AND status = 'active'");
                $st->execute([$formazioneId]);
                $row = $st->fetch();
                if ($row) {
                    return [
                        'host_user_id' => null,
                        'host_formazione_id' => (int) $row['id'],
                        'host_name' => (string) $row['full_name'],
                        'host_email' => strtolower(trim((string) ($row['email'] ?? ''))),
                    ];
                }
            } catch (Throwable $e) {
                return null;
            }
        }
    }
    return null;
}

function accShiftMonday(string $ymd): string
{
    $dt = new DateTimeImmutable($ymd, accTimezone());
    $n = (int) $dt->format('N');
    if ($n === 1) {
        return $dt->format('Y-m-d');
    }
    return $dt->modify('-' . ($n - 1) . ' days')->format('Y-m-d');
}

/**
 * Avviso sul turno di magazzino del referente, letto da Formazione.
 * Stringa vuota se la persona non è di magazzino o il dato non c'è.
 */
function accWarehouseShiftNote(string $email, ?string $at = null): string
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return '';
    }
    $form = accFormazionePdo();
    if (!$form) {
        return '';
    }
    try {
        $st = $form->prepare(
            "SELECT id, role, branch_id FROM users WHERE email = ? AND status = 'active' LIMIT 1"
        );
        $st->execute([$email]);
        $person = $st->fetch();
        if (!$person || ($person['role'] ?? '') !== 'warehouse') {
            return '';
        }
        $when = new DateTimeImmutable($at ?: 'now', accTimezone());
        $date = $when->format('Y-m-d');
        $week = accShiftMonday($date);
        $patternSt = $form->prepare('SELECT pattern, anchor_week FROM warehouse_shift_pattern WHERE user_id = ?');
        $patternSt->execute([(int) $person['id']]);
        $pattern = $patternSt->fetch() ?: [];
        $overrideSt = $form->prepare('SELECT shift_code FROM warehouse_shift_override WHERE user_id = ? AND week_start = ?');
        $overrideSt->execute([(int) $person['id'], $week]);
        $override = $overrideSt->fetchColumn();
        $code = accShiftEffective(
            (string) ($pattern['pattern'] ?? ''),
            (string) ($pattern['anchor_week'] ?? ''),
            $week,
            $override !== false ? (string) $override : null
        );
        if ($code === '' || $code === 'unknown') {
            return 'Referente di magazzino: turno non impostato in Formazione.';
        }
        if ($code === 'off') {
            return 'Referente assente dal turno di magazzino in questa data.';
        }
        $hours = accShiftHours($form, (int) ($person['branch_id'] ?? 0));
        $start = substr((string) ($hours[$code . '_start'] ?? ''), 0, 5);
        $end = substr((string) ($hours[$code . '_end'] ?? ''), 0, 5);
        $labels = [
            'morning' => 'mattina',
            'afternoon' => 'pomeriggio',
            'central' => 'centrale',
        ];
        $label = $labels[$code] ?? $code;
        $clock = $when->format('H:i:s');
        $startFull = (string) ($hours[$code . '_start'] ?? '');
        $endFull = (string) ($hours[$code . '_end'] ?? '');
        $outside = $startFull === '' || $endFull === '' || $clock < $startFull || $clock >= $endFull;
        $range = ($start !== '' && $end !== '') ? " ({$start}–{$end})" : '';
        if ($outside) {
            return 'Referente di magazzino fuori dal turno ' . $label . $range . '.';
        }
        return 'Referente di magazzino in turno ' . $label . $range . '.';
    } catch (Throwable $e) {
        return '';
    }
}

function accShiftEffective(string $pattern, string $anchor, string $week, ?string $override): string
{
    if ($override !== null && $override !== '') {
        return $override;
    }
    if (!in_array($pattern, ['morning', 'afternoon', 'central'], true) || $anchor === '') {
        return '';
    }
    if ($pattern === 'central') {
        return 'central';
    }
    $a = new DateTimeImmutable(accShiftMonday($anchor), accTimezone());
    $b = new DateTimeImmutable(accShiftMonday($week), accTimezone());
    $days = (int) $a->diff($b)->days;
    if ($b < $a) {
        $days = -$days;
    }
    $flip = intdiv($days, 7) % 2 !== 0;
    if (!$flip) {
        return $pattern;
    }
    return $pattern === 'morning' ? 'afternoon' : 'morning';
}

/** @return array<string,string> */
function accShiftHours(PDO $form, int $branchId): array
{
    $defaults = [
        'morning_start' => '08:00:00',
        'morning_end' => '17:00:00',
        'afternoon_start' => '14:00:00',
        'afternoon_end' => '22:00:00',
        'central_start' => '08:00:00',
        'central_end' => '17:00:00',
    ];
    if ($branchId <= 0) {
        return $defaults;
    }
    $st = $form->prepare(
        'SELECT morning_start, morning_end, afternoon_start, afternoon_end, central_start, central_end
         FROM warehouse_shift_hours WHERE branch_id = ?'
    );
    $st->execute([$branchId]);
    $row = $st->fetch();
    if (!$row) {
        return $defaults;
    }
    foreach ($defaults as $key => $value) {
        if (!empty($row[$key])) {
            $defaults[$key] = (string) $row[$key];
        }
    }
    return $defaults;
}
