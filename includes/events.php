<?php

declare(strict_types=1);

/**
 * Eventi v1: open day / convention per tenant (diretto o canale partner).
 */

function hqEventsEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS events (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          company_id INT UNSIGNED NOT NULL,
          name VARCHAR(190) NOT NULL,
          code VARCHAR(48) NOT NULL DEFAULT '',
          sd_branch_id INT UNSIGNED NOT NULL DEFAULT 0,
          gate_id INT UNSIGNED NULL,
          starts_at DATETIME NOT NULL,
          ends_at DATETIME NOT NULL,
          capacity INT UNSIGNED NULL,
          status ENUM('draft','scheduled','live','closed','cancelled') NOT NULL DEFAULT 'draft',
          host_user_id INT UNSIGNED NULL,
          host_name VARCHAR(160) NOT NULL DEFAULT '',
          host_email VARCHAR(190) NOT NULL DEFAULT '',
          host_phone VARCHAR(60) NOT NULL DEFAULT '',
          notes VARCHAR(500) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          INDEX idx_events_company (company_id, status, starts_at),
          INDEX idx_events_branch (sd_branch_id, status, starts_at),
          INDEX idx_events_gate (gate_id, status),
          UNIQUE KEY uq_events_company_code (company_id, code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $col = $pdo->query("SHOW COLUMNS FROM visits LIKE 'event_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE visits ADD COLUMN event_id INT UNSIGNED NULL AFTER sd_booking_id');
            $pdo->exec('ALTER TABLE visits ADD INDEX idx_visits_event (event_id, status)');
        }
    } catch (Throwable $e) {
        // ignore
    }
}

function hqEventNormalizeStatus(string $status): string
{
    return in_array($status, ['draft', 'scheduled', 'live', 'closed', 'cancelled'], true)
        ? $status
        : 'draft';
}

function hqEventStatusLabel(string $status): string
{
    return match (hqEventNormalizeStatus($status)) {
        'draft' => 'Bozza',
        'scheduled' => 'Programmato',
        'live' => 'In corso',
        'closed' => 'Chiuso',
        'cancelled' => 'Annullato',
        default => $status,
    };
}

/**
 * @return array{kind:string,place:string,place_cap:string,in_place:string,people_title:string,guest_mail_title:string,entry_mail_title:string,already_in:string,not_in:string,emergency_aria:string,branch_label:string}
 */
function hqEventLexicon(): array
{
    return [
        'kind' => 'evento',
        'place' => 'evento',
        'place_cap' => 'Evento',
        'in_place' => 'all\'evento',
        'people_title' => 'Persone all\'evento',
        'guest_mail_title' => 'Ospite all\'evento',
        'entry_mail_title' => 'Ingresso evento',
        'already_in' => 'già registrato all\'evento',
        'not_in' => 'non risulti all\'evento',
        'emergency_aria' => 'Emergenza — persone all\'evento',
        'branch_label' => 'Evento',
    ];
}

/** @return list<array<string,mixed>> */
function hqEvents(PDO $pdo, int $companyId, bool $includeClosed = true): array
{
    hqEventsEnsureSchema($pdo);
    if ($companyId <= 0) {
        return [];
    }
    $sql = 'SELECT e.*, b.name AS branch_name, g.name AS gate_name
            FROM events e
            LEFT JOIN branches b ON b.id = e.sd_branch_id
            LEFT JOIN gates g ON g.id = e.gate_id
            WHERE e.company_id = ?';
    if (!$includeClosed) {
        $sql .= " AND e.status NOT IN ('closed','cancelled')";
    }
    $sql .= ' ORDER BY e.starts_at DESC, e.id DESC';
    $st = $pdo->prepare($sql);
    $st->execute([$companyId]);
    return $st->fetchAll() ?: [];
}

