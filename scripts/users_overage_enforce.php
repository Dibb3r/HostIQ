<?php

declare(strict_types=1);

/**
 * CLI: avvisi e blocco anagrafiche oltre piano (grace 7 giorni).
 * Uso: php scripts/users_overage_enforce.php [--dry-run]
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Solo da CLI.\n");
    exit(1);
}

$dryRun = in_array('--dry-run', array_slice($argv, 1), true);

require dirname(__DIR__) . '/db_connect.php';

if ($dryRun) {
    hqEnsureTenantSchema($pdo);
    $grace = hqUsersOverageGraceDays();
    $companies = $pdo->query('SELECT id, name, billed_users, max_users, users_overage_since FROM companies WHERE status = \'active\'')->fetchAll() ?: [];
    $n = 0;
    foreach ($companies as $co) {
        $cid = (int) $co['id'];
        $count = hqPeopleBillableCount($pdo, $cid, false);
        $limit = hqCompanyBilledUserLimit($pdo, $cid);
        if ($limit <= 0 || $count <= $limit) {
            continue;
        }
        $n++;
        $since = (string) ($co['users_overage_since'] ?? '');
        $active = hqPeopleBillableCount($pdo, $cid, true);
        echo sprintf(
            "company=%d %s count=%d active=%d limit=%d since=%s grace=%d\n",
            $cid,
            (string) $co['name'],
            $count,
            $active,
            $limit,
            $since !== '' ? $since : '-',
            $grace
        );
    }
    echo "Dry-run: {$n} tenant sopra piano.\n";
    exit(0);
}

$results = hqUsersOverageEnforceAll($pdo);
echo 'Checked overage for active tenants; events=' . count($results) . PHP_EOL;
foreach ($results as $r) {
    if (!empty($r['error'])) {
        echo 'company=' . (int) ($r['company_id'] ?? 0) . ' ERROR ' . $r['error'] . PHP_EOL;
        continue;
    }
    echo sprintf(
        "company=%d %s count=%d/%d days=%d notified=%d blocked=%d\n",
        (int) ($r['company_id'] ?? 0),
        (string) ($r['company'] ?? ''),
        (int) ($r['count'] ?? 0),
        (int) ($r['limit'] ?? 0),
        (int) ($r['days_over'] ?? 0),
        !empty($r['notified']) ? 1 : 0,
        (int) ($r['blocked'] ?? 0)
    );
}
