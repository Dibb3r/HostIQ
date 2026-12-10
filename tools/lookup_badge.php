<?php
require dirname(__DIR__) . '/db_connect.php';
$code = $argv[1] ?? 'DEMOE62879';
$st = $pdo->prepare('SELECT * FROM rfid_badges WHERE rfid_code = ? OR rfid_code LIKE ?');
$st->execute([$code, '%' . $code . '%']);
foreach ($st->fetchAll() ?: [] as $r) {
    echo json_encode([
        'id' => $r['id'],
        'rfid_code' => $r['rfid_code'],
        'holder_kind' => $r['holder_kind'],
        'status' => $r['status'],
        'holder_name' => $r['holder_name'],
        'digital_badge_id' => $r['digital_badge_id'] ?? null,
    ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
$st2 = $pdo->prepare('SELECT id, code, token, category, person_id, status FROM badges WHERE code LIKE ? OR token LIKE ? LIMIT 10');
$st2->execute(['%' . substr($code, -6) . '%', '%' . substr($code, -6) . '%']);
echo "digital badges:\n";
foreach ($st2->fetchAll() ?: [] as $r) {
    echo json_encode($r, JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
