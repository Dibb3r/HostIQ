<?php

declare(strict_types=1);

require_once __DIR__ . '/rooms_schema.php';

function hqEnsureRoomsSchema(PDO $pdo): void
{
    migrateHostIqRoomsSchema($pdo);
    if (function_exists('hqAssemblyEnsureSchema')) {
        hqAssemblyEnsureSchema($pdo);
    }
}

/**
 * Sedi del tenant corrente (o di $companyId esplicito).
 *
 * @return list<array{id:int,name:string,code:string,is_hq:bool,status?:string,site_kind?:string,address?:string,company_id?:int}>
 */
function hqLocalBranches(PDO $pdo, bool $activeOnly = true, ?int $companyId = null): array
{
    hqEnsureRoomsSchema($pdo);
    $cid = $companyId ?? (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    if ($cid <= 0) {
        return [];
    }
    $sql = 'SELECT id, company_id, code, name, is_hq, status, site_kind, address, assembly_point, alert_mode, assembly_photo_path FROM branches WHERE company_id = ?';
    $args = [$cid];
    if ($activeOnly) {
        $sql .= " AND status = 'active'";
    }
    $sql .= ' ORDER BY is_hq DESC, name ASC';
    try {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $rows = $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        // DB pre-migrazione senza site_kind
        try {
            $sqlLegacy = 'SELECT id, company_id, code, name, is_hq, status, address FROM branches WHERE company_id = ?';
            if ($activeOnly) {
                $sqlLegacy .= " AND status = 'active'";
            }
            $sqlLegacy .= ' ORDER BY is_hq DESC, name ASC';
            $st = $pdo->prepare($sqlLegacy);
            $st->execute($args);
            $rows = $st->fetchAll() ?: [];
        } catch (Throwable $e2) {
            return [];
        }
    }
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'id' => (int) $row['id'],
            'company_id' => (int) ($row['company_id'] ?? $cid),
            'code' => (string) ($row['code'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'is_hq' => !empty($row['is_hq']),
            'status' => (string) ($row['status'] ?? 'active'),
            'site_kind' => hqNormalizeSiteKind((string) ($row['site_kind'] ?? 'office')),
            'address' => (string) ($row['address'] ?? ''),
            'assembly_point' => function_exists('hqAssemblyPointsLabel')
                ? hqAssemblyPointsLabel($pdo, (int) $row['id'])
                : (string) ($row['assembly_point'] ?? ''),
            'alert_mode' => (string) ($row['alert_mode'] ?? 'button'),
            'assembly_photo_path' => (string) ($row['assembly_photo_path'] ?? ''),
        ];
    }
    return $out;
}

function hqNormalizeSiteKind(string $kind): string
{
    $kind = strtolower(trim($kind));
    return match ($kind) {
        'cantiere' => 'cantiere',
        'warehouse', 'magazzino' => 'warehouse',
        default => 'office',
    };
}

/**
 * @param array<string,mixed>|string|null $branchOrKind
 */
function hqBranchSiteKind(array|string|null $branchOrKind): string
{
    if (is_string($branchOrKind)) {
        return hqNormalizeSiteKind($branchOrKind);
    }
    if (is_array($branchOrKind)) {
        return hqNormalizeSiteKind((string) ($branchOrKind['site_kind'] ?? 'office'));
    }
    return 'office';
}

/**
 * Lessico contestuale ufficio / magazzino / cantiere.
 *
 * @return array{
 *   kind:string,place:string,place_cap:string,in_place:string,people_title:string,
 *   guest_mail_title:string,entry_mail_title:string,already_in:string,not_in:string,
 *   emergency_aria:string,branch_label:string
 * }
 */
function hqSiteLexicon(string $kind): array
{
    $normalized = hqNormalizeSiteKind($kind);
    $prefix = 'site.' . $normalized . '.';
    $t = static function (string $suffix, string $fallback) use ($prefix): string {
        return function_exists('__') ? __($prefix . $suffix) : $fallback;
    };
    if ($normalized === 'cantiere') {
        return [
            'kind' => 'cantiere',
            'place' => $t('place', 'cantiere'),
            'place_cap' => $t('place_cap', 'Cantiere'),
            'in_place' => $t('in_place', 'in cantiere'),
            'people_title' => $t('people_title', 'Persone in cantiere'),
            'guest_mail_title' => $t('guest_mail_title', 'Ospite in cantiere'),
            'entry_mail_title' => $t('entry_mail_title', 'Ingresso in cantiere'),
            'already_in' => $t('already_in', 'già in cantiere'),
            'not_in' => $t('not_in', 'non risulti in cantiere'),
            'emergency_aria' => $t('emergency_aria', 'Emergenza — persone in cantiere'),
            'branch_label' => $t('branch_label', 'Cantiere'),
        ];
    }
    if ($normalized === 'warehouse') {
        return [
            'kind' => 'warehouse',
            'place' => $t('place', 'magazzino'),
            'place_cap' => $t('place_cap', 'Magazzino'),
            'in_place' => $t('in_place', 'in magazzino'),
            'people_title' => $t('people_title', 'Persone in magazzino'),
            'guest_mail_title' => $t('guest_mail_title', 'Ospite in magazzino'),
            'entry_mail_title' => $t('entry_mail_title', 'Ingresso in magazzino'),
            'already_in' => $t('already_in', 'già in magazzino'),
            'not_in' => $t('not_in', 'non risulti in magazzino'),
            'emergency_aria' => $t('emergency_aria', 'Emergenza — persone in magazzino'),
            'branch_label' => $t('branch_label', 'Magazzino'),
        ];
    }
    return [
        'kind' => 'office',
        'place' => $t('place', 'sede'),
        'place_cap' => $t('place_cap', 'Sede'),
        'in_place' => $t('in_place', 'in sede'),
        'people_title' => $t('people_title', 'Persone in sede'),
        'guest_mail_title' => $t('guest_mail_title', 'Ospite in sede'),
        'entry_mail_title' => $t('entry_mail_title', 'Ingresso in sede'),
        'already_in' => $t('already_in', 'già in sede'),
        'not_in' => $t('not_in', 'non risulti in sede'),
        'emergency_aria' => $t('emergency_aria', 'Emergenza — persone in sede'),
        'branch_label' => $t('branch_label', 'Ufficio'),
    ];
}

function hqSiteKindFromBranchId(PDO $pdo, int $branchId): string
{
    if ($branchId <= 0) {
        return 'office';
    }
    try {
        $st = $pdo->prepare('SELECT site_kind FROM branches WHERE id = ? LIMIT 1');
        $st->execute([$branchId]);
        $row = $st->fetch();
        return hqNormalizeSiteKind((string) ($row['site_kind'] ?? 'office'));
    } catch (Throwable $e) {
        return 'office';
    }
}

/**
 * @param array<string,mixed> $gate
 * @return array<string,string>
 */
function hqSiteLexiconForGate(PDO $pdo, array $gate): array
{
    if (function_exists('hqEventLiveForGate') && function_exists('hqEventLexicon')) {
        $live = hqEventLiveForGate($pdo, $gate);
        if ($live) {
            return hqEventLexicon();
        }
    }
    return hqSiteLexicon(hqSiteKindFromBranchId($pdo, (int) ($gate['sd_branch_id'] ?? 0)));
}

/**
 * @param array<string,mixed> $visit
 * @return array<string,string>
 */
function hqSiteLexiconForVisit(PDO $pdo, array $visit): array
{
    if (!empty($visit['event_id']) && function_exists('hqEventLexicon')) {
        return hqEventLexicon();
    }
    return hqSiteLexicon(hqSiteKindFromBranchId($pdo, (int) ($visit['sd_branch_id'] ?? 0)));
}

function hqSaveBranch(PDO $pdo, array $in, ?int $id = null): int
{
    hqEnsureRoomsSchema($pdo);
    $name = trim((string) ($in['name'] ?? ''));
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    $address = trim((string) ($in['address'] ?? ''));
    $isHq = !empty($in['is_hq']) ? 1 : 0;
    $status = (($in['status'] ?? '') === 'inactive') ? 'inactive' : 'active';
    $siteKind = hqNormalizeSiteKind((string) ($in['site_kind'] ?? 'office'));
    $assemblyPoint = mb_substr(trim((string) ($in['assembly_point'] ?? '')), 0, 255);
    $alertMessage = trim((string) ($in['alert_message'] ?? ''));
    $alertMode = (($in['alert_mode'] ?? '') === 'auto') ? 'auto' : 'button';
    $companyId = (int) ($in['company_id'] ?? 0);
    if ($companyId <= 0 && function_exists('accWorkingCompanyId')) {
        $companyId = accWorkingCompanyId();
    }
    if ($name === '') {
        throw new InvalidArgumentException('Nome sede obbligatorio.');
    }
    if ($companyId <= 0) {
        throw new InvalidArgumentException('Azienda non selezionata per la sede.');
    }
    if ($code === '') {
        $code = preg_replace('/[^A-Z0-9]+/', '', strtoupper(substr($name, 0, 12))) ?: ('S' . time());
    }
    if ($isHq) {
        $pdo->prepare('UPDATE branches SET is_hq = 0 WHERE company_id = ?')->execute([$companyId]);
    }
    if ($id) {
        $st = $pdo->prepare('SELECT id FROM branches WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$id, $companyId]);
        if (!$st->fetch()) {
            throw new InvalidArgumentException('Sede non trovata per questa azienda.');
        }
        $pdo->prepare(
            'UPDATE branches SET code = ?, name = ?, is_hq = ?, status = ?, site_kind = ?, address = ?,
             assembly_point = ?, alert_message = ?, alert_mode = ?, company_id = ?
             WHERE id = ? AND company_id = ?'
        )->execute([
            $code, $name, $isHq, $status, $siteKind, $address,
            $assemblyPoint, $alertMessage, $alertMode, $companyId,
            $id, $companyId,
        ]);
        if (function_exists('hqAssemblyEnsureDefault')) {
            hqAssemblyEnsureDefault($pdo, $id, $assemblyPoint);
        }
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO branches (company_id, code, name, is_hq, status, site_kind, address, assembly_point, alert_message, alert_mode)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $companyId, $code, $name, $isHq, $status, $siteKind, $address,
        $assemblyPoint, $alertMessage, $alertMode,
    ]);
    $newId = (int) $pdo->lastInsertId();
    if ($newId > 0 && function_exists('hqAssemblyEnsureDefault')) {
        hqAssemblyEnsureDefault($pdo, $newId, $assemblyPoint);
    }
    return $newId;
}

/** Cartella upload foto punto raccolta sedi. */
function hqBranchMusterDir(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branches';
}

function hqBranchMusterDirReady(): bool
{
    $dir = hqBranchMusterDir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return is_dir($dir) && is_writable($dir);
}

/** @return array<string,mixed>|null */
function hqBranchById(PDO $pdo, int $branchId): ?array
{
    if ($branchId <= 0) {
        return null;
    }
    hqEnsureRoomsSchema($pdo);
    $st = $pdo->prepare('SELECT * FROM branches WHERE id = ? LIMIT 1');
    $st->execute([$branchId]);
    $row = $st->fetch();
    return $row ?: null;
}

function hqBranchAssemblyPoint(PDO $pdo, int $branchId): string
{
    $b = hqBranchById($pdo, $branchId);
    if (!$b) {
        return function_exists('accAssemblyPoint') ? accAssemblyPoint($pdo) : '';
    }
    if (function_exists('hqAssemblyDefaultPoint')) {
        $default = hqAssemblyDefaultPoint($pdo, $branchId);
        if ($default && trim((string) $default['name']) !== '') {
            return trim((string) $default['name']);
        }
    }
    $point = trim((string) ($b['assembly_point'] ?? ''));
    if ($point !== '') {
        return $point;
    }
    return function_exists('accAssemblyPoint') ? accAssemblyPoint($pdo) : '';
}

function hqBranchAlertMessage(PDO $pdo, int $branchId): string
{
    $b = hqBranchById($pdo, $branchId);
    if (!$b) {
        return '';
    }
    return trim((string) ($b['alert_message'] ?? ''));
}

function hqBranchAlertMode(PDO $pdo, int $branchId): string
{
    $b = hqBranchById($pdo, $branchId);
    $mode = (string) ($b['alert_mode'] ?? 'button');
    return $mode === 'auto' ? 'auto' : 'button';
}

/**
 * Path assoluto file foto punto raccolta, o ''.
 */
function hqBranchMusterPhotoPath(PDO $pdo, int $branchId): string
{
    $b = hqBranchById($pdo, $branchId);
    if (!$b) {
        return '';
    }
    $rel = trim((string) ($b['assembly_photo_path'] ?? ''));
    if ($rel === '' || !preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $rel)) {
        return '';
    }
    $path = hqBranchMusterDir() . DIRECTORY_SEPARATOR . $rel;
    return is_file($path) ? $path : '';
}

