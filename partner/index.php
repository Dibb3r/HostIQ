<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePartner();
hqPartnersEnsureSchema($pdo);

$partnerId = hqCurrentPartnerId();
if (accIsPlatform() && $partnerId <= 0) {
    accFlash('I partner si gestiscono da Platform → Vendite indirette.', 'err');
    accRedirect('platform/partners.php');
}
$partner = hqPartnerById($pdo, $partnerId);
if (!$partner) {
    http_response_code(403);
    exit('Partner non configurato.');
}
$isOfficeRent = hqPartnerIsOfficeRent($partner);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'switch') {
            $cid = (int) ($_POST['company_id'] ?? 0);
            if (!hqPartnerOwnsCompany($pdo, $partnerId, $cid)) {
                throw new InvalidArgumentException('Cliente non appartenente al tuo canale.');
            }
            accEnterTenantConsole($cid);
            $name = (string) (hqCompanyById($pdo, $cid)['name'] ?? '');
            accFlash(($isOfficeRent ? 'Ambiente affittuario aperto: ' : 'Ambiente cliente aperto: ') . $name . '.');
            $next = trim((string) ($_POST['next'] ?? ''));
            $allowedNext = ['admin/console.php', 'admin/quotes.php', 'admin/onboarding.php', 'admin/settings.php'];
            if ($next !== '' && in_array($next, $allowedNext, true)) {
                accRedirect($next);
            }
            accRedirect('admin/console.php');
        }
        if ($action === 'create_company' && accIsPartner()) {
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '') {
                throw new InvalidArgumentException($isOfficeRent ? 'Nome affittuario obbligatorio.' : 'Nome cliente obbligatorio.');
            }
            $cid = hqSaveCompany($pdo, [
                'name' => $name,
                'slug' => (string) ($_POST['slug'] ?? ''),
                'partner_id' => $partnerId,
                'plan_id' => (int) ($_POST['plan_id'] ?? 0),
                'status' => 'active',
                'billing_status' => 'trialing',
                'deployment_mode' => 'cloud',
            ], null);
            accFlash($isOfficeRent
                ? 'Affittuario creato. Completa identità nell’ambiente, poi assegna gli spazi da Spazi e totem.'
                : 'Cliente creato. Completa identità e onboarding nell’ambiente.');
            accEnterTenantConsole($cid);
            accRedirect('admin/onboarding.php');
        }
        if ($action === 'save_profile' && (accIsPartner() || accIsPlatform())) {
            $result = hqPartnerSaveProfile($pdo, $partnerId, $_POST);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Salvataggio non riuscito.'));
            }
            accFlash('Anagrafica partner aggiornata. Compare nelle informative e nel kiosk dei tuoi clienti.');
            accRedirect('partner/index.php#anagrafica');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'create_company') {
            accRedirect('partner/index.php?new=1');
        }
    }
    accRedirect('partner/index.php');
}

$companies = hqPartnerCompanies($pdo, $partnerId);
$plans = hqBillingPlans($pdo, true);
$wantNew = isset($_GET['new']);
$orSpaces = $isOfficeRent ? hqOrSpaces($pdo, $partnerId, true) : [];
$orByCompany = $isOfficeRent ? hqOrSpacesByCompany($pdo, $partnerId) : [];
$orStats = $isOfficeRent ? hqOrLandlordStats($pdo, $partnerId, count($companies)) : null;
$orFreeSpaces = [];
if ($isOfficeRent) {
    foreach ($orSpaces as $s) {
        if ((int) ($s['assigned_company_id'] ?? 0) <= 0) {
            $orFreeSpaces[] = $s;
        }
    }
}
$dash = $isOfficeRent ? null : hqStatsPartnerDashboard($pdo, $partnerId, $partner);
$kpi = $dash['kpi'] ?? [];
$sec = $dash['secondary'] ?? [];
$charts = $dash['charts'] ?? ['billing' => [], 'revenue' => [], 'orders' => []];
$problems = $dash['problems'] ?? ['at_risk' => [], 'open_quotes' => []];
$payments = $isOfficeRent
    ? hqPartnerPayments($pdo, $partnerId, 20)
    : (($dash['recent_payments'] ?? null) ?: hqPartnerPayments($pdo, $partnerId, 50));