function hqEventById(PDO $pdo, int $id, int $companyId = 0): ?array
{
    hqEventsEnsureSchema($pdo);
    if ($id <= 0) {
        return null;
    }
    if ($companyId > 0) {
        $st = $pdo->prepare(
            'SELECT e.*, b.name AS branch_name, g.name AS gate_name
             FROM events e
             LEFT JOIN branches b ON b.id = e.sd_branch_id
             LEFT JOIN gates g ON g.id = e.gate_id
             WHERE e.id = ? AND e.company_id = ? LIMIT 1'
        );
        $st->execute([$id, $companyId]);
    } else {
        $st = $pdo->prepare(
            'SELECT e.*, b.name AS branch_name, g.name AS gate_name
             FROM events e
             LEFT JOIN branches b ON b.id = e.sd_branch_id
             LEFT JOIN gates g ON g.id = e.gate_id
             WHERE e.id = ? LIMIT 1'
        );
        $st->execute([$id]);
    }
    $row = $st->fetch();
    return $row ?: null;
}

function hqEventIsActiveWindow(array $event, ?DateTimeImmutable $now = null): bool
{
    $status = hqEventNormalizeStatus((string) ($event['status'] ?? ''));
    if (in_array($status, ['draft', 'closed', 'cancelled'], true)) {
        return false;
    }
    $now = $now ?? new DateTimeImmutable('now', function_exists('accTimezone') ? accTimezone() : null);
    try {
        $from = new DateTimeImmutable((string) ($event['starts_at'] ?? ''), $now->getTimezone());
        $until = new DateTimeImmutable((string) ($event['ends_at'] ?? ''), $now->getTimezone());
    } catch (Throwable $e) {
        return false;
    }
    return $now >= $from && $now <= $until;
}

/**
 * Evento “live” per totem: scheduled/live nella finestra, gate o sede del gate.
 */
