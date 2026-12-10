<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqBillingEnsureSchema($pdo);

$companies = hqCompanies($pdo);
$plans = hqBillingPlans($pdo, true);
$companyId = (int) ($_GET['company_id'] ?? $_POST['company_id'] ?? 0);
if ($companyId <= 0 && $companies) {
    $companyId = (int) $companies[0]['id'];
}
$company = $companyId > 0 ? hqCompanyById($pdo, $companyId) : null;
$planId = (int) ($company['plan_id'] ?? 0);
$plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : hqBillingDefaultPlan($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        $cid = (int) ($_POST['company_id'] ?? 0);
        if ($cid <= 0 || !hqCompanyById($pdo, $cid)) {
            throw new InvalidArgumentException('Azienda non valida.');
        }
        if ($action === 'order') {
            $kind = (string) ($_POST['kind'] ?? 'initial');
            $status = (string) ($_POST['status'] ?? 'paid');
            $period = trim((string) ($_POST['period_label'] ?? ''));
            $note = trim((string) ($_POST['note'] ?? ''));
            $in = [
                'plan_id' => (int) ($_POST['plan_id'] ?? 0),
                'employees_declared' => (int) ($_POST['employees_declared'] ?? 0),
                'users_qty' => (int) ($_POST['users_qty'] ?? 0),
                'antennas_qty' => (int) ($_POST['antennas_qty'] ?? 0),
                'badges_qty' => (int) ($_POST['badges_qty'] ?? 0),
            ];
            $result = hqBillingPlaceOrder($pdo, $cid, $kind, $in, $status, $period, $note);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Ordine non riuscito.'));
            }
            $q = $result['quote'] ?? [];
            $msg = hqBillingOrderLabel($kind) . ' registrato.';
            if ($kind === 'initial') {
                $msg .= ' Totale iniziale ' . hqBillingFormatEur((int) ($q['total_cents'] ?? 0))
                    . ' · canone mensile ' . hqBillingFormatEur((int) ($q['monthly_cents'] ?? 0)) . '.';
            } elseif ($kind === 'renewal') {
                $msg .= ' Importo ' . hqBillingFormatEur((int) ($q['total_cents'] ?? 0)) . '.';
            } else {
                $msg .= ' Totale add-on ' . hqBillingFormatEur((int) ($q['total_cents'] ?? 0));
                if (!empty($q['monthly_delta_cents'])) {
                    $msg .= ' · canone +' . hqBillingFormatEur((int) $q['monthly_delta_cents']) . '/mese';
                }
                $msg .= '.';
            }
            accFlash($msg);
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('platform/billing.php?company_id=' . (int) ($_POST['company_id'] ?? $companyId));
}

