<?php

declare(strict_types=1);

/**
 * Soft alert + grace 7 giorni: oltre il piano, le anagrafiche billabili più recenti
 * vengono bloccate automaticamente se il tenant non regolarizza.
 */

function hqUsersOverageGraceDays(): int
{
    return 7;
}

/** @return list<string> */
function hqPeopleBillableCategories(): array
{
    return ['employee', 'supplier', 'client', 'consultant'];
}

function hqPersonIsBlocked(array|false|null $person): bool
{
    if (!$person || !is_array($person)) {
        return false;
    }
    return (($person['status'] ?? 'active') === 'blocked');
}

/** Messaggio errore se anagrafica billabile bloccata per piano; altrimenti null. */
function hqRefuseIfPersonBlocked(PDO $pdo, int $personId): ?string
{
    if ($personId <= 0) {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT status, category, full_name FROM people WHERE id = ? LIMIT 1');
        $st->execute([$personId]);
        $row = $st->fetch();
    } catch (Throwable $e) {
        return null;
    }
    if (!$row || (($row['status'] ?? 'active') !== 'blocked')) {
        return null;
    }
    $cat = (string) ($row['category'] ?? '');
    if (!in_array($cat, hqPeopleBillableCategories(), true)) {
        return null;
    }
    return 'Anagrafica bloccata: supera gli utenti del piano. Regolarizzare il canone o contattare la piattaforma.';
}

/**
 * @param bool $activeOnly solo status=active (uso operativo / slot piano «vivi»)
 */
function hqPeopleBillableCount(PDO $pdo, int $companyId, bool $activeOnly = false): int
{
    if ($companyId <= 0) {
        return 0;
    }
    $cats = hqPeopleBillableCategories();
    $placeholders = implode(',', array_fill(0, count($cats), '?'));
    $sql = "SELECT COUNT(*) FROM people WHERE company_id = ? AND category IN ($placeholders)";
    $args = array_merge([$companyId], $cats);
    if ($activeOnly) {
        $sql .= " AND status = 'active'";
    }
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return (int) $st->fetchColumn();
}

/**
 * Limite utenti fatturati del tenant (billed_users → max_users → piano).
 */
function hqCompanyBilledUserLimit(PDO $pdo, int $companyId): int
{
    if ($companyId <= 0) {
        return 0;
    }
    $co = function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
    if (!$co) {
        return 0;
    }
    $limit = (int) ($co['billed_users'] ?? 0);
    if ($limit <= 0) {
        $limit = (int) ($co['max_users'] ?? 0);
    }
    if ($limit <= 0 && function_exists('hqBillingPlanById')) {
        $planId = (int) ($co['plan_id'] ?? 0);
        $plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : null;
        if (!$plan && function_exists('hqBillingDefaultPlan')) {
            $plan = hqBillingDefaultPlan($pdo);
        }
        $limit = (int) ($plan['included_users'] ?? 0);
    }
    return max(0, $limit);
}

/**
 * Destinatari: platform (Core-One) + company_admin del tenant + billing_email.
 *
 * @return list<array{email:string,full_name:string,kind:string}>
 */
function hqUsersOverageRecipients(PDO $pdo, int $companyId): array
{
    $out = [];
    $seen = [];

    $add = static function (string $email, string $name, string $kind) use (&$out, &$seen): void {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
            return;
        }
        $seen[$email] = true;
        $out[] = [
            'email' => $email,
            'full_name' => $name,
            'kind' => $kind,
        ];
    };

    try {
        $st = $pdo->query(
            "SELECT full_name, email FROM users
             WHERE role = 'platform' AND status = 'active' AND email IS NOT NULL AND email <> ''"
        );
        foreach ($st->fetchAll() ?: [] as $row) {
            $add((string) $row['email'], (string) ($row['full_name'] ?? 'Platform'), 'platform');
        }
    } catch (Throwable $e) {
        // ignore
    }

    if ($companyId > 0) {
        try {
            $st = $pdo->prepare(
                "SELECT full_name, email, role FROM users
                 WHERE company_id = ?
                   AND status = 'active'
                   AND email IS NOT NULL AND email <> ''"
            );
            $st->execute([$companyId]);
            foreach ($st->fetchAll() ?: [] as $row) {
                $role = function_exists('accNormalizeRole')
                    ? accNormalizeRole((string) ($row['role'] ?? ''))
                    : (string) ($row['role'] ?? '');
                if ($role !== 'company_admin' && $role !== 'admin') {
                    continue;
                }
                $add((string) $row['email'], (string) ($row['full_name'] ?? ''), 'company_admin');
            }
        } catch (Throwable $e) {
            // ignore
        }

        $co = function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
        if ($co) {
            $add((string) ($co['billing_email'] ?? ''), (string) ($co['name'] ?? 'Billing'), 'billing');
        }
    }

    return $out;
}

