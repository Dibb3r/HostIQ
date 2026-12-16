<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEnsureTenantSchema($pdo);
hqBillingEnsureSchema($pdo);

$dash = hqStatsPlatformDashboard($pdo);
$kpi = $dash['kpi'];
$sec = $dash['secondary'];
$charts = $dash['charts'];
$problems = $dash['problems'];
$eur = static fn (int $c): string => hqStatsFormatEur($c);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Platform Core-One', 'platform/index.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker">HostIQ · Platform</p>
        <h2 class="hq-title">Dashboard Core-One</h2>
        <p class="hq-lead">Andamenti SaaS, problematiche tenant, vendite e preventivi in attesa. I dati operativi restano nell’ambiente di ciascun cliente.</p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat"><span>MRR stimato</span><strong><?php echo e($eur((int) $kpi['mrr_cents'])); ?></strong></article>
        <article class="hq-stat"><span>Incassi 30 gg</span><strong><?php echo e($eur((int) $sec['paid_30d_cents'])); ?></strong></article>
        <article class="hq-stat"><span>Preventivi aperti</span><strong><?php echo (int) $kpi['open_quotes']; ?></strong></article>
        <article class="hq-stat"><span>Past due</span><strong><?php echo (int) $kpi['past_due']; ?></strong></article>
    </div>
</section>

