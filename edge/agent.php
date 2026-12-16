<?php

declare(strict_types=1);

/**
 * HostIQ Edge — invia letture RFID al cloud (HTTPS outbound).
 *
 * Uso:
 *   php agent.php --code=ABC123
 *   php agent.php --stdin          (una riga = un codice)
 *   php agent.php --flush-queue    (riprova coda offline)
 *
 * Il reader IP può scrivere su stdin (keyboard wedge / TCP→pipe) oppure
 * chiamare questo script ad ogni tag letto.
 */

$configPath = __DIR__ . '/config.local.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "Manca edge/config.local.php (copia da config.example.php).\n");
    exit(1);
}
/** @var array<string,mixed> $cfg */
$cfg = require $configPath;
$apiUrl = rtrim((string) ($cfg['api_url'] ?? ''), '/');
$token = trim((string) ($cfg['device_token'] ?? ''));
$queueFile = (string) ($cfg['queue_file'] ?? (__DIR__ . '/queue.jsonl'));

if ($apiUrl === '' || $token === '' || $token === 'INCOLLA_TOKEN_DEVICE') {
    fwrite(STDERR, "Configura api_url e device_token in config.local.php.\n");
    exit(1);
}

/**
 * @return array{ok:bool,http?:int,body?:string,error?:string}
 */
function hqEdgePost(string $apiUrl, string $token, string $rfidCode): array
{
    $payload = json_encode([
        'action' => 'rfid_read',
        'rfid_code' => $rfidCode,
    ], JSON_UNESCAPED_UNICODE);
    if ($payload === false) {
        return ['ok' => false, 'error' => 'json_encode failed'];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Edge-Token: ' . $token,
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($errno) {
            return ['ok' => false, 'error' => $err !== '' ? $err : 'curl error'];
        }
        return ['ok' => $http >= 200 && $http < 300, 'http' => $http, 'body' => (string) $body];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-Edge-Token: {$token}\r\n",
            'content' => $payload,
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($apiUrl, false, $ctx);
    $http = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $http = (int) $m[1];
    }
    if ($body === false) {
        return ['ok' => false, 'error' => 'HTTP request failed'];
    }
    return ['ok' => $http >= 200 && $http < 300, 'http' => $http, 'body' => (string) $body];
}

function hqEdgeEnqueue(string $queueFile, string $code): void
{
    $line = json_encode(['ts' => date('c'), 'rfid_code' => $code], JSON_UNESCAPED_UNICODE) . "\n";
    file_put_contents($queueFile, $line, FILE_APPEND | LOCK_EX);
}

/**
 * @return list<string>
 */
function hqEdgeFlushQueue(string $apiUrl, string $token, string $queueFile): array
{
    if (!is_file($queueFile)) {
        return [];
    }
    $lines = file($queueFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $kept = [];
    $logs = [];
    foreach ($lines as $line) {
        $row = json_decode($line, true);
        $code = is_array($row) ? trim((string) ($row['rfid_code'] ?? '')) : '';
        if ($code === '') {
            continue;
        }
        $res = hqEdgePost($apiUrl, $token, $code);
        if (!empty($res['ok'])) {
            $logs[] = "flushed {$code} http=" . (int) ($res['http'] ?? 0);
        } else {
            $kept[] = $line;
            $logs[] = "keep {$code}: " . (string) ($res['error'] ?? ('http ' . (int) ($res['http'] ?? 0)));
        }
    }
    file_put_contents($queueFile, $kept ? (implode("\n", $kept) . "\n") : '', LOCK_EX);
    return $logs;
}

/**
 * @return array{ok:bool,queued?:bool,http?:int,body?:string,error?:string}
 */
function hqEdgeSendOrQueue(string $apiUrl, string $token, string $queueFile, string $code): array
{
    $code = trim($code);
    if ($code === '') {
        return ['ok' => false, 'error' => 'codice vuoto'];
    }
    $res = hqEdgePost($apiUrl, $token, $code);
    if (!empty($res['ok'])) {
        return $res;
    }
    hqEdgeEnqueue($queueFile, $code);
    $res['queued'] = true;
    return $res;
}

$args = $argv;
array_shift($args);
$mode = 'help';
$code = '';
foreach ($args as $a) {
    if ($a === '--stdin') {
        $mode = 'stdin';
    } elseif ($a === '--flush-queue') {
        $mode = 'flush';
    } elseif (str_starts_with($a, '--code=')) {
        $mode = 'once';
        $code = substr($a, 7);
    } elseif ($a === '--help' || $a === '-h') {
        $mode = 'help';
    }
}

if ($mode === 'help') {
    echo "HostIQ Edge agent\n";
    echo "  php agent.php --code=RFID\n";
    echo "  php agent.php --stdin\n";
    echo "  php agent.php --flush-queue\n";
    exit(0);
}

if ($mode === 'flush') {
    foreach (hqEdgeFlushQueue($apiUrl, $token, $queueFile) as $line) {
        echo $line, PHP_EOL;
    }
    exit(0);
}

if ($mode === 'once') {
    $res = hqEdgeSendOrQueue($apiUrl, $token, $queueFile, $code);
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
    exit(!empty($res['ok']) || !empty($res['queued']) ? 0 : 1);
}

if ($mode === 'stdin') {
    while (($line = fgets(STDIN)) !== false) {
        $c = trim($line);
        if ($c === '') {
            continue;
        }
        $res = hqEdgeSendOrQueue($apiUrl, $token, $queueFile, $c);
        $status = !empty($res['ok']) ? 'ok' : (!empty($res['queued']) ? 'queued' : 'err');
        echo $status, ' ', $c, ' ', (string) ($res['body'] ?? $res['error'] ?? ''), PHP_EOL;
    }
    exit(0);
}
