<?php

declare(strict_types=1);

require_once __DIR__ . '/rooms_schema.php';

function hqEnsureRoomsSchema(PDO $pdo): void
{
    migrateHostIqRoomsSchema($pdo);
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
    $sql = 'SELECT id, company_id, code, name, is_hq, status, site_kind, address FROM branches WHERE company_id = ?';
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
    if ($normalized === 'cantiere') {
        return [
            'kind' => 'cantiere',
            'place' => 'cantiere',
            'place_cap' => 'Cantiere',
            'in_place' => 'in cantiere',
            'people_title' => 'Persone in cantiere',
            'guest_mail_title' => 'Ospite in cantiere',
            'entry_mail_title' => 'Ingresso in cantiere',
            'already_in' => 'già in cantiere',
            'not_in' => 'non risulti in cantiere',
            'emergency_aria' => 'Emergenza — persone in cantiere',
            'branch_label' => 'Cantiere',
        ];
    }
    if ($normalized === 'warehouse') {
        return [
            'kind' => 'warehouse',
            'place' => 'magazzino',
            'place_cap' => 'Magazzino',
            'in_place' => 'in magazzino',
            'people_title' => 'Persone in magazzino',
            'guest_mail_title' => 'Ospite in magazzino',
            'entry_mail_title' => 'Ingresso in magazzino',
            'already_in' => 'già in magazzino',
            'not_in' => 'non risulti in magazzino',
            'emergency_aria' => 'Emergenza — persone in magazzino',
            'branch_label' => 'Magazzino',
        ];
    }
    return [
        'kind' => 'office',
        'place' => 'sede',
        'place_cap' => 'Sede',
        'in_place' => 'in sede',
        'people_title' => 'Persone in sede',
        'guest_mail_title' => 'Ospite in sede',
        'entry_mail_title' => 'Ingresso in sede',
        'already_in' => 'già in sede',
        'not_in' => 'non risulti in sede',
        'emergency_aria' => 'Emergenza — persone in sede',
        'branch_label' => 'Ufficio',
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
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO branches (company_id, code, name, is_hq, status, site_kind, address, assembly_point, alert_message, alert_mode)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $companyId, $code, $name, $isHq, $status, $siteKind, $address,
        $assemblyPoint, $alertMessage, $alertMode,
    ]);
    return (int) $pdo->lastInsertId();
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
    $cid = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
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
    $active = !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0;
    if ($branchId <= 0 || $name === '') {
        throw new InvalidArgumentException('Sede e nome sala obbligatori.');
    }
    if (!accIsKnownBranch($branchId)) {
        throw new InvalidArgumentException('Sede non valida.');
    }
    if ($o365 !== '' && !filter_var($o365, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Email calendario Office 365 non valida.');
    }
    $cap = $capacity > 0 ? $capacity : null;
    $mail = $o365 !== '' ? $o365 : null;
    if ($id) {
        $pdo->prepare(
            'UPDATE meeting_rooms SET branch_id = ?, name = ?, location = ?, capacity = ?, o365_email = ?, is_active = ? WHERE id = ?'
        )->execute([$branchId, $name, $location, $cap, $mail, $active, $id]);
        return $id;
    }
    $pdo->prepare(
        'INSERT INTO meeting_rooms (branch_id, name, location, capacity, o365_email, is_active) VALUES (?,?,?,?,?,?)'
    )->execute([$branchId, $name, $location, $cap, $mail, $active]);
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
 * @param list<array{email:string,display_name?:string,kind?:string}> $attendees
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
    $teams = !empty($in['teams_enabled']) ? 1 : 0;

    $room = hqRoomById($pdo, $roomId);
    if (!$room || !(int) $room['is_active']) {
        return ['ok' => false, 'error' => 'Sala non disponibile.'];
    }
    if ($title === '') {
        return ['ok' => false, 'error' => 'Titolo obbligatorio.'];
    }
    $startTs = strtotime(str_replace('T', ' ', $starts));
    $endTs = strtotime(str_replace('T', ' ', $ends));
    if (!$startTs || !$endTs || $endTs <= $startTs) {
        return ['ok' => false, 'error' => 'Orario non valido.'];
    }
    $startsAt = date('Y-m-d H:i:s', $startTs);
    $endsAt = date('Y-m-d H:i:s', $endTs);
    if (hqBookingConflict($pdo, $roomId, $startsAt, $endsAt)) {
        return ['ok' => false, 'error' => 'La sala è già occupata in quell’orario.'];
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
        $ins->execute([$bookingId, null, $email, $name, $kind]);
    }

    $booking = hqBookingById($pdo, $bookingId);
    if ($booking) {
        hqSyncBookingToO365Calendar($pdo, $booking);
        $booking = hqBookingById($pdo, $bookingId) ?: $booking;
        hqSyncBookingToVisits($pdo, $booking, true);
        hqSendBookingInvites($pdo, $booking);
    }
    return ['ok' => true, 'id' => $bookingId];
}

