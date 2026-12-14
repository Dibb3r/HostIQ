<?php

declare(strict_types=1);

function accPrivacyDefaultNotice(?PDO $pdo = null): string
{
    $base = 'I dati raccolti al check-in (nome, contatti, referente e luogo della visita) sono trattati '
        . 'dal titolare del trattamento per la gestione degli accessi in sede e la sicurezza delle persone. '
        . 'I dati sono conservati per il periodo indicato nelle impostazioni aziendali e poi anonimizzati o cancellati. '
        . 'Puoi esercitare i diritti previsti dal Regolamento UE 2016/679 rivolgendoti alla reception o al titolare.';
    if (!$pdo instanceof PDO || !function_exists('hqLegalCommercialParty')) {
        return $base;
    }
    $co = function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null;
    $comm = hqLegalCommercialParty($pdo, $co);
    if (($comm['mode'] ?? '') !== 'partner') {
        return $base . ' Il servizio HostIQ è erogato con infrastruttura Core-One.';
    }
    $partner = (string) ($comm['legal_name'] ?: $comm['brand']);
    $priv = trim((string) ($comm['privacy_email'] ?? ''));
    $extra = ' Per l’erogazione del servizio HostIQ i dati possono essere trattati anche da '
        . $partner . ' (responsabile / fornitore commerciale)'
        . ($priv !== '' ? ' — ' . $priv : '')
        . ' e da Core-One Srl quale sub-responsabile dell’infrastruttura cloud.';
    return $base . $extra;
}

function accPrivacyNoticeText(PDO $pdo): string
{
    $text = trim(accSetting($pdo, 'privacy_notice', ''));
    return $text !== '' ? $text : accPrivacyDefaultNotice($pdo);
}

function accPrivacyRetentionDays(PDO $pdo): int
{
    $days = (int) accSetting($pdo, 'privacy_retention_days', '365');
    if ($days < 1) {
        return 365;
    }
    if ($days > 3650) {
        return 3650;
    }
    return $days;
}

/** @return 'anonymize'|'delete' */
function accPrivacyRetentionMode(PDO $pdo): string
{
    $mode = strtolower(trim(accSetting($pdo, 'privacy_retention_mode', 'anonymize')));
    return $mode === 'delete' ? 'delete' : 'anonymize';
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,error?:string}
 */
function accRequirePrivacyAck(array $in, bool $required = true): array
{
    if (!$required) {
        return ['ok' => true];
    }
    $ack = $in['privacy_ack'] ?? null;
    if ($ack === '1' || $ack === 1 || $ack === true || $ack === 'on') {
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => 'Per continuare devi confermare di aver letto l\'informativa privacy.'];
}

function accRecordPrivacyAck(
    PDO $pdo,
    int $visitId,
    string $ackName,
    string $source = 'kiosk',
    ?int $gateId = null,
    ?int $personId = null
): void {
    if ($visitId <= 0) {
        return;
    }
    $ackName = mb_substr(trim($ackName), 0, 160);
    $now = accNow();
    $source = preg_replace('/[^a-z0-9_]/i', '', $source) ?: 'kiosk';
    $pdo->prepare(
        'UPDATE visits SET privacy_ack_at = COALESCE(privacy_ack_at, ?), privacy_ack_by = IF(privacy_ack_by = \'\', ?, privacy_ack_by) WHERE id = ?'
    )->execute([$now, $ackName, $visitId]);

    $st = $pdo->prepare('SELECT id FROM privacy_acks WHERE visit_id = ? LIMIT 1');
    $st->execute([$visitId]);
    if ($st->fetch()) {
        return;
    }
    $pdo->prepare(
        'INSERT INTO privacy_acks (visit_id, person_id, ack_name, source, gate_id, acknowledged_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $visitId,
        $personId,
        $ackName,
        $source,
        $gateId,
        $now,
    ]);
}

/**
 * Soft-anonymize a single visit (keeps operational timestamps/place/status).
 * @return array{ok:bool,error?:string,visit?:array}
 */
function accAnonymizeVisit(PDO $pdo, int $visitId): array
{
    $visit = accVisitById($pdo, $visitId);
    if (!$visit) {
        return ['ok' => false, 'error' => 'Visita non trovata.'];
    }
    if (!empty($visit['anonymized_at'])) {
        return ['ok' => true, 'visit' => $visit];
    }
    if (($visit['status'] ?? '') === 'in') {
        return ['ok' => false, 'error' => 'Chiudi prima la presenza in sede, poi anonimizza.'];
    }

    $label = 'Anonimizzato #' . $visitId;
    $now = accNow();
    $pdo->prepare(
        "UPDATE visits SET
            visitor_name = ?, visitor_email = '', visitor_phone = '', company = '', notes = '',
            privacy_ack_by = '', person_id = NULL, invite_code = NULL,
            anonymized_at = ?
         WHERE id = ?"
    )->execute([$label, $now, $visitId]);
    $pdo->prepare('UPDATE privacy_acks SET ack_name = \'\' WHERE visit_id = ?')->execute([$visitId]);

    $fresh = accVisitById($pdo, $visitId);
    return ['ok' => true, 'visit' => $fresh];
}

