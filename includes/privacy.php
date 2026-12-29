<?php

declare(strict_types=1);

function accPrivacyDefaultNotice(?PDO $pdo = null): string
{
    $base = function_exists('__')
        ? __('privacy.default')
        : ('I dati raccolti al check-in (nome, contatti, referente e luogo della visita) sono trattati '
            . 'dal titolare del trattamento per la gestione degli accessi in sede e la sicurezza delle persone. '
            . 'I dati sono conservati per il periodo indicato nelle impostazioni aziendali e poi anonimizzati o cancellati. '
            . 'Puoi esercitare i diritti previsti dal Regolamento UE 2016/679 rivolgendoti alla reception o al titolare.');
    if (!$pdo instanceof PDO || !function_exists('hqLegalCommercialParty')) {
        return $base;
    }
    $co = function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null;
    $comm = hqLegalCommercialParty($pdo, $co);
    if (($comm['mode'] ?? '') !== 'partner') {
        return $base . ' ' . (function_exists('__') ? __('privacy.default_core') : 'Il servizio HostIQ è erogato con infrastruttura Core-One.');
    }
    $partner = (string) ($comm['legal_name'] ?: $comm['brand']);
    $priv = trim((string) ($comm['privacy_email'] ?? ''));
    if (function_exists('__')) {
        return $base . ' ' . __('privacy.default_partner', [
            'partner' => $partner,
            'email' => $priv !== '' ? ' — ' . $priv : '',
        ]);
    }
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
    if (function_exists('hqEnsureTenantSchema')) {
        hqEnsureTenantSchema($pdo);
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
        "UPDATE people SET full_name = ?, company = '', email = '', phone = ?, user_id = NULL WHERE id = ?"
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

/**
 * Pacchetto export DSAR (art. 15/20) per un’anagrafica — solo uso admin/controller.
 *
 * @return array{ok:bool,error?:string,payload?:array<string,mixed>}
 */
function accExportPersonData(PDO $pdo, int $personId, int $companyId = 0): array
{
    if ($personId <= 0) {
        return ['ok' => false, 'error' => 'Persona non valida.'];
    }
    $st = $pdo->prepare('SELECT * FROM people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch(PDO::FETCH_ASSOC);
    if (!$person) {
        return ['ok' => false, 'error' => 'Anagrafica non trovata.'];
    }
    if ($companyId > 0 && (int) ($person['company_id'] ?? 0) !== $companyId) {
        return ['ok' => false, 'error' => 'Anagrafica non appartenente a questa azienda.'];
    }

    $vis = $pdo->prepare(
        'SELECT id, status, visitor_name, visitor_email, visitor_phone, company, host_name, host_email, host_phone,
                place_label, area, category, checked_in_at, checked_out_at, expected_until, created_at,
                privacy_ack_at, privacy_ack_by, anonymized_at, invite_code
         FROM visits WHERE person_id = ? ORDER BY id DESC LIMIT 500'
    );
    $vis->execute([$personId]);
    $visits = $vis->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $acks = [];
    if ($visits) {
        $ids = array_map(static fn ($v) => (int) ($v['id'] ?? 0), $visits);
        $ids = array_values(array_filter($ids));
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $ackSt = $pdo->prepare(
                "SELECT visit_id, ack_name, source, gate_id, acknowledged_at FROM privacy_acks WHERE visit_id IN ($in)"
            );
            $ackSt->execute($ids);
            $acks = $ackSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }

    $badges = [];
    try {
        $bSt = $pdo->prepare(
            'SELECT id, badge_number, rfid_code, category, status, created_at FROM rfid_badges WHERE person_id = ? LIMIT 50'
        );
        $bSt->execute([$personId]);
        $badges = $bSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $badges = [];
    }

    $safePerson = $person;
    unset($safePerson['password'], $safePerson['password_hash']);

    return [
        'ok' => true,
        'payload' => [
            'exported_at' => function_exists('accNow') ? accNow() : date('c'),
            'export_version' => '1',
            'person' => $safePerson,
            'visits' => $visits,
            'privacy_acks' => $acks,
            'rfid_badges' => $badges,
        ],
    ];
}

/** Render checkbox + notice for kiosk/reception forms. */
function accRenderPrivacyAck(PDO $pdo, bool $checked = false): void
{
    $custom = trim(accSetting($pdo, 'privacy_notice', ''));
    $notice = $custom !== '' && currentLocale() === 'it'
        ? $custom
        : ($custom !== '' && currentLocale() !== 'it' ? accPrivacyDefaultNotice($pdo) : accPrivacyNoticeText($pdo));
    $company = accCompany($pdo);
    $comm = function_exists('hqLegalCommercialParty')
        ? hqLegalCommercialParty($pdo, function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null)
        : null;
    ?>
    <fieldset class="privacy-ack">
        <legend><?php echo e(__('privacy.legend')); ?></legend>
        <p class="privacy-ack-text"><?php echo e($notice); ?></p>
        <?php if ($company !== ''): ?>
            <p class="hint"><?php echo e(__('privacy.controller', ['company' => $company])); ?></p>
        <?php endif; ?>
        <?php if (is_array($comm) && ($comm['mode'] ?? '') === 'partner'): ?>
            <p class="hint">
                <?php echo e(__('privacy.partner', ['partner' => (string) $comm['legal_name']])); ?>
            </p>
        <?php endif; ?>
        <p class="hint">
            <a href="<?php echo e(accAppUrl('legal/privacy.php')); ?>" target="_blank" rel="noopener"><?php echo e(__('privacy.full')); ?></a>
        </p>
        <label class="choice">
            <input type="checkbox" name="privacy_ack" value="1" required <?php echo $checked ? 'checked' : ''; ?>>
            <span><strong><?php echo e(__('privacy.ack')); ?></strong><small><?php echo e(__('privacy.ack_help')); ?></small></span>
        </label>
    </fieldset>
    <?php
}
