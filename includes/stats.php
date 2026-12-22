<?php

declare(strict_types=1);

/**
 * Aggregazioni dashboard Platform / Partner (stile hub KPI + chart).
 */

function hqStatsFormatEur(int $cents): string
{
    if (function_exists('hqBillingFormatEur')) {
        return hqBillingFormatEur($cents);
    }

    return number_format($cents / 100, 2, ',', '.') . ' EUR';
}

/**
 * Canone mensile che Core-One incassa (diretto = listino; canale = listino × commission_rate).
 */
function hqStatsCoreOneMonthlyCents(PDO $pdo, array $company): int
{
    $list = function_exists('hqBillingCompanyMonthlyCents')
        ? hqBillingCompanyMonthlyCents($pdo, $company)
        : 0;
    if ($list <= 0) {
        return 0;
    }
    $partner = function_exists('hqPartnerForCompany') ? hqPartnerForCompany($pdo, $company) : null;
    if ($partner && ($partner['status'] ?? '') === 'active') {
        $rate = max(0.0, (float) ($partner['commission_rate'] ?? 100)) / 100.0;

        return (int) round($list * $rate);
    }

    return $list;
}

/**
 * Margine partner su un ordine (customer − channel) one-shot + delta mensile.
 *
 * @return array{hw_cents:int,monthly_cents:int}
 */
function hqStatsPartnerOrderMargin(PDO $pdo, array $order): array
{
    if (!function_exists('hqBillingResolveOrderAmounts')) {
        return ['hw_cents' => 0, 'monthly_cents' => 0];
    }
    $a = hqBillingResolveOrderAmounts($pdo, $order);
    $mode = (string) ($a['hw_payment_mode'] ?? 'upfront');
    $leaseMonthly = (int) ($a['hw_lease_monthly_cents'] ?? 0);
    $custTotal = (int) ($a['customer_total_cents'] ?? 0);
    $chanTotal = (int) ($a['channel_total_cents'] ?? 0);
    $custMonthly = (int) ($a['customer_monthly_cents'] ?? 0);
    $chanMonthly = (int) ($a['channel_monthly_cents'] ?? 0);

    if ($mode === 'lease' && $leaseMonthly > 0) {
        // Noleggio: il cliente paga l'HW a rate; il partner anticipa il listino a Core-One.
        // Margine HW = markup sull'HW noleggiato + markup sull'intervento one-shot.
        $installList = max(0, (int) ($order['install_amount_cents'] ?? 0));
        $customerHw = (int) ($a['customer_hw_cents'] ?? 0);
        $channelHw = max(0, $chanTotal - $installList);
        $hw = max(0, ($customerHw - $channelHw) + ($custTotal - $installList));
        $saasCustomer = max(0, $custMonthly - $leaseMonthly);
        $monthly = max(0, $saasCustomer - $chanMonthly);

        return ['hw_cents' => $hw, 'monthly_cents' => $monthly];
    }

    $hw = max(0, $custTotal - $chanTotal);
    $monthly = max(0, $custMonthly - $chanMonthly);

    return ['hw_cents' => $hw, 'monthly_cents' => $monthly];
}

/**
 * @return array{keys:list<string>,labels:list<string>}
 */
function hqStatsMonthLabels(int $months = 12): array
{
    $months = max(1, min(24, $months));
    $labels = [];
    $keys = [];
    $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');
    $cursor = new DateTimeImmutable('first day of this month 00:00:00', $tz);
    for ($i = $months - 1; $i >= 0; $i--) {
        $m = $cursor->modify("-{$i} months");
        $keys[] = $m->format('Y-m');
        $labels[] = $m->format('m/Y');
    }

    return ['keys' => $keys, 'labels' => $labels];
}

/**
 * Incassi paid raggruppati per mese (YYYY-MM).
 *
 * @return array<string,int> map Y-m => cents
 */
function hqStatsPaidByMonth(PDO $pdo, int $months = 12, int $partnerId = 0): array
{
    $meta = hqStatsMonthLabels($months);
    $out = array_fill_keys($meta['keys'], 0);
    $from = $meta['keys'][0] . '-01 00:00:00';

    try {
        if ($partnerId > 0) {
            $st = $pdo->prepare(
                "SELECT DATE_FORMAT(COALESCE(p.paid_at, p.created_at), '%Y-%m') AS ym,
                        SUM(p.amount_cents) AS total
                 FROM company_payments p
                 INNER JOIN companies c ON c.id = p.company_id
                 WHERE p.status = 'paid'
                   AND c.partner_id = ?
                   AND COALESCE(p.paid_at, p.created_at) >= ?
                 GROUP BY ym"
            );
            $st->execute([$partnerId, $from]);
        } else {
            $st = $pdo->prepare(
                "SELECT DATE_FORMAT(COALESCE(paid_at, created_at), '%Y-%m') AS ym,
                        SUM(amount_cents) AS total
                 FROM company_payments
                 WHERE status = 'paid'
                   AND COALESCE(paid_at, created_at) >= ?
                 GROUP BY ym"
            );
            $st->execute([$from]);
        }
        foreach ($st->fetchAll() ?: [] as $row) {
            $ym = (string) ($row['ym'] ?? '');
            if (isset($out[$ym])) {
                $out[$ym] = (int) ($row['total'] ?? 0);
            }
        }
    } catch (Throwable $e) {
        // schema assente → zeri
    }

    return $out;
}