function hqCancelBooking(PDO $pdo, int $bookingId): array
{
    $booking = hqBookingById($pdo, $bookingId);
    if (!$booking) {
        return ['ok' => false, 'error' => 'Prenotazione non trovata.'];
    }
    $pdo->prepare("UPDATE meeting_bookings SET status = 'cancelled' WHERE id = ?")->execute([$bookingId]);
    $booking['status'] = 'cancelled';
    hqSyncBookingToO365Calendar($pdo, $booking);
    hqSyncBookingToVisits($pdo, $booking, false);
    return ['ok' => true];
}

/**
 * Soft-fail sync evento Graph sul calendario sala (o365_email).
 * Create su confirmed senza o365_event_id; delete su cancelled con id.
 * Google Calendar: follow-up TODO-GOOGLE-CAL (non qui).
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

    if ($status !== 'confirmed' || $eventId !== '' || $roomEmail === '') {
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

    $res = hqO365CreateRoomCalendarEvent($pdo, $roomEmail, [
        'subject' => (string) ($booking['title'] ?? 'Riunione'),
        'starts_at' => (string) ($booking['starts_at'] ?? ''),
        'ends_at' => (string) ($booking['ends_at'] ?? ''),
        'body' => $body,
        'location' => $location,
        'attendees' => $attendees,
    ]);
    if (!empty($res['ok']) && !empty($res['id'])) {
        $pdo->prepare('UPDATE meeting_bookings SET o365_event_id = ? WHERE id = ?')
            ->execute([(string) $res['id'], $bookingId]);
    }
}

function hqBookingById(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        "SELECT b.*, r.name AS room_name, r.o365_email AS room_o365_email, r.location AS room_location,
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

function hqSyncBookingToVisits(PDO $pdo, array $booking, bool $sendMail): void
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
    accSyncBooking($pdo, $payload, $attendees, $sendMail ? $pdo : null);
}

function hqSendBookingInvites(PDO $pdo, array $booking): void
{
    $cfg = hqO365Config($pdo);
    $attendees = $booking['attendees'] ?? [];
    foreach ($attendees as $a) {
        $email = strtolower(trim((string) ($a['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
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
        $html = '<p>' . e($hello) . ',</p>'
            . '<p>Sei invitato a <strong>' . e((string) $booking['title']) . '</strong>.</p>'
            . '<p><strong>Quando:</strong> ' . e($when) . '<br>'
            . '<strong>Dove:</strong> ' . e((string) $booking['room_name']) . ' — ' . e((string) $booking['branch_name']) . '<br>'
            . '<strong>Organizzatore:</strong> ' . e((string) $booking['creator_name']) . '</p>';
        if ($cfg['enabled'] && $cfg['configured']) {
            hqO365SendMail($pdo, $email, $subject, $text, $html);
        } else {
            // Fallback solo se Mailgun è esplicitamente configurato in HostIQ (no Prasco).
            accSendMail($email, $subject, $text, $html);
        }
    }
}

/** Sync periodico: booking locali → visite (badge invito) + evento O365 mancante (soft-fail). */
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
            hqSyncBookingToO365Calendar($pdo, $booking);
            hqSyncBookingToVisits($pdo, $booking, false);
            $n++;
        }
    }
    return $n;
}