<div class="hq-dash-grid">
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Tenant</span>
                <div class="hq-dash-stat-value"><?php echo (int) $kpi['tenants']; ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">T</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Attivi</span>
                <div class="hq-dash-stat-value is-ok"><?php echo (int) $kpi['active']; ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">✓</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Past due</span>
                <div class="hq-dash-stat-value is-warn"><?php echo (int) $kpi['past_due']; ?></div>
            </div>
            <div class="hq-dash-icon is-amber" aria-hidden="true">!</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Preventivi aperti</span>
                <div class="hq-dash-stat-value is-info"><?php echo (int) $kpi['open_quotes']; ?></div>
            </div>
            <div class="hq-dash-icon is-sky" aria-hidden="true">€</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('platform/partners.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Partner attivi</span>
                <div class="hq-dash-stat-value is-teal"><?php echo (int) $kpi['partners_active']; ?></div>
            </div>
            <div class="hq-dash-icon is-teal" aria-hidden="true">P</div>
        </div>
    </a>
    <a class="hq-dash-card" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">MRR Core-One</span>
                <div class="hq-dash-stat-value is-ok"><?php echo e($eur((int) $kpi['mrr_cents'])); ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">↗</div>
        </div>
    </a>
</div>

<div class="hq-dash-secondary">
    <a class="hq-dash-card hq-dash-tint-green" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Incassi 30 gg</span>
                <div class="hq-dash-stat-value"><?php echo e($eur((int) $sec['paid_30d_cents'])); ?></div>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">€</div>
        </div>
    </a>
    <div class="hq-dash-card hq-dash-tint-amber">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Annullati 30 gg</span>
                <div class="hq-dash-stat-value is-warn"><?php echo (int) $sec['canceled_30d']; ?></div>
            </div>
            <div class="hq-dash-icon is-amber" aria-hidden="true">×</div>
        </div>
    </div>
    <a class="hq-dash-card hq-dash-tint-sky" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Diretti / Canale</span>
                <div class="hq-dash-stat-value"><?php echo (int) $sec['direct']; ?> / <?php echo (int) $sec['channel']; ?></div>
            </div>
            <div class="hq-dash-icon is-sky" aria-hidden="true">⇄</div>
        </div>
    </a>
    <a class="hq-dash-card hq-dash-tint-teal" href="<?php echo e(accAppUrl('platform/users.php')); ?>">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Utenti globali</span>
                <div class="hq-dash-stat-value"><?php echo (int) $sec['users']; ?></div>
            </div>
            <div class="hq-dash-icon is-teal" aria-hidden="true">U</div>
        </div>
    </a>
    <div class="hq-dash-card hq-dash-tint-red">
        <div class="hq-dash-card-inner">
            <div>
                <span class="hq-dash-stat-label">Sospesi</span>
                <div class="hq-dash-stat-value is-danger"><?php echo (int) $kpi['suspended']; ?></div>
            </div>
            <div class="hq-dash-icon is-red" aria-hidden="true">⏸</div>
        </div>
    </div>
</div>

<div class="hq-dash-charts">
    <div class="hq-dash-chart-card">
        <div class="hq-dash-chart-head">
            <div>
                <h3>Tenant per billing</h3>
                <p>Stato commerciale</p>
            </div>
            <div class="hq-dash-icon is-green" aria-hidden="true">◎</div>
        </div>
        <div class="hq-dash-chart"><canvas id="hqChartBilling"></canvas></div>
    </div>
    <div class="hq-dash-chart-card">
        <div class="hq-dash-chart-head">
            <div>
                <h3>Incassi mensili</h3>
                <p>Pagamenti paid (12 mesi)</p>
            </div>
            <div class="hq-dash-icon is-sky" aria-hidden="true">↗</div>
        </div>
        <div class="hq-dash-chart"><canvas id="hqChartRevenue"></canvas></div>
    </div>
    <div class="hq-dash-chart-card">
        <div class="hq-dash-chart-head">
            <div>
                <h3>Pipeline ordini</h3>
                <p>Per stato</p>
            </div>
            <div class="hq-dash-icon is-amber" aria-hidden="true">≡</div>
        </div>
        <div class="hq-dash-chart"><canvas id="hqChartOrders"></canvas></div>
    </div>
</div>

<div class="hq-dash-split hq-dash-problems">
    <section class="hq-panel">
        <header class="hq-panel-head hq-toolbar">
            <div>
                <h2>Problematiche</h2>
                <p>Past due e richieste preventivo ferme da oltre 7 giorni.</p>
            </div>
            <a class="btn" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">Billing</a>
        </header>
        <?php if (!$problems['past_due'] && !$problems['stale_quotes']): ?>
            <p class="note">Nessuna criticità aperta.</p>
        <?php else: ?>
            <div class="hq-table-wrap">
                <table class="hq-table">
                    <thead><tr><th>Tipo</th><th>Dettaglio</th><th>Stato</th></tr></thead>
                    <tbody>
                    <?php foreach ($problems['past_due'] as $c): ?>
                        <tr>
                            <td><span class="hq-chip-danger">Past due</span></td>
                            <td>
                                <strong><?php echo e((string) ($c['name'] ?? '')); ?></strong>
                                <div class="hq-muted"><?php echo e((string) ($c['slug'] ?? '')); ?></div>
                            </td>
                            <td><?php echo e((string) ($c['billing_status'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($problems['stale_quotes'] as $q): ?>
                        <tr>
                            <td><span class="hq-chip-warn">Preventivo</span></td>
                            <td>
                                <strong><?php echo e((string) ($q['company_name'] ?? '')); ?></strong>
                                <div class="hq-muted"><?php echo e(hqBillingOrderLabel((string) ($q['kind'] ?? ''))); ?> · <?php echo e(accFormatWhen((string) ($q['created_at'] ?? ''))); ?></div>
                            </td>
                            <td><?php echo e(hqBillingStatusLabel((string) ($q['status'] ?? ''))); ?></td>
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
                <p>Richieste e offerte da chiudere.</p>
            </div>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">Apri</a>
        </header>
        <?php if (!$dash['open_quotes']): ?>
            <p class="note">Nessun preventivo in coda.</p>
        <?php else: ?>
            <div class="hq-table-wrap">
                <table class="hq-table">
                    <thead><tr><th>Azienda</th><th>Stato</th><th>Quando</th></tr></thead>
                    <tbody>
                    <?php foreach ($dash['open_quotes'] as $q): ?>
                        <tr>
                            <td><?php echo e((string) ($q['company_name'] ?? '')); ?></td>
                            <td><?php echo e(hqBillingStatusLabel((string) ($q['status'] ?? ''))); ?></td>
                            <td><?php echo e(accFormatWhen((string) ($q['created_at'] ?? ''))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="hq-dash-quick hq-grid">
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">
        <h3>Tenant clienti</h3>
        <p>Crea, sospendi, apri ambiente.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">
        <h3>Pagamenti e rinnovi</h3>
        <p>Ordini, preventivi, canoni.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/partners.php')); ?>">
        <h3>Vendite indirette</h3>
        <p>Partner, margini, clienti canale.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/plans.php')); ?>">
        <h3>Piani e listino</h3>
        <p>Prezzi utente, antenna, badge.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/mail.php')); ?>">
        <h3>Posta Core-One</h3>
        <p>Notifiche e SMTP.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/email_logs.php')); ?>">
        <h3>Log email</h3>
        <p>Consegne e errori.</p>
    </a>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Ultimi pagamenti</h2>
            <p>Registrazioni recenti su tutte le aziende.</p>
        </div>
    </header>
    <?php if (!$dash['recent_payments']): ?>
        <p class="note">Nessun pagamento registrato.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Azienda</th><th>Periodo</th><th>Importo</th><th>Stato</th><th>Data</th></tr></thead>
                <tbody>
                <?php foreach ($dash['recent_payments'] as $p): ?>
                    <tr>
                        <td><?php echo e((string) $p['company_name']); ?></td>
                        <td><?php echo e((string) $p['period_label']); ?></td>
                        <td><?php echo e(number_format(((int) $p['amount_cents']) / 100, 2, ',', '.') . ' ' . $p['currency']); ?></td>
                        <td><?php echo e((string) $p['status']); ?></td>
                        <td><?php echo e(accFormatWhen((string) ($p['paid_at'] ?: $p['created_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="<?php echo e(accAppUrl('js/hq-charts.js')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/js/hq-charts.js')); ?>"></script>
<script>
(function () {
    if (!window.hqCharts) return;
    var billing = <?php echo json_encode($charts['billing'], JSON_UNESCAPED_UNICODE); ?>;
    var revenue = <?php echo json_encode($charts['revenue'], JSON_UNESCAPED_UNICODE); ?>;
    var orders = <?php echo json_encode($charts['orders'], JSON_UNESCAPED_UNICODE); ?>;
    hqCharts.render('hqChartBilling', 'doughnut', billing);
    hqCharts.render('hqChartRevenue', 'line', revenue, { money: true, legend: false });
    hqCharts.render('hqChartOrders', 'bar', orders, { legend: false, stepSize: 1 });
})();
</script>
<?php accLayoutEnd(); ?>
