<?php

declare(strict_types=1);

require dirname(__DIR__) . '/db_connect.php';

$rows = $pdo->query(
    "SELECT id, rfid_code, holder_kind FROM rfid_badges
     WHERE holder_kind <> 'pool'
       AND status <> 'retired'
       AND (digital_badge_id IS NULL OR digital_badge_id = 0)"
)->fetchAll() ?: [];

echo 'to_sync=' . count($rows) . PHP_EOL;
foreach ($rows as $row) {
    accRfidSyncDigitalBadge($pdo, (int) $row['id']);
    $fresh = accRfidBadgeById($pdo, (int) $row['id']);
    echo json_encode([
        'id' => (int) $row['id'],
        'rfid_code' => $row['rfid_code'],
        'holder_kind' => $row['holder_kind'],
        'digital_badge_id' => $fresh['digital_badge_id'] ?? null,
    ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
echo "OK\n";
