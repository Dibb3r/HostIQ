<?php

declare(strict_types=1);

require dirname(__DIR__) . '/db_connect.php';

echo 'branches_before=' . count(hqLocalBranches($pdo)) . PHP_EOL;
if (!hqLocalBranches($pdo)) {
    $id = hqSaveBranch($pdo, ['name' => 'Sede Demo', 'code' => 'DEMO', 'is_hq' => 1]);
    echo "branch={$id}\n";
    $rid = hqSaveRoom($pdo, [
        'branch_id' => $id,
        'name' => 'Sala Board',
        'location' => 'Piano 1',
        'capacity' => 8,
    ]);
    echo "room={$rid}\n";
} else {
    echo "branches_already_present\n";
}
echo 'accBranches=' . count(accBranches()) . PHP_EOL;
echo 'rooms=' . count(hqRooms($pdo)) . PHP_EOL;
echo 'o365_configured=' . (hqO365Config($pdo)['configured'] ? '1' : '0') . PHP_EOL;
echo "OK\n";