function hqEventLiveForGate(PDO $pdo, array $gate): ?array
{
    hqEventsEnsureSchema($pdo);
    $gateId = (int) ($gate['id'] ?? 0);
    $branchId = (int) ($gate['sd_branch_id'] ?? 0);
    if ($gateId <= 0 && $branchId <= 0) {
        return null;
    }
    $now = function_exists('accNow') ? accNow() : date('Y-m-d H:i:s');
    try {
        $st = $pdo->prepare(
            "SELECT e.*, b.name AS branch_name, g.name AS gate_name
             FROM events e
             LEFT JOIN branches b ON b.id = e.sd_branch_id
             LEFT JOIN gates g ON g.id = e.gate_id
             WHERE e.status IN ('scheduled','live')
               AND e.starts_at <= ? AND e.ends_at >= ?
               AND (
                    (e.gate_id IS NOT NULL AND e.gate_id = ?)
                    OR (e.sd_branch_id = ? AND ? > 0)
               )
             ORDER BY
               CASE WHEN e.gate_id = ? THEN 0 ELSE 1 END,
               e.starts_at ASC
             LIMIT 1"
        );
        $st->execute([$now, $now, $gateId, $branchId, $branchId, $gateId]);
        $row = $st->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string,id?:int}
 */
function hqEventSave(PDO $pdo, int $companyId, array $in, int $id = 0): array
{
    hqEventsEnsureSchema($pdo);
    if ($companyId <= 0) {
        return ['ok' => false, 'error' => 'Azienda non valida.'];
    }
    $name = trim((string) ($in['name'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'error' => 'Nome evento obbligatorio.'];
    }
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    if ($code === '') {
        $code = preg_replace('/[^A-Z0-9]+/', '', strtoupper(substr($name, 0, 16))) ?: ('EV' . time());
    }
    $branchId = (int) ($in['sd_branch_id'] ?? 0);
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Sede obbligatoria.'];
    }
    $br = function_exists('hqBranchById') ? hqBranchById($pdo, $branchId) : null;
    if (!$br) {
        return ['ok' => false, 'error' => 'Sede non trovata.'];
    }
    $brCompany = (int) ($br['company_id'] ?? 0);
    if ($brCompany > 0 && $brCompany !== $companyId) {
        return ['ok' => false, 'error' => 'Sede non appartenente a questa azienda.'];
    }
    $gateId = (int) ($in['gate_id'] ?? 0);
    if ($gateId > 0) {
        $st = $pdo->prepare('SELECT id, sd_branch_id FROM gates WHERE id = ? AND active = 1 LIMIT 1');
        $st->execute([$gateId]);
        $g = $st->fetch();
        if (!$g) {
            return ['ok' => false, 'error' => 'Ingresso non trovato.'];
        }
        if ((int) ($g['sd_branch_id'] ?? 0) !== $branchId) {
            return ['ok' => false, 'error' => 'L\'ingresso deve appartenere alla sede dell\'evento.'];
        }
    } else {
        $gateId = 0;
    }

    $starts = trim((string) ($in['starts_at'] ?? ''));
    $ends = trim((string) ($in['ends_at'] ?? ''));
    $startsSql = hqEventParseDateTimeLocal($starts);
    $endsSql = hqEventParseDateTimeLocal($ends);
    if ($startsSql === null || $endsSql === null) {
        return ['ok' => false, 'error' => 'Date inizio/fine non valide.'];
    }
    if ($endsSql <= $startsSql) {
        return ['ok' => false, 'error' => 'La fine deve essere dopo l\'inizio.'];
    }
    $capacityRaw = trim((string) ($in['capacity'] ?? ''));
    $capacity = $capacityRaw === '' ? null : max(1, (int) $capacityRaw);
    $status = hqEventNormalizeStatus((string) ($in['status'] ?? 'scheduled'));
    $hostUserId = (int) ($in['host_user_id'] ?? 0) ?: null;
    $hostName = trim((string) ($in['host_name'] ?? ''));
    $hostEmail = strtolower(trim((string) ($in['host_email'] ?? '')));
    $hostPhone = trim((string) ($in['host_phone'] ?? ''));
    if ($hostUserId !== null && $hostUserId > 0) {
        try {
            $pst = $pdo->prepare('SELECT * FROM people WHERE id = ? LIMIT 1');
            $pst->execute([$hostUserId]);
            $person = $pst->fetch() ?: null;
        } catch (Throwable $e) {
            $person = null;
        }
        if ($person && (int) ($person['company_id'] ?? 0) === $companyId) {
            if ($hostName === '') {
                $hostName = trim((string) ($person['full_name'] ?? ''));
            }
            if ($hostEmail === '') {
                $hostEmail = strtolower(trim((string) ($person['email'] ?? '')));
            }
            if ($hostPhone === '') {
                $hostPhone = trim((string) ($person['phone'] ?? ''));
            }
        } else {
            $hostUserId = null;
        }
    }
    if ($hostEmail !== '' && !filter_var($hostEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email referente non valida.'];
    }
    $notes = mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500);

    try {
        if ($id > 0) {
            $row = hqEventById($pdo, $id, $companyId);
            if (!$row) {
                return ['ok' => false, 'error' => 'Evento non trovato.'];
            }
            $pdo->prepare(
                'UPDATE events SET name=?, code=?, sd_branch_id=?, gate_id=?, starts_at=?, ends_at=?, capacity=?,
                    status=?, host_user_id=?, host_name=?, host_email=?, host_phone=?, notes=?
                 WHERE id=? AND company_id=?'
            )->execute([
                $name, $code, $branchId, $gateId > 0 ? $gateId : null, $startsSql, $endsSql, $capacity,
                $status, $hostUserId, $hostName, $hostEmail, $hostPhone, $notes,
                $id, $companyId,
            ]);
            return ['ok' => true, 'id' => $id];
        }
        $pdo->prepare(
            'INSERT INTO events (
                company_id, name, code, sd_branch_id, gate_id, starts_at, ends_at, capacity, status,
                host_user_id, host_name, host_email, host_phone, notes
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $companyId, $name, $code, $branchId, $gateId > 0 ? $gateId : null, $startsSql, $endsSql, $capacity, $status,
            $hostUserId, $hostName, $hostEmail, $hostPhone, $notes,
        ]);
        return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
    } catch (Throwable $e) {
        if (str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), 'uq_events')) {
            return ['ok' => false, 'error' => 'Codice evento già usato.'];
        }
        return ['ok' => false, 'error' => 'Salvataggio evento non riuscito.'];
    }
}