$orders = $isOfficeRent
    ? hqPartnerOrders($pdo, $partnerId, 20)
    : (($dash['recent_orders'] ?? null) ?: hqPartnerOrders($pdo, $partnerId, 50));
$formatEur = static function (int $cents): string {
    return number_format($cents / 100, 2, ',', '.') . ' €';
};
$eur = static fn (int $c): string => hqStatsFormatEur($c);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart($isOfficeRent ? 'Affittuari' : 'Console partner', 'partner/index.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker"><?php echo $isOfficeRent ? 'Office Rent · Landlord' : 'Vendite indirette · HostIQ'; ?></p>
        <h2 class="hq-title"><?php echo e((string) $partner['firm_name']); ?></h2>
        <p class="hq-lead">
            <?php if ($isOfficeRent): ?>
                Qui gestisci le <strong>aziende affittuarie</strong>. Uffici e sale si creano e assegnano in
                <a href="<?php echo e(accAppUrl('partner/spaces.php')); ?>">Spazi e totem</a>.
            <?php else: ?>
                Dashboard canale: clienti, vendite, margini e preventivi in attesa.
                Core-One fattura te; tu fatturi il cliente finale.
            <?php endif; ?>
        </p>
    </div>
    <?php if ($isOfficeRent && $orStats): ?>
    <div class="hq-stat-grid">
        <article class="hq-stat"><span>Affittuari</span><strong><?php echo (int) $orStats['tenants']; ?></strong></article>
        <article class="hq-stat"><span>Spazi</span><strong><?php echo (int) $orStats['spaces']; ?></strong></article>
        <article class="hq-stat"><span>Assegnati</span><strong><?php echo (int) $orStats['assigned']; ?></strong></article>
        <article class="hq-stat"><span>Liberi</span><strong><?php echo (int) $orStats['free']; ?></strong></article>
    </div>
    <?php else: ?>
    <div class="hq-stat-grid">
        <article class="hq-stat"><span>Clienti</span><strong><?php echo (int) ($kpi['clients'] ?? 0); ?></strong></article>
        <article class="hq-stat"><span>Codice</span><strong><?php echo e((string) $partner['referral_code']); ?></strong></article>
        <article class="hq-stat"><span>Margine Core-One</span><strong><?php echo e(number_format((float) ($kpi['commission_rate'] ?? 0), 1, ',', '.')); ?>%</strong></article>
        <article class="hq-stat"><span>Tuo markup</span><strong><?php echo e(number_format((float) ($kpi['markup_rate'] ?? 0), 1, ',', '.')); ?>%</strong></article>
    </div>
    <?php endif; ?>
</section>

<?php if ($isOfficeRent): ?>
<div class="hq-dash-grid">
    <a class="hq-dash-card" href="#clienti">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Affittuari</span>
                <div class="hq-dash-stat-value"><?php echo (int) $orStats['tenants']; ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">A</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('partner/spaces.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Spazi building</span>
                <div class="hq-dash-stat-value"><?php echo (int) $orStats['spaces']; ?></div>
            </div>
            <div class="hq-dash-icon is-teal" aria-hidden="true">S</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('partner/spaces.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Spazi liberi</span>
                <div class="hq-dash-stat-value <?php echo (int) $orStats['free'] > 0 ? 'is-warn' : 'is-ok'; ?>">
                    <?php echo (int) $orStats['free']; ?>
                </div>
            </div>
            <div class="hq-dash-icon is-amber" aria-hidden="true">○</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('partner/spaces.php#totem')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Totem building</span>
                <div class="hq-dash-stat-value"><?php echo (int) $orStats['gates']; ?></div>
            </div>
            <div class="hq-dash-icon is-sky" aria-hidden="true">▣</div>
        </div>
    </a>
</div>

<?php if ($orFreeSpaces): ?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Spazi da assegnare</h2>
            <p>Creati ma non ancora collegati a un affittuario.</p>
        </div>
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('partner/spaces.php')); ?>">Assegna in Spazi</a>
    </header>
    <ul class="hq-muted" style="margin:0;padding-left:1.2rem">
        <?php foreach ($orFreeSpaces as $fs): ?>
            <li>
                <strong><?php echo e((string) $fs['name']); ?></strong>
                · <?php echo (($fs['space_kind'] ?? '') === 'meeting_room') ? 'Sala' : 'Ufficio'; ?>
                <?php if (trim((string) ($fs['floor_label'] ?? '')) !== ''): ?>
                    · <?php echo e((string) $fs['floor_label']); ?>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="hq-panel" id="clienti">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Affittuari</h2>
            <p>
                Ogni riga è un’<strong>azienda</strong> (tenant). Le persone che usano l’ufficio (anche più di una)
                si gestiscono dentro l’ambiente → Anagrafiche / utenti. Lo spazio si assegna da Spazi e totem.
            </p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('partner/spaces.php')); ?>">Spazi e totem</a>
            <a class="btn" href="<?php echo e(accAppUrl('legal/index.php')); ?>">Informative</a>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('partner/index.php?new=1')); ?>">Nuovo affittuario</a>
        </div>
    </header>
    <?php if (!$companies): ?>
        <p class="note">Nessun affittuario. Crea la prima azienda, poi assegna gli spazi.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Affittuario (azienda)</th><th>Spazi</th><th>Persone</th><th>Stato</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($companies as $c):
                    $cid = (int) $c['id'];
                    $assigned = $orByCompany[$cid] ?? [];
                    $peopleN = 0;
                    try {
                        $stP = $pdo->prepare('SELECT COUNT(*) FROM people WHERE company_id = ?');
                        $stP->execute([$cid]);
                        $peopleN = (int) $stP->fetchColumn();
                    } catch (Throwable $e) {
                        $peopleN = 0;
                    }
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $c['name']); ?></strong>
                            <div class="hq-muted"><?php echo e((string) $c['slug']); ?></div>
                        </td>
                        <td>
                            <?php if (!$assigned): ?>
                                <span class="hq-muted">Nessuno — <a href="<?php echo e(accAppUrl('partner/spaces.php')); ?>">assegna</a></span>
                            <?php else: ?>
                                <?php
                                $bits = [];
                                foreach ($assigned as $sp) {
                                    $kind = (($sp['space_kind'] ?? '') === 'meeting_room') ? 'Sala' : 'Ufficio';
                                    $bits[] = $kind . ' «' . (string) $sp['name'] . '»';
                                }
                                echo e(implode(', ', $bits));
                                ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $peopleN; ?></td>
                        <td><?php echo e((string) $c['status']); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('legal/index.php?company_id=' . $cid)); ?>">Legale</a>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="switch">
                                <input type="hidden" name="company_id" value="<?php echo $cid; ?>">
                                <button class="btn btn-primary" type="submit" title="Entra nella console dell’affittuario (brand, anagrafiche, inviti)">Apri console</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="hint" style="margin-top:10px">
            <strong>Apri console</strong> non è la Platform: è l’ambiente HostIQ di quell’azienda (come se fossi il loro admin).
            In simulazione partner la barra indica «Ambiente affittuario»; usa <em>Esci → console partner</em> per tornare qui.
        </p>
    <?php endif; ?>