/**
 * Soft-anonymize a person and their closed visits.
 * @return array{ok:bool,error?:string,visits?:int,person_id?:int}
 */
function accAnonymizePerson(PDO $pdo, int $personId): array
{
    if ($personId <= 0) {
        return ['ok' => false, 'error' => 'Persona non valida.'];
    }
    $st = $pdo->prepare('SELECT * FROM people WHERE id = ?');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'Anagrafica non trovata.'];
    }

    $open = $pdo->prepare("SELECT id FROM visits WHERE person_id = ? AND status = 'in' LIMIT 1");
    $open->execute([$personId]);
    if ($open->fetch()) {
        return ['ok' => false, 'error' => 'La persona risulta ancora in sede: chiudi la visita prima di anonimizzare.'];
    }

    $pdo->prepare(
        "UPDATE people SET full_name = ?, company = '', email = '', phone = ? WHERE id = ?"
    )->execute(['Anonimizzato #' . $personId, '', $personId]);

    $ids = $pdo->prepare(
        "SELECT id FROM visits WHERE person_id = ? AND status <> 'in' AND anonymized_at IS NULL"
    );
    $ids->execute([$personId]);
    $visitIds = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $done = 0;
    foreach ($visitIds as $vid) {
        $res = accAnonymizeVisit($pdo, $vid);
        if (!empty($res['ok'])) {
            $done++;
        }
    }

    return ['ok' => true, 'person_id' => $personId, 'visits' => $done];
}

/**
 * Find closed visits past retention, then anonymize or delete.
 * @return array{ok:bool,mode:string,days:int,candidates:int,processed:int,error?:string}
 */
function accPurgeExpiredVisits(PDO $pdo, ?int $days = null, ?string $mode = null): array
{
    $days = $days ?? accPrivacyRetentionDays($pdo);
    if ($days < 1) {
        $days = 365;
    }
    $mode = $mode ?? accPrivacyRetentionMode($pdo);
    $mode = $mode === 'delete' ? 'delete' : 'anonymize';

    $cutoff = (new DateTimeImmutable('now', accTimezone()))
        ->modify('-' . $days . ' days')
        ->format('Y-m-d H:i:s');

    $st = $pdo->prepare(
        "SELECT id FROM visits
         WHERE status IN ('out','cancelled','expected')
           AND anonymized_at IS NULL
           AND COALESCE(checked_out_at, checked_in_at, expected_until, created_at) < ?
         ORDER BY id ASC
         LIMIT 2000"
    );
    $st->execute([$cutoff]);
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $processed = 0;

    foreach ($ids as $id) {
        if ($mode === 'delete') {
            try {
                $pdo->prepare('DELETE FROM privacy_acks WHERE visit_id = ?')->execute([$id]);
                $pdo->prepare('UPDATE rfid_badges SET visit_id = NULL WHERE visit_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM visits WHERE id = ? AND status <> \'in\'')->execute([$id]);
                if ($pdo->rowCount() > 0) {
                    $processed++;
                }
            } catch (Throwable $e) {
                // continua con le altre
            }
            continue;
        }
        $res = accAnonymizeVisit($pdo, $id);
        if (!empty($res['ok'])) {
            $processed++;
        }
    }

    return [
        'ok' => true,
        'mode' => $mode,
        'days' => $days,
        'candidates' => count($ids),
        'processed' => $processed,
    ];
}

/** Render checkbox + notice for kiosk/reception forms. */
function accRenderPrivacyAck(PDO $pdo, bool $checked = false): void
{
    $notice = accPrivacyNoticeText($pdo);
    $company = accCompany($pdo);
    $comm = function_exists('hqLegalCommercialParty')
        ? hqLegalCommercialParty($pdo, function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null)
        : null;
    ?>
    <fieldset class="privacy-ack">
        <legend>Informativa privacy</legend>
        <p class="privacy-ack-text"><?php echo e($notice); ?></p>
        <?php if ($company !== ''): ?>
            <p class="hint">Titolare del trattamento: <strong><?php echo e($company); ?></strong></p>
        <?php endif; ?>
        <?php if (is_array($comm) && ($comm['mode'] ?? '') === 'partner'): ?>
            <p class="hint">
                Fornitore commerciale: <strong><?php echo e((string) $comm['legal_name']); ?></strong>
                · Infrastruttura: <strong>Core-One</strong> (sub-responsabile)
            </p>
        <?php endif; ?>
        <label class="choice">
            <input type="checkbox" name="privacy_ack" value="1" required <?php echo $checked ? 'checked' : ''; ?>>
            <span><strong>Ho letto e compreso l'informativa</strong><small>Obbligatorio per completare il check-in</small></span>
        </label>
    </fieldset>
    <?php
}