function hqEventParseDateTimeLocal(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    // datetime-local: 2026-12-17T09:00 or with seconds / space
    $raw = str_replace('T', ' ', $raw);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
        $raw .= ':00';
    }
    try {
        $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');
        $dt = new DateTimeImmutable($raw, $tz);
        return $dt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return null;
    }
}

/** Valore per input datetime-local. */
function hqEventToLocalInput(?string $sqlDt): string
{
    $sqlDt = trim((string) $sqlDt);
    if ($sqlDt === '') {
        return '';
    }
    $ts = strtotime($sqlDt);
    if ($ts === false) {
        return '';
    }
    return date('Y-m-d\TH:i', $ts);
}

/**
 * @return array{ok:bool,error?:string}
 */
function hqEventSetStatus(PDO $pdo, int $companyId, int $eventId, string $status): array
{
    $status = hqEventNormalizeStatus($status);
    $row = hqEventById($pdo, $eventId, $companyId);
    if (!$row) {
        return ['ok' => false, 'error' => 'Evento non trovato.'];
    }
    $pdo->prepare('UPDATE events SET status = ? WHERE id = ? AND company_id = ?')
        ->execute([$status, $eventId, $companyId]);
    return ['ok' => true];
}

/**
 * Crea (o aggiorna expected) un invito legato all'evento.
 *
 * @param array{visitor_name?:string,visitor_email:string,company?:string,visitor_phone?:string} $guest
 * @return array{ok:bool,error?:string,visit?:array,warning?:string}
 */
