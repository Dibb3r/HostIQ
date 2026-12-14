<?php

declare(strict_types=1);

/**
 * Verifica DB dello scenario E2E locale.
 * Exit 0 = OK, 1 = fallimenti.
 *
 * Uso: docker compose exec -T app php tools/e2e_local_verify.php
 */

require dirname(__DIR__) . '/db_connect.php';

hqPartnersEnsureSchema($pdo);
hqBillingEnsureSchema($pdo);

$fail = 0;
$ok = 0;

function e2eAssert(bool $cond, string $msg): void
{
    global $fail, $ok;
    if ($cond) {
        echo "OK  {$msg}\n";
        $ok++;
        return;
    }
    echo "FAIL {$msg}\n";
    $fail++;
}

$baseUrl = rtrim((string) (accCfg('APP_BASE_URL') ?: 'http://localhost:8090'), '/');

// Platform
$platform = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='platform' AND status='active'")->fetchColumn();
e2eAssert($platform >= 1, "platform users >= 1 (got {$platform})");

// Demo + 2 direct + 2 partner clients
foreach (['demo', 'e2e-diretto-alpha', 'e2e-diretto-beta', 'e2e-cliente-nord', 'e2e-cliente-sud'] as $slug) {
    $c = hqCompanyBySlug($pdo, $slug);
    e2eAssert($c !== null && ($c['status'] ?? '') === 'active', "company active: {$slug}");
}

$pNord = $pdo->prepare('SELECT id FROM partners WHERE referral_code=?');
$pNord->execute(['e2e-nord']);
$pidNord = (int) ($pNord->fetchColumn() ?: 0);
$pSud = $pdo->prepare('SELECT id FROM partners WHERE referral_code=?');
$pSud->execute(['e2e-sud']);
$pidSud = (int) ($pSud->fetchColumn() ?: 0);
e2eAssert($pidNord > 0, 'partner e2e-nord exists');
e2eAssert($pidSud > 0, 'partner e2e-sud exists');

$nordCo = hqCompanyBySlug($pdo, 'e2e-cliente-nord');
$sudCo = hqCompanyBySlug($pdo, 'e2e-cliente-sud');
e2eAssert($nordCo && (int) ($nordCo['partner_id'] ?? 0) === $pidNord, 'cliente nord linked to partner nord');
e2eAssert($sudCo && (int) ($sudCo['partner_id'] ?? 0) === $pidSud, 'cliente sud linked to partner sud');

$alpha = hqCompanyBySlug($pdo, 'e2e-diretto-alpha');
$beta = hqCompanyBySlug($pdo, 'e2e-diretto-beta');
e2eAssert($alpha && (int) ($alpha['partner_id'] ?? 0) === 0, 'diretto alpha without partner');
e2eAssert($beta && (int) ($beta['partner_id'] ?? 0) === 0, 'diretto beta without partner');

// Partner logins
foreach (['e2e.partner.nord', 'e2e.partner.sud'] as $u) {
    $st = $pdo->prepare("SELECT id FROM users WHERE username=? AND role='partner' AND status='active'");
    $st->execute([$u]);
    e2eAssert((int) $st->fetchColumn() > 0, "partner login {$u}");
}

// Company admins
foreach ([
    'demo.admin',
    'e2e.nord.admin',
    'e2e.sud.admin',
    'e2e.alpha.admin',
    'e2e.beta.admin',
] as $u) {
    $st = $pdo->prepare("SELECT id FROM users WHERE username=? AND role='company_admin' AND status='active'");
    $st->execute([$u]);
    e2eAssert((int) $st->fetchColumn() > 0, "company_admin {$u}");
}

// Billing initial + renewal on direct clients
foreach ([$alpha, $beta] as $co) {
    if (!$co) {
        continue;
    }
    $cid = (int) $co['id'];
    $slug = (string) $co['slug'];
    foreach (['initial', 'renewal'] as $kind) {
        $st = $pdo->prepare("SELECT id FROM company_orders WHERE company_id=? AND kind=? AND status='paid' LIMIT 1");
        $st->execute([$cid, $kind]);
        e2eAssert((bool) $st->fetchColumn(), "paid {$kind} order for {$slug}");
    }
    e2eAssert((int) ($co['antennas_qty'] ?? 0) >= 1, "antennas stock on {$slug}");
    e2eAssert((int) ($co['badges_qty'] ?? 0) >= 1, "badges stock on {$slug}");
}

// Gates for E2E companies
foreach (['e2e-cliente-nord', 'e2e-cliente-sud', 'e2e-diretto-alpha', 'e2e-diretto-beta'] as $slug) {
    $co = hqCompanyBySlug($pdo, $slug);
    if (!$co) {
        continue;
    }
    $st = $pdo->prepare(
        'SELECT g.token FROM gates g
         INNER JOIN branches b ON b.id = g.sd_branch_id
         WHERE b.company_id = ? AND g.active = 1
         LIMIT 1'
    );
    $st->execute([(int) $co['id']]);
    $token = (string) ($st->fetchColumn() ?: '');
    e2eAssert($token !== '', "kiosk gate for {$slug}");
    if ($token !== '') {
        echo "    kiosk {$slug}: {$baseUrl}/kiosk/?g={$token}\n";
    }
}

// HTTP smoke from inside the app container (port 80), not host-mapped :8090
$httpBase = 'http://127.0.0.1';
$paths = [
    '/login.php',
    '/platform/index.php',
    '/partner/index.php',
    '/admin/console.php',
];
foreach ($paths as $path) {
    $url = $httpBase . $path;
    $ctx = stream_context_create(['http' => [
        'timeout' => 5,
        'ignore_errors' => true,
        'follow_location' => 0,
    ]]);
    $http_response_header = [];
    @file_get_contents($url, false, $ctx);
    $headers = $http_response_header ?? [];
    $statusLine = $headers[0] ?? '';
    $code = 0;
    if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
        $code = (int) $m[1];
    }
    // login 200; protected areas often 302 to login — both fine for smoke
    e2eAssert($code >= 200 && $code < 400, "HTTP {$path} → {$code}");
}

echo "\nSummary: ok={$ok} fail={$fail}\n";
exit($fail > 0 ? 1 : 0);
