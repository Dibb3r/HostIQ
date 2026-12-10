<?php

declare(strict_types=1);

function accoglienzaIsolatedConfig(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $root = dirname(__DIR__);
    $file = $root . '/config.local.php';
    if (!is_file($file)) {
        $file = $root . '/config.example.php';
    }
    $load = static function (string $path): array {
        $APP_CONFIG = [];
        require $path;
        return isset($APP_CONFIG) && is_array($APP_CONFIG) ? $APP_CONFIG : [];
    };
    $cfg = $load($file);

    // Override da environment (Docker cloud / on-prem)
    $envKeys = [
        'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_PASSWORD',
        'APP_BASE_URL', 'APP_NAME', 'APP_TIMEZONE', 'APP_DEPLOY_MODE',
        'MAIL_TEST_MODE', 'MAIL_TEST_ADMIN_EMAIL', 'MAILGUN_API_KEY', 'MAILGUN_DOMAIN', 'MAIL_FROM',
    ];
    foreach ($envKeys as $key) {
        $val = getenv($key);
        if ($val === false || $val === '') {
            continue;
        }
        if ($key === 'DB_PASSWORD') {
            $cfg['DB_PASS'] = $val;
            continue;
        }
        $cfg[$key] = $val;
    }

    return $cfg;
}

function accCfg(string $key, string $default = ''): string
{
    $cfg = accoglienzaIsolatedConfig();
    if (!array_key_exists($key, $cfg) || $cfg[$key] === null || $cfg[$key] === '') {
        return $default;
    }
    return (string) $cfg[$key];
}

function accAppUrl(string $path = ''): string
{
    $base = rtrim(accCfg('APP_BASE_URL', ''), '/');
    $path = ltrim($path, '/');
    if ($base === '') {
        return $path === '' ? '/' : '/' . $path;
    }
    return $path === '' ? $base : $base . '/' . $path;
}

function accDeployMode(): string
{
    $mode = strtolower(trim(accCfg('APP_DEPLOY_MODE', 'cloud')));
    return in_array($mode, ['cloud', 'onprem', 'on-prem', 'on_premises'], true)
        ? str_replace(['on-prem', 'on_premises'], 'onprem', $mode)
        : 'cloud';
}

function accTimezone(): DateTimeZone
{
    $name = accCfg('APP_TIMEZONE', 'Europe/Rome');
    try {
        return new DateTimeZone($name);
    } catch (Throwable $e) {
        return new DateTimeZone('Europe/Rome');
    }
}

function accNow(): string
{
    return (new DateTimeImmutable('now', accTimezone()))->format('Y-m-d H:i:s');
}

function accToken(): string
{
    return bin2hex(random_bytes(24));
}

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
