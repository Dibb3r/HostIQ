<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEnsureTenantSchema($pdo);

$companies = hqCompanies($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    try {
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $amount = (float) str_replace(',', '.', (string) ($_POST['amount'] ?? '0'));
        $status = (string) ($_POST['status'] ?? 'paid');
        $period = trim((string) ($_POST['period_label'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        if ($companyId <= 0 || !hqCompanyById($pdo, $companyId)) {
            throw new InvalidArgumentException('Azienda non valida.');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Importo non valido.');
        }
        if (!in_array($status, ['pending', 'paid', 'failed', 'refunded'], true)) {
            $status = 'paid';
        }
        if ($period === '') {
            $period = date('Y-m');
        }
        hqAddPayment($pdo, $companyId, (int) round($amount * 100), $status, $period, $note);
        accFlash('Pagamento registrato.');
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('platform/billing.php');
}

$payments = hqCompanyPayments($pdo, 0);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Pagamenti', 'platform/billing.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Registra pagamento</h2>
            <p>Stub operativo (come il tracking tenant in Core-Ledger). Integrazione gateway in seguito.</p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <div class="hq-form-grid">
            <label>Azienda
                <select name="company_id" required>
                    <?php foreach ($companies as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>"><?php echo e((string) $c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Importo EUR
                <input name="amount" required inputmode="decimal" placeholder="0,00">
            </label>
            <label>Periodo
                <input name="period_label" maxlength="64" placeholder="2026-12">
            </label>
            <label>Stato
                <select name="status">
                    <option value="paid">paid</option>
                    <option value="pending">pending</option>
                    <option value="failed">failed</option>
                    <option value="refunded">refunded</option>
                </select>
            </label>
        </div>
        <label>Nota <input name="note" maxlength="255"></label>
        <button class="btn btn-primary" type="submit">Salva pagamento</button>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Storico</h2></div></header>
    <?php if (!$payments): ?>
        <p class="note">Nessun movimento.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Azienda</th><th>Periodo</th><th>Importo</th><th>Stato</th><th>Nota</th><th>Quando</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td><?php echo e((string) $p['company_name']); ?></td>
                        <td><?php echo e((string) $p['period_label']); ?></td>
                        <td><?php echo e(number_format(((int) $p['amount_cents']) / 100, 2, ',', '.') . ' EUR'); ?></td>
                        <td><?php echo e((string) $p['status']); ?></td>
                        <td><?php echo e((string) ($p['note'] ?: '—')); ?></td>
                        <td><?php echo e(accFormatWhen((string) ($p['paid_at'] ?: $p['created_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php accLayoutEnd(); ?>
