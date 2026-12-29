<?php

declare(strict_types=1);

function accEmergencyKindLabel(string $kind): string
{
    return match ($kind) {
        'visitor' => 'Ospite',
        'consultant' => 'Consulente',
        'employee' => 'Dipendente',
        'supplier' => 'Fornitore / cliente',
        'other' => 'Altro',
        default => $kind,
    };
}

function accEmergencyConfirmLabel(string $source): string
{
    return match ($source) {
        'manual' => 'Confermato a mano',
        'rfid' => 'Rilevato RFID',
        'both' => 'RFID + conferma manuale',
        default => '',
    };
}

function accEmergencyActive(PDO $pdo, int $branchId): ?array
{
    if ($branchId <= 0) {
        return null;
    }
    $st = $pdo->prepare(
        "SELECT * FROM emergency_events
         WHERE status = 'active' AND sd_branch_id = ?
         ORDER BY id DESC LIMIT 1"
    );
    $st->execute([$branchId]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return list<array<string,mixed>> */
function accEmergencyPeople(PDO $pdo, int $eventId, string $status = ''): array
{
    if ($eventId <= 0) {
        return [];
    }
    $sql = 'SELECT * FROM emergency_people WHERE event_id = ?';
    $args = [$eventId];
    if (in_array($status, ['missing', 'safe'], true)) {
        $sql .= ' AND status = ?';
        $args[] = $status;
    }
    $sql .= " ORDER BY FIELD(status, 'missing', 'safe'), display_name ASC, id ASC";
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

/**
 * Snapshot iniziale: solo chi risulta presente (visite in sede) + dipendenti onsite dal SW facciale.
 * Fornitori/consulenti con badge permanente entrano in elenco solo se hanno fatto check-in
 * (come «Persone in sede»). Non si includono tutti i badge assigned «a prescindere».
 *
 * @return array{ok:bool,error?:string,event?:array,presenze?:array,warning?:string}
 */
function accEmergencyStart(PDO $pdo, int $branchId, string $startedBy = ''): array
{
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Seleziona una sede.'];
    }
    if (accEmergencyActive($pdo, $branchId)) {
        return ['ok' => false, 'error' => 'C’è già una raccolta attiva per questa sede.'];
    }

    $onsite = accPresenzeOnsite($branchId, true);
    $presenzeMeta = accPresenzeMeta($onsite);
    if (accPresenzeRequire()) {
        if (!$presenzeMeta['configured']) {
            return [
                'ok' => false,
                'error' => 'API SW presenze non configurata: impossibile avviare la raccolta (PRESENZE_REQUIRE).',
                'presenze' => $presenzeMeta,
            ];
        }
        if (empty($onsite['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($onsite['error'] ?? 'SW presenze non disponibile.'),
                'presenze' => $presenzeMeta,
            ];
        }
    }

    if (function_exists('hqAssemblyEnsureSchema')) {
        hqAssemblyEnsureSchema($pdo);
    }
    $point = function_exists('hqAssemblyPointsLabel')
        ? hqAssemblyPointsLabel($pdo, $branchId)
        : (function_exists('hqBranchAssemblyPoint')
            ? hqBranchAssemblyPoint($pdo, $branchId)
            : accAssemblyPoint($pdo));
    $now = accNow();
    $pdo->prepare(
        'INSERT INTO emergency_events (sd_branch_id, status, assembly_point, started_by, started_at)
         VALUES (?, \'active\', ?, ?, ?)'
    )->execute([$branchId, $point, mb_substr(trim($startedBy), 0, 160), $now]);
    $eventId = (int) $pdo->lastInsertId();

    $seenRfid = [];
    foreach (accInside($pdo, $branchId) as $visit) {
        accEmergencyInsertVisit($pdo, $eventId, $visit, $seenRfid);
    }

    // Niente elenco «tutti i badge permanenti»: se un fornitore/consulente è in sede
    // ha già una visita (check-in totem/desk) ed è coperto dal ciclo accInside sopra.

    $insert = $pdo->prepare(
        'INSERT INTO emergency_people (
            event_id, person_key, kind, display_name, company, host_name, host_phone, phone,
            place_label, area, badge_number, rfid_code, visit_id, rfid_badge_id
         ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $employeeBadges = accPresenzeEmployeeBadges($pdo);
    $warning = '';
    if (!empty($onsite['configured']) && !empty($onsite['ok'])) {
        foreach (($onsite['people'] ?? []) as $person) {
            $badge = accPresenzeMatchRfidBadge($person, $employeeBadges);
            $rfidId = $badge ? (int) $badge['id'] : 0;
            if ($rfidId > 0 && isset($seenRfid[$rfidId])) {
                continue;
            }
            $extId = mb_substr((string) ($person['external_id'] ?? ''), 0, 48);
            if ($extId === '') {
                continue;
            }
            $place = '';
            if (($person['last_entry'] ?? '') !== '') {
                $place = 'Ingresso ' . (string) $person['last_entry'];
            }
            if (($person['site'] ?? '') !== '') {
                $place = $place !== ''
                    ? $place . ' · ' . (string) $person['site']
                    : (string) $person['site'];
            }
            $company = (string) ($person['matricola'] ?? '');
            if ($company === '' && ($person['email'] ?? '') !== '') {
                $company = (string) $person['email'];
            }
            $empPhone = '';
            if ($badge) {
                $empPhone = accEmergencyPhoneFromBadge($pdo, $badge);
            }
            if ($empPhone === '' && !empty($person['email'])) {
                $empPhone = accEmergencyPhoneFromEmail($pdo, (string) $person['email']);
            }
            $insert->execute([
                $eventId,
                'presenze:' . $extId,
                'employee',
                (string) ($person['display_name'] ?? 'Dipendente'),
                mb_substr($company, 0, 160),
                '',
                '',
                mb_substr($empPhone, 0, 60),
                mb_substr($place, 0, 191),
                '',
                $badge ? (string) (int) $badge['badge_number'] : '',
                $badge ? (string) ($badge['rfid_code'] ?? '') : '',
                null,
                $rfidId > 0 ? $rfidId : null,
            ]);
            $employeePersonId = (int) $pdo->lastInsertId();
            $employeeGateId = 0;
            if (function_exists('hqAssemblyGateIdByName')) {
                $employeeGateId = hqAssemblyGateIdByName($pdo, $branchId, (string) ($person['last_entry'] ?? ''));
            }
            if ($employeePersonId > 0 && function_exists('hqAssemblyAssignEmergencyPerson')) {
                hqAssemblyAssignEmergencyPerson($pdo, $employeePersonId, $branchId, $employeeGateId);
            }
            if ($rfidId > 0) {
                $seenRfid[$rfidId] = true;
            }
        }
    } elseif (!empty($onsite['configured']) && empty($onsite['ok'])) {
        $warning = (string) ($onsite['error'] ?? 'Dipendenti non caricati dal SW presenze.');
    } elseif (empty($onsite['configured'])) {
        $warning = 'Dipendenti non inclusi: API SW presenze non configurata.';
    }

    $event = accEmergencyActive($pdo, $branchId);
    $out = [
        'ok' => true,
        'event' => $event ?: ['id' => $eventId],
        'presenze' => $presenzeMeta,
    ];
    if ($warning !== '') {
        $out['warning'] = $warning;
    }

    // Allerta WhatsApp automatica per sede (soft-fail)
    if (function_exists('hqBranchAlertMode') && hqBranchAlertMode($pdo, $branchId) === 'auto') {
        $wa = accEmergencyNotifyOnsiteWhatsApp($pdo, $branchId, $startedBy);
        if (empty($wa['ok'])) {
            $waErr = (string) ($wa['error'] ?? 'Allerta WhatsApp non inviata.');
            $out['warning'] = trim(($out['warning'] ?? '') !== '' ? ($out['warning'] . ' · ' . $waErr) : $waErr);
            $out['whatsapp'] = $wa;
        } else {
            $out['whatsapp'] = $wa;
            if (!empty($wa['warning'])) {
                $out['warning'] = trim(($out['warning'] ?? '') !== '' ? ($out['warning'] . ' · ' . $wa['warning']) : (string) $wa['warning']);
            }
        }
    }

    return $out;
}

/** Telefono da anagrafica people via email badge/SW. */
/**
 * Aggiunge alla raccolta attiva chi ha fatto check-in dopo l’avvio,
 * o chi era già in sede se la raccolta è rimasta aperta.
 *
 * @param array<int,bool> $seenRfid
 */
function accEmergencyInsertVisit(PDO $pdo, int $eventId, array $visit, array &$seenRfid): void
{
    if ($eventId <= 0) {
        return;
    }
    $rfidId = (int) ($visit['rfid_badge_id'] ?? 0);
    $rfidCode = '';
    $badgeNo = trim((string) ($visit['badge_code'] ?? ''));
    $phone = trim((string) ($visit['visitor_phone'] ?? ''));
    if ($rfidId > 0) {
        $badge = accRfidBadgeById($pdo, $rfidId);
        if ($badge) {
            $rfidCode = (string) ($badge['rfid_code'] ?? '');
            if ($badgeNo === '') {
                $badgeNo = (string) (int) ($badge['badge_number'] ?? 0);
            }
            if ($phone === '') {
                $phone = accEmergencyPhoneFromBadge($pdo, $badge);
            }
            $seenRfid[$rfidId] = true;
        }
    }
    $kind = (($visit['category'] ?? '') === 'consultant') ? 'consultant' : 'visitor';
    try {
        $pdo->prepare(
            'INSERT INTO emergency_people (
                event_id, person_key, kind, display_name, company, host_name, host_phone, phone,
                place_label, area, badge_number, rfid_code, visit_id, rfid_badge_id
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $eventId,
            'visit:' . (int) $visit['id'],
            $kind,
            (string) ($visit['visitor_name'] ?? 'Ospite'),
            (string) ($visit['company'] ?? ''),
            (string) ($visit['host_name'] ?? ''),
            (string) ($visit['host_phone'] ?? ''),
            mb_substr($phone, 0, 60),
            (string) ($visit['place_label'] ?? ''),
            (string) ($visit['area'] ?? ''),
            $badgeNo,
            $rfidCode,
            (int) $visit['id'],
            $rfidId > 0 ? $rfidId : null,
        ]);
        $personId = (int) $pdo->lastInsertId();
        if ($personId > 0 && function_exists('hqAssemblyAssignEmergencyPerson')) {
            hqAssemblyAssignEmergencyPerson(
                $pdo,
                $personId,
                (int) ($visit['sd_branch_id'] ?? 0),
                (int) ($visit['gate_id'] ?? 0)
            );
        }
    } catch (PDOException $e) {
        if ((string) $e->getCode() !== '23000') {
            throw $e;
        }
    }
}

function accEmergencySyncInside(PDO $pdo, int $branchId): void
{
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return;
    }
    $eventId = (int) $event['id'];
    $st = $pdo->prepare('SELECT person_key, visit_id FROM emergency_people WHERE event_id = ?');
    $st->execute([$eventId]);
    $keys = [];
    $visitIds = [];
    foreach ($st->fetchAll() ?: [] as $row) {
        $keys[(string) ($row['person_key'] ?? '')] = true;
        $visitId = (int) ($row['visit_id'] ?? 0);
        if ($visitId > 0) {
            $visitIds[$visitId] = true;
        }
    }
    $seenRfid = [];
    foreach (accInside($pdo, $branchId) as $visit) {
        $visitId = (int) ($visit['id'] ?? 0);
        if ($visitId <= 0 || isset($visitIds[$visitId]) || isset($keys['visit:' . $visitId])) {
            continue;
        }
        accEmergencyInsertVisit($pdo, $eventId, $visit, $seenRfid);
    }
}

function accEmergencyPhoneFromEmail(PDO $pdo, string $email): string
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return '';
    }
    try {
        $st = $pdo->prepare('SELECT phone FROM people WHERE LOWER(email) = ? AND phone <> \'\' ORDER BY id DESC LIMIT 1');
        $st->execute([$email]);
        return trim((string) ($st->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        return '';
    }
}

/**
 * @param array<string,mixed> $badge
 */
function accEmergencyPhoneFromBadge(PDO $pdo, array $badge): string
{
    $email = trim((string) ($badge['holder_email'] ?? ''));
    if ($email !== '') {
        $phone = accEmergencyPhoneFromEmail($pdo, $email);
        if ($phone !== '') {
            return $phone;
        }
    }
    // digital badge → people
    $digitalId = (int) ($badge['digital_badge_id'] ?? 0);
    if ($digitalId > 0) {
        try {
            $st = $pdo->prepare(
                'SELECT p.phone FROM badges d
                 INNER JOIN people p ON p.id = d.person_id
                 WHERE d.id = ? AND p.phone <> \'\' LIMIT 1'
            );
            $st->execute([$digitalId]);
            $phone = trim((string) ($st->fetchColumn() ?: ''));
            if ($phone !== '') {
                return $phone;
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    return '';
}

/**
 * Broadcast WhatsApp ai presenti (snapshot emergenza) della sede.
 *
 * @return array{
 *   ok:bool,error?:string,warning?:string,sent?:int,failed?:int,skipped?:int,
 *   last_error?:string,message?:string
 * }
 */
function accEmergencyNotifyOnsiteWhatsApp(PDO $pdo, int $branchId, string $actor = ''): array
{
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Seleziona una sede.'];
    }
    if (!function_exists('hqWhatsAppIsReady') || !hqWhatsAppIsReady($pdo)) {
        return [
            'ok' => false,
            'error' => 'WhatsApp non configurato: apri Console → Autenticazione aziendale → WhatsApp.',
        ];
    }
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva per questa sede.'];
    }

    $alertMessage = function_exists('hqBranchAlertMessage') ? hqBranchAlertMessage($pdo, $branchId) : '';
    if ($alertMessage === '') {
        $alertMessage = 'ALLERTA EMERGENZA — raggiungi immediatamente il punto di raccolta.';
    }
    $assembly = trim((string) ($event['assembly_point'] ?? ''));
    if ($assembly === '' && function_exists('hqAssemblyInstruction')) {
        $assembly = hqAssemblyInstruction($pdo, $branchId, 0);
    }
    if ($assembly === '' && function_exists('hqBranchAssemblyPoint')) {
        $assembly = hqBranchAssemblyPoint($pdo, $branchId);
    }
    $imageUrl = function_exists('hqBranchMusterPhotoPublicUrl')
        ? hqBranchMusterPhotoPublicUrl($pdo, $branchId)
        : '';

    $people = accEmergencyPeople($pdo, (int) $event['id']);
    $sent = 0;
    $failed = 0;
    $skipped = 0;
    $lastError = '';
    $seenPhones = [];

    foreach ($people as $p) {
        $rawPhone = trim((string) ($p['phone'] ?? ''));
        if ($rawPhone === '') {
            // fallback: host_phone solo se manca il cellulare personale (meglio skip)
            $skipped++;
            continue;
        }
        $norm = function_exists('hqWhatsAppNormalizePhone')
            ? hqWhatsAppNormalizePhone($rawPhone)
            : preg_replace('/\D+/', '', $rawPhone);
        if ($norm === '' || $norm === null) {
            $skipped++;
            continue;
        }
        $norm = (string) $norm;
        if (isset($seenPhones[$norm])) {
            $skipped++;
            continue;
        }
        $seenPhones[$norm] = true;

        $personAssembly = trim((string) ($p['assigned_instruction'] ?? ''));
        if ($personAssembly === '') {
            $personAssembly = $assembly;
        }
        $res = hqWhatsAppSendEmergencyTemplate($pdo, $norm, $alertMessage, $personAssembly, $imageUrl);
        if (!empty($res['ok'])) {
            $sent++;
        } else {
            $failed++;
            $err = trim((string) ($res['error'] ?? ''));
            if ($err !== '') {
                $lastError = $err;
            }
        }
    }

    if ($sent === 0 && $failed === 0) {
        return [
            'ok' => false,
            'error' => 'Nessun presente con telefono valido nello snapshot. Aggiorna i cellulari in Anagrafiche / check-in.',
            'sent' => 0,
            'failed' => 0,
            'skipped' => $skipped,
        ];
    }
    if ($sent === 0 && $failed > 0) {
        return [
            'ok' => false,
            'error' => 'Invio WhatsApp fallito' . ($lastError !== '' ? ': ' . $lastError : '.'),
            'sent' => 0,
            'failed' => $failed,
            'skipped' => $skipped,
            'last_error' => $lastError,
        ];
    }

    $msg = $sent === 1
        ? 'Allerta WhatsApp inviata a 1 presente.'
        : ('Allerta WhatsApp inviata a ' . $sent . ' presenti.');
    $warning = '';
    if ($failed > 0 || $skipped > 0) {
        $bits = [];
        if ($failed > 0) {
            $bits[] = $failed . ' falliti';
        }
        if ($skipped > 0) {
            $bits[] = $skipped . ' senza telefono/duplicati';
        }
        $warning = implode(', ', $bits);
        if ($lastError !== '') {
            $warning .= ' · ' . $lastError;
        }
    }

    $out = [
        'ok' => true,
        'sent' => $sent,
        'failed' => $failed,
        'skipped' => $skipped,
        'last_error' => $lastError,
        'message' => $msg,
        'actor' => mb_substr(trim($actor), 0, 160),
    ];
    if ($warning !== '') {
        $out['warning'] = $warning;
    }
    return $out;
}

/**
 * @return array{ok:bool,error?:string}
 */
function accEmergencyClose(PDO $pdo, int $branchId): array
{
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva.'];
    }
    $pdo->prepare(
        "UPDATE emergency_events SET status = 'closed', closed_at = ? WHERE id = ?"
    )->execute([accNow(), (int) $event['id']]);
    return ['ok' => true];
}

/**
 * Destinatari: responsabili azienda (+ operatori con privilegio emergenza) della company della sede.
 *
 * @return list<array{email:string,full_name:string}>
 */
function accEmergencyManagerRecipients(PDO $pdo, int $branchId): array
{
    $companyId = 0;
    if ($branchId > 0) {
        $st = $pdo->prepare('SELECT company_id FROM branches WHERE id = ? LIMIT 1');
        $st->execute([$branchId]);
        $companyId = (int) ($st->fetchColumn() ?: 0);
    }
    if ($companyId <= 0 && function_exists('accWorkingCompanyId')) {
        $companyId = accWorkingCompanyId();
    }
    if ($companyId <= 0) {
        return [];
    }

    $st = $pdo->prepare(
        "SELECT full_name, email, role, privileges
         FROM users
         WHERE company_id = ?
           AND status = 'active'
           AND email <> ''"
    );
    $st->execute([$companyId]);
    $out = [];
    $seen = [];
    foreach ($st->fetchAll() ?: [] as $row) {
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
            continue;
        }
        $role = accNormalizeRole((string) ($row['role'] ?? ''));
        $privs = accParsePrivileges((string) ($row['privileges'] ?? ''));
        $isManager = $role === 'company_admin' || in_array('emergency', $privs, true);
        if (!$isManager) {
            continue;
        }
        $seen[$email] = true;
        $out[] = [
            'email' => $email,
            'full_name' => (string) ($row['full_name'] ?? ''),
        ];
    }

    // Anagrafiche con ruoli H&S (RSPP / ASPP / RLS / preposto / addetti)
    try {
        $stP = $pdo->prepare(
            "SELECT full_name, email, safety_roles
             FROM people
             WHERE company_id = ?
               AND (status IS NULL OR status = 'active')
               AND email <> ''
               AND safety_roles <> ''"
        );
        $stP->execute([$companyId]);
        $notifyRoles = ['rspp', 'aspp', 'rls', 'preposto', 'antincendio', 'primo_soccorso', 'evacuazione'];
        foreach ($stP->fetchAll() ?: [] as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
                continue;
            }
            $roles = function_exists('hqParseSafetyRoles')
                ? hqParseSafetyRoles((string) ($row['safety_roles'] ?? ''))
                : [];
            if (!$roles || !array_intersect($roles, $notifyRoles)) {
                continue;
            }
            $seen[$email] = true;
            $out[] = [
                'email' => $email,
                'full_name' => (string) ($row['full_name'] ?? ''),
            ];
        }
    } catch (Throwable $e) {
        // colonna safety_roles assente su installazioni non migrate
    }

    return $out;
}

/**
 * @param list<array<string,mixed>> $people
 */
function accEmergencyPeopleMailBlock(array $people, string $emptyLabel): string
{
    if (!$people) {
        return '<p style="margin:0;color:#545857">' . e($emptyLabel) . '</p>';
    }
    $html = '<ul style="margin:0;padding:0 0 0 18px">';
    foreach ($people as $p) {
        $name = trim((string) ($p['display_name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $bits = [];
        $kind = accEmergencyKindLabel((string) ($p['kind'] ?? ''));
        if ($kind !== '') {
            $bits[] = $kind;
        }
        $company = trim((string) ($p['company'] ?? ''));
        if ($company !== '') {
            $bits[] = $company;
        }
        $badge = trim((string) ($p['badge_number'] ?? ''));
        if ($badge !== '') {
            $bits[] = 'Badge n° ' . $badge;
        }
        $place = trim((string) ($p['place_label'] ?? ''));
        if ($place !== '') {
            $area = function_exists('accAreaLabel')
                ? accAreaLabel((string) ($p['area'] ?? 'office'))
                : (((string) ($p['area'] ?? '') === 'warehouse') ? 'Magazzino' : 'Uffici');
            $bits[] = $area . ' — ' . $place;
        }
        $host = trim((string) ($p['host_name'] ?? ''));
        if ($host !== '') {
            $bits[] = 'Referente: ' . $host;
        }
        $how = accEmergencyConfirmLabel((string) ($p['confirm_source'] ?? ''));
        if ($how !== '') {
            $bits[] = $how;
        }
        $assigned = trim((string) ($p['assigned_instruction'] ?? ''));
        if ($assigned !== '') {
            $bits[] = 'Punto: ' . $assigned;
        }
        $html .= '<li style="margin:0 0 8px;line-height:1.45"><strong>' . e($name) . '</strong>';
        if ($bits) {
            $html .= '<br><span style="color:#545857;font-size:13px">' . e(implode(' · ', $bits)) . '</span>';
        }
        $html .= '</li>';
    }
    $html .= '</ul>';
    return $html;
}

/**
 * Invia ai responsabili lo stato della raccolta (punto raccolta, chi controlla, presenti/assenti).
 * Destinatari: company_admin (+ legacy admin) e utenti con privilegio emergency della company della sede.
 * Invio: accSendMailRich → hqMailSend (provider Microsoft / Google / SMTP).
 *
 * Collaudo locale: MAIL_TEST_MODE=1 + MAIL_TEST_ADMIN_EMAIL in config.local.php;
 * provider ready in Console → Autenticazione aziendale; avvia raccolta → «Invia e-mail ai responsabili».
 * Collaudo cloud: stesso flusso senza test mode; in caso di errore vedi last_error qui e in auth_mail.
 *
 * @return array{
 *   ok:bool,
 *   error?:string,
 *   last_error?:string,
 *   provider?:string,
 *   sent?:int,
 *   recipients?:list<string>,
 *   warning?:string
 * }
 */
function accEmergencyNotifyManagers(PDO $pdo, int $branchId, string $checkedBy = ''): array
{
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva.'];
    }

    $mailCompanyId = 0;
    try {
        $stCid = $pdo->prepare('SELECT company_id FROM branches WHERE id = ? LIMIT 1');
        $stCid->execute([$branchId]);
        $mailCompanyId = (int) ($stCid->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $mailCompanyId = 0;
    }
    if ($mailCompanyId <= 0 && function_exists('hqCompanyIdFromBranchId')) {
        $mailCompanyId = hqCompanyIdFromBranchId($pdo, $branchId);
    }
    if ($mailCompanyId <= 0 && function_exists('accWorkingCompanyId')) {
        $mailCompanyId = (int) accWorkingCompanyId();
    }

    // Preferisci posta del tenant; se non attiva, fallback Posta Core-One (SaaS senza SMTP cliente).
    $mailScope = $mailCompanyId > 0 ? $mailCompanyId : 0;
    $usedFallback = false;
    if ($mailCompanyId > 0 && function_exists('hqMailIsReady') && !hqMailIsReady($pdo, $mailCompanyId)) {
        if (hqMailIsReady($pdo, 0)) {
            $mailScope = 0;
            $usedFallback = true;
        }
    }

    $providerStatus = function_exists('hqMailProviderStatus')
        ? hqMailProviderStatus($pdo, $mailScope)
        : ['provider' => '', 'label' => '', 'ready' => false];
    if (!function_exists('hqMailIsReady') || !hqMailIsReady($pdo, $mailScope)) {
        $msg = function_exists('hqMailNotReadyMessage')
            ? hqMailNotReadyMessage($pdo, $mailCompanyId > 0 ? $mailCompanyId : null)
            : 'Posta non configurata: apri Console → Autenticazione aziendale.';
        if (function_exists('hqMailLogWrite')) {
            hqMailLogWrite(
                $pdo,
                'responsabili@hostiq.local',
                'Emergenza — invio non partito',
                ['ok' => false, 'error' => $msg],
                (string) ($providerStatus['provider'] ?? ''),
                'emergency_managers',
                $mailCompanyId > 0 ? $mailCompanyId : null
            );
        }
        return [
            'ok' => false,
            'error' => $msg,
            'last_error' => function_exists('hqMailLastError') ? hqMailLastError($pdo, $mailScope) : '',
            'provider' => (string) ($providerStatus['provider'] ?? ''),
        ];
    }

    $recipients = accEmergencyManagerRecipients($pdo, $branchId);
    if (!$recipients) {
        return [
            'ok' => false,
            'error' => 'Nessun destinatario: serve almeno un utente attivo con email '
                . '(ruolo responsabile azienda oppure privilegio «Punto di raccolta»).',
            'provider' => (string) ($providerStatus['provider'] ?? ''),
        ];
    }

    if (!function_exists('accSendMailRich')) {
        return [
            'ok' => false,
            'error' => 'Modulo invio posta non disponibile.',
            'provider' => (string) ($providerStatus['provider'] ?? ''),
        ];
    }

    $people = accEmergencyPeople($pdo, (int) $event['id']);
    $missing = [];
    $safe = [];
    foreach ($people as $p) {
        if (($p['status'] ?? '') === 'safe') {
            $safe[] = $p;
        } else {
            $missing[] = $p;
        }
    }

    $branchName = accBranchName($branchId);
    $assembly = function_exists('hqAssemblyPointsLabel')
        ? hqAssemblyPointsLabel($pdo, $branchId)
        : '';
    if ($assembly === '') {
        $assembly = trim((string) ($event['assembly_point'] ?? ''));
    }
    if ($assembly === '') {
        $assembly = function_exists('hqBranchAssemblyPoint')
            ? hqBranchAssemblyPoint($pdo, $branchId)
            : accAssemblyPoint($pdo);
    }
    $startedBy = trim((string) ($event['started_by'] ?? ''));
    $startedAt = accFormatTime((string) ($event['started_at'] ?? ''));
    $checkedBy = trim($checkedBy);
    if ($checkedBy === '') {
        $checkedBy = $startedBy !== '' ? $startedBy : 'Operatore';
    }
    $sentAt = accFormatTime(accNow());
    $nMissing = count($missing);
    $nSafe = count($safe);
    $nTotal = count($people);

    $subject = 'Emergenza — raccolta ' . $branchName
        . ': ' . $nMissing . ' da recuperare, ' . $nSafe . ' al sicuro';

    $text = "Raccolta emergenza — {$branchName}\n"
        . 'Punti di raccolta: ' . ($assembly !== '' ? $assembly : 'non impostato') . "\n"
        . 'Avviata da: ' . ($startedBy !== '' ? $startedBy : '—')
        . ($startedAt !== '' ? " alle {$startedAt}" : '') . "\n"
        . "Controllata / inviata da: {$checkedBy} alle {$sentAt}\n\n"
        . "Riepilogo: {$nTotal} in elenco · {$nMissing} da recuperare · {$nSafe} al sicuro\n\n"
        . "DA RECUPERARE ({$nMissing})\n";
    foreach ($missing as $p) {
        $assigned = trim((string) ($p['assigned_instruction'] ?? ''));
        $text .= '- ' . trim((string) ($p['display_name'] ?? ''))
            . ($assigned !== '' ? ' — ' . $assigned : '') . "\n";
    }
    if (!$missing) {
        $text .= "- (nessuno)\n";
    }
    $text .= "\nAL SICURO ({$nSafe})\n";
    foreach ($safe as $p) {
        $assigned = trim((string) ($p['assigned_instruction'] ?? ''));
        $text .= '- ' . trim((string) ($p['display_name'] ?? ''))
            . ($assigned !== '' ? ' — ' . $assigned : '') . "\n";
    }
    if (!$safe) {
        $text .= "- (nessuno)\n";
    }

    $intro = '<p style="margin:0 0 12px">Stato aggiornato della <strong>raccolta emergenza</strong> per '
        . '<strong>' . e($branchName) . '</strong>.</p>'
        . '<p style="margin:0 0 14px;padding:12px 14px;border-radius:12px;background:#fff7ed;border:1px solid #fed7aa">'
        . '<strong>Punti di raccolta:</strong> '
        . e($assembly !== '' ? $assembly : 'non impostato')
        . '</p>'
        . '<p style="margin:0 0 6px;color:#545857;font-size:14px">Avviata da <strong style="color:#1a1f1c">'
        . e($startedBy !== '' ? $startedBy : '—') . '</strong>'
        . ($startedAt !== '' ? ' alle ' . e($startedAt) : '') . '.</p>'
        . '<p style="margin:0 0 16px;color:#545857;font-size:14px">Elenco presenti/assenti controllato e inviato da '
        . '<strong style="color:#1a1f1c">' . e($checkedBy) . '</strong> alle ' . e($sentAt) . '.</p>'
        . '<p style="margin:0 0 18px"><strong>' . (int) $nTotal . '</strong> in elenco · '
        . '<span style="color:#c2410c"><strong>' . (int) $nMissing . '</strong> da recuperare</span> · '
        . '<span style="color:#15803d"><strong>' . (int) $nSafe . '</strong> al sicuro</span></p>'
        . '<h2 style="margin:0 0 8px;font-size:16px;color:#c2410c">Da recuperare</h2>'
        . accEmergencyPeopleMailBlock($missing, 'Nessuno da recuperare.')
        . '<h2 style="margin:18px 0 8px;font-size:16px;color:#15803d">Al sicuro</h2>'
        . accEmergencyPeopleMailBlock($safe, 'Nessuno ancora al sicuro.');

    $details = [
        ['label' => 'Sede', 'value' => $branchName],
        ['label' => 'Punti di raccolta', 'value' => $assembly !== '' ? $assembly : 'non impostato'],
        ['label' => 'Avviata da', 'value' => ($startedBy !== '' ? $startedBy : '—') . ($startedAt !== '' ? ' · ' . $startedAt : '')],
        ['label' => 'Controllata da', 'value' => $checkedBy . ' · ' . $sentAt],
        ['label' => 'Da recuperare', 'value' => (string) $nMissing],
        ['label' => 'Al sicuro', 'value' => (string) $nSafe],
    ];

    $html = accMailBrandedHtml(
        'Raccolta emergenza',
        $intro,
        $details,
        'Ricevi questa mail perché sei responsabile aziendale o hai il privilegio punto di raccolta.',
        true,
        $mailCompanyId > 0 ? $mailCompanyId : null
    );
    $inline = [];
    $logo = function_exists('accMailLogoPath')
        ? accMailLogoPath($pdo, $mailCompanyId > 0 ? $mailCompanyId : null)
        : '';
    if ($logo !== '' && function_exists('accMailLogoCidName')) {
        $cidName = accMailLogoCidName($logo);
        $inline[] = [
            'path' => $logo,
            'name' => $cidName,
            'mime' => function_exists('accCompanyLogoMime') ? accCompanyLogoMime($logo) : 'image/png',
            'inline' => true,
            'contentId' => $cidName,
        ];
    }

    $sent = 0;
    $failed = 0;
    $sentTo = [];
    $lastSendError = '';
    foreach ($recipients as $r) {
        // accSendMailRich applica MAIL_TEST_MODE e instrada a hqMailSend (provider aziendale).
        $result = accSendMailRich(
            $r['email'],
            $subject,
            $text,
            $html,
            [],
            $inline,
            $mailScope,
            'emergency_managers'
        );
        if (!empty($result['ok'])) {
            $sent++;
            $sentTo[] = $r['email'];
        } else {
            $failed++;
            $err = trim((string) ($result['error'] ?? ''));
            if ($err !== '') {
                $lastSendError = $err;
            }
        }
    }

    $storedLast = function_exists('hqMailLastError') ? hqMailLastError($pdo, $mailScope) : '';
    if ($storedLast !== '') {
        $lastSendError = $storedLast;
    }
    $providerId = (string) ($providerStatus['provider'] ?? '');

    if ($sent === 0) {
        $error = 'Invio non riuscito.';
        if ($lastSendError !== '') {
            $error .= ' ' . $lastSendError;
        } else {
            $error .= ' Verifica Autenticazione aziendale (Microsoft / Google / SMTP).';
        }
        return [
            'ok' => false,
            'error' => $error,
            'last_error' => $lastSendError,
            'provider' => $providerId,
            'sent' => 0,
            'recipients' => [],
        ];
    }

    $out = [
        'ok' => true,
        'sent' => $sent,
        'recipients' => $sentTo,
        'provider' => $providerId,
        'mail_fallback' => $usedFallback,
    ];
    if ($failed > 0) {
        $warn = "Inviate {$sent} email; {$failed} destinazioni non riuscite.";
        if ($lastSendError !== '') {
            $warn .= ' Ultimo errore: ' . $lastSendError;
        }
        $out['warning'] = $warn;
        $out['last_error'] = $lastSendError;
    } elseif ($usedFallback) {
        $out['message'] = 'Email inviata a ' . $sent . ' responsabil'
            . ($sent === 1 ? 'e' : 'i')
            . ' via Posta Core-One (posta aziendale del cliente non attiva).';
    }
    return $out;
}

/**
 * @return array{ok:bool,error?:string,person?:array}
 */
function accEmergencyMark(
    PDO $pdo,
    int $personId,
    string $source,
    string $by = '',
    string $musterPoint = ''
): array {
    if (!in_array($source, ['manual', 'rfid'], true)) {
        return ['ok' => false, 'error' => 'Origine conferma non valida.'];
    }
    $st = $pdo->prepare('SELECT * FROM emergency_people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'Persona non trovata.'];
    }
    $ev = $pdo->prepare("SELECT id FROM emergency_events WHERE id = ? AND status = 'active' LIMIT 1");
    $ev->execute([(int) $person['event_id']]);
    if (!$ev->fetch()) {
        return ['ok' => false, 'error' => 'La raccolta non è più attiva.'];
    }

    $prev = (string) ($person['confirm_source'] ?? '');
    $next = $source;
    if ($prev === 'both' || ($prev !== '' && $prev !== $source)) {
        $next = 'both';
    }
    $point = trim($musterPoint);
    if ($point === '') {
        $point = (string) ($person['muster_point'] ?? '');
    }
    if ($point === '') {
        $stEv = $pdo->prepare('SELECT assembly_point FROM emergency_events WHERE id = ?');
        $stEv->execute([(int) $person['event_id']]);
        $point = (string) ($stEv->fetchColumn() ?: '');
    }

    $pdo->prepare(
        "UPDATE emergency_people
         SET status = 'safe', confirm_source = ?, confirmed_at = ?, confirmed_by = ?, muster_point = ?
         WHERE id = ?"
    )->execute([
        $next,
        accNow(),
        mb_substr(trim($by), 0, 160),
        mb_substr($point, 0, 255),
        $personId,
    ]);

    $st->execute([$personId]);
    return ['ok' => true, 'person' => $st->fetch() ?: $person];
}

/**
 * @return array{ok:bool,error?:string,person?:array}
 */
function accEmergencyUnmark(PDO $pdo, int $personId): array
{
    $st = $pdo->prepare('SELECT * FROM emergency_people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'Persona non trovata.'];
    }
    $ev = $pdo->prepare("SELECT id FROM emergency_events WHERE id = ? AND status = 'active' LIMIT 1");
    $ev->execute([(int) $person['event_id']]);
    if (!$ev->fetch()) {
        return ['ok' => false, 'error' => 'La raccolta non è più attiva.'];
    }
    $pdo->prepare(
        "UPDATE emergency_people
         SET status = 'missing', confirm_source = '', confirmed_at = NULL, confirmed_by = '', muster_point = ''
         WHERE id = ?"
    )->execute([$personId]);
    $st->execute([$personId]);
    return ['ok' => true, 'person' => $st->fetch() ?: $person];
}

/**
 * Read RFID al punto di raccolta durante emergenza attiva.
 *
 * @return array{ok:bool,error?:string,matched?:bool,person?:array}
 */
function accEmergencyRfidRead(PDO $pdo, int $branchId, string $rfidCode, string $musterPoint = ''): array
{
    $code = accRfidNormalizeCode($rfidCode);
    if ($code === '') {
        return ['ok' => false, 'error' => 'Codice RFID mancante.'];
    }
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva.'];
    }
    $st = $pdo->prepare(
        'SELECT * FROM emergency_people WHERE event_id = ? AND rfid_code = ? LIMIT 1'
    );
    $st->execute([(int) $event['id'], $code]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => true, 'matched' => false, 'error' => 'Badge non in elenco raccolta.'];
    }
    $marked = accEmergencyMark($pdo, (int) $person['id'], 'rfid', 'Antenna RFID', $musterPoint);
    if (empty($marked['ok'])) {
        return $marked;
    }
    return ['ok' => true, 'matched' => true, 'person' => $marked['person'] ?? $person];
}

/**
 * Persona trovata al punto di raccolta ma assente dall’elenco (senza badge / non in sede).
 *
 * @return array{ok:bool,error?:string,person?:array}
 */
function accEmergencyAddExtra(
    PDO $pdo,
    int $branchId,
    string $name,
    string $by = '',
    string $musterPoint = '',
    string $company = ''
): array {
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Indica il nominativo.'];
    }
    $event = accEmergencyActive($pdo, $branchId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Nessuna raccolta attiva.'];
    }
    $point = trim($musterPoint) !== '' ? trim($musterPoint) : (string) ($event['assembly_point'] ?? '');
    $key = 'extra:' . bin2hex(random_bytes(8));
    $pdo->prepare(
        "INSERT INTO emergency_people (
            event_id, person_key, kind, display_name, company, status, confirm_source,
            muster_point, confirmed_at, confirmed_by
         ) VALUES (?, ?, 'other', ?, ?, 'safe', 'manual', ?, ?, ?)"
    )->execute([
        (int) $event['id'],
        $key,
        $name,
        trim($company),
        mb_substr($point, 0, 255),
        accNow(),
        mb_substr(trim($by), 0, 160),
    ]);
    $id = (int) $pdo->lastInsertId();
    $st = $pdo->prepare('SELECT * FROM emergency_people WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true, 'person' => $st->fetch() ?: null];
}

/**
 * Payload JSON per tablet / antenne.
 *
 * @return array<string,mixed>
 */
function accEmergencyState(PDO $pdo, int $branchId): array
{
    $event = accEmergencyActive($pdo, $branchId);
    if ($event) {
        accEmergencySyncInside($pdo, $branchId);
    }
    $people = $event ? accEmergencyPeople($pdo, (int) $event['id']) : [];
    $missing = [];
    $safe = [];
    foreach ($people as $p) {
        if (($p['status'] ?? '') === 'safe') {
            $safe[] = $p;
        } else {
            $missing[] = $p;
        }
    }
    $preview = [];
    $previewBreakdown = ['inside' => 0, 'employees' => 0];
    $presenzeMeta = accPresenzeMeta();
    if (!$event) {
        foreach (accInside($pdo, $branchId) as $visit) {
            $kind = (($visit['category'] ?? '') === 'consultant') ? 'consultant' : 'visitor';
            // Badge permanente fornitore/consulente già in visita: etichetta più chiara
            if (!empty($visit['rfid_badge_id'])) {
                $rb = accRfidBadgeById($pdo, (int) $visit['rfid_badge_id']);
                $hk = (string) ($rb['holder_kind'] ?? '');
                if (in_array($hk, ['supplier', 'consultant'], true)) {
                    $kind = $hk;
                }
            }
            $preview[] = [
                'display_name' => (string) ($visit['visitor_name'] ?? ''),
                'kind' => $kind,
                'company' => (string) ($visit['company'] ?? ''),
                'place_label' => (string) ($visit['place_label'] ?? ''),
                'host_name' => (string) ($visit['host_name'] ?? ''),
                'source' => 'inside',
            ];
            $previewBreakdown['inside']++;
        }

        $onsite = accPresenzeOnsite($branchId);
        $presenzeMeta = accPresenzeMeta($onsite);
        if (!empty($onsite['ok']) && !empty($onsite['configured'])) {
            foreach (array_slice($onsite['people'] ?? [], 0, 200) as $p) {
                $preview[] = [
                    'display_name' => (string) ($p['display_name'] ?? ''),
                    'kind' => 'employee',
                    'company' => (string) (($p['matricola'] ?? '') !== '' ? $p['matricola'] : ($p['email'] ?? '')),
                    'place_label' => (string) ($p['last_entry'] ?? ''),
                    'host_name' => '',
                    'badge_number' => '',
                    'source' => 'presenze',
                ];
                $previewBreakdown['employees']++;
            }
        }
    }

    return [
        'branch_id' => $branchId,
        'branch_name' => $branchId > 0 ? accBranchName($branchId) : '',
        'assembly_point' => function_exists('hqAssemblyPointsLabel')
            ? hqAssemblyPointsLabel($pdo, $branchId)
            : ($event
                ? (string) ($event['assembly_point'] ?? '')
                : (function_exists('hqBranchAssemblyPoint')
                    ? hqBranchAssemblyPoint($pdo, $branchId)
                    : accAssemblyPoint($pdo))),
        'muster_photo_url' => function_exists('hqBranchMusterPhotoPublicUrl')
            ? hqBranchMusterPhotoPublicUrl($pdo, $branchId)
            : '',
        'active' => (bool) $event,
        'started_at' => $event ? accFormatWhen((string) ($event['started_at'] ?? '')) : '',
        'event' => $event,
        'counts' => [
            'missing' => count($missing),
            'safe' => count($safe),
            'total' => count($people),
            'preview' => count($preview),
            'preview_inside' => $previewBreakdown['inside'],
            'preview_employees' => $previewBreakdown['employees'],
        ],
        'missing' => $missing,
        'safe' => $safe,
        'preview' => $preview,
        'presenze' => $presenzeMeta,
        'whatsapp' => [
            'ready' => function_exists('hqWhatsAppIsReady') && hqWhatsAppIsReady($pdo),
            'alert_mode' => function_exists('hqBranchAlertMode') ? hqBranchAlertMode($pdo, $branchId) : 'button',
            'has_photo' => function_exists('hqBranchMusterPhotoPath') && hqBranchMusterPhotoPath($pdo, $branchId) !== '',
            'has_message' => function_exists('hqBranchAlertMessage') && hqBranchAlertMessage($pdo, $branchId) !== '',
        ],
        'server_time' => date('H:i:s'),
    ];
}