$orders = $companyId > 0 ? hqBillingOrders($pdo, $companyId) : [];
$payments = $companyId > 0 ? hqCompanyPayments($pdo, $companyId) : [];
$monthly = $company ? hqBillingCompanyMonthlyCents($pdo, $company) : 0;
$employeesDefault = (int) ($company['employees_declared'] ?? 0);
if ($employeesDefault <= 0 && $companyId > 0) {
    $stEmp = $pdo->prepare("SELECT COUNT(*) FROM people WHERE company_id = ? AND category = 'employee'");
    $stEmp->execute([$companyId]);
    $employeesDefault = (int) $stEmp->fetchColumn();
}
$minBadges = $plan ? hqBillingMinBadges($plan, $employeesDefault) : 20;
$usersDefault = (int) ($company['billed_users'] ?? ($plan['included_users'] ?? 100));

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Pagamenti e rinnovi', 'platform/billing.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Billing tenant</h2>
            <p>
                Acquisto iniziale = antenne (punti di raccolta) + badge.
                Rinnovo mensile = solo utenti × prezzo piano.
                Add-on = nuovi utenti / antenne / badge in corso d’opera.
            </p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/plans.php')); ?>">Piani e listino</a>
            <a class="btn" href="<?php echo e(accAppUrl('platform/index.php')); ?>">Dashboard</a>
        </div>
    </header>
    <form method="get" class="hq-form-grid" style="margin-bottom:12px">
        <label>Azienda
            <select name="company_id" onchange="this.form.submit()">
                <?php foreach ($companies as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) $c['id'] === $companyId ? 'selected' : ''; ?>>
                        <?php echo e((string) $c['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>

    <?php if ($company && $plan): ?>
        <div class="hq-stat-grid" style="margin-bottom:18px">
            <article class="hq-stat"><span>Piano</span><strong><?php echo e((string) $plan['name']); ?></strong></article>
            <article class="hq-stat"><span>Utenti fatturati</span><strong><?php echo (int) ($company['billed_users'] ?? 0); ?></strong></article>
            <article class="hq-stat"><span>Antenne</span><strong><?php echo (int) ($company['antennas_qty'] ?? 0); ?></strong></article>
            <article class="hq-stat"><span>Badge</span><strong><?php echo (int) ($company['badges_qty'] ?? 0); ?></strong></article>
            <article class="hq-stat"><span>Canone mensile</span><strong><?php echo e(hqBillingFormatEur($monthly)); ?></strong></article>
        </div>
        <p class="hint">
            Listino: <?php echo e(hqBillingFormatEur((int) $plan['user_month_cents'])); ?>/utente mese ·
            antenna <?php echo e(hqBillingFormatEur((int) $plan['antenna_cents'])); ?> ·
            badge <?php echo e(hqBillingFormatEur((int) $plan['badge_cents'])); ?> ·
            badge min = dipendenti + <?php echo (int) $plan['badge_extra_min']; ?>.
            Imposta i costi antenna/badge in <a href="<?php echo e(accAppUrl('platform/plans.php?edit=' . (int) $plan['id'])); ?>">Piani e listino</a>.
        </p>
    <?php elseif (!$companies): ?>
        <p class="note">Crea prima un tenant.</p>
    <?php endif; ?>
</section>

<?php if ($company && $plan): ?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Nuovo movimento</h2>
            <p>Il totale iniziale si aggiorna in tempo reale (antenne + badge). Il canone mensile resta separato.</p>
        </div>
    </header>
    <form class="stack" method="post" id="billing-order-form"
          data-user-cents="<?php echo (int) $plan['user_month_cents']; ?>"
          data-antenna-cents="<?php echo (int) $plan['antenna_cents']; ?>"
          data-badge-cents="<?php echo (int) $plan['badge_cents']; ?>"
          data-badge-extra="<?php echo (int) $plan['badge_extra_min']; ?>">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="order">
        <input type="hidden" name="company_id" value="<?php echo (int) $companyId; ?>">
        <div class="hq-form-grid">
            <label>Tipo
                <select name="kind" id="billing-kind">
                    <option value="initial">Acquisto iniziale</option>
                    <option value="addon">Add-on (nuovi utenti / antenne / badge)</option>
                    <option value="renewal">Rinnovo mensile (solo utenti)</option>
                </select>
            </label>
            <label>Piano listino
                <select name="plan_id" id="billing-plan">
                    <?php foreach ($plans as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>"
                            <?php echo (int) $p['id'] === (int) $plan['id'] ? 'selected' : ''; ?>
                            data-user-cents="<?php echo (int) $p['user_month_cents']; ?>"
                            data-antenna-cents="<?php echo (int) $p['antenna_cents']; ?>"
                            data-badge-cents="<?php echo (int) $p['badge_cents']; ?>"
                            data-badge-extra="<?php echo (int) $p['badge_extra_min']; ?>"
                            data-included="<?php echo (int) $p['included_users']; ?>">
                            <?php echo e((string) $p['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="billing-field-employees">Dipendenti (dichiarati)
                <input name="employees_declared" id="billing-employees" type="number" min="0"
                       value="<?php echo (int) $employeesDefault; ?>">
            </label>
            <label class="billing-field-users">Utenti
                <input name="users_qty" id="billing-users" type="number" min="0"
                       value="<?php echo (int) $usersDefault; ?>">
                <span class="hint billing-hint-users">In iniziale/rinnovo = utenti fatturati. In add-on = utenti aggiuntivi.</span>
            </label>
            <label class="billing-field-antennas">Antenne RFID (punti di raccolta)
                <input name="antennas_qty" id="billing-antennas" type="number" min="0" value="1">
            </label>
            <label class="billing-field-badges">Badge (dipendenti + esterni)
                <input name="badges_qty" id="billing-badges" type="number" min="0" value="<?php echo (int) $minBadges; ?>">
                <span class="hint">Minimo iniziale: <span id="billing-min-badges"><?php echo (int) $minBadges; ?></span></span>
            </label>
            <label>Periodo
                <input name="period_label" maxlength="64" value="<?php echo e(date('Y-m')); ?>" placeholder="2026-12">
            </label>
            <label>Stato
                <select name="status">
                    <option value="paid">paid</option>
                    <option value="pending">pending</option>
                    <option value="draft">draft</option>
                </select>
            </label>
        </div>
        <label>Nota <input name="note" maxlength="255"></label>

        <div class="hq-stat-grid" id="billing-totals">
            <article class="hq-stat"><span>Antenne</span><strong id="sum-antennas">0,00 EUR</strong></article>
            <article class="hq-stat"><span>Badge</span><strong id="sum-badges">0,00 EUR</strong></article>
            <article class="hq-stat"><span>Utenti (mese)</span><strong id="sum-users">0,00 EUR</strong></article>
            <article class="hq-stat"><span>Totale da registrare</span><strong id="sum-total">0,00 EUR</strong></article>
        </div>
        <p class="hint" id="billing-summary"></p>
        <button class="btn btn-primary" type="submit">Registra ordine</button>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Ordini</h2></div></header>
    <?php if (!$orders): ?>
        <p class="note">Nessun ordine per questo tenant.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Tipo</th><th>Dettaglio</th><th>Totale</th><th>Mensile rif.</th><th>Stato</th><th>Periodo</th><th>Quando</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td><?php echo e(hqBillingOrderLabel((string) $o['kind'])); ?></td>
                        <td class="hq-muted">
                            <?php
                            $bits = [];
                            if ((int) $o['users_qty'] > 0) {
                                $bits[] = (int) $o['users_qty'] . ' utenti';
                            }
                            if ((int) $o['antennas_qty'] > 0) {
                                $bits[] = (int) $o['antennas_qty'] . ' antenne';
                            }
                            if ((int) $o['badges_qty'] > 0) {
                                $bits[] = (int) $o['badges_qty'] . ' badge';
                            }
                            echo e($bits ? implode(' · ', $bits) : '—');
                            ?>
                        </td>
                        <td><?php echo e(hqBillingFormatEur((int) $o['total_cents'])); ?></td>
                        <td><?php echo e(hqBillingFormatEur((int) $o['monthly_cents'])); ?></td>
                        <td><?php echo e((string) $o['status']); ?></td>
                        <td><?php echo e((string) $o['period_label']); ?></td>
                        <td><?php echo e(accFormatWhen((string) ($o['paid_at'] ?: $o['created_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Storico pagamenti</h2></div></header>
    <?php if (!$payments): ?>
        <p class="note">Nessun pagamento.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Periodo</th><th>Importo</th><th>Tipo</th><th>Stato</th><th>Nota</th><th>Quando</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td><?php echo e((string) $p['period_label']); ?></td>
                        <td><?php echo e(hqBillingFormatEur((int) $p['amount_cents'])); ?></td>
                        <td><?php echo e((string) ($p['kind'] ?? 'manual')); ?></td>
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

<script>
(function () {
    var form = document.getElementById('billing-order-form');
    if (!form) return;
    var kindEl = document.getElementById('billing-kind');
    var planEl = document.getElementById('billing-plan');
    var empEl = document.getElementById('billing-employees');
    var usersEl = document.getElementById('billing-users');
    var antEl = document.getElementById('billing-antennas');
    var badEl = document.getElementById('billing-badges');
    var minEl = document.getElementById('billing-min-badges');
    var summary = document.getElementById('billing-summary');

    function euros(cents) {
        return (cents / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' EUR';
    }
    function units() {
        var opt = planEl.options[planEl.selectedIndex];
        return {
            user: Number(opt.getAttribute('data-user-cents') || form.getAttribute('data-user-cents') || 0),
            antenna: Number(opt.getAttribute('data-antenna-cents') || form.getAttribute('data-antenna-cents') || 0),
            badge: Number(opt.getAttribute('data-badge-cents') || form.getAttribute('data-badge-cents') || 0),
            extra: Number(opt.getAttribute('data-badge-extra') || form.getAttribute('data-badge-extra') || 20),
            included: Number(opt.getAttribute('data-included') || 100)
        };
    }
    function setVisible(sel, on) {
        document.querySelectorAll(sel).forEach(function (el) {
            el.style.display = on ? '' : 'none';
            el.querySelectorAll('input').forEach(function (inp) { inp.disabled = !on; });
        });
    }
    function recalc() {
        var u = units();
        var kind = kindEl.value;
        var emp = Math.max(0, Number(empEl.value || 0));
        var users = Math.max(0, Number(usersEl.value || 0));
        var ant = Math.max(0, Number(antEl.value || 0));
        var bad = Math.max(0, Number(badEl.value || 0));
        var minBad = emp + u.extra;
        minEl.textContent = String(minBad);

        setVisible('.billing-field-employees', kind === 'initial');
        setVisible('.billing-field-antennas', kind !== 'renewal');
        setVisible('.billing-field-badges', kind !== 'renewal');
        setVisible('.billing-field-users', true);

        var antAmt = 0, badAmt = 0, userAmt = 0, total = 0, msg = '';
        if (kind === 'initial') {
            antAmt = ant * u.antenna;
            badAmt = bad * u.badge;
            userAmt = users * u.user;
            total = antAmt + badAmt;
            msg = 'Totale iniziale (antenne + badge): ' + euros(total)
                + '. Canone mensile previsto: ' + euros(userAmt) + ' (' + users + ' utenti).'
                + (bad < minBad ? ' Attenzione: badge sotto il minimo ' + minBad + '.' : '');
        } else if (kind === 'renewal') {
            userAmt = users * u.user;
            total = userAmt;
            msg = 'Rinnovo mensile: solo utenti → ' + euros(total) + '.';
        } else {
            antAmt = ant * u.antenna;
            badAmt = bad * u.badge;
            userAmt = users * u.user;
            total = antAmt + badAmt;
            msg = 'Add-on da pagare ora (antenne + badge): ' + euros(total) + '.';
            if (users > 0) {
                msg += ' Nuovi utenti: canone mensile +' + euros(userAmt) + ' (nessun addebito one-shot).';
            }
        }
        document.getElementById('sum-antennas').textContent = euros(antAmt);
        document.getElementById('sum-badges').textContent = euros(badAmt);
        document.getElementById('sum-users').textContent = euros(userAmt);
        document.getElementById('sum-total').textContent = euros(total);
        summary.textContent = msg;
    }
    ['change', 'input'].forEach(function (ev) {
        form.addEventListener(ev, recalc);
    });
    recalc();
})();
</script>
<?php endif; ?>
<?php accLayoutEnd(); ?>
