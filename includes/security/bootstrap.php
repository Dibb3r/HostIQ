<?php
/**
 * Hardening condiviso per le app su apps.prasco.net.
 * Incluso da db_connect / install di ogni applicazione.
 */
declare(strict_types=1);

function prascoIsHttps(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    $fwd = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    return $fwd === 'https';
}

function prascoIsLoopback(): bool
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return in_array($ip, ['127.0.0.1', '::1'], true);
}

function prascoSecurityHeaders(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('X-Robots-Tag: noindex, nofollow');
    if (prascoIsHttps()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function prascoSecureSession(string $sessionName, string $cookiePath = '/'): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name($sessionName);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'secure' => prascoIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function prascoSafeDbError(): void
{
    http_response_code(503);
    exit('Servizio temporaneamente non disponibile.');
}

/** Blocca install/seed da Internet e dalla LAN. Solo CLI o loopback sul server. */
function prascoDenyRemoteInstall(): void
{
    if (PHP_SAPI === 'cli' || prascoIsLoopback()) {
        return;
    }
    http_response_code(403);
    exit('Installazione disabilitata.');
}

function prascoRequireCli(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    http_response_code(403);
    exit('Accesso negato.');
}

/** True se la richiesta può ancora procedere; false se il limite è superato. */
function prascoRateLimit(string $key, int $max, int $windowSec): bool
{
    $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'prasco_rl';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return true;
    }
    $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key);
    $now = time();
    $hits = [];
    if (is_file($file)) {
        $decoded = json_decode((string) @file_get_contents($file), true);
        if (is_array($decoded)) {
            $hits = $decoded;
        }
    }
    $hits = array_values(array_filter($hits, static fn($t) => ($now - (int) $t) < $windowSec));
    if (count($hits) >= $max) {
        return false;
    }
    $hits[] = $now;
    @file_put_contents($file, json_encode($hits), LOCK_EX);
    return true;
}

/**
 * Rate limit superfici pubbliche (kiosk, api, badge/pass/muster).
 * Bucket per IP + area; limiti più stretti sulle API.
 */
function prascoPublicRateLimitOrExit(string $script, string $dir): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $area = 'public';
    $max = 180;
    $window = 60;
    if ($dir === 'api') {
        $area = 'api';
        $max = 90;
    } elseif ($dir === 'kiosk') {
        $area = 'kiosk';
        $max = 120;
    } elseif (in_array($script, ['badge.php', 'pass.php', 'muster.php', 'qr.php', 'referents.php', 'shift.php', 't.php'], true)) {
        $area = 'public-doc';
        $max = 60;
    } else {
        return;
    }
    if (prascoRateLimit($area . ':' . $ip, $max, $window)) {
        return;
    }
    http_response_code(429);
    if ($dir === 'api' || str_ends_with($script, '.php') && str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Retry-After: 60');
        echo json_encode(['ok' => false, 'error' => 'Troppe richieste. Riprova tra poco.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Retry-After: 60');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Troppe richieste. Riprova tra poco.');
}