/**
 * @param list<array{email:string,full_name:string,kind:string}> $recipients
 */
function hqUsersOverageSendMail(
    PDO $pdo,
    array $recipients,
    string $subject,
    string $text,
    string $htmlTitle,
    string $htmlBody,
    ?int $companyId = null
): bool {
    $html = function_exists('accMailBrandedHtml')
        ? accMailBrandedHtml($htmlTitle, $htmlBody, [], '', true, $companyId)
        : '<html><body>' . $htmlBody . '</body></html>';
    $sentAny = false;
    foreach ($recipients as $r) {
        try {
            if (function_exists('accSendMailRich')) {
                $res = accSendMailRich($r['email'], $subject, $text, $html);
            } elseif (function_exists('accSendMail')) {
                $res = accSendMail($r['email'], $subject, $text, $html);
            } else {
                $res = ['ok' => false];
            }
            if (!empty($res['ok'])) {
                $sentAny = true;
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    return $sentAny;
}

/** @return list<int> */
function hqPeopleBillableIds(PDO $pdo, int $companyId, string $status, string $order, int $limit): array
{
    if ($companyId <= 0 || $limit <= 0) {
        return [];
    }
    $cats = hqPeopleBillableCategories();
    $placeholders = implode(',', array_fill(0, count($cats), '?'));
    $orderSql = $order === 'oldest'
        ? 'ORDER BY created_at ASC, id ASC'
        : 'ORDER BY created_at DESC, id DESC';
    $st = $pdo->prepare(
        "SELECT id FROM people
         WHERE company_id = ? AND category IN ($placeholders) AND status = ?
         $orderSql
         LIMIT " . (int) $limit
    );
    $st->execute(array_merge([$companyId], $cats, [$status]));
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
}

function hqPeopleSetStatus(PDO $pdo, array $ids, string $status): int
{
    if ($ids === [] || !in_array($status, ['active', 'blocked'], true)) {
        return 0;
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("UPDATE people SET status = ? WHERE id IN ($placeholders)");
    $st->execute(array_merge([$status], $ids));
    return $st->rowCount();
}

/**
 * Allinea active/blocked al limite: tiene attive le più vecchie fino a `limit`.
 *
 * @return array{blocked:int,unblocked:int}
 */
function hqUsersOverageAlignActiveSlots(PDO $pdo, int $companyId, int $limit): array
{
    $active = hqPeopleBillableCount($pdo, $companyId, true);
    $blocked = 0;
    $unblocked = 0;

    if ($active > $limit) {
        $ids = hqPeopleBillableIds($pdo, $companyId, 'active', 'newest', $active - $limit);
        $blocked = hqPeopleSetStatus($pdo, $ids, 'blocked');
    } elseif ($active < $limit) {
        $need = $limit - $active;
        $ids = hqPeopleBillableIds($pdo, $companyId, 'blocked', 'oldest', $need);
        $unblocked = hqPeopleSetStatus($pdo, $ids, 'active');
    }

    return ['blocked' => $blocked, 'unblocked' => $unblocked];
}

function hqUsersOverageClearState(PDO $pdo, int $companyId): void
{
    try {
        $pdo->prepare(
            'UPDATE companies
             SET users_overage_notified = 0,
                 users_overage_since = NULL,
                 users_overage_enforced_notified = 0
             WHERE id = ?'
        )->execute([$companyId]);
    } catch (Throwable $e) {
        // ignore
    }
    // Sblocca eventuali anagrafiche residue
    try {
        $cats = hqPeopleBillableCategories();
        $placeholders = implode(',', array_fill(0, count($cats), '?'));
        $st = $pdo->prepare(
            "UPDATE people SET status = 'active'
             WHERE company_id = ? AND category IN ($placeholders) AND status = 'blocked'"
        );
        $st->execute(array_merge([$companyId], $cats));
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Controlla conteggio vs limite; mail al primo superamento; dopo 7gg blocca le più recenti in eccesso.
 *
 * @return array{
 *   over:bool,
 *   notified:bool,
 *   enforced:bool,
 *   blocked:int,
 *   unblocked:int,
 *   count:int,
 *   active:int,
 *   limit:int,
 *   grace_days:int,
 *   days_over:int,
 *   company?:string
 * }
 */
function hqNotifyUsersOverageIfNeeded(PDO $pdo, int $companyId): array
{
    $empty = [
        'over' => false,
        'notified' => false,
        'enforced' => false,
        'blocked' => 0,
        'unblocked' => 0,
        'count' => 0,
        'active' => 0,
        'limit' => 0,
        'grace_days' => hqUsersOverageGraceDays(),
        'days_over' => 0,
    ];
    if ($companyId <= 0) {
        return $empty;
    }

    if (function_exists('hqEnsureTenantSchema')) {
        hqEnsureTenantSchema($pdo);
    }

    $co = function_exists('hqCompanyById') ? hqCompanyById($pdo, $companyId) : null;
    if (!$co) {
        return $empty;
    }

    $count = hqPeopleBillableCount($pdo, $companyId, false);
    $active = hqPeopleBillableCount($pdo, $companyId, true);
    $limit = hqCompanyBilledUserLimit($pdo, $companyId);
    $companyName = (string) ($co['name'] ?? 'Azienda');
    $grace = hqUsersOverageGraceDays();
    $product = function_exists('accProductName') ? accProductName() : 'HostIQ';

    $base = [
        'over' => false,
        'notified' => false,
        'enforced' => false,
        'blocked' => 0,
        'unblocked' => 0,
        'count' => $count,
        'active' => $active,
        'limit' => $limit,
        'grace_days' => $grace,
        'days_over' => 0,
        'company' => $companyName,
    ];

    if ($limit <= 0) {
        return $base;
    }

    // Regolarizzato (totale ≤ piano): sblocca tutto e resetta stato.
    if ($count <= $limit) {
        $hadOverage = !empty($co['users_overage_notified'])
            || !empty($co['users_overage_since'])
            || $active < $count;
        if ($hadOverage) {
            hqUsersOverageClearState($pdo, $companyId);
            $base['unblocked'] = max(0, $count - $active);
            $base['active'] = $count;
        }
        return $base;
    }

    $base['over'] = true;
    $sinceRaw = $co['users_overage_since'] ?? null;
    $since = is_string($sinceRaw) && $sinceRaw !== '' ? $sinceRaw : null;
    $alreadyNotified = !empty($co['users_overage_notified']) || $since !== null;

    $now = function_exists('accNow') ? accNow() : date('Y-m-d H:i:s');
    $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');

    // Primo superamento: avvia grace + mail.
    if (!$alreadyNotified || $since === null) {
        try {
            $pdo->prepare(
                'UPDATE companies
                 SET users_overage_notified = 1,
                     users_overage_since = ?,
                     users_overage_enforced_notified = 0
                 WHERE id = ?'
            )->execute([$now, $companyId]);
        } catch (Throwable $e) {
            // ignore
        }

        $extra = $count - $limit;
        $subject = $product . ': superamento utenti piano — ' . $companyName;
        $text = "L'azienda «{$companyName}» ha registrato {$count} anagrafiche billabili "
            . "(dipendenti, fornitori, clienti, consulenti) a fronte di {$limit} utenti previsti dal piano.\n"
            . "Eccesso: +{$extra}.\n\n"
            . "Avete {$grace} giorni per regolarizzare (upgrade/add-on o riduzione anagrafiche).\n"
            . "Decorso il termine, le utenze create per ultime oltre il piano verranno bloccate automaticamente.\n";
        $htmlBody = '<p>L’azienda <strong>' . htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') . '</strong> '
            . 'ha registrato <strong>' . (int) $count . '</strong> anagrafiche billabili '
            . 'a fronte di <strong>' . (int) $limit . '</strong> utenti del piano.</p>'
            . '<p>Eccesso: <strong>+' . (int) $extra . '</strong>.</p>'
            . '<p>Avete <strong>' . (int) $grace . ' giorni</strong> per regolarizzare. '
            . 'Oltre quel termine le utenze più recenti in eccesso verranno <strong>bloccate</strong> automaticamente.</p>';

        $sent = hqUsersOverageSendMail(
            $pdo,
            hqUsersOverageRecipients($pdo, $companyId),
            $subject,
            $text,
            'Superamento utenti piano',
            $htmlBody,
            $companyId
        );
        if (function_exists('hqPlatformNotify')) {
            hqPlatformNotify(
                $pdo,
                'HostIQ · alert piano — ' . $companyName,
                $text,
                $htmlBody . '<p><em>Copia operativa Core-One (oltre alle mail al cliente).</em></p>',
                'Alert superamento piano'
            );
        }
        $base['notified'] = true;

        if (function_exists('accAudit')) {
            try {
                accAudit($pdo, 'billing.users_overage', 'company', $companyId, [
                    'count' => $count,
                    'limit' => $limit,
                    'grace_days' => $grace,
                    'mail_sent' => $sent,
                ]);
            } catch (Throwable $e) {
                // ignore
            }
        }

        return $base;
    }

    try {
        $sinceDt = new DateTimeImmutable($since, $tz);
        $nowDt = new DateTimeImmutable($now, $tz);
        $daysOver = (int) $sinceDt->diff($nowDt)->days;
        if ($nowDt < $sinceDt) {
            $daysOver = 0;
        }
    } catch (Throwable $e) {
        $daysOver = 0;
        $sinceDt = null;
        $nowDt = null;
    }
    $base['days_over'] = $daysOver;

    // Ancora in grace.
    if ($daysOver < $grace) {
        return $base;
    }

    // Grace scaduta: blocca le più recenti oltre il piano (tiene attive le più vecchie).
    $align = hqUsersOverageAlignActiveSlots($pdo, $companyId, $limit);
    $base['blocked'] = $align['blocked'];
    $base['unblocked'] = $align['unblocked'];
    $base['active'] = hqPeopleBillableCount($pdo, $companyId, true);
    $base['enforced'] = $align['blocked'] > 0 || $align['unblocked'] > 0;

    $enfNotified = !empty($co['users_overage_enforced_notified']);
    if ($align['blocked'] > 0 && !$enfNotified) {
        $extra = $count - $limit;
        $subject = $product . ': utenze bloccate per piano — ' . $companyName;
        $text = "Sono trascorsi {$grace} giorni senza regolarizzazione del piano per «{$companyName}».\n"
            . "Anagrafiche billabili: {$count} su {$limit} previsti (eccesso +{$extra}).\n"
            . "Bloccate automaticamente le {$align['blocked']} utenze più recenti oltre il piano.\n"
            . "Per sbloccarle: aumentare gli utenti fatturati o ridurre le anagrafiche fino al limite.\n";
        $htmlBody = '<p>Sono trascorsi <strong>' . (int) $grace . ' giorni</strong> senza regolarizzazione '
            . 'per <strong>' . htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
            . '<p>Anagrafiche billabili: <strong>' . (int) $count . '</strong> su <strong>'
            . (int) $limit . '</strong> (eccesso +' . (int) $extra . ').</p>'
            . '<p>Bloccate automaticamente le <strong>' . (int) $align['blocked']
            . '</strong> utenze più recenti oltre il piano.</p>'
            . '<p>Per sbloccarle: upgrade/add-on utenti oppure riduzione anagrafiche entro il limite.</p>';

        $sent = hqUsersOverageSendMail(
            $pdo,
            hqUsersOverageRecipients($pdo, $companyId),
            $subject,
            $text,
            'Utenze bloccate per piano',
            $htmlBody,
            $companyId
        );
        try {
            $pdo->prepare(
                'UPDATE companies SET users_overage_enforced_notified = 1 WHERE id = ?'
            )->execute([$companyId]);
        } catch (Throwable $e) {
            // ignore
        }
        if (function_exists('accAudit')) {
            try {
                accAudit($pdo, 'billing.users_overage_enforce', 'company', $companyId, [
                    'count' => $count,
                    'limit' => $limit,
                    'blocked' => $align['blocked'],
                    'mail_sent' => $sent,
                ]);
            } catch (Throwable $e) {
                // ignore
            }
        }
    } elseif ($align['blocked'] > 0 && function_exists('accAudit')) {
        try {
            accAudit($pdo, 'billing.users_overage_enforce', 'company', $companyId, [
                'count' => $count,
                'limit' => $limit,
                'blocked' => $align['blocked'],
                'mail_sent' => false,
            ]);
        } catch (Throwable $e) {
            // ignore
        }
    }

    return $base;
}

/**
 * Applica il controllo a tutti i tenant (CLI / manutenzione).
 *
 * @return list<array<string,mixed>>
 */
function hqUsersOverageEnforceAll(PDO $pdo): array
{
    if (function_exists('hqEnsureTenantSchema')) {
        hqEnsureTenantSchema($pdo);
    }
    $rows = $pdo->query('SELECT id FROM companies WHERE status = \'active\' ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $out = [];
    foreach ($rows as $id) {
        $cid = (int) $id;
        if ($cid <= 0) {
            continue;
        }
        try {
            $res = hqNotifyUsersOverageIfNeeded($pdo, $cid);
            if (!empty($res['over']) || !empty($res['enforced']) || !empty($res['notified'])) {
                $res['company_id'] = $cid;
                $out[] = $res;
            }
        } catch (Throwable $e) {
            $out[] = ['company_id' => $cid, 'error' => $e->getMessage()];
        }
    }
    return $out;
}