/**
 * URL pubblico (senza sessione) per Meta WhatsApp header image.
 */
function hqBranchMusterPhotoPublicUrl(PDO $pdo, int $branchId): string
{
    $b = hqBranchById($pdo, $branchId);
    if (!$b) {
        return '';
    }
    $token = trim((string) ($b['assembly_photo_token'] ?? ''));
    $path = hqBranchMusterPhotoPath($pdo, $branchId);
    if ($token === '' || $path === '') {
        return '';
    }
    $v = (string) (@filemtime($path) ?: time());
    return accAppUrl('muster.php?b=' . $branchId . '&k=' . rawurlencode($token) . '&v=' . $v);
}

/**
 * @param array<string,mixed> $file $_FILES elemento
 * @return array{ok:bool,error?:string}
 */
function hqBranchSaveMusterPhoto(PDO $pdo, int $branchId, array $file): array
{
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Sede non valida.'];
    }
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload foto non riuscito.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'File upload non valido.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Foto troppo grande (max 5 MB).'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = (string) finfo_file($fi, $tmp);
            finfo_close($fi);
        }
    }
    if ($mime === '') {
        $info = @getimagesize($tmp);
        $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
    }
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($map[$mime])) {
        return ['ok' => false, 'error' => 'Formato foto non supportato (JPG/PNG/WebP).'];
    }
    if (!hqBranchMusterDirReady()) {
        return ['ok' => false, 'error' => 'Cartella uploads/branches non scrivibile.'];
    }
    $b = hqBranchById($pdo, $branchId);
    if (!$b) {
        return ['ok' => false, 'error' => 'Sede non trovata.'];
    }
    $prev = trim((string) ($b['assembly_photo_path'] ?? ''));
    $stored = bin2hex(random_bytes(16)) . '.' . $map[$mime];
    $token = bin2hex(random_bytes(16));
    $dest = hqBranchMusterDir() . DIRECTORY_SEPARATOR . $stored;
    if (!@move_uploaded_file($tmp, $dest) || !is_file($dest)) {
        return ['ok' => false, 'error' => 'Salvataggio foto non riuscito.'];
    }
    $pdo->prepare(
        'UPDATE branches SET assembly_photo_path = ?, assembly_photo_token = ? WHERE id = ?'
    )->execute([$stored, $token, $branchId]);
    if ($prev !== '' && $prev !== $stored && preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $prev)) {
        $old = hqBranchMusterDir() . DIRECTORY_SEPARATOR . $prev;
        if (is_file($old)) {
            @unlink($old);
        }
    }
    return ['ok' => true];
}