</section>

<?php else: ?>
<div class="hq-dash-grid">
    <a class="hq-dash-card" href="#clienti">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Clienti</span>
                <div class="hq-dash-stat-value"><?php echo (int) $kpi['clients']; ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">C</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('partner/quotes.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Preventivi in attesa</span>
                <div class="hq-dash-stat-value is-warn"><?php echo (int) $kpi['open_quotes']; ?></div>
            </div>
            <div class="hq-dash-icon is-amber" aria-hidden="true">€</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('partner/quotes.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Offerte emesse</span>
                <div class="hq-dash-stat-value is-info"><?php echo (int) $kpi['offers_emitted']; ?></div>
            </div>
            <div class="hq-dash-icon is-sky" aria-hidden="true">↗</div>
        </div>
    </a>
    <a class="hq-dash-card" href="#clienti">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Past due</span>
                <div class="hq-dash-stat-value is-danger"><?php echo (int) $kpi['past_due']; ?></div>
            </div>
            <div class="hq-dash-icon is-red" aria-hidden="true">!</div>
        </div>
    </a>
    <div class="hq-dash-card">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Margine HW (pipeline)</span>
                <div class="hq-dash-stat-value is-teal"><?php echo e($eur((int) $kpi['margin_hw_cents'])); ?></div>
            </div>
            <div class="hq-dash-icon is-teal" aria-hidden="true">+</div>
        </div>
    </div>
    <div class="hq-dash-card">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Margine canone / mese</span>
                <div class="hq-dash-stat-value is-ok"><?php echo e($eur((int) $kpi['margin_monthly_cents'])); ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">≈</div>
        </div>
    </div>
</div>

<div class="hq-dash-secondary">
    <div class="hq-dash-card hq-dash-tint-green">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Pagamenti 30 gg (te→Core-One)</span>
                <div class="hq-dash-stat-value"><?php echo e($eur((int) $sec['paid_30d_cents'])); ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">€</div>
        </div>
    </div>
    <div class="hq-dash-card hq-dash-tint-teal">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Markup listino</span>
                <div class="hq-dash-stat-value"><?php echo e(number_format((float) $kpi['markup_rate'], 1, ',', '.')); ?>%</div>
            </div>
            <div class="hq-dash-icon is-teal" aria-hidden="true">%</div>
        </div>
    </div>
    <div class="hq-dash-card hq-dash-tint-sky">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Clienti attivi</span>
                <div class="hq-dash-stat-value"><?php echo (int) $kpi['active']; ?></div>
            </div>
            <div class="hq-dash-icon is-sky" aria-hidden="true">✓</div>
        </div>
    </div>
</div>

<div class="hq-dash-charts">
    <div class="hq-dash-chart-card">
        <div class="hq-dash-chart-head">
            <div>
                <h3>Clienti per billing</h3>
                <p>Stato commerciale</p>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">◎</div>
        </div>
        <div class="hq-dash-chart"><canvas id="hqPartnerChartBilling"></canvas></div>
    </div>
    <div class="hq-dash-chart-card">
        <div class="hq-dash-chart-head">
            <div>
                <h3>Vendite / canoni</h3>
                <p>Pagamenti paid (12 mesi)</p>
            </div>
            <div class="hq-dash-icon is-sky" aria-hidden="true">↗</div>
        </div>
        <div class="hq-dash-chart"><canvas id="hqPartnerChartRevenue"></canvas></div>
    </div>
    <div class="hq-dash-chart-card">
        <div class="hq-dash-chart-head">
            <div>
                <h3>Pipeline ordini</h3>
                <p>Per stato sul canale</p>
            </div>
            <div class="hq-dash-icon is-amber" aria-hidden="true">≡</div>
        </div>
        <div class="hq-dash-chart"><canvas id="hqPartnerChartOrders"></canvas></div>
    </div>
</div>

<div class="hq-dash-split hq-dash-problems">
    <section class="hq-panel">
        <header class="hq-panel-head">
            <div>
                <h2>Clienti a rischio</h2>
                <p>Past due o sospesi.</p>
            </div>
        </header>
        <?php if (!$problems['at_risk']): ?>
            <p class="note">Nessun cliente a rischio.</p>
        <?php else: ?>
            <div class="hq-table-wrap">
                <table class="hq-table">
                    <thead><tr><th>Cliente</th><th>Stato</th><th>Billing</th></tr></thead>
                    <tbody>
                    <?php foreach ($problems['at_risk'] as $c): ?>
                        <tr>
                            <td><strong><?php echo e((string) ($c['name'] ?? '')); ?></strong></td>
                            <td><?php echo e((string) ($c['status'] ?? '')); ?></td>
                            <td><span class="hq-chip-danger"><?php echo e((string) ($c['billing_status'] ?? '')); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <section class="hq-panel">
        <header class="hq-panel-head hq-toolbar">
            <div>
                <h2>Preventivi aperti</h2>
                <p>In attesa di risposta.</p>
            </div>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('partner/quotes.php')); ?>">Offerte</a>
        </header>
        <?php if (!$problems['open_quotes']): ?>
            <p class="note">Nessun preventivo aperto.</p>
        <?php else: ?>
            <div class="hq-table-wrap">
                <table class="hq-table">
                    <thead><tr><th>Cliente</th><th>Stato</th><th>Quando</th></tr></thead>
                    <tbody>
                    <?php foreach ($problems['open_quotes'] as $ord): ?>
                        <tr>
                            <td><?php echo e((string) ($ord['company_name'] ?? '')); ?></td>
                            <td><?php echo e(hqBillingStatusLabel((string) ($ord['status'] ?? ''))); ?></td>
                            <td><?php echo e(accFormatWhen((string) ($ord['created_at'] ?? ''))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="hq-panel" id="clienti">
    <header class="hq-panel-head hq-toolbar">
        <div><h2>I miei clienti</h2></div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('partner/quotes.php')); ?>">Offerte canale</a>
            <a class="btn" href="<?php echo e(accAppUrl('legal/index.php')); ?>">Informative (bozza)</a>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('partner/index.php?new=1')); ?>">Nuovo</a>
        </div>
    </header>
    <?php if (!$companies): ?>
        <p class="note">Nessun cliente ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Azienda</th><th>Stato</th><th>Billing</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($companies as $c): ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $c['name']); ?></strong>
                            <div class="hq-muted"><?php echo e((string) $c['slug']); ?></div>
                        </td>
                        <td><?php echo e((string) $c['status']); ?></td>
                        <td><?php echo e((string) $c['billing_status']); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('legal/index.php?company_id=' . (int) $c['id'])); ?>">Legale</a>
                            <a class="btn" href="<?php echo e(accAppUrl('partner/quotes.php?company_id=' . (int) $c['id'])); ?>">Offerta</a>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="switch">
                                <input type="hidden" name="company_id" value="<?php echo (int) $c['id']; ?>">
                                <button class="btn btn-primary" type="submit">Apri ambiente</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<div class="hq-glass-overlay" id="cliente-form" hidden data-hq-dialog<?php echo $wantNew ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="cliente-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="cliente-form-title"><?php echo $isOfficeRent ? 'Nuovo affittuario' : 'Nuovo cliente'; ?></h2>
                <p class="hq-muted"><?php echo $isOfficeRent
                    ? 'Crea il tenant dell’azienda che affitta. Poi assegna uffici/sale da Spazi e totem.'
                    : 'Crea un tenant sotto il tuo canale. Poi apri l’ambiente per sedi, ingressi e brand.'; ?></p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="create_company">
                <div class="hq-form-grid">
                    <label><?php echo $isOfficeRent ? 'Nome affittuario' : 'Nome azienda'; ?><?php echo hqFieldHelp($isOfficeRent ? 'Ragione sociale / nome commerciale dell’azienda che affitta.' : 'Nome commerciale del nuovo tenant cliente.'); ?>
                        <input name="name" required maxlength="160" placeholder="<?php echo $isOfficeRent ? 'Es. Alpha Srl' : 'Es. Cliente SpA'; ?>">
                    </label>
                    <label>Slug (opzionale)<?php echo hqFieldHelp('Identificativo URL-safe. Vuoto = generato dal nome.'); ?>
                        <input name="slug" maxlength="64" spellcheck="false" placeholder="auto">
                    </label>
                    <label>Piano listino<?php echo hqFieldHelp('Piano commerciale iniziale HostIQ.'); ?>
                        <select name="plan_id">
                            <option value="0">Default</option>
                            <?php foreach ($plans as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>"><?php echo e((string) $p['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $isOfficeRent ? 'Crea e apri ambiente' : 'Crea e apri onboarding'; ?></button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<section class="hq-panel hq-partner-compact" id="anagrafica">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Anagrafica in informative</h2>
            <p class="hq-muted">ToS/DPA/kiosk · markup entro tetto Platform</p>
        </div>
        <button class="btn btn-primary" type="submit" form="partner-profile-form">Salva</button>
    </header>
    <form class="hq-partner-profile-form" method="post" id="partner-profile-form">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save_profile">
        <div class="hq-form-grid hq-form-grid-3">
            <label>Nome commerciale<?php echo hqFieldHelp('Nome con cui appari in console e canale.'); ?>
                <input name="firm_name" required maxlength="160" value="<?php echo e((string) ($partner['firm_name'] ?? '')); ?>">
            </label>
            <label>Ragione sociale<?php echo hqFieldHelp('Denominazione legale. Se vuota = nome commerciale.'); ?>
                <input name="legal_name" maxlength="190" value="<?php echo e((string) ($partner['legal_name'] ?? '')); ?>">
            </label>
            <label>Brand informative<?php echo hqFieldHelp('Testo brand nelle informative privacy.'); ?>
                <input name="brand_label" maxlength="120" value="<?php echo e((string) ($partner['brand_label'] ?? '')); ?>">
            </label>
            <label>P.IVA
                <input name="vat_number" maxlength="32" value="<?php echo e((string) ($partner['vat_number'] ?? '')); ?>" spellcheck="false">
            </label>
            <label>Codice fiscale
                <input name="tax_code" maxlength="32" value="<?php echo e((string) ($partner['tax_code'] ?? '')); ?>" spellcheck="false">
            </label>
            <label>Markup listino %<?php echo hqFieldHelp('Prezzo cliente = listino × (1 + markup/100). Max = tetto Platform.'); ?>
                <input name="reseller_markup_rate" type="number" min="0"
                       max="<?php echo e((string) ($partner['reseller_markup_cap'] ?? 30)); ?>"
                       step="0.01"
                       value="<?php echo e((string) ($partner['reseller_markup_rate'] ?? '0')); ?>">
            </label>
            <label class="hq-span-2">Sede legale
                <input name="legal_address" maxlength="255" value="<?php echo e((string) ($partner['legal_address'] ?? '')); ?>">
            </label>
            <label>Città
                <input name="legal_city" maxlength="120" value="<?php echo e((string) ($partner['legal_city'] ?? '')); ?>">
            </label>
            <label>CAP
                <input name="legal_postal" maxlength="16" value="<?php echo e((string) ($partner['legal_postal'] ?? '')); ?>">
            </label>
            <label>Paese
                <input name="legal_country" maxlength="2" value="<?php echo e((string) ($partner['legal_country'] ?? 'IT')); ?>">
            </label>
            <label>Email fatturazione
                <input name="invoice_email" type="email" maxlength="190" value="<?php echo e((string) ($partner['invoice_email'] ?? '')); ?>">
            </label>
            <label>Email privacy
                <input name="privacy_email" type="email" maxlength="190" value="<?php echo e((string) ($partner['privacy_email'] ?? '')); ?>">
            </label>
            <label>PEC
                <input name="pec_email" type="email" maxlength="190" value="<?php echo e((string) ($partner['pec_email'] ?? '')); ?>">
            </label>
            <label>Telefono
                <input name="phone" maxlength="64" value="<?php echo e((string) ($partner['phone'] ?? '')); ?>">
            </label>
            <label>IBAN
                <input name="iban" maxlength="64" value="<?php echo e((string) ($partner['iban'] ?? '')); ?>" spellcheck="false">
            </label>
            <label>Banca
                <input name="bank_name" maxlength="120" value="<?php echo e((string) ($partner['bank_name'] ?? '')); ?>">
            </label>
        </div>
        <p class="hint hq-partner-profile-hint">
            Tetto markup <?php echo e(number_format((float) ($partner['reseller_markup_cap'] ?? 30), 1, ',', '.')); ?>% ·
            codice <code><?php echo e((string) $partner['referral_code']); ?></code> ·
            margine Core-One <?php echo e(number_format((float) $partner['commission_rate'], 1, ',', '.')); ?>%
        </p>
    </form>
</section>

<section class="hq-panel hq-partner-compact" id="canoni">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2><?php echo $isOfficeRent ? 'Canoni HostIQ (Core-One → te)' : 'Canoni e ordini'; ?></h2>
            <p class="hq-muted">Importi = fattura Core-One→te<?php if (!$isOfficeRent): ?> · <a href="<?php echo e(accAppUrl('partner/quotes.php')); ?>">Offerte canale</a><?php endif; ?></p>
        </div>
    </header>
    <div class="hq-partner-canoni-grid">
        <div>
            <h3 class="hq-partner-subhead">Pagamenti</h3>
            <?php if (!$payments): ?>
                <p class="note">Nessun pagamento.</p>
            <?php else: ?>
                <div class="hq-table-wrap">
                    <table class="hq-table hq-partner-dense-table">
                        <thead><tr><th>Cliente</th><th>Periodo</th><th>Importo</th><th>Stato</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($payments, 0, 12) as $pay): ?>
                            <tr>
                                <td><?php echo e((string) ($pay['company_name'] ?? '')); ?></td>
                                <td><?php echo e((string) ($pay['period_label'] ?? '—')); ?></td>
                                <td><?php echo e($formatEur((int) ($pay['amount_cents'] ?? 0))); ?></td>
                                <td><?php echo e((string) ($pay['status'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <div>
            <h3 class="hq-partner-subhead">Ordini / preventivi</h3>
            <?php if (!$orders): ?>
                <p class="note">Nessun ordine.</p>
            <?php else: ?>
                <div class="hq-table-wrap">
                    <table class="hq-table hq-partner-dense-table">
                        <thead><tr><th>Cliente</th><th>Totale</th><th>Stato</th><th>Quando</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($orders, 0, 12) as $ord): ?>
                            <tr>
                                <td><?php echo e((string) ($ord['company_name'] ?? '')); ?></td>
                                <td><?php echo e($formatEur((int) ($ord['total_cents'] ?? 0))); ?></td>
                                <td><?php echo e((string) ($ord['status'] ?? '')); ?></td>
                                <td><?php echo e(function_exists('accFormatWhen') ? accFormatWhen((string) ($ord['created_at'] ?? '')) : (string) ($ord['created_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if (!$isOfficeRent): ?>
<script src="<?php echo e(accAppUrl('js/vendor/chart.umd.min.js')); ?>"></script>
<script src="<?php echo e(accAppUrl('js/hq-charts.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/hq-charts.js')); ?>"></script>
<script>
(function () {
    if (!window.hqCharts) return;
    var billing = <?php echo json_encode($charts['billing'], JSON_UNESCAPED_UNICODE); ?>;
    var revenue = <?php echo json_encode($charts['revenue'], JSON_UNESCAPED_UNICODE); ?>;
    var orders = <?php echo json_encode($charts['orders'], JSON_UNESCAPED_UNICODE); ?>;
    hqCharts.render('hqPartnerChartBilling', 'doughnut', billing);
    hqCharts.render('hqPartnerChartRevenue', 'line', revenue, { money: true, legend: false });
    hqCharts.render('hqPartnerChartOrders', 'bar', orders, { legend: false, stepSize: 1 });
})();
</script>
<?php endif; ?>
<?php accLayoutEnd(); ?>

