<?php

declare(strict_types=1);

/**
 * Scenario E2E locale HostIQ (idempotente su slug/username e2e_*).
 *
 * Crea:
 *  - 2 partner + login
 *  - 2 clienti partner (1 ciascuno) + company_admin
 *  - 2 clienti diretti Core-One + company_admin
 *  - per ogni nuovo cliente: sede + ingresso kiosk
 *  - ordine initial (pagato) + renewal (pagato) sui 2 clienti diretti
 *  - assicura Demo SpA (seed_demo) se manca
 *
 * Uso:
 *   docker compose exec -T app php tools/e2e_local_scenario.php
 *   docker compose exec -T app php tools/e2e_local_scenario.php --skip-demo-seed
 */

require dirname(__DIR__) . '/db_connect.php';

hqEnsureTenantSchema($pdo);
hqEnsureRoomsSchema($pdo);
hqPartnersEnsureSchema($pdo);
hqBillingEnsureSchema($pdo);

$skipDemo = in_array('--skip-demo-seed', $argv ?? [], true);
$baseUrl = rtrim((string) (accCfg('APP_BASE_URL') ?: 'http://localhost:8090'), '/');

const E2E_PARTNER_PASS = 'E2e-Partner1!';
const E2E_ADMIN_PASS = 'E2e-Admin1!';

/**
 * @return array{id:int,created:bool}
 */
