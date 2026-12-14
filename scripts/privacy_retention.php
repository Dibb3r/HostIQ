<?php

declare(strict_types=1);

/**
 * CLI: applica retention privacy sulle visite scadute.
 * Uso: php scripts/privacy_retention.php [--days=365] [--mode=anonymize|delete] [--dry-run]
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Solo da CLI.\n");
    exit(1);
}

$daysOpt = null;
$modeOpt = null;
$dryRun = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
        continue;
    }
    if (preg_match('/^--days=(\d+)$/', $arg, $m)) {
        $daysOpt = (int) $m[1];
        continue;
    }
    if (preg_match('/^--mode=(anonymize|delete)$/', $arg, $m)) {
        $modeOpt = $m[1];
        continue;
    }
    fwrite(STDERR, "Argomento non riconosciuto: {$arg}\n");
    exit(1);
}

require dirname(__DIR__) . '/db_connect.php';

$days = $daysOpt ?? accPrivacyRetentionDays($pdo);
$mode = $modeOpt ?? accPrivacyRetentionMode($pdo);

if ($dryRun) {
    $cutoff = (new DateTimeImmutable('now', accTimezone()))
        ->modify('-' . $days . ' days')
        ->format('Y-m-d H:i:s');
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM visits
         WHERE status IN ('out','cancelled','expected')
           AND anonymized_at IS NULL
           AND COALESCE(checked_out_at, checked_in_at, expected_until, created_at) < ?"
    );
    $st->execute([$cutoff]);
    $n = (int) $st->fetchColumn();
    echo "Dry-run: {$n} visite candidate (giorni={$days}, mode={$mode}, cutoff={$cutoff})\n";
    exit(0);
}

$result = accPurgeExpiredVisits($pdo, $days, $mode);
echo sprintf(
    "Retention OK: mode=%s days=%d candidates=%d processed=%d\n",
    $result['mode'],
    $result['days'],
    $result['candidates'],
    $result['processed']
);
exit(0);
