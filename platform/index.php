<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEnsureTenantSchema($pdo);

$companies = hqCompanies($pdo);
$active = count(array_filter($companies, static fn ($c) => ($c['status'] ?? '') === 'active'));
$pastDue = count(array_filter($companies, static fn ($c) => ($c['billing_status'] ?? '') === 'past_due'));
$users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$payments = hqCompanyPayments($pdo, 0);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Platform Core-One', 'platform/index.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker">HostIQ · Platform</p>
        <h2 class="hq-title">Controllo tenant</h2>
        <p class="hq-lead">Come in Core-Ledger: gestisci le aziende clienti, i responsabili e lo stato dei pagamenti. I dati operativi restano ai responsabili di ciascuna azienda.</p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat"><span>Aziende</span><strong><?php echo (int) count($companies); ?></strong></article>
        <article class="hq-stat"><span>Attive</span><strong><?php echo (int) $active; ?></strong></article>
        <article class="hq-stat"><span>Utenti</span><strong><?php echo (int) $users; ?></strong></article>
        <article class="hq-stat"><span>Past due</span><strong><?php echo (int) $pastDue; ?></strong></article>
    </div>
</section>

<section class="hq-grid">
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">
        <h3>Aziende / tenant</h3>
        <p>Crea e sospendi clienti HostIQ, piano e limiti utenti.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/users.php')); ?>">
        <h3>Utenti platform e aziendali</h3>
        <p>Account Core-One e responsabili delle singole aziende.</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">
        <h3>Pagamenti</h3>
        <p>Stato billing e storico pagamenti (manuale / stub Stripe).</p>
    </a>
    <a class="hq-card" href="<?php echo e(accAppUrl('admin/console.php')); ?>">
        <h3>Console azienda attiva</h3>
        <p>Entra nella console operativa del tenant selezionato.</p>
    </a>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Ultimi pagamenti</h2>
            <p>Registrazioni recenti su tutte le aziende.</p>
        </div>
    </header>
    <?php if (!$payments): ?>
        <p class="note">Nessun pagamento registrato.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Azienda</th><th>Periodo</th><th>Importo</th><th>Stato</th><th>Data</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($payments, 0, 8) as $p): ?>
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
<?php accLayoutEnd(); ?>