function e2eUpsertUser(
    PDO $pdo,
    string $username,
    string $password,
    string $name,
    string $role,
    ?int $companyId,
    ?int $partnerId = null,
    string $email = ''
): array {
    $st = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $st->execute([$username]);
    $id = (int) ($st->fetchColumn() ?: 0);
    $priv = implode(',', array_keys(accPrivilegeList()));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $emailVal = $email !== '' ? $email : null;
    if ($id > 0) {
        $pdo->prepare(
            'UPDATE users SET password=?, full_name=?, email=?, role=?, privileges=?, company_id=?, partner_id=?, status=\'active\' WHERE id=?'
        )->execute([$hash, $name, $emailVal, $role, $priv, $companyId, $partnerId, $id]);
        return ['id' => $id, 'created' => false];
    }
    $pdo->prepare(
        'INSERT INTO users (username, password, full_name, email, role, privileges, company_id, partner_id, status)
         VALUES (?,?,?,?,?,?,?,?,\'active\')'
    )->execute([$username, $hash, $name, $emailVal, $role, $priv, $companyId, $partnerId]);
    return ['id' => (int) $pdo->lastInsertId(), 'created' => true];
}

/**
 * @return array{id:int,token:string}
 */
function e2eEnsureBranchGate(PDO $pdo, int $companyId, string $branchName, string $branchCode, string $gateName): array
{
    $st = $pdo->prepare('SELECT id FROM branches WHERE company_id = ? ORDER BY id ASC LIMIT 1');
    $st->execute([$companyId]);
    $branchId = (int) ($st->fetchColumn() ?: 0);
    if ($branchId <= 0) {
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', $branchCode) ?: 'E2E');
        $code = substr($code, 0, 10);
        // Unique branch codes (uq_branches_code)
        $probe = $pdo->prepare('SELECT id FROM branches WHERE code = ? LIMIT 1');
        $n = 0;
        $try = $code;
        while (true) {
            $probe->execute([$try]);
            if (!$probe->fetchColumn()) {
                $code = $try;
                break;
            }
            $n++;
            $try = substr($code, 0, 8) . $n;
            if ($n > 50) {
                $try = 'E2E' . $companyId;
                break;
            }
        }
        $branchId = hqSaveBranch($pdo, [
            'company_id' => $companyId,
            'name' => $branchName,
            'code' => $code,
            'is_hq' => 0,
            'address' => 'Via E2E 1',
            'status' => 'active',
        ]);
    }

    $st = $pdo->prepare('SELECT id, token FROM gates WHERE sd_branch_id = ? ORDER BY id ASC LIMIT 1');
    $st->execute([$branchId]);
    $gate = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($gate) {
        return ['id' => (int) $gate['id'], 'token' => (string) $gate['token']];
    }

    $gateId = accSaveGate($pdo, $gateName, $branchId, null, 'environment');
    $st = $pdo->prepare('SELECT token FROM gates WHERE id = ?');
    $st->execute([$gateId]);
    $token = (string) ($st->fetchColumn() ?: '');
    return ['id' => $gateId, 'token' => $token];
}

function e2eFindPartnerByCode(PDO $pdo, string $code): ?array
{
    $st = $pdo->prepare('SELECT * FROM partners WHERE referral_code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function e2eHasPaidOrder(PDO $pdo, int $companyId, string $kind): bool
{
    $st = $pdo->prepare(
        "SELECT id FROM company_orders WHERE company_id = ? AND kind = ? AND status = 'paid' LIMIT 1"
    );
    $st->execute([$companyId, $kind]);
    return (bool) $st->fetchColumn();
}

echo "=== HostIQ E2E local scenario ===\n";
echo "base_url={$baseUrl}\n";

if (!$skipDemo) {
    $demo = hqCompanyBySlug($pdo, 'demo');
    if (!$demo) {
        echo "Seeding Demo SpA via seed_demo_company.php…\n";
        passthru('php ' . escapeshellarg(__DIR__ . '/seed_demo_company.php'), $code);
        if ($code !== 0) {
            fwrite(STDERR, "seed_demo_company failed with code {$code}\n");
            exit(1);
        }
    } else {
        echo "demo_company=ok id=" . (int) $demo['id'] . "\n";
    }
}

$plan = hqBillingDefaultPlan($pdo);
if (!$plan) {
    $save = hqBillingPlanSave($pdo, [
        'code' => 'base',
        'name' => 'Piano base',
        'included_users' => 100,
        'user_month_cents' => 50,
        'antenna_cents' => 15000,
        'badge_cents' => 500,
        'badge_extra_min' => 20,
        'active' => 1,
        'sort_order' => 10,
        'notes' => 'E2E default',
    ]);
    if (empty($save['ok'])) {
        fwrite(STDERR, 'Cannot create billing plan: ' . ($save['error'] ?? '?') . "\n");
        exit(1);
    }
    $plan = hqBillingDefaultPlan($pdo);
}
$planId = (int) ($plan['id'] ?? 0);
echo "plan_id={$planId} code=" . (string) ($plan['code'] ?? '') . "\n";

// Realistic HW prices for E2E if still zero
    $antennaCents = (int) ($plan['antenna_cents'] ?? 0);
$badgeCents = (int) ($plan['badge_cents'] ?? 0);
// Prezzi HW assenti o residuo bug (1 cent) → listino E2E realistico
if ($antennaCents < 100 || $badgeCents < 100) {
    hqBillingPlanSave($pdo, [
        'code' => (string) $plan['code'],
        'name' => (string) $plan['name'],
        'included_users' => (int) ($plan['included_users'] ?? 100),
        'user_month_cents' => (int) ($plan['user_month_cents'] ?? 50),
        'antenna_cents' => $antennaCents < 100 ? 15000 : $antennaCents,
        'badge_cents' => $badgeCents < 100 ? 500 : $badgeCents,
        'badge_extra_min' => (int) ($plan['badge_extra_min'] ?? 20),
        'active' => 1,
        'sort_order' => (int) ($plan['sort_order'] ?? 10),
        'notes' => (string) ($plan['notes'] ?? ''),
    ], $planId);
    $plan = hqBillingPlanById($pdo, $planId) ?: $plan;
    echo "plan_prices_updated antenna_cents=" . (int) $plan['antenna_cents']
        . " badge_cents=" . (int) $plan['badge_cents'] . "\n";
}

$partnersSpec = [
    [
        'firm_name' => 'E2E Partner Nord',
        'referral_code' => 'e2e-nord',
        'login' => 'e2e.partner.nord',
        'full_name' => 'Partner Nord E2E',
        'email' => 'nord@e2e-partner.example',
        'client' => [
            'name' => 'Cliente Nord Srl',
            'slug' => 'e2e-cliente-nord',
            'admin' => 'e2e.nord.admin',
            'admin_name' => 'Admin Nord',
            'admin_email' => 'admin@cliente-nord.example',
        ],
    ],
    [
        'firm_name' => 'E2E Partner Sud',
        'referral_code' => 'e2e-sud',
        'login' => 'e2e.partner.sud',
        'full_name' => 'Partner Sud E2E',
        'email' => 'sud@e2e-partner.example',
        'client' => [
            'name' => 'Cliente Sud SpA',
            'slug' => 'e2e-cliente-sud',
            'admin' => 'e2e.sud.admin',
            'admin_name' => 'Admin Sud',
            'admin_email' => 'admin@cliente-sud.example',
        ],
    ],
];

$directSpec = [
    [
        'name' => 'Diretto Alpha Srl',
        'slug' => 'e2e-diretto-alpha',
        'admin' => 'e2e.alpha.admin',
        'admin_name' => 'Admin Alpha',
        'admin_email' => 'admin@diretto-alpha.example',
    ],
    [
        'name' => 'Diretto Beta SpA',
        'slug' => 'e2e-diretto-beta',
        'admin' => 'e2e.beta.admin',
        'admin_name' => 'Admin Beta',
        'admin_email' => 'admin@diretto-beta.example',
    ],
];

$kioskUrls = [];
$accounts = [];

foreach ($partnersSpec as $ps) {
    $existing = e2eFindPartnerByCode($pdo, $ps['referral_code']);
    if ($existing) {
        $partnerId = (int) $existing['id'];
        $save = hqPartnerSave($pdo, [
            'firm_name' => $ps['firm_name'],
            'legal_name' => $ps['firm_name'],
            'referral_code' => $ps['referral_code'],
            'status' => 'active',
            'commission_rate' => 15,
            'brand_label' => $ps['firm_name'],
            'notes' => 'E2E scenario',
        ], $partnerId);
    } else {
        $save = hqPartnerSave($pdo, [
            'firm_name' => $ps['firm_name'],
            'legal_name' => $ps['firm_name'],
            'referral_code' => $ps['referral_code'],
            'status' => 'active',
            'commission_rate' => 15,
            'brand_label' => $ps['firm_name'],
            'notes' => 'E2E scenario',
        ]);
        $partnerId = (int) ($save['id'] ?? 0);
    }
    if (empty($save['ok']) || $partnerId <= 0) {
        fwrite(STDERR, 'Partner save failed: ' . ($save['error'] ?? '?') . "\n");
        exit(1);
    }

    $pu = hqPartnerEnsureUser(
        $pdo,
        $partnerId,
        $ps['login'],
        $ps['full_name'],
        $ps['email'],
        E2E_PARTNER_PASS
    );
    if (empty($pu['ok'])) {
        fwrite(STDERR, 'Partner user failed: ' . ($pu['error'] ?? '?') . "\n");
        exit(1);
    }
    $accounts[] = "partner|{$ps['login']}|" . E2E_PARTNER_PASS;

    $client = $ps['client'];
    $co = hqCompanyBySlug($pdo, $client['slug']);
    if ($co) {
        $cid = hqSaveCompany($pdo, [
            'name' => $client['name'],
            'slug' => $client['slug'],
            'plan' => 'business',
            'plan_id' => $planId,
            'status' => 'active',
            'billing_status' => 'ok',
            'billing_email' => $client['admin_email'],
            'max_users' => 25,
            'billed_users' => 25,
            'partner_id' => $partnerId,
            'notes' => 'E2E partner client',
        ], (int) $co['id']);
    } else {
        $cid = hqSaveCompany($pdo, [
            'name' => $client['name'],
            'slug' => $client['slug'],
            'plan' => 'business',
            'plan_id' => $planId,
            'status' => 'active',
            'billing_status' => 'ok',
            'billing_email' => $client['admin_email'],
            'max_users' => 25,
            'billed_users' => 25,
            'partner_id' => $partnerId,
            'notes' => 'E2E partner client',
        ]);
    }
    e2eUpsertUser(
        $pdo,
        $client['admin'],
        E2E_ADMIN_PASS,
        $client['admin_name'],
        'company_admin',
        $cid,
        null,
        $client['admin_email']
    );
    $accounts[] = "company_admin|{$client['admin']}|" . E2E_ADMIN_PASS;

    $gate = e2eEnsureBranchGate(
        $pdo,
        $cid,
        'Sede ' . $client['name'],
        'E2E' . preg_replace('/[^a-z0-9]/', '', $client['slug']),
        'Ingresso E2E ' . $client['slug']
    );
    $kioskUrls[$client['slug']] = $baseUrl . '/kiosk/?g=' . $gate['token'];
    echo "partner={$ps['referral_code']} id={$partnerId} client={$client['slug']} company_id={$cid} gate={$gate['token']}\n";
}

foreach ($directSpec as $ds) {
    $co = hqCompanyBySlug($pdo, $ds['slug']);
    if ($co) {
        $cid = hqSaveCompany($pdo, [
            'name' => $ds['name'],
            'slug' => $ds['slug'],
            'plan' => 'business',
            'plan_id' => $planId,
            'status' => 'active',
            'billing_status' => 'ok',
            'billing_email' => $ds['admin_email'],
            'max_users' => 30,
            'billed_users' => 30,
            'partner_id' => 0,
            'notes' => 'E2E direct client',
        ], (int) $co['id']);
    } else {
        $cid = hqSaveCompany($pdo, [
            'name' => $ds['name'],
            'slug' => $ds['slug'],
            'plan' => 'business',
            'plan_id' => $planId,
            'status' => 'active',
            'billing_status' => 'ok',
            'billing_email' => $ds['admin_email'],
            'max_users' => 30,
            'billed_users' => 30,
            'partner_id' => 0,
            'notes' => 'E2E direct client',
        ]);
    }
    e2eUpsertUser(
        $pdo,
        $ds['admin'],
        E2E_ADMIN_PASS,
        $ds['admin_name'],
        'company_admin',
        $cid,
        null,
        $ds['admin_email']
    );
    $accounts[] = "company_admin|{$ds['admin']}|" . E2E_ADMIN_PASS;

    $gate = e2eEnsureBranchGate(
        $pdo,
        $cid,
        'Sede ' . $ds['name'],
        'E2E' . preg_replace('/[^a-z0-9]/', '', $ds['slug']),
        'Ingresso E2E ' . $ds['slug']
    );
    $kioskUrls[$ds['slug']] = $baseUrl . '/kiosk/?g=' . $gate['token'];

    $employees = 12;
    $extraMin = (int) ($plan['badge_extra_min'] ?? 20);
    $badges = $employees + $extraMin;
    $users = (int) ($plan['included_users'] ?? 100);

    if (!e2eHasPaidOrder($pdo, $cid, 'initial')) {
        $ord = hqBillingPlaceOrder($pdo, $cid, 'initial', [
            'plan_id' => $planId,
            'employees_declared' => $employees,
            'users_qty' => $users,
            'antennas_qty' => 2,
            'badges_qty' => $badges,
            'source' => 'platform',
        ], 'paid', date('Y-m'), 'E2E initial');
        if (empty($ord['ok'])) {
            fwrite(STDERR, "initial order {$ds['slug']}: " . ($ord['error'] ?? '?') . "\n");
            exit(1);
        }
        echo "order_initial company_id={$cid} order_id=" . (int) $ord['order_id']
            . " total_cents=" . (int) ($ord['quote']['total_cents'] ?? 0) . "\n";
    } else {
        echo "order_initial company_id={$cid} already_paid\n";
    }

    if (!e2eHasPaidOrder($pdo, $cid, 'renewal')) {
        $ren = hqBillingPlaceOrder($pdo, $cid, 'renewal', [
            'plan_id' => $planId,
            'users_qty' => $users,
            'source' => 'platform',
        ], 'paid', date('Y-m', strtotime('+1 month')), 'E2E renewal');
        if (empty($ren['ok'])) {
            fwrite(STDERR, "renewal order {$ds['slug']}: " . ($ren['error'] ?? '?') . "\n");
            exit(1);
        }
        echo "order_renewal company_id={$cid} order_id=" . (int) $ren['order_id']
            . " total_cents=" . (int) ($ren['quote']['total_cents'] ?? 0) . "\n";
    } else {
        echo "order_renewal company_id={$cid} already_paid\n";
    }

    echo "direct={$ds['slug']} company_id={$cid} gate={$gate['token']}\n";
}

// Demo gate URL if present
$demo = hqCompanyBySlug($pdo, 'demo');
if ($demo) {
    $st = $pdo->query('SELECT token FROM gates WHERE active = 1 ORDER BY id ASC LIMIT 1');
    $tok = (string) ($st->fetchColumn() ?: '');
    if ($tok !== '') {
        $kioskUrls['demo'] = $baseUrl . '/kiosk/?g=' . $tok;
    }
    $accounts[] = 'company_admin|demo.admin|Demo-Admin1!';
    $accounts[] = 'company_admin|demo.hr|Demo-Hr1!';
}

echo "\n=== Accounts (E2E passwords) ===\n";
foreach (array_unique($accounts) as $line) {
    echo $line . "\n";
}
echo "platform|admin|<password install locale>\n";
echo "platform|coreone|<stessa di admin>\n";

echo "\n=== Kiosk URLs ===\n";
foreach ($kioskUrls as $slug => $url) {
    echo "{$slug}|{$url}\n";
}

echo "\nDone. Next: php tools/e2e_local_verify.php\n";