/**
 * Conteggio ordini per status.
 *
 * @return array<string,int>
 */
function hqStatsOrdersByStatus(PDO $pdo, int $partnerId = 0): array
{
    $statuses = ['draft', 'requested', 'quoted', 'pending', 'paid', 'canceled'];
    $out = array_fill_keys($statuses, 0);
    try {
        if ($partnerId > 0) {
            $st = $pdo->prepare(
                'SELECT o.status, COUNT(*) AS cnt
                 FROM company_orders o
                 INNER JOIN companies c ON c.id = o.company_id
                 WHERE c.partner_id = ?
                 GROUP BY o.status'
            );
            $st->execute([$partnerId]);
        } else {
            $st = $pdo->query(
                'SELECT status, COUNT(*) AS cnt FROM company_orders GROUP BY status'
            );
        }
        foreach (($st ? $st->fetchAll() : []) ?: [] as $row) {
            $s = (string) ($row['status'] ?? '');
            if (isset($out[$s])) {
                $out[$s] = (int) ($row['cnt'] ?? 0);
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    return $out;
}

/**
 * Dashboard Platform Core-One.
 *
 * @return array<string,mixed>
 */
function hqStatsPlatformDashboard(PDO $pdo): array
{
    if (function_exists('hqBillingEnsureSchema')) {
        hqBillingEnsureSchema($pdo);
    }
    if (function_exists('hqPartnersEnsureSchema')) {
        hqPartnersEnsureSchema($pdo);
    }

    $companies = function_exists('hqCompanies') ? hqCompanies($pdo) : [];
    $partners = function_exists('hqPartners') ? hqPartners($pdo) : [];
    $openQuotes = function_exists('hqBillingOpenRequests') ? hqBillingOpenRequests($pdo, 0) : [];
    $payments = function_exists('hqCompanyPayments') ? hqCompanyPayments($pdo, 0) : [];
    $orders = function_exists('hqBillingOrders') ? hqBillingOrders($pdo, 0) : [];

    $active = 0;
    $pastDue = 0;
    $suspended = 0;
    $direct = 0;
    $channel = 0;
    $mrr = 0;
    $billingBuckets = [
        'trialing' => 0,
        'ok' => 0,
        'past_due' => 0,
        'canceled' => 0,
    ];
    $pastDueList = [];

    foreach ($companies as $c) {
        $status = (string) ($c['status'] ?? '');
        $billing = (string) ($c['billing_status'] ?? '');
        if ($status === 'active') {
            $active++;
            $mrr += hqStatsCoreOneMonthlyCents($pdo, $c);
        }
        if ($status === 'suspended') {
            $suspended++;
        }
        if ($billing === 'past_due') {
            $pastDue++;
            $pastDueList[] = $c;
        }
        if (isset($billingBuckets[$billing])) {
            $billingBuckets[$billing]++;
        }
        if ((int) ($c['partner_id'] ?? 0) > 0) {
            $channel++;
        } else {
            $direct++;
        }
    }

    $partnersActive = count(array_filter(
        $partners,
        static fn ($p) => ($p['status'] ?? '') === 'active'
    ));

    $usersGlobal = 0;
    try {
        $usersGlobal = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    } catch (Throwable $e) {
        $usersGlobal = 0;
    }

    $paid30 = 0;
    $canceled30 = 0;
    $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');
    $since30 = (new DateTimeImmutable('-30 days', $tz))->format('Y-m-d H:i:s');
    try {
        $st = $pdo->prepare(
            "SELECT COALESCE(SUM(amount_cents),0) FROM company_payments
             WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= ?"
        );
        $st->execute([$since30]);
        $paid30 = (int) $st->fetchColumn();
    } catch (Throwable $e) {
        $paid30 = 0;
    }
    try {
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM company_orders
             WHERE status = 'canceled' AND COALESCE(updated_at, created_at) >= ?"
        );
        $st->execute([$since30]);
        $canceled30 = (int) $st->fetchColumn();
    } catch (Throwable $e) {
        try {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM company_orders
                 WHERE status = 'canceled' AND created_at >= ?"
            );
            $st->execute([$since30]);
            $canceled30 = (int) $st->fetchColumn();
        } catch (Throwable $e2) {
            $canceled30 = 0;
        }
    }

    $openRequested = 0;
    $openQuoted = 0;
    $staleRequested = [];
    $staleBefore = (new DateTimeImmutable('-7 days', $tz))->getTimestamp();
    foreach ($openQuotes as $q) {
        $st = (string) ($q['status'] ?? '');
        if ($st === 'requested') {
            $openRequested++;
            $created = strtotime((string) ($q['created_at'] ?? '')) ?: 0;
            if ($created > 0 && $created < $staleBefore) {
                $staleRequested[] = $q;
            }
        } elseif ($st === 'quoted') {
            $openQuoted++;
        }
    }

    $monthMeta = hqStatsMonthLabels(12);
    $paidMap = hqStatsPaidByMonth($pdo, 12, 0);
    $revenueValues = [];
    foreach ($monthMeta['keys'] as $k) {
        $revenueValues[] = (int) ($paidMap[$k] ?? 0);
    }

    $orderStatus = hqStatsOrdersByStatus($pdo, 0);
    $statusLabels = [];
    $statusValues = [];
    foreach ($orderStatus as $code => $cnt) {
        $statusLabels[] = function_exists('hqBillingStatusLabel')
            ? hqBillingStatusLabel($code)
            : $code;
        $statusValues[] = $cnt;
    }

    $billingLabels = [];
    $billingValues = [];
    $billingLabelMap = [
        'trialing' => 'In prova',
        'ok' => 'In regola',
        'past_due' => 'Past due',
        'canceled' => 'Disdetti',
    ];
    foreach ($billingBuckets as $code => $cnt) {
        $billingLabels[] = $billingLabelMap[$code] ?? $code;
        $billingValues[] = $cnt;
    }

    return [
        'kpi' => [
            'tenants' => count($companies),
            'active' => $active,
            'past_due' => $pastDue,
            'suspended' => $suspended,
            'open_quotes' => $openRequested + $openQuoted,
            'open_requested' => $openRequested,
            'open_quoted' => $openQuoted,
            'partners_active' => $partnersActive,
            'mrr_cents' => $mrr,
        ],
        'secondary' => [
            'paid_30d_cents' => $paid30,
            'canceled_30d' => $canceled30,
            'direct' => $direct,
            'channel' => $channel,
            'users' => $usersGlobal,
        ],
        'charts' => [
            'billing' => ['labels' => $billingLabels, 'values' => $billingValues],
            'revenue' => [
                'labels' => $monthMeta['labels'],
                'values' => $revenueValues,
            ],
            'orders' => ['labels' => $statusLabels, 'values' => $statusValues],
        ],
        'problems' => [
            'past_due' => array_slice($pastDueList, 0, 8),
            'stale_quotes' => array_slice($staleRequested, 0, 8),
        ],
        'recent_payments' => array_slice($payments, 0, 8),
        'open_quotes' => array_slice($openQuotes, 0, 10),
        'recent_orders' => array_slice($orders, 0, 8),
    ];
}

/**
 * Dashboard Partner (scope partner_id).
 *
 * @return array<string,mixed>
 */
function hqStatsPartnerDashboard(PDO $pdo, int $partnerId, ?array $partner = null): array
{
    if ($partnerId <= 0) {
        return hqStatsPartnerEmpty();
    }
    if (function_exists('hqBillingEnsureSchema')) {
        hqBillingEnsureSchema($pdo);
    }
    if (function_exists('hqPartnersEnsureSchema')) {
        hqPartnersEnsureSchema($pdo);
    }

    $partner = $partner ?? (function_exists('hqPartnerById') ? hqPartnerById($pdo, $partnerId) : null);
    $companies = function_exists('hqPartnerCompanies') ? hqPartnerCompanies($pdo, $partnerId) : [];
    $payments = function_exists('hqPartnerPayments') ? hqPartnerPayments($pdo, $partnerId, 100) : [];
    $orders = function_exists('hqPartnerOrders') ? hqPartnerOrders($pdo, $partnerId, 100) : [];

    $pastDue = 0;
    $active = 0;
    $billingBuckets = [
        'trialing' => 0,
        'ok' => 0,
        'past_due' => 0,
        'canceled' => 0,
    ];
    $atRisk = [];
    foreach ($companies as $c) {
        if (($c['status'] ?? '') === 'active') {
            $active++;
        }
        $billing = (string) ($c['billing_status'] ?? '');
        if (isset($billingBuckets[$billing])) {
            $billingBuckets[$billing]++;
        }
        if ($billing === 'past_due' || ($c['status'] ?? '') === 'suspended') {
            $pastDue += $billing === 'past_due' ? 1 : 0;
            $atRisk[] = $c;
        }
    }

    $openRequested = 0;
    $openQuoted = 0;
    $offersEmitted = 0;
    $openList = [];
    $marginHw = 0;
    $marginMonthly = 0;
    foreach ($orders as $ord) {
        $st = (string) ($ord['status'] ?? '');
        if ($st === 'requested') {
            $openRequested++;
            $openList[] = $ord;
        } elseif ($st === 'quoted') {
            $openQuoted++;
            $offersEmitted++;
            $openList[] = $ord;
            $m = hqStatsPartnerOrderMargin($pdo, $ord);
            $marginHw += $m['hw_cents'];
            $marginMonthly += $m['monthly_cents'];
        } elseif ($st === 'pending') {
            $offersEmitted++;
            $m = hqStatsPartnerOrderMargin($pdo, $ord);
            $marginHw += $m['hw_cents'];
            $marginMonthly += $m['monthly_cents'];
        } elseif ($st === 'draft' && ($ord['source'] ?? '') === 'partner') {
            $offersEmitted++;
        }
    }

    $tz = function_exists('accTimezone') ? accTimezone() : new DateTimeZone('Europe/Rome');
    $since30 = (new DateTimeImmutable('-30 days', $tz))->format('Y-m-d H:i:s');
    $paid30 = 0;
    foreach ($payments as $pay) {
        if (($pay['status'] ?? '') !== 'paid') {
            continue;
        }
        $when = (string) ($pay['paid_at'] ?? $pay['created_at'] ?? '');
        if ($when !== '' && $when >= $since30) {
            $paid30 += (int) ($pay['amount_cents'] ?? 0);
        }
    }

    $monthMeta = hqStatsMonthLabels(12);
    $paidMap = hqStatsPaidByMonth($pdo, 12, $partnerId);
    $revenueValues = [];
    foreach ($monthMeta['keys'] as $k) {
        $revenueValues[] = (int) ($paidMap[$k] ?? 0);
    }

    $orderStatus = hqStatsOrdersByStatus($pdo, $partnerId);
    $statusLabels = [];
    $statusValues = [];
    foreach ($orderStatus as $code => $cnt) {
        $statusLabels[] = function_exists('hqBillingStatusLabel')
            ? hqBillingStatusLabel($code)
            : $code;
        $statusValues[] = $cnt;
    }

    $billingLabels = [];
    $billingValues = [];
    $billingLabelMap = [
        'trialing' => 'In prova',
        'ok' => 'In regola',
        'past_due' => 'Past due',
        'canceled' => 'Disdetti',
    ];
    foreach ($billingBuckets as $code => $cnt) {
        $billingLabels[] = $billingLabelMap[$code] ?? $code;
        $billingValues[] = $cnt;
    }

    return [
        'kpi' => [
            'clients' => count($companies),
            'active' => $active,
            'open_quotes' => $openRequested + $openQuoted,
            'open_requested' => $openRequested,
            'offers_emitted' => $offersEmitted,
            'past_due' => $pastDue,
            'markup_rate' => (float) ($partner['reseller_markup_rate'] ?? 0),
            'commission_rate' => (float) ($partner['commission_rate'] ?? 0),
            'margin_hw_cents' => $marginHw,
            'margin_monthly_cents' => $marginMonthly,
        ],
        'secondary' => [
            'paid_30d_cents' => $paid30,
        ],
        'charts' => [
            'billing' => ['labels' => $billingLabels, 'values' => $billingValues],
            'revenue' => [
                'labels' => $monthMeta['labels'],
                'values' => $revenueValues,
            ],
            'orders' => ['labels' => $statusLabels, 'values' => $statusValues],
        ],
        'problems' => [
            'at_risk' => array_slice($atRisk, 0, 8),
            'open_quotes' => array_slice($openList, 0, 10),
        ],
        'recent_payments' => array_slice($payments, 0, 12),
        'recent_orders' => array_slice($orders, 0, 12),
        'companies' => $companies,
    ];
}

/**
 * @return array<string,mixed>
 */
function hqStatsPartnerEmpty(): array
{
    $emptyChart = ['labels' => [], 'values' => []];

    return [
        'kpi' => [
            'clients' => 0,
            'active' => 0,
            'open_quotes' => 0,
            'open_requested' => 0,
            'offers_emitted' => 0,
            'past_due' => 0,
            'markup_rate' => 0.0,
            'commission_rate' => 0.0,
            'margin_hw_cents' => 0,
            'margin_monthly_cents' => 0,
        ],
        'secondary' => ['paid_30d_cents' => 0],
        'charts' => [
            'billing' => $emptyChart,
            'revenue' => $emptyChart,
            'orders' => $emptyChart,
        ],
        'problems' => ['at_risk' => [], 'open_quotes' => []],
        'recent_payments' => [],
        'recent_orders' => [],
        'companies' => [],
    ];
}