function hqBranchClearMusterPhoto(PDO $pdo, int $branchId): void
{
    $b = hqBranchById($pdo, $branchId);
    if (!$b) {
        return;
    }
    $prev = trim((string) ($b['assembly_photo_path'] ?? ''));
    $pdo->prepare(
        "UPDATE branches SET assembly_photo_path = '', assembly_photo_token = '' WHERE id = ?"
    )->execute([$branchId]);
    if ($prev !== '' && preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $prev)) {
        $old = hqBranchMusterDir() . DIRECTORY_SEPARATOR . $prev;
        if (is_file($old)) {
            @unlink($old);
        }
    }
}

/** @return list<array<string,mixed>> */
function hqRooms(PDO $pdo, int $branchId = 0, bool $activeOnly = true): array
{
    hqEnsureRoomsSchema($pdo);
    $cid = function_exists('hqScopeCompanyId') ? hqScopeCompanyId() : (function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0);
    $sql = 'SELECT r.*, b.name AS branch_name FROM meeting_rooms r
            INNER JOIN branches b ON b.id = r.branch_id WHERE 1=1';
    $args = [];
    if ($cid > 0) {
        $sql .= ' AND b.company_id = ?';
        $args[] = $cid;
    } elseif ($branchId <= 0) {
        // Senza tenant e senza sede: non elenco sale di tutti i clienti.
        return [];
    }
    if ($branchId > 0) {
        $sql .= ' AND r.branch_id = ?';
        $args[] = $branchId;
    }
    if ($activeOnly) {
        $sql .= ' AND r.is_active = 1';
    }
    $sql .= ' ORDER BY b.name, r.name';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

function hqSaveRoom(PDO $pdo, array $in, ?int $id = null): int
{
    hqEnsureRoomsSchema($pdo);
    $branchId = (int) ($in['branch_id'] ?? 0);
    $name = trim((string) ($in['name'] ?? ''));
    $location = trim((string) ($in['location'] ?? ''));
    $capacity = (int) ($in['capacity'] ?? 0);
    $o365 = strtolower(trim((string) ($in['o365_email'] ?? '')));
    $google = strtolower(trim((string) ($in['google_email'] ?? '')));
    $active = !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0;
    if ($branchId <= 0 || $name === '') {
        throw new InvalidArgumentException('Sede e nome sala obbligatori.');
    }
    if (!accIsKnownBranch($branchId)) {
        throw new InvalidArgumentException('Sede non valida.');
    }
    if ($id) {
        $existing = hqRoomById($pdo, $id);
        if ($existing) {
            if (!array_key_exists('o365_email', $in)) {
                $o365 = strtolower(trim((string) ($existing['o365_email'] ?? '')));
            }
            if (!array_key_exists('google_email', $in)) {
                $google = strtolower(trim((string) ($existing['google_email'] ?? '')));
            }
        }
    }
    if ($o365 !== '' && !filter_var($o365, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Email calendario Office 365 non valida.');
    }
    if ($google !== '' && !filter_var($google, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Email calendario Google non valida.');
    }
    $cap = $capacity > 0 ? $capacity : null;
    $mail = $o365 !== '' ? $o365 : null;
    $gcal = $google !== '' ? $google : null;
    if ($id) {
        $pdo->prepare(
            'UPDATE meeting_rooms SET branch_id = ?, name = ?, location = ?, capacity = ?, o365_email = ?, google_email = ?, is_active = ? WHERE id = ?'
        )->execute([$branchId, $name, $location, $cap, $mail, $gcal, $active, $id]);
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO meeting_rooms (branch_id, name, location, capacity, o365_email, google_email, is_active) VALUES (?,?,?,?,?,?,?)'
    )->execute([$branchId, $name, $location, $cap, $mail, $gcal, $active]);
    return (int) $pdo->lastInsertId();
}

function hqRoomById(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        'SELECT r.*, b.name AS branch_name FROM meeting_rooms r
         INNER JOIN branches b ON b.id = r.branch_id WHERE r.id = ?'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function hqBookingConflict(PDO $pdo, int $roomId, string $starts, string $ends, ?int $excludeId = null): bool
{
    $sql = "SELECT id FROM meeting_bookings
            WHERE room_id = ? AND status = 'confirmed'
              AND starts_at < ? AND ends_at > ?";
    $args = [$roomId, $ends, $starts];
    if ($excludeId) {
        $sql .= ' AND id <> ?';
        $args[] = $excludeId;
    }
    $st = $pdo->prepare($sql . ' LIMIT 1');
    $st->execute($args);
    return (bool) $st->fetchColumn();
}

/**
 * Personale interno prenotabile: dipendenti in anagrafica + utenti login del tenant con email.
 *
 * @param array<string,mixed>|null $organizer utente corrente (escluso dalla lista)
 * @return list<array{key:string,person_id:int,user_id:int,full_name:string,email:string,search:string}>
 */
function hqMeetingInternalPicker(PDO $pdo, int $companyId, ?array $organizer = null): array
{
    $out = [];
    $seenEmail = [];
    $orgEmail = strtolower(trim((string) ($organizer['email'] ?? '')));
    $orgUserId = (int) ($organizer['id'] ?? 0);

    if ($companyId > 0) {
        try {
            $st = $pdo->prepare(
                "SELECT id, user_id, full_name, email
                 FROM people
                 WHERE company_id = ?
                   AND category = 'employee'
                   AND (status IS NULL OR status = '' OR status = 'active')
                   AND email IS NOT NULL AND TRIM(email) <> ''
                 ORDER BY full_name"
            );
            $st->execute([$companyId]);
            foreach ($st->fetchAll() ?: [] as $row) {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seenEmail[$email])) {
                    continue;
                }
                if ($orgEmail !== '' && $email === $orgEmail) {
                    continue;
                }
                $seenEmail[$email] = true;
                $name = trim((string) ($row['full_name'] ?? ''));
                $out[] = [
                    'key' => 'p' . (int) $row['id'],
                    'person_id' => (int) $row['id'],
                    'user_id' => (int) ($row['user_id'] ?? 0),
                    'full_name' => $name !== '' ? $name : $email,
                    'email' => $email,
                    'search' => mb_strtolower($name . ' ' . $email),
                ];
            }
        } catch (Throwable $e) {
            // ignore
        }

        try {
            $stU = $pdo->prepare(
                "SELECT id, full_name, email
                 FROM users
                 WHERE company_id = ?
                   AND status = 'active'
                   AND role <> 'platform'
                   AND email IS NOT NULL AND TRIM(email) <> ''
                 ORDER BY full_name"
            );
            $stU->execute([$companyId]);
            foreach ($stU->fetchAll() ?: [] as $row) {
                $uid = (int) ($row['id'] ?? 0);
                if ($orgUserId > 0 && $uid === $orgUserId) {
                    continue;
                }
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seenEmail[$email])) {
                    continue;
                }
                if ($orgEmail !== '' && $email === $orgEmail) {
                    continue;
                }
                $seenEmail[$email] = true;
                $name = trim((string) ($row['full_name'] ?? ''));
                $out[] = [
                    'key' => 'u' . $uid,
                    'person_id' => 0,
                    'user_id' => $uid,
                    'full_name' => $name !== '' ? $name : $email,
                    'email' => $email,
                    'search' => mb_strtolower($name . ' ' . $email),
                ];
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    usort($out, static fn ($a, $b) => strcasecmp((string) $a['full_name'], (string) $b['full_name']));
    return $out;
}

/**
 * @param array<string,mixed> $post
 * @return list<array{email:string,display_name:string,kind:string,user_id:?int}>
 */
function hqParseBookingAttendeesFromPost(PDO $pdo, array $post, int $companyId, ?array $organizer = null): array
{
    $picker = hqMeetingInternalPicker($pdo, $companyId, $organizer);
    $byKey = [];
    $byEmail = [];
    foreach ($picker as $row) {
        $byKey[$row['key']] = $row;
        $byEmail[$row['email']] = $row;
    }

    $out = [];
    $seen = [];
    $keys = $post['attendee_keys'] ?? [];
    if (!is_array($keys)) {
        $keys = [];
    }
    foreach ($keys as $key) {
        $key = (string) $key;
        if (!isset($byKey[$key])) {
            continue;
        }
        $row = $byKey[$key];
        $email = $row['email'];
        if (isset($seen[$email])) {
            continue;
        }
        $seen[$email] = true;
        $uid = (int) $row['user_id'];
        $out[] = [
            'email' => $email,
            'display_name' => $row['full_name'],
            'kind' => 'user',
            'user_id' => $uid > 0 ? $uid : null,
        ];
    }

    $raw = (string) ($post['external_emails'] ?? '');
    foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $name = '';
        $email = $line;
        if (preg_match('/^(.+?)\s*<([^>]+)>$/', $line, $m)) {
            $name = trim($m[1]);
            $email = trim($m[2]);
        }
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
            continue;
        }
        // Email già in anagrafica interna: tratta come collega, senza badge ospite.
        if (isset($byEmail[$email])) {
            $row = $byEmail[$email];
            $seen[$email] = true;
            $uid = (int) $row['user_id'];
            $out[] = [
                'email' => $email,
                'display_name' => $row['full_name'],
                'kind' => 'user',
                'user_id' => $uid > 0 ? $uid : null,
            ];
            continue;
        }
        $seen[$email] = true;
        $out[] = [
            'email' => $email,
            'display_name' => $name,
            'kind' => 'external',
            'user_id' => null,
        ];
    }

    return $out;
}

/**
 * @param list<array{email:string,display_name?:string,kind?:string,user_id?:?int}> $attendees
 * @return array{ok:bool,id?:int,error?:string}
 */
function hqCreateBooking(PDO $pdo, array $in, array $attendees, int $userId): array
{
    hqEnsureRoomsSchema($pdo);
    $roomId = (int) ($in['room_id'] ?? 0);
    $title = trim((string) ($in['title'] ?? ''));
    $starts = trim((string) ($in['starts_at'] ?? ''));
    $ends = trim((string) ($in['ends_at'] ?? ''));
    $notes = trim((string) ($in['notes'] ?? ''));
    $inviteBadge = !empty($in['invite_badge']) ? 1 : 0;
    $teams = (!empty($in['teams_enabled']) || !empty($in['online_meeting'])) && hqOnlineMeetingKind($pdo) !== '' ? 1 : 0;

    $room = hqRoomById($pdo, $roomId);
    if (!$room || !(int) $room['is_active']) {
        return ['ok' => false, 'error' => function_exists('__') ? __('rooms.err_unavailable') : 'Sala non disponibile.'];
    }
    if ($title === '') {
        return ['ok' => false, 'error' => function_exists('__') ? __('rooms.err_title') : 'Titolo obbligatorio.'];
    }
    $startTs = strtotime(str_replace('T', ' ', $starts));
    $endTs = strtotime(str_replace('T', ' ', $ends));
    if (!$startTs || !$endTs || $endTs <= $startTs) {
        return ['ok' => false, 'error' => function_exists('__') ? __('rooms.err_time') : 'Orario non valido.'];
    }
    $startsAt = date('Y-m-d H:i:s', $startTs);
    $endsAt = date('Y-m-d H:i:s', $endTs);
    if (hqBookingConflict($pdo, $roomId, $startsAt, $endsAt)) {
        return ['ok' => false, 'error' => function_exists('__') ? __('rooms.err_busy') : 'La sala è già occupata in quell’orario.'];
    }

    $branchId = (int) $room['branch_id'];
    $pdo->prepare(
        'INSERT INTO meeting_bookings
         (room_id, branch_id, title, starts_at, ends_at, created_by, status, teams_enabled, invite_badge, notes)
         VALUES (?,?,?,?,?,?,"confirmed",?,?,?)'
    )->execute([$roomId, $branchId, $title, $startsAt, $endsAt, $userId, $teams, $inviteBadge, $notes !== '' ? $notes : null]);
    $bookingId = (int) $pdo->lastInsertId();

    $ins = $pdo->prepare(
        'INSERT INTO meeting_booking_attendees (booking_id, user_id, email, display_name, kind)
         VALUES (?,?,?,?,?)'
    );
    $seen = [];
    foreach ($attendees as $a) {
        $email = strtolower(trim((string) ($a['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
            continue;
        }
        $seen[$email] = true;
        $name = trim((string) ($a['display_name'] ?? ''));
        $kind = (($a['kind'] ?? '') === 'user') ? 'user' : 'external';
        $attUserId = (int) ($a['user_id'] ?? 0);
        if ($attUserId > 0) {
            $chk = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            $chk->execute([$attUserId]);
            if (!$chk->fetchColumn()) {
                $attUserId = 0;
            }
        }
        $ins->execute([$bookingId, $attUserId > 0 ? $attUserId : null, $email, $name, $kind]);
    }

    $booking = hqBookingById($pdo, $bookingId);
    $invite = ['ok' => true, 'sent' => 0, 'failed' => 0, 'error' => '', 'fallback' => false, 'none' => true];
    $qr = ['qr_sent' => 0, 'qr_failed' => 0];
    if ($booking) {
        hqSyncBookingToCalendar($pdo, $booking);
        $booking = hqBookingById($pdo, $bookingId) ?: $booking;
        $qr = hqSyncBookingToVisits($pdo, $booking, false);
        $invite = hqSendBookingInvites($pdo, $booking);
    }
    $sent = (int) ($invite['sent'] ?? 0) + (int) ($qr['qr_sent'] ?? 0);
    $failed = (int) ($invite['failed'] ?? 0) + (int) ($qr['qr_failed'] ?? 0);
    $error = (string) ($invite['error'] ?? '');
    if ($error === '' && $failed > 0) {
        $error = 'Alcuni inviti non sono partiti.';
    }
    return [
        'ok' => true,
        'id' => $bookingId,
        'invite_sent' => $sent,
        'invite_failed' => $failed,
        'invite_error' => $error,
        'invite_none' => !empty($invite['none']) && $sent === 0 && $failed === 0,
        'mail_fallback' => !empty($invite['fallback']),
    ];
}

function hqCancelBooking(PDO $pdo, int $bookingId): array
{
    $booking = hqBookingById($pdo, $bookingId);
    if (!$booking) {
        return ['ok' => false, 'error' => function_exists('__') ? __('rooms.not_found') : 'Prenotazione non trovata.'];
    }
    $pdo->prepare("UPDATE meeting_bookings SET status = 'cancelled' WHERE id = ?")->execute([$bookingId]);
    $booking['status'] = 'cancelled';
    hqSyncBookingToCalendar($pdo, $booking);
    hqSyncBookingToVisits($pdo, $booking, false);
    return ['ok' => true];
}

function hqSanitizeJoinUrl(string $url): string
{
    $url = trim($url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }
    $scheme = strtolower((string) (parse_url($url, PHP_URL_SCHEME) ?? ''));
    return in_array($scheme, ['http', 'https'], true) ? $url : '';
}

function hqOnlineMeetingKind(PDO $pdo): string
{
    $provider = function_exists('hqMailProvider') ? hqMailProvider($pdo) : '';
    if ($provider === 'microsoft') {
        return 'teams';
    }
    if ($provider === 'google') {
        return 'meet';
    }
    return '';
}

function hqSyncBookingToCalendar(PDO $pdo, array $booking): void
{
    $provider = function_exists('hqMailProvider') ? hqMailProvider($pdo) : 'microsoft';
    if ($provider === 'google') {
        hqSyncBookingToGoogleCalendar($pdo, $booking);
        return;
    }
    if ($provider === 'microsoft' || $provider === '') {
        hqSyncBookingToO365Calendar($pdo, $booking);
    }
}

/**
 * Soft-fail sync evento Graph sul calendario sala (o365_email) + Teams.
 * Create su confirmed senza o365_event_id; delete su cancelled con id.
 */
function hqSyncBookingToO365Calendar(PDO $pdo, array $booking): void
{
    if (!function_exists('hqO365CreateRoomCalendarEvent')) {
        return;
    }
    $roomEmail = strtolower(trim((string) ($booking['room_o365_email'] ?? '')));
    $status = (string) ($booking['status'] ?? '');
    $eventId = trim((string) ($booking['o365_event_id'] ?? ''));
    $bookingId = (int) ($booking['id'] ?? 0);
    if ($bookingId <= 0) {
        return;
    }

    if ($status === 'cancelled') {
        if ($eventId === '' || $roomEmail === '') {
            return;
        }
        $del = hqO365DeleteRoomCalendarEvent($pdo, $roomEmail, $eventId);
        if ($del['ok'] || !empty($del['skipped'])) {
            $pdo->prepare('UPDATE meeting_bookings SET o365_event_id = NULL WHERE id = ?')->execute([$bookingId]);
        }
        return;
    }

    if ($status !== 'confirmed') {
        return;
    }

    $attendees = [];
    foreach (($booking['attendees'] ?? []) as $a) {
        if (!is_array($a)) {
            continue;
        }
        $attendees[] = [
            'email' => (string) ($a['email'] ?? ''),
            'name' => (string) ($a['display_name'] ?? ''),
        ];
    }
    $creatorEmail = strtolower(trim((string) ($booking['creator_email'] ?? '')));
    if ($creatorEmail !== '' && filter_var($creatorEmail, FILTER_VALIDATE_EMAIL)) {
        $attendees[] = [
            'email' => $creatorEmail,
            'name' => (string) ($booking['creator_name'] ?? ''),
        ];
    }

    $location = trim((string) ($booking['room_name'] ?? ''));
    $branch = trim((string) ($booking['branch_name'] ?? ''));
    if ($branch !== '') {
        $location = $location !== '' ? ($location . ' — ' . $branch) : $branch;
    }
    $notes = trim((string) ($booking['notes'] ?? ''));
    $body = 'Organizzatore: ' . trim((string) ($booking['creator_name'] ?? ''));
    if ($notes !== '') {
        $body .= "\n\n" . $notes;
    }
    $wantOnline = !empty($booking['teams_enabled']);
    $join = hqSanitizeJoinUrl((string) ($booking['teams_join_url'] ?? ''));

    if ($eventId === '' && $roomEmail !== '') {
        $res = hqO365CreateRoomCalendarEvent($pdo, $roomEmail, [
            'subject' => (string) ($booking['title'] ?? 'Riunione'),
            'starts_at' => (string) ($booking['starts_at'] ?? ''),
            'ends_at' => (string) ($booking['ends_at'] ?? ''),
            'body' => $body,
            'location' => $location,
            'attendees' => $attendees,
            'online_meeting' => $wantOnline,
        ]);
        if (!empty($res['ok']) && !empty($res['id'])) {
            $pdo->prepare('UPDATE meeting_bookings SET o365_event_id = ? WHERE id = ?')
                ->execute([(string) $res['id'], $bookingId]);
        }
        if ($join === '') {
            $join = hqSanitizeJoinUrl((string) ($res['join_url'] ?? ''));
        }
    }

    if ($wantOnline && $join === '' && function_exists('hqO365CreateTeamsMeeting')) {
        $mailbox = $creatorEmail !== '' ? $creatorEmail : $roomEmail;
        $teamsRes = hqO365CreateTeamsMeeting($pdo, $mailbox, [
            'title' => (string) ($booking['title'] ?? 'Riunione'),
            'starts_at' => (string) ($booking['starts_at'] ?? ''),
            'ends_at' => (string) ($booking['ends_at'] ?? ''),
        ]);
        $join = hqSanitizeJoinUrl((string) ($teamsRes['join_url'] ?? ''));
    }
    if ($join !== '') {
        $pdo->prepare('UPDATE meeting_bookings SET teams_join_url = ? WHERE id = ?')
            ->execute([$join, $bookingId]);
    }
}

/**
 * Soft-fail sync Google Calendar sala + Meet.
 */
function hqSyncBookingToGoogleCalendar(PDO $pdo, array $booking): void
{
    if (!function_exists('hqGoogleCreateRoomCalendarEvent')) {
        return;
    }
    $status = (string) ($booking['status'] ?? '');
    $eventId = trim((string) ($booking['google_event_id'] ?? ''));
    $calendarId = trim((string) ($booking['google_calendar_id'] ?? ''));
    $bookingId = (int) ($booking['id'] ?? 0);
    if ($bookingId <= 0) {
        return;
    }
    $cfg = function_exists('hqGoogleMailConfig') ? hqGoogleMailConfig($pdo) : ['mail_from' => ''];
    $impersonate = strtolower(trim((string) ($booking['creator_email'] ?? '')));
    if ($impersonate === '' || !filter_var($impersonate, FILTER_VALIDATE_EMAIL)) {
        $impersonate = strtolower(trim((string) ($cfg['mail_from'] ?? '')));
    }

    if ($status === 'cancelled') {
        if ($eventId === '') {
            return;
        }
        $cal = $calendarId !== '' ? $calendarId : 'primary';
        $del = hqGoogleDeleteRoomCalendarEvent($pdo, $cal, $eventId, $impersonate);
        $mailFrom = strtolower(trim((string) ($cfg['mail_from'] ?? '')));
        if (empty($del['ok']) && empty($del['skipped']) && $mailFrom !== '' && $mailFrom !== $impersonate) {
            $del = hqGoogleDeleteRoomCalendarEvent($pdo, $cal, $eventId, $mailFrom);
        }
        if ($del['ok'] || !empty($del['skipped'])) {
            $pdo->prepare('UPDATE meeting_bookings SET google_event_id = NULL, google_calendar_id = NULL WHERE id = ?')
                ->execute([$bookingId]);
        }
        return;
    }

    if ($status !== 'confirmed') {
        return;
    }

    $wantMeet = !empty($booking['teams_enabled']);
    $join = hqSanitizeJoinUrl((string) ($booking['teams_join_url'] ?? ''));
    if ($eventId !== '') {
        if ($wantMeet && $join === '' && function_exists('hqGoogleCalendarApi') && function_exists('hqGoogleMeetUrlFromEvent')) {
            $cal = $calendarId !== '' ? $calendarId : 'primary';
            $got = hqGoogleCalendarApi(
                $pdo,
                'GET',
                'calendars/' . rawurlencode($cal) . '/events/' . rawurlencode($eventId) . '?conferenceDataVersion=1',
                null,
                $impersonate
            );
            if (!empty($got['ok'])) {
                $join = hqSanitizeJoinUrl(hqGoogleMeetUrlFromEvent($got['data'] ?? []));
                if ($join !== '') {
                    $pdo->prepare('UPDATE meeting_bookings SET teams_join_url = ? WHERE id = ?')
                        ->execute([$join, $bookingId]);
                }
            }
        }
        return;
    }

    $roomEmail = strtolower(trim((string) ($booking['room_google_email'] ?? '')));
    $attendees = [];
    foreach (($booking['attendees'] ?? []) as $a) {
        if (!is_array($a)) {
            continue;
        }
        $attendees[] = [
            'email' => (string) ($a['email'] ?? ''),
            'name' => (string) ($a['display_name'] ?? ''),
        ];
    }
    $creatorEmail = strtolower(trim((string) ($booking['creator_email'] ?? '')));
    if ($creatorEmail !== '' && filter_var($creatorEmail, FILTER_VALIDATE_EMAIL)) {
        $attendees[] = [
            'email' => $creatorEmail,
            'name' => (string) ($booking['creator_name'] ?? ''),
        ];
    }
    $location = trim((string) ($booking['room_name'] ?? ''));
    $branch = trim((string) ($booking['branch_name'] ?? ''));
    if ($branch !== '') {
        $location = $location !== '' ? ($location . ' — ' . $branch) : $branch;
    }
    $notes = trim((string) ($booking['notes'] ?? ''));
    $body = 'Organizzatore: ' . trim((string) ($booking['creator_name'] ?? ''));
    if ($notes !== '') {
        $body .= "\n\n" . $notes;
    }

    $res = hqGoogleCreateRoomCalendarEvent($pdo, [
        'subject' => (string) ($booking['title'] ?? 'Riunione'),
        'starts_at' => (string) ($booking['starts_at'] ?? ''),
        'ends_at' => (string) ($booking['ends_at'] ?? ''),
        'body' => $body,
        'location' => $location,
        'attendees' => $attendees,
        'online_meeting' => $wantMeet,
        'calendar_id' => $roomEmail !== '' ? $roomEmail : 'primary',
        'room_email' => $roomEmail,
        'impersonate' => $impersonate,
    ]);
    if (!empty($res['ok']) && !empty($res['id'])) {
        $pdo->prepare('UPDATE meeting_bookings SET google_event_id = ?, google_calendar_id = ? WHERE id = ?')
            ->execute([(string) $res['id'], (string) ($res['calendar_id'] ?? 'primary'), $bookingId]);
        $join = hqSanitizeJoinUrl((string) ($res['join_url'] ?? ''));
        if ($join !== '') {
            $pdo->prepare('UPDATE meeting_bookings SET teams_join_url = ? WHERE id = ?')
                ->execute([$join, $bookingId]);
        }
    }
}

function hqBookingById(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        "SELECT b.*, r.name AS room_name, r.o365_email AS room_o365_email, r.google_email AS room_google_email, r.location AS room_location,
                br.name AS branch_name, u.full_name AS creator_name, u.email AS creator_email
         FROM meeting_bookings b
         INNER JOIN meeting_rooms r ON r.id = b.room_id
         INNER JOIN branches br ON br.id = b.branch_id
         INNER JOIN users u ON u.id = b.created_by
         WHERE b.id = ?"
    );
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $att = $pdo->prepare('SELECT * FROM meeting_booking_attendees WHERE booking_id = ? ORDER BY id');
    $att->execute([$id]);
    $row['attendees'] = $att->fetchAll() ?: [];
    return $row;
}

/** @return list<array<string,mixed>> */
function hqBookingsUpcoming(PDO $pdo, int $branchId = 0, int $days = 14): array
{
    hqEnsureRoomsSchema($pdo);
    $sql = "SELECT b.*, r.name AS room_name, br.name AS branch_name, u.full_name AS creator_name
            FROM meeting_bookings b
            INNER JOIN meeting_rooms r ON r.id = b.room_id
            INNER JOIN branches br ON br.id = b.branch_id
            INNER JOIN users u ON u.id = b.created_by
            WHERE b.status = 'confirmed'
              AND b.ends_at >= NOW()
              AND b.starts_at < DATE_ADD(NOW(), INTERVAL ? DAY)";
    $args = [$days];
    if ($branchId > 0) {
        $sql .= ' AND b.branch_id = ?';
        $args[] = $branchId;
    }
    $sql .= ' ORDER BY b.starts_at ASC LIMIT 100';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

/** @return array{qr_sent:int,qr_failed:int} */
function hqSyncBookingToVisits(PDO $pdo, array $booking, bool $sendMail): array
{
    $payload = [
        'id' => (int) $booking['id'],
        'branch_id' => (int) $booking['branch_id'],
        'branch_name' => (string) ($booking['branch_name'] ?? ''),
        'title' => (string) ($booking['title'] ?? ''),
        'starts_at' => (string) ($booking['starts_at'] ?? ''),
        'ends_at' => (string) ($booking['ends_at'] ?? ''),
        'status' => (string) ($booking['status'] ?? ''),
        'invite_badge' => (int) ($booking['invite_badge'] ?? 0),
        'room_name' => (string) ($booking['room_name'] ?? 'Sala riunioni'),
        'created_by' => (int) ($booking['created_by'] ?? 0),
        'creator_name' => (string) ($booking['creator_name'] ?? ''),
        'creator_email' => (string) ($booking['creator_email'] ?? ''),
    ];
    $attendees = $booking['attendees'] ?? [];
    if (!$attendees) {
        $st = $pdo->prepare('SELECT * FROM meeting_booking_attendees WHERE booking_id = ?');
        $st->execute([(int) $booking['id']]);
        $attendees = $st->fetchAll() ?: [];
    }
    $sync = accSyncBooking($pdo, $payload, $attendees, $sendMail ? $pdo : null);
    return is_array($sync) ? $sync : ['qr_sent' => 0, 'qr_failed' => 0];
}

/**
 * @return array{ok:bool,sent:int,failed:int,error:string,fallback:bool,none:bool}
 */
function hqSendBookingInvites(PDO $pdo, array $booking): array
{
    $attendees = $booking['attendees'] ?? [];
    $join = hqSanitizeJoinUrl((string) ($booking['teams_join_url'] ?? ''));
    $op = function_exists('hqMailOperationalScope')
        ? hqMailOperationalScope($pdo)
        : ['ready' => function_exists('hqMailIsReady') && hqMailIsReady($pdo), 'scope' => 0, 'fallback' => false];
    $scope = (int) ($op['scope'] ?? 0);
    $provider = function_exists('hqMailProvider') ? hqMailProvider($pdo, !empty($op['ready']) ? $scope : null) : '';
    $joinLabel = $provider === 'google' ? 'Meet' : 'Teams';
    $targets = [];
    foreach ($attendees as $a) {
        $email = strtolower(trim((string) ($a['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($targets[$email])) {
            continue;
        }
        $targets[$email] = $a;
    }
    if (!$targets) {
        return ['ok' => true, 'sent' => 0, 'failed' => 0, 'error' => '', 'fallback' => !empty($op['fallback']), 'none' => true];
    }
    if (empty($op['ready'])) {
        $error = function_exists('hqMailNotReadyMessage')
            ? hqMailNotReadyMessage($pdo)
            : 'Posta non configurata: apri Console → Autenticazione aziendale.';
        if (function_exists('hqMailLogWrite')) {
            hqMailLogWrite($pdo, 'inviti@hostiq.local', 'Riunione — inviti non partiti', ['ok' => false, 'error' => $error], '', 'booking_invite');
        }
        return ['ok' => false, 'sent' => 0, 'failed' => count($targets), 'error' => $error, 'fallback' => false, 'none' => false];
    }
    $sent = 0;
    $failed = 0;
    $lastError = '';
    $wantBadge = !empty($booking['invite_badge']);
    foreach ($targets as $email => $a) {
        $name = trim((string) ($a['display_name'] ?? ''));
        $hello = $name !== '' ? ('Ciao ' . $name) : 'Ciao';
        $when = accFormatWhen((string) $booking['starts_at']);
        if (!empty($booking['ends_at'])) {
            $when .= ' – ' . date('H:i', strtotime((string) $booking['ends_at']));
        }
        $subject = 'Riunione: ' . ($booking['title'] ?? 'Incontro');
        $text = "{$hello},\n\n"
            . "sei invitato a «{$booking['title']}».\n"
            . "Quando: {$when}\n"
            . "Dove: {$booking['room_name']} — {$booking['branch_name']}\n"
            . "Organizzatore: {$booking['creator_name']}\n";
        if ($join !== '') {
            $text .= $joinLabel . ': ' . $join . "\n";
        }
        $html = '<p>' . e($hello) . ',</p>'
            . '<p>Sei invitato a <strong>' . e((string) $booking['title']) . '</strong>.</p>'
            . '<p><strong>Quando:</strong> ' . e($when) . '<br>'
            . '<strong>Dove:</strong> ' . e((string) $booking['room_name']) . ' — ' . e((string) $booking['branch_name']) . '<br>'
            . '<strong>Organizzatore:</strong> ' . e((string) $booking['creator_name']) . '</p>';
        if ($join !== '') {
            $html .= '<p><strong>' . e($joinLabel) . ':</strong> <a href="' . e($join) . '">' . e($join) . '</a></p>';
        }
        $attachments = [];
        $pngPath = null;
        $visitId = 0;
        $isExternal = (($a['kind'] ?? '') !== 'user');
        if ($wantBadge && $isExternal) {
            $pass = hqBookingGuestPass($pdo, $booking, $email, $a);
            if ($pass) {
                $visitId = (int) ($pass['id'] ?? 0);
                $code = (string) ($pass['invite_code'] ?? '');
                $url = (string) ($pass['url'] ?? '');
                if ($code !== '') {
                    $text .= "Codice invito (digitalo al totem se il QR non si legge): {$code}\n";
                    $html .= '<p><strong>Codice invito:</strong> <span style="font-size:1.25em;letter-spacing:.12em;font-weight:700">'
                        . e($code) . '</span></p>';
                }
                if ($url !== '') {
                    $text .= "Pass ingresso: {$url}\n";
                    $html .= '<p><a href="' . e($url) . '">Apri il pass di ingresso</a></p>';
                }
                if (!empty($pass['png_path'])) {
                    $pngPath = (string) $pass['png_path'];
                    $attachments[] = [
                        'path' => $pngPath,
                        'name' => 'ingresso-qr.png',
                        'mime' => 'image/png',
                        'inline' => true,
                        'contentId' => 'hostiq-qr',
                    ];
                    $text .= "In allegato trovi anche il QR di ingresso (ingresso-qr.png).\n";
                    $html .= '<p style="text-align:center;margin:18px 0">'
                        . '<img src="cid:hostiq-qr" alt="QR ingresso" width="280" height="280" '
                        . 'style="width:280px;height:280px;max-width:92%;border:8px solid #fff;background:#fff;display:inline-block"/></p>';
                }
            }
        }
        $result = ['ok' => false, 'error' => 'Invio non disponibile'];
        if (function_exists('accSendMailRich')) {
            $result = accSendMailRich($email, $subject, $text, $html, $attachments, [], $scope, 'booking_invite');
        } elseif (function_exists('hqMailSend')) {
            $result = hqMailSend($pdo, $email, $subject, $text, $html, $attachments, 'booking_invite', $scope);
        }
        if ($pngPath) {
            @unlink($pngPath);
        }
        if (!empty($result['ok'])) {
            $sent++;
            if ($visitId > 0) {
                $pdo->prepare('UPDATE visits SET qr_sent_at = ? WHERE id = ?')->execute([accNow(), $visitId]);
            }
        } else {
            $failed++;
            $lastError = trim((string) ($result['error'] ?? 'Invio non riuscito'));
        }
    }
    return [
        'ok' => $failed === 0,
        'sent' => $sent,
        'failed' => $failed,
        'error' => $failed > 0 ? ($lastError !== '' ? $lastError : 'Invio inviti non riuscito.') : '',
        'fallback' => !empty($op['fallback']),
        'none' => false,
    ];
}

/**
 * Pass ospite (QR + codice) per l’invito riunione.
 *
 * @param array<string,mixed> $booking
 * @param array<string,mixed> $attendee
 * @return array{id:int,invite_code:string,url:string,png_path:string}|null
 */
function hqBookingGuestPass(PDO $pdo, array $booking, string $email, array $attendee): ?array
{
    $bookingId = (int) ($booking['id'] ?? 0);
    $email = strtolower(trim($email));
    if ($bookingId <= 0 || $email === '') {
        return null;
    }
    $visit = null;
    $attendeeId = (int) ($attendee['id'] ?? 0);
    if ($attendeeId > 0) {
        $st = $pdo->prepare('SELECT * FROM visits WHERE sd_booking_id = ? AND sd_attendee_id = ? LIMIT 1');
        $st->execute([$bookingId, $attendeeId]);
        $visit = $st->fetch() ?: null;
    }
    if (!$visit) {
        $st = $pdo->prepare("SELECT * FROM visits WHERE sd_booking_id = ? AND visitor_email = ? AND status = 'expected' ORDER BY id DESC LIMIT 1");
        $st->execute([$bookingId, $email]);
        $visit = $st->fetch() ?: null;
    }
    if (!$visit && function_exists('accUpsertInvite')) {
        $visit = accUpsertInvite($pdo, [
            'id' => $bookingId,
            'branch_id' => (int) ($booking['branch_id'] ?? 0),
            'branch_name' => (string) ($booking['branch_name'] ?? ''),
            'title' => (string) ($booking['title'] ?? ''),
            'starts_at' => (string) ($booking['starts_at'] ?? ''),
            'ends_at' => (string) ($booking['ends_at'] ?? ''),
            'room_name' => (string) ($booking['room_name'] ?? 'Sala riunioni'),
            'created_by' => (int) ($booking['created_by'] ?? 0),
            'creator_name' => (string) ($booking['creator_name'] ?? ''),
            'creator_email' => (string) ($booking['creator_email'] ?? ''),
        ], $attendee, $email);
    }
    if (!$visit) {
        return null;
    }
    if (function_exists('accEnsureInviteCode')) {
        $visit = accEnsureInviteCode($pdo, $visit);
    }
    $token = trim((string) ($visit['token'] ?? ''));
    $code = function_exists('accNormalizeInviteCode')
        ? accNormalizeInviteCode((string) ($visit['invite_code'] ?? ''))
        : strtoupper(trim((string) ($visit['invite_code'] ?? '')));
    $url = $token !== ''
        ? (function_exists('hqMailAppUrl') ? hqMailAppUrl($pdo, 'pass.php?t=' . $token) : accAppUrl('pass.php?t=' . $token))
        : '';
    $pngPath = '';
    if ($token !== '' && function_exists('accQrPng')) {
        $qrPayload = function_exists('hqMailAppUrl')
            ? hqMailAppUrl($pdo, 't.php?t=' . rawurlencode($token))
            : (function_exists('accQrVisitPayload') ? accQrVisitPayload($token) : '');
        $png = $qrPayload !== '' ? accQrPng($qrPayload) : null;
        if (is_string($png) && $png !== '') {
            $tmp = tempnam(sys_get_temp_dir(), 'accqr');
            if ($tmp !== false) {
                $pngPath = $tmp . '.png';
                file_put_contents($pngPath, $png);
                @unlink($tmp);
            }
        }
    }
    return [
        'id' => (int) ($visit['id'] ?? 0),
        'invite_code' => $code,
        'url' => $url,
        'png_path' => $pngPath,
    ];
}

/** @return array{kind:string,html:string}|null */
function hqRoomsMailNotice(PDO $pdo): ?array
{
    $tenantReady = function_exists('hqMailIsReady') && hqMailIsReady($pdo);
    if ($tenantReady) {
        return null;
    }
    $op = function_exists('hqMailOperationalScope') ? hqMailOperationalScope($pdo) : ['ready' => false, 'fallback' => false];
    $linkLabel = function_exists('__') ? __('rooms.mail_setup') : 'Configura autenticazione';
    $link = '<a href="' . e(accAppUrl('admin/auth_mail.php')) . '">' . e($linkLabel) . '</a>';
    if (!empty($op['ready']) && !empty($op['fallback'])) {
        return [
            'kind' => 'banner',
            'html' => (function_exists('__') ? __('rooms.mail_fallback') : 'Posta aziendale non collegata: gli inviti partono dalla Posta Core-One.') . ' ' . $link,
        ];
    }
    return [
        'kind' => 'banner is-err',
        'html' => (function_exists('__') ? __('rooms.mail_missing') : 'Posta non configurata: puoi prenotare, ma gli inviti non partono.') . ' ' . $link,
    ];
}

/** @param array<string,mixed> $result */
function hqBookingCreatedFlash(array $result): array
{
    $t = static fn (string $key, array $r = []): string => function_exists('__') ? __($key, $r) : $key;
    $msg = $t('rooms.created');
    if (!empty($result['invite_none'])) {
        return [$msg . ' ' . $t('rooms.invite_none'), 'ok'];
    }
    $failed = (int) ($result['invite_failed'] ?? 0);
    $sent = (int) ($result['invite_sent'] ?? 0);
    $error = trim((string) ($result['invite_error'] ?? ''));
    if ($sent > 0 && $failed > 0) {
        $detail = $error !== '' ? (' ' . $error) : '';
        return [$msg . ' ' . $t('rooms.invite_partial', ['sent' => (string) $sent, 'failed' => (string) $failed]) . $detail, 'err'];
    }
    if ($failed > 0 || ($error !== '' && $sent === 0)) {
        $detail = $error !== '' ? $error : $t('rooms.invite_fail');
        return [$msg . ' ' . $t('rooms.invite_fail_detail', ['error' => $detail]), 'err'];
    }
    if ($sent > 0) {
        $msg .= ' ' . $t('rooms.invite_sent');
        if (!empty($result['mail_fallback'])) {
            $msg .= ' ' . $t('rooms.mail_fallback_used');
        }
    }
    return [$msg, 'ok'];
}

/** Sync periodico: booking locali → visite (badge invito) + evento calendario/Teams/Meet mancante (soft-fail). */
function hqSyncLocalBookings(PDO $pdo): int
{
    hqEnsureRoomsSchema($pdo);
    $rows = $pdo->query(
        "SELECT b.id FROM meeting_bookings b
         WHERE b.ends_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
           AND b.starts_at < DATE_ADD(NOW(), INTERVAL 14 DAY)
           AND b.status IN ('confirmed','cancelled')"
    )->fetchAll() ?: [];
    $n = 0;
    foreach ($rows as $row) {
        $booking = hqBookingById($pdo, (int) $row['id']);
        if ($booking) {
            hqSyncBookingToCalendar($pdo, $booking);
            hqSyncBookingToVisits($pdo, $booking, false);
            $n++;
        }
    }
    return $n;
}

/** @return list<string> HH:MM ogni 30 minuti, da 00:00 a 23:30. */
function hqBookingTimeSlots(): array
{
    $out = [];
    for ($h = 0; $h < 24; $h++) {
        $out[] = sprintf('%02d:00', $h);
        $out[] = sprintf('%02d:30', $h);
    }
    return $out;
}

function hqBookingDurationLabel(int $minutes): string
{
    if ($minutes <= 0) {
        return '';
    }
    if ($minutes < 60) {
        return function_exists('__') ? __('rooms.minutes', ['n' => (string) $minutes]) : ($minutes . ' minuti');
    }
    $hours = intdiv($minutes, 60);
    $rest = $minutes % 60;
    if ($rest === 0) {
        if ($hours === 1) {
            return function_exists('__') ? __('rooms.hour') : '1 ora';
        }
        return function_exists('__') ? __('rooms.hours', ['n' => (string) $hours]) : ($hours . ' ore');
    }
    $label = $hours === 0 ? '0,5' : ($hours . ',5');
    return function_exists('__') ? __('rooms.hours_half', ['n' => $label]) : ($label . ' ore');
}

function hqBookingMinutesOf(string $hhmm): int
{
    if ($hhmm === '24:00') {
        return 24 * 60;
    }
    if (!preg_match('/^(\d{2}):(\d{2})$/', $hhmm, $m)) {
        return -1;
    }
    return ((int) $m[1]) * 60 + (int) $m[2];
}

/**
 * @return array{starts_at:string,ends_at:string}
 */
function hqBookingDefaultWhen(): array
{
    $tz = accTimezone();
    $now = new DateTimeImmutable('now', $tz);
    $minute = (int) $now->format('i');
    $slot = $now->setTime((int) $now->format('H'), $minute - ($minute % 30), 0)->modify('+30 minutes');
    $end = $slot->modify('+1 hour');
    if ($end->format('Y-m-d') !== $slot->format('Y-m-d') && $end->format('H:i') !== '00:00') {
        $end = $slot->modify('+1 day')->setTime(0, 0);
    }
    return [
        'starts_at' => $slot->format('Y-m-d\TH:i'),
        'ends_at' => $end->format('Y-m-d\TH:i'),
    ];
}

/**
 * @return array{date:string,start_time:string,end_time:string,starts_at:string,ends_at:string}
 */
function hqBookingSplitWhen(string $starts, string $ends): array
{
    $tz = accTimezone();
    try {
        $start = new DateTimeImmutable(str_replace('T', ' ', $starts), $tz);
        $end = new DateTimeImmutable(str_replace('T', ' ', $ends), $tz);
    } catch (Throwable $e) {
        $fallback = hqBookingDefaultWhen();
        return hqBookingSplitWhen($fallback['starts_at'], $fallback['ends_at']);
    }
    $endTime = $end->format('H:i');
    if ($end->format('Y-m-d') !== $start->format('Y-m-d') && $endTime === '00:00') {
        $endTime = '24:00';
    }
    return [
        'date' => $start->format('Y-m-d'),
        'start_time' => $start->format('H:i'),
        'end_time' => $endTime,
        'starts_at' => $start->format('Y-m-d\TH:i'),
        'ends_at' => $end->format('Y-m-d\TH:i'),
    ];
}

/**
 * Compone inizio/fine da data + orari, oppure dai campi datetime già uniti.
 *
 * @param array<string,mixed> $post
 * @return array{starts_at:string,ends_at:string}
 */
function hqBookingWhenFromPost(array $post): array
{
    $date = trim((string) ($post['book_date'] ?? ''));
    $startTime = trim((string) ($post['start_time'] ?? ''));
    $endTime = trim((string) ($post['end_time'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $startTime !== '' && $endTime !== '') {
        $startMin = hqBookingMinutesOf($startTime);
        $endMin = hqBookingMinutesOf($endTime);
        if ($startMin >= 0 && $endMin > $startMin) {
            $starts = $date . 'T' . $startTime;
            if ($endTime === '24:00') {
                $ends = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d') . 'T00:00';
            } else {
                $ends = $date . 'T' . $endTime;
            }
            return ['starts_at' => $starts, 'ends_at' => $ends];
        }
    }
    return [
        'starts_at' => (string) ($post['starts_at'] ?? ''),
        'ends_at' => (string) ($post['ends_at'] ?? ''),
    ];
}

/**
 * Opzioni fine riunione dopo l’inizio, con durata stile Outlook.
 *
 * @return list<array{value:string,label:string}>
 */
function hqBookingEndOptions(string $startTime): array
{
    $startMin = hqBookingMinutesOf($startTime);
    if ($startMin < 0) {
        $startMin = 0;
    }
    $out = [];
    for ($min = $startMin + 30; $min <= 24 * 60; $min += 30) {
        $value = $min === 24 * 60 ? '24:00' : sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
        $clock = $min === 24 * 60 ? '00:00' : $value;
        $out[] = [
            'value' => $value,
            'label' => $clock . ' (' . hqBookingDurationLabel($min - $startMin) . ')',
        ];
    }
    return $out;
}