function hqEventCreateInvite(PDO $pdo, array $event, array $guest, bool $sendMail = true): array
{
    hqEventsEnsureSchema($pdo);
    $eventId = (int) ($event['id'] ?? 0);
    if ($eventId <= 0) {
        return ['ok' => false, 'error' => 'Evento non valido.'];
    }
    $email = strtolower(trim((string) ($guest['visitor_email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email ospite non valida.'];
    }
    $name = trim((string) ($guest['visitor_name'] ?? ''));
    $company = trim((string) ($guest['company'] ?? ''));
    $phone = trim((string) ($guest['visitor_phone'] ?? ''));

    $branchId = (int) ($event['sd_branch_id'] ?? 0);
    $branchName = (string) ($event['branch_name'] ?? '');
    if ($branchName === '' && function_exists('hqBranchById')) {
        $br = hqBranchById($pdo, $branchId);
        $branchName = (string) ($br['name'] ?? '');
    }
    $hostUserId = (int) ($event['host_user_id'] ?? 0) ?: null;
    $hostName = trim((string) ($event['host_name'] ?? ''));
    $hostEmail = strtolower(trim((string) ($event['host_email'] ?? '')));
    $hostPhone = trim((string) ($event['host_phone'] ?? ''));
    $title = (string) ($event['name'] ?? 'Evento');
    $place = $branchName !== '' ? $branchName : 'Evento';
    $from = (string) ($event['starts_at'] ?? null);
    $until = (string) ($event['ends_at'] ?? null);

    $st = $pdo->prepare(
        "SELECT * FROM visits WHERE event_id = ? AND LOWER(visitor_email) = ? AND status IN ('expected','in') LIMIT 1"
    );
    $st->execute([$eventId, $email]);
    $existing = $st->fetch() ?: null;

    if ($existing && ($existing['status'] ?? '') === 'in') {
        return ['ok' => false, 'error' => 'Questa email risulta già entrata all\'evento.'];
    }

    if ($existing) {
        $pdo->prepare(
            "UPDATE visits SET visitor_name=?, company=?, visitor_phone=?, host_user_id=?, host_name=?, host_email=?, host_phone=?,
                sd_branch_id=?, branch_name=?, place_label=?, title=?, expected_from=?, expected_until=?,
                status='expected', source='invite', area='office'
             WHERE id=?"
        )->execute([
            $name !== '' ? $name : (string) ($existing['visitor_name'] ?? ''),
            $company,
            $phone,
            $hostUserId,
            $hostName,
            $hostEmail,
            $hostPhone,
            $branchId,
            $branchName,
            $place,
            $title,
            $from,
            $until,
            (int) $existing['id'],
        ]);
        $visit = accVisitById($pdo, (int) $existing['id']);
        $visit = $visit ? accEnsureInviteCode($pdo, $visit) : null;
    } else {
        $token = accToken();
        $inviteCode = accNewInviteCode($pdo);
        $pdo->prepare(
            "INSERT INTO visits (
                sd_branch_id, branch_name, host_user_id, host_name, host_email, host_phone,
                place_label, title, visitor_name, visitor_email, company, visitor_phone,
                category, expected_from, expected_until, token, invite_code, event_id,
                source, status, area
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'invite','expected','office')"
        )->execute([
            $branchId,
            $branchName,
            $hostUserId,
            $hostName,
            $hostEmail,
            $hostPhone,
            $place,
            $title,
            $name,
            $email,
            $company,
            $phone,
            'visitor',
            $from,
            $until,
            $token,
            $inviteCode,
            $eventId,
        ]);
        $visit = accVisitById($pdo, (int) $pdo->lastInsertId());
    }

    if (!$visit) {
        return ['ok' => false, 'error' => 'Invito non creato.'];
    }

    $warning = '';
    $cap = $event['capacity'] ?? null;
    if ($cap !== null && (int) $cap > 0) {
        $counts = hqEventCounts($pdo, $eventId);
        if ($counts['expected'] + $counts['in'] > (int) $cap) {
            $warning = 'Capienza indicativa superata (' . ($counts['expected'] + $counts['in']) . '/' . (int) $cap . ').';
        }
    }

    if ($sendMail) {
        try {
            $sent = hqEventSendInviteMail($pdo, $visit, $event);
            if (!$sent) {
                $warning = trim($warning . ' Mail invito non inviata (controlla autenticazione aziendale).');
            }
        } catch (Throwable $e) {
            $warning = trim($warning . ' Mail invito non inviata.');
        }
    }

    return ['ok' => true, 'visit' => $visit, 'warning' => $warning];
}

/**
 * Mail conferma registrazione evento (QR + codice), testo dedicato.
 */
function hqEventSendInviteMail(PDO $pdo, array $visit, ?array $event = null): bool
{
    $eventId = (int) ($visit['event_id'] ?? 0);
    if ($eventId <= 0) {
        return function_exists('accSendInviteMail') ? accSendInviteMail($pdo, $visit) : false;
    }
    if (!$event || (int) ($event['id'] ?? 0) !== $eventId) {
        $event = hqEventById($pdo, $eventId);
    }
    if (!$event) {
        return false;
    }

    $eventCompanyId = (int) ($event['company_id'] ?? 0) ?: null;
    $url = function_exists('hqMailAppUrl')
        ? hqMailAppUrl($pdo, 'pass.php?t=' . $visit['token'], $eventCompanyId)
        : accAppUrl('pass.php?t=' . $visit['token']);
    $code = function_exists('accNormalizeInviteCode')
        ? accNormalizeInviteCode((string) ($visit['invite_code'] ?? ''))
        : trim((string) ($visit['invite_code'] ?? ''));
    $greet = function_exists('accVisitorDisplayName') ? accVisitorDisplayName($visit, '') : trim((string) ($visit['visitor_name'] ?? ''));
    $hello = $greet !== '' ? ('Ciao ' . $greet) : 'Ciao';

    $eventName = trim((string) ($event['name'] ?? ($visit['title'] ?? 'evento')));
    $starts = (string) ($event['starts_at'] ?? ($visit['expected_from'] ?? ''));
    $eventDate = '—';
    $eventTime = '—';
    try {
        $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');
        $dt = new DateTimeImmutable(trim($starts), $tz);
        $eventDate = $dt->format('d/m/Y');
        $eventTime = $dt->format('H:i');
    } catch (Throwable $e) {
        if (function_exists('accFormatWhen') && $starts !== '') {
            $eventDate = accFormatWhen($starts);
        }
        if (function_exists('accFormatTime') && $starts !== '') {
            $eventTime = accFormatTime($starts);
        }
    }

    $branchId = (int) ($event['sd_branch_id'] ?? ($visit['sd_branch_id'] ?? 0));
    $branchName = trim((string) ($event['branch_name'] ?? ($visit['branch_name'] ?? '')));
    $branchAddress = '';
    if ($branchId > 0 && function_exists('hqBranchById')) {
        $br = hqBranchById($pdo, $branchId);
        if ($br) {
            if ($branchName === '') {
                $branchName = trim((string) ($br['name'] ?? ''));
            }
            $branchAddress = trim((string) ($br['address'] ?? ''));
        }
    }
    if ($branchName === '') {
        $branchName = trim((string) ($visit['place_label'] ?? 'sede'));
    }

    $companyId = (int) ($event['company_id'] ?? 0);
    $companyName = 'Azienda';
    if ($companyId > 0 && function_exists('hqCompanyById')) {
        $co = hqCompanyById($pdo, $companyId);
        if ($co && trim((string) ($co['name'] ?? '')) !== '') {
            $companyName = trim((string) $co['name']);
        }
    } elseif (function_exists('accCompany')) {
        $companyName = accCompany($pdo);
    }

    $whereLine = $branchName;
    if ($branchAddress !== '') {
        $whereLine .= ', ' . $branchAddress;
    }

    $subject = 'Registrazione confermata — ' . $eventName;

    $text = $hello . ",\n\n"
        . 'la tua registrazione all\'evento ' . $eventName . ' del ' . $eventDate . " è confermata!\n\n"
        . 'Ti aspettiamo presso ' . $whereLine . ' dalle ore ' . $eventTime . ".\n\n"
        . "Di seguito il tuo pass QRcode e codice d'ingresso: presentalo al desk di accoglienza o sul totem "
        . "direttamente dallo smartphone oppure stampato.\n\n"
        . "Pass: {$url}\n"
        . ($code !== '' ? "Codice d'ingresso: {$code}\n" : '')
        . "\nTi aspettiamo!\n\n"
        . "Cordiali saluti,\n"
        . 'Il team ' . $companyName . "\n";

    $intro = '<p style="margin:0 0 12px">' . e($hello) . ',</p>'
        . '<p style="margin:0 0 12px">la tua registrazione all\'evento <strong>' . e($eventName) . '</strong>'
        . ' del <strong>' . e($eventDate) . '</strong> è confermata!</p>'
        . '<p style="margin:0 0 12px">Ti aspettiamo presso <strong>' . e($whereLine) . '</strong>'
        . ' dalle ore <strong>' . e($eventTime) . '</strong>.</p>'
        . '<p style="margin:0 0 14px">Di seguito il tuo pass QRcode e codice d\'ingresso: presentalo al desk di '
        . 'accoglienza o sul totem direttamente dallo smartphone oppure stampato.</p>';

    $pngPath = null;
    $attachments = [];
    $qrPayload = function_exists('hqMailAppUrl')
        ? hqMailAppUrl($pdo, 't.php?t=' . rawurlencode((string) $visit['token']), $eventCompanyId)
        : (function_exists('accQrVisitPayload') ? accQrVisitPayload((string) $visit['token']) : '');
    $png = function_exists('accQrPng') && $qrPayload !== ''
        ? accQrPng($qrPayload)
        : null;
    if ($png) {
        $pngPath = tempnam(sys_get_temp_dir(), 'evqr');
        if ($pngPath !== false) {
            $file = $pngPath . '.png';
            file_put_contents($file, $png);
            $attachments[] = ['path' => $file, 'name' => 'ingresso-qr.png', 'mime' => 'image/png'];
            $intro .= '<p style="text-align:center;margin:18px 0">'
                . '<img src="data:image/png;base64,' . base64_encode($png) . '" alt="QR ingresso" width="280" height="280" '
                . 'style="width:280px;height:280px;max-width:92%;border:8px solid #fff;background:#fff;display:inline-block"/></p>';
        }
    }

    if ($code !== '') {
        $intro .= '<p style="text-align:center;margin:0 0 18px;font-size:22px;letter-spacing:.14em;font-weight:700">'
            . e($code) . '</p>';
    }

    $intro .= '<p style="margin:0 0 12px">Ti aspettiamo!</p>'
        . '<p style="margin:0 0 4px">Cordiali saluti,</p>'
        . '<p style="margin:0">Il team <strong>' . e($companyName) . '</strong></p>'
        . '<p style="margin:14px 0 0;font-size:12px"><a href="' . e($url) . '">' . e($url) . '</a></p>';

    $details = [
        ['label' => 'Evento', 'value' => $eventName],
        ['label' => 'Data', 'value' => $eventDate],
        ['label' => 'Ora', 'value' => $eventTime],
        ['label' => 'Sede', 'value' => $whereLine],
    ];
    if ($code !== '') {
        $details[] = ['label' => 'Codice ingresso', 'value' => $code];
    }

    $html = function_exists('accMailBrandedHtml')
        ? accMailBrandedHtml(
            'Registrazione evento confermata',
            $intro,
            $details,
            'Pass di ingresso automatico.',
            true,
            $companyId > 0 ? $companyId : null
        )
        : $intro;

    $ok = (bool) (accSendMail((string) $visit['visitor_email'], $subject, $text, $html, $attachments)['ok'] ?? false);
    if ($pngPath) {
        @unlink($pngPath);
        @unlink($pngPath . '.png');
    }
    return $ok;
}

/**
 * @return array{expected:int,in:int,out:int,cancelled:int,total:int}
 */
function hqEventCounts(PDO $pdo, int $eventId): array
{
    hqEventsEnsureSchema($pdo);
    $out = ['expected' => 0, 'in' => 0, 'out' => 0, 'cancelled' => 0, 'total' => 0];
    if ($eventId <= 0) {
        return $out;
    }
    try {
        $st = $pdo->prepare('SELECT status, COUNT(*) AS n FROM visits WHERE event_id = ? GROUP BY status');
        $st->execute([$eventId]);
        foreach ($st->fetchAll() ?: [] as $row) {
            $s = (string) ($row['status'] ?? '');
            $n = (int) ($row['n'] ?? 0);
            if (isset($out[$s])) {
                $out[$s] = $n;
            }
            $out['total'] += $n;
        }
    } catch (Throwable $e) {
        // ignore
    }
    return $out;
}

/** @return list<array<string,mixed>> */
function hqEventVisits(PDO $pdo, int $eventId): array
{
    hqEventsEnsureSchema($pdo);
    if ($eventId <= 0) {
        return [];
    }
    $st = $pdo->prepare(
        'SELECT * FROM visits WHERE event_id = ? ORDER BY
            FIELD(status, \'in\', \'expected\', \'out\', \'cancelled\'), visitor_name, id'
    );
    $st->execute([$eventId]);
    return $st->fetchAll() ?: [];
}

/**
 * Import CSV: header nome/name, email, azienda/company, telefono/phone.
 *
 * @return array{ok:bool,error?:string,created:int,skipped:int,errors:list<string>,warning?:string}
 */
function hqEventImportCsv(PDO $pdo, array $event, string $csvText, bool $sendMail = true): array
{
    $csvText = trim($csvText);
    if ($csvText === '') {
        return ['ok' => false, 'error' => 'CSV vuoto.', 'created' => 0, 'skipped' => 0, 'errors' => []];
    }
    $lines = preg_split("/\r\n|\n|\r/", $csvText) ?: [];
    if (count($lines) < 2) {
        return ['ok' => false, 'error' => 'Serve almeno una riga header e una riga dati.', 'created' => 0, 'skipped' => 0, 'errors' => []];
    }
    $headerLine = array_shift($lines);
    $delim = str_contains((string) $headerLine, ';') ? ';' : ',';
    $headers = array_map(static function ($h) {
        return strtolower(trim((string) $h, " \t\""));
    }, str_getcsv((string) $headerLine, $delim) ?: []);

    $map = [
        'nome' => 'visitor_name',
        'name' => 'visitor_name',
        'visitor_name' => 'visitor_name',
        'email' => 'visitor_email',
        'mail' => 'visitor_email',
        'visitor_email' => 'visitor_email',
        'azienda' => 'company',
        'company' => 'company',
        'telefono' => 'visitor_phone',
        'phone' => 'visitor_phone',
        'tel' => 'visitor_phone',
        'visitor_phone' => 'visitor_phone',
    ];
    $cols = [];
    foreach ($headers as $i => $h) {
        if (isset($map[$h])) {
            $cols[$map[$h]] = $i;
        }
    }
    if (!isset($cols['visitor_email'])) {
        return ['ok' => false, 'error' => 'Colonna email obbligatoria nell\'header.', 'created' => 0, 'skipped' => 0, 'errors' => []];
    }

    $created = 0;
    $skipped = 0;
    $errors = [];
    $warn = '';
    foreach ($lines as $n => $line) {
        if (trim($line) === '') {
            continue;
        }
        $cells = str_getcsv($line, $delim) ?: [];
        $guest = [
            'visitor_name' => isset($cols['visitor_name']) ? trim((string) ($cells[$cols['visitor_name']] ?? '')) : '',
            'visitor_email' => trim((string) ($cells[$cols['visitor_email']] ?? '')),
            'company' => isset($cols['company']) ? trim((string) ($cells[$cols['company']] ?? '')) : '',
            'visitor_phone' => isset($cols['visitor_phone']) ? trim((string) ($cells[$cols['visitor_phone']] ?? '')) : '',
        ];
        $res = hqEventCreateInvite($pdo, $event, $guest, $sendMail);
        if (!empty($res['ok'])) {
            $created++;
            if (!empty($res['warning'])) {
                $warn = (string) $res['warning'];
            }
        } else {
            $skipped++;
            if (count($errors) < 15) {
                $errors[] = 'Riga ' . ($n + 2) . ': ' . (string) ($res['error'] ?? 'errore');
            }
        }
    }

    return [
        'ok' => true,
        'created' => $created,
        'skipped' => $skipped,
        'errors' => $errors,
        'warning' => $warn,
    ];
}

/**
 * Soft warn se capienza superata al check-in.
 */
function hqEventCapacityWarning(PDO $pdo, array $visit): string
{
    $eventId = (int) ($visit['event_id'] ?? 0);
    if ($eventId <= 0) {
        return '';
    }
    $event = hqEventById($pdo, $eventId);
    if (!$event || $event['capacity'] === null || (int) $event['capacity'] <= 0) {
        return '';
    }
    $counts = hqEventCounts($pdo, $eventId);
    $cap = (int) $event['capacity'];
    if ($counts['in'] > $cap) {
        return 'Capienza evento superata (' . $counts['in'] . '/' . $cap . ').';
    }
    return '';
}
