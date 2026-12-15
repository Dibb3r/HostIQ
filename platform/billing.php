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
        if ($action === 'issue_quote' || $action === 'mark_paid' || $action === 'cancel_order') {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $order = hqBillingOrderById($pdo, $oid);
            if (!$order) {
                throw new InvalidArgumentException('Richiesta/ordine non trovato.');
            }
            $cid = (int) $order['company_id'];
            if ($action === 'issue_quote') {
                $antennaCents = array_key_exists('antenna_unit_eur', $_POST)
                    ? hqBillingParseEurToCents((string) $_POST['antenna_unit_eur'])
                    : (int) ($_POST['antenna_unit_cents'] ?? $order['antenna_unit_cents']);
                $badgeCents = array_key_exists('badge_unit_eur', $_POST)
                    ? hqBillingParseEurToCents((string) $_POST['badge_unit_eur'])
                    : (int) ($_POST['badge_unit_cents'] ?? $order['badge_unit_cents']);
                $result = hqBillingIssueQuote($pdo, $oid, [
                    'users_qty' => (int) ($_POST['users_qty'] ?? $order['users_qty'] ?? 0),
                    'antennas_qty' => (int) ($_POST['antennas_qty'] ?? $order['antennas_qty']),
                    'badges_qty' => (int) ($_POST['badges_qty'] ?? $order['badges_qty']),
                    'antenna_unit_cents' => $antennaCents,
                    'badge_unit_cents' => $badgeCents,
                    'note' => trim((string) ($_POST['note'] ?? $order['note'] ?? '')),
                ]);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Preventivo non confermato.'));
                }
                $q = $result['quote'] ?? [];
                $n = $result['notify'] ?? [];
                $flash = 'Preventivo confermato: ' . hqBillingFormatEur((int) ($q['total_cents'] ?? 0)) . '.';
                if (($n['channel'] ?? '') === 'partner') {
                    $flash .= ' Mail a Core-One + partner.';
                } else {
                    $flash .= ' Mail a Core-One.';
                }
                accFlash($flash);
            } elseif ($action === 'mark_paid') {
                $result = hqBillingMarkOrderPaid($pdo, $oid);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Pagamento non registrato.'));
                }
                $n = $result['notify'] ?? [];
                $flash = 'Ordine segnato come pagato; stock aggiornato.';
                if (($n['channel'] ?? '') === 'partner') {
                    $flash .= ' Mail a Core-One + partner.';
                } else {
                    $flash .= ' Mail a Core-One.';
                }
                accFlash($flash);
            } else {
                $result = hqBillingCancelOrder($pdo, $oid);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Annullamento non riuscito.'));
                }
                $n = $result['notify'] ?? [];
                $flash = 'Richiesta/ordine annullato.';
                if (($n['channel'] ?? '') === 'partner') {
                    $flash .= ' Mail a Core-One + partner.';
                } else {
                    $flash .= ' Mail a Core-One.';
                }
                accFlash($flash);
            }
        } else {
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
                    'source' => 'platform',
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
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'order') {
            $_SESSION['hq_billing_form_draft'] = $_POST;
            $keepCid = (int) ($_POST['company_id'] ?? $cid ?? 0);
            accRedirect('platform/billing.php?company_id=' . $keepCid . '&new=1&tab=orders');
        }
    }
    if ($action === 'order') {
        unset($_SESSION['hq_billing_form_draft']);
    }
    $redirCid = (int) ($_POST['company_id'] ?? $cid ?? $companyId);
    $redirTab = in_array($action, ['issue_quote', 'mark_paid', 'cancel_order'], true) ? 'requests' : 'orders';
    accRedirect('platform/billing.php?company_id=' . $redirCid . '&tab=' . $redirTab);
}

$orders = $companyId > 0 ? hqBillingOrders($pdo, $companyId) : [];
$openRequests = hqBillingOpenRequests($pdo, 0);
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
$billingDraft = [];
if (!empty($_SESSION['hq_billing_form_draft']) && is_array($_SESSION['hq_billing_form_draft'])) {
    $draftCid = (int) ($_SESSION['hq_billing_form_draft']['company_id'] ?? 0);
    if ($draftCid === $companyId || $companyId <= 0) {
        $billingDraft = $_SESSION['hq_billing_form_draft'];
        unset($_SESSION['hq_billing_form_draft']);
    }
}
$openBillingForm = (isset($_GET['new']) || $billingDraft !== []) && $company && $plan;
$formKind = (string) ($billingDraft['kind'] ?? 'initial');
$formEmployees = (int) ($billingDraft['employees_declared'] ?? $employeesDefault);
$formUsers = (int) ($billingDraft['users_qty'] ?? $usersDefault);
$formAntennas = (int) ($billingDraft['antennas_qty'] ?? 1);
$formBadges = (int) ($billingDraft['badges_qty'] ?? $minBadges);
$formPeriod = (string) ($billingDraft['period_label'] ?? date('Y-m'));
$formStatus = (string) ($billingDraft['status'] ?? 'paid');
$formNote = (string) ($billingDraft['note'] ?? '');
$formPlanId = (int) ($billingDraft['plan_id'] ?? ($plan['id'] ?? 0));
if ($formKind === 'initial') {
    $minBadges = $plan ? hqBillingMinBadges($plan, $formEmployees) : $minBadges;
}
$hasInitialPaid = false;
if ($orders) {
    foreach ($orders as $o) {
        if ((string) ($o['kind'] ?? '') === 'initial' && (string) ($o['status'] ?? '') === 'paid') {
            $hasInitialPaid = true;
            break;
        }
    }
}
$billingTab = (string) ($_GET['tab'] ?? '');
if (!in_array($billingTab, ['requests', 'orders', 'payments'], true)) {
    $billingTab = $openRequests ? 'requests' : 'orders';
}
$hqBillingQtyBits = static function (array $row): string {
    $bits = [];
    if ((int) ($row['users_qty'] ?? 0) > 0) {
        $bits[] = (int) $row['users_qty'] . ' ut.';
    }
    if ((int) ($row['antennas_qty'] ?? 0) > 0) {
        $bits[] = (int) $row['antennas_qty'] . ' ant.';
    }
    if ((int) ($row['badges_qty'] ?? 0) > 0) {
        $bits[] = (int) $row['badges_qty'] . ' badge';
    }
    return $bits ? implode(' · ', $bits) : '—';
};
$billingBase = 'platform/billing.php?company_id=' . (int) $companyId;

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Pagamenti e rinnovi', 'platform/billing.php');
?>
<section class="hq-panel hq-billing">
    <header class="hq-billing-head">
        <div class="hq-billing-title">
            <h2>Pagamenti e rinnovi</h2>
            <form method="get" class="hq-billing-company">
                <label class="sr-only" for="billing-company">Azienda</label>
                <select id="billing-company" name="company_id" onchange="this.form.submit()">
                    <?php foreach ($companies as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) $c['id'] === $companyId ? 'selected' : ''; ?>>
                            <?php echo e((string) $c['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($billingTab !== ''): ?>
                    <input type="hidden" name="tab" value="<?php echo e($billingTab); ?>">
                <?php endif; ?>
            </form>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/plans.php')); ?>">Listino</a>
            <?php if ($company && $plan): ?>
                <a class="btn btn-primary" href="<?php echo e(accAppUrl($billingBase . '&new=1')); ?>">Nuovo movimento</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if (!$companies): ?>
        <p class="note">Crea prima un tenant.</p>
    <?php elseif ($company && $plan): ?>
        <?php if (!$hasInitialPaid): ?>
            <p class="banner is-warn hq-billing-alert" role="status">
                <strong>Offerta iniziale mancante.</strong>
                Registra un «Acquisto iniziale» (email al cliente da accettare).
                <?php if (!$openBillingForm): ?>
                    <a class="btn" href="<?php echo e(accAppUrl($billingBase . '&new=1')); ?>">Crea ora</a>
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <div class="hq-billing-stats">
            <article><span>Piano</span><strong><?php echo e((string) $plan['name']); ?></strong></article>
            <article><span>Utenti</span><strong><?php echo (int) ($company['billed_users'] ?? 0); ?></strong></article>
            <article><span>Antenne</span><strong><?php echo (int) ($company['antennas_qty'] ?? 0); ?></strong></article>
            <article><span>Badge</span><strong><?php echo (int) ($company['badges_qty'] ?? 0); ?></strong></article>
            <article><span>Canone / mese</span><strong><?php echo e(hqBillingFormatEur($monthly)); ?></strong></article>
        </div>
        <p class="hq-billing-listino">
            Listino:
            <?php echo e(hqBillingFormatEur((int) $plan['user_month_cents'])); ?>/ut. ·
            ant. <?php echo e(hqBillingFormatEur((int) $plan['antenna_cents'])); ?> ·
            badge <?php echo e(hqBillingFormatEur((int) $plan['badge_cents'])); ?>
            · <a href="<?php echo e(accAppUrl('platform/plans.php?edit=' . (int) $plan['id'])); ?>">modifica</a>
        </p>

        <nav class="hq-billing-tabs" aria-label="Sezioni billing">
            <a class="btn<?php echo $billingTab === 'requests' ? ' btn-primary' : ''; ?>"
               href="<?php echo e(accAppUrl($billingBase . '&tab=requests')); ?>">
                Richieste<?php if ($openRequests): ?> <span class="hq-chip"><?php echo count($openRequests); ?></span><?php endif; ?>
            </a>
            <a class="btn<?php echo $billingTab === 'orders' ? ' btn-primary' : ''; ?>"
               href="<?php echo e(accAppUrl($billingBase . '&tab=orders')); ?>">
                Ordini<?php if ($orders): ?> <span class="hq-chip"><?php echo count($orders); ?></span><?php endif; ?>
            </a>
            <a class="btn<?php echo $billingTab === 'payments' ? ' btn-primary' : ''; ?>"
               href="<?php echo e(accAppUrl($billingBase . '&tab=payments')); ?>">
                Pagamenti<?php if ($payments): ?> <span class="hq-chip"><?php echo count($payments); ?></span><?php endif; ?>
            </a>
        </nav>

        <?php if ($billingTab === 'requests'): ?>
            <?php if (!$openRequests): ?>
                <p class="note">Nessuna richiesta aperta dai clienti.</p>
            <?php else: ?>
                <div class="hq-table-wrap">
                    <table class="hq-table hq-billing-table">
                        <thead>
                        <tr>
                            <th>Azienda</th><th>Qty</th><th>Stima</th><th>Stato</th><th>Nota</th><th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($openRequests as $req):
                            $isQuoted = (string) ($req['status'] ?? '') === 'quoted';
                            $reqId = (int) $req['id'];
                            $reqCo = hqCompanyById($pdo, (int) $req['company_id']);
                            $reqPartner = $reqCo ? hqPartnerForCompany($pdo, $reqCo) : null;
                            ?>
                            <tr>
                                <td>
                                    <a href="<?php echo e(accAppUrl('platform/billing.php?company_id=' . (int) $req['company_id'] . '&tab=requests')); ?>">
                                        <?php echo e((string) ($req['company_name'] ?? '')); ?>
                                    </a>
                                    <?php if ($reqPartner): ?>
                                        <div class="hq-muted">via <?php echo e((string) $reqPartner['firm_name']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="hq-muted"><?php echo e($hqBillingQtyBits($req)); ?></td>
                                <td><?php echo e(hqBillingFormatEur((int) $req['total_cents'])); ?></td>
                                <td><?php echo e(hqBillingStatusLabel((string) $req['status'])); ?></td>
                                <td class="hq-muted"><?php echo e(mb_substr((string) ($req['note'] ?: '—'), 0, 48)); ?></td>
                                <td class="btn-row">
                                    <button type="button" class="btn btn-primary" data-hq-dialog-open="billing-req-<?php echo $reqId; ?>">
                                        <?php echo $isQuoted ? 'Gestisci' : 'Conferma'; ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php elseif ($billingTab === 'payments'): ?>
            <?php if (!$payments): ?>
                <p class="note">Nessun pagamento per questo tenant.</p>
            <?php else: ?>
                <div class="hq-table-wrap">
                    <table class="hq-table hq-billing-table">
                        <thead><tr><th>Periodo</th><th>Importo</th><th>Tipo</th><th>Stato</th><th>Nota</th><th>Quando</th></tr></thead>
                        <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?php echo e((string) $p['period_label']); ?></td>
                                <td><?php echo e(hqBillingFormatEur((int) $p['amount_cents'])); ?></td>
                                <td><?php echo e((string) ($p['kind'] ?? 'manual')); ?></td>
                                <td><?php echo e((string) $p['status']); ?></td>
                                <td class="hq-muted"><?php echo e(mb_substr((string) ($p['note'] ?: '—'), 0, 40)); ?></td>
                                <td><?php echo e(accFormatWhen((string) ($p['paid_at'] ?: $p['created_at']))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <?php if (!$orders): ?>
                <p class="note">Nessun ordine per questo tenant.</p>
            <?php else: ?>
                <div class="hq-table-wrap">
                    <table class="hq-table hq-billing-table">
                        <thead>
                        <tr>
                            <th>Tipo</th><th>Dettaglio</th><th>Totale</th><th>Mensile</th><th>Stato</th><th>Origine</th><th>Quando</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td><?php echo e(hqBillingOrderLabel((string) $o['kind'])); ?></td>
                                <td class="hq-muted"><?php echo e($hqBillingQtyBits($o)); ?></td>
                                <td><?php echo e(hqBillingFormatEur((int) $o['total_cents'])); ?></td>
                                <td><?php echo e(hqBillingFormatEur((int) $o['monthly_cents'])); ?></td>
                                <td><?php echo e(hqBillingStatusLabel((string) $o['status'])); ?></td>
                                <td><?php echo e((string) ($o['source'] ?? 'platform') === 'company' ? 'Cliente' : 'Platform'); ?></td>
                                <td><?php echo e(accFormatWhen((string) ($o['paid_at'] ?: $o['created_at']))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
        <p class="note">Seleziona un tenant con piano assegnato.</p>
    <?php endif; ?>
</section>

<?php foreach ($openRequests as $req):
    $isQuoted = (string) ($req['status'] ?? '') === 'quoted';
    $reqId = (int) $req['id'];
    ?>
<div class="hq-glass-overlay" id="billing-req-<?php echo $reqId; ?>" hidden data-hq-dialog>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="billing-req-title-<?php echo $reqId; ?>">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="billing-req-title-<?php echo $reqId; ?>">Conferma preventivo</h2>
                <p class="hq-muted"><?php echo e((string) ($req['company_name'] ?? '')); ?> · <?php echo e($hqBillingQtyBits($req)); ?></p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form method="post" class="stack">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="order_id" value="<?php echo $reqId; ?>">
                <input type="hidden" name="company_id" value="<?php echo (int) $req['company_id']; ?>">
                <div class="hq-form-grid">
                    <label>Utenti<?php echo hqFieldHelp('Utenti aggiuntivi da confermare nel preventivo.'); ?>
                        <input name="users_qty" type="number" min="0" value="<?php echo (int) ($req['users_qty'] ?? 0); ?>">
                    </label>
                    <label>Antenne<?php echo hqFieldHelp('Quantità antenne da confermare nel preventivo.'); ?>
                        <input name="antennas_qty" type="number" min="0" value="<?php echo (int) $req['antennas_qty']; ?>">
                    </label>
                    <label>Badge<?php echo hqFieldHelp('Quantità badge da confermare nel preventivo.'); ?>
                        <input name="badges_qty" type="number" min="0" value="<?php echo (int) $req['badges_qty']; ?>">
                    </label>
                    <label>Prezzo antenna (EUR)<?php echo hqFieldHelp('Prezzo unitario antenna in euro, es. 350,00.'); ?>
                        <input name="antenna_unit_eur" inputmode="decimal"
                               value="<?php echo e(hqBillingEurInputValue((int) $req['antenna_unit_cents'])); ?>"
                               placeholder="350,00">
                    </label>
                    <label>Prezzo badge (EUR)<?php echo hqFieldHelp('Prezzo unitario badge in euro, es. 0,70.'); ?>
                        <input name="badge_unit_eur" inputmode="decimal"
                               value="<?php echo e(hqBillingEurInputValue((int) $req['badge_unit_cents'])); ?>"
                               placeholder="0,70">
                    </label>
                </div>
                <label>Nota preventivo<?php echo hqFieldHelp('Nota commerciale sul preventivo ufficiale.'); ?>
                    <input name="note" maxlength="255" value="<?php echo e((string) ($req['note'] ?? '')); ?>">
                </label>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit" name="action" value="issue_quote">
                        <?php echo $isQuoted ? 'Aggiorna preventivo' : 'Conferma preventivo'; ?>
                    </button>
                    <?php if ($isQuoted): ?>
                        <button class="btn" type="submit" name="action" value="mark_paid">Segna pagato</button>
                    <?php endif; ?>
                    <button class="btn" type="submit" name="action" value="cancel_order" onclick="return confirm('Annullare?');">Annulla richiesta</button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php if ($company && $plan): ?>
<div class="hq-glass-overlay" id="billing-form" hidden data-hq-dialog<?php echo $openBillingForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="billing-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="billing-form-title">Nuovo movimento</h2>
                <p class="hq-muted">
                    <?php if (!$hasInitialPaid): ?>
                        Parti da <strong>Acquisto iniziale</strong>: è l’offerta che il cliente riceve via email e deve accettare.
                    <?php else: ?>
                        Totale iniziale in tempo reale (antenne + badge). Il canone mensile resta separato.
                    <?php endif; ?>
                </p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post" id="billing-order-form"
                  data-user-cents="<?php echo (int) $plan['user_month_cents']; ?>"
                  data-antenna-cents="<?php echo (int) $plan['antenna_cents']; ?>"
                  data-badge-cents="<?php echo (int) $plan['badge_cents']; ?>"
                  data-badge-extra="<?php echo (int) $plan['badge_extra_min']; ?>">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="order">
                <input type="hidden" name="company_id" value="<?php echo (int) $companyId; ?>">
                <p class="banner is-err" id="billing-form-error" hidden role="alert"></p>
                <div class="hq-form-grid">
                    <label>Tipo<?php echo hqFieldHelp('initial = avvio; addon = extras; renewal = rinnovo mensile utenti.'); ?>
                        <select name="kind" id="billing-kind">
                            <option value="initial" <?php echo $formKind === 'initial' ? 'selected' : ''; ?>>Acquisto iniziale</option>
                            <option value="addon" <?php echo $formKind === 'addon' ? 'selected' : ''; ?>>Add-on (nuovi utenti / antenne / badge)</option>
                            <option value="renewal" <?php echo $formKind === 'renewal' ? 'selected' : ''; ?>>Rinnovo mensile (solo utenti)</option>
                        </select>
                    </label>
                    <label>Piano listino<?php echo hqFieldHelp('Piano usato per prezzi unitari di questa registrazione.'); ?>
                        <select name="plan_id" id="billing-plan">
                            <?php foreach ($plans as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>"
                                    <?php echo (int) $p['id'] === $formPlanId ? 'selected' : ''; ?>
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
                    <label class="billing-field-employees">Dipendenti (dichiarati)<?php echo hqFieldHelp('Dipendenti dichiarati dal cliente (base per minimo badge). Non confondere con gli utenti fatturati.'); ?>
                        <input name="employees_declared" id="billing-employees" type="number" min="0"
                               value="<?php echo (int) $formEmployees; ?>">
                    </label>
                    <label class="billing-field-users">Utenti<?php echo hqFieldHelp('In iniziale/rinnovo = utenti fatturati; in add-on = utenti aggiuntivi.'); ?>
                        <input name="users_qty" id="billing-users" type="number" min="0"
                               value="<?php echo (int) $formUsers; ?>">
                        <span class="hint billing-hint-users">In iniziale/rinnovo = utenti fatturati. In add-on = utenti aggiuntivi.</span>
                    </label>
                    <label class="billing-field-antennas">Antenne RFID (punti di raccolta)<?php echo hqFieldHelp('Quantità antenne RFID in questa registrazione.'); ?>
                        <input name="antennas_qty" id="billing-antennas" type="number" min="0" value="<?php echo (int) $formAntennas; ?>">
                    </label>
                    <label class="billing-field-badges">Badge (dipendenti + esterni)<?php echo hqFieldHelp('Quantità badge; in iniziale rispetta il minimo = dipendenti + extra piano.'); ?>
                        <input name="badges_qty" id="billing-badges" type="number" min="0" value="<?php echo (int) $formBadges; ?>">
                        <span class="hint">Minimo iniziale: <span id="billing-min-badges"><?php echo (int) $minBadges; ?></span></span>
                    </label>
                    <label>Periodo<?php echo hqFieldHelp('Etichetta periodo (es. 2026-12) per rinnovi e report.'); ?>
                        <input name="period_label" maxlength="64" value="<?php echo e($formPeriod); ?>" placeholder="2026-12">
                    </label>
                    <label>Stato<?php echo hqFieldHelp('paid = registrato come saldato; pending = in attesa; draft = bozza.'); ?>
                        <select name="status">
                            <option value="paid" <?php echo $formStatus === 'paid' ? 'selected' : ''; ?>>paid</option>
                            <option value="pending" <?php echo $formStatus === 'pending' ? 'selected' : ''; ?>>pending</option>
                            <option value="draft" <?php echo $formStatus === 'draft' ? 'selected' : ''; ?>>draft</option>
                        </select>
                    </label>
                </div>
                <label>Nota<?php echo hqFieldHelp('Nota interna sulla registrazione billing.'); ?>
                    <input name="note" maxlength="255" value="<?php echo e($formNote); ?>">
                </label>

                <div class="hq-stat-grid" id="billing-totals">
                    <article class="hq-stat"><span>Antenne</span><strong id="sum-antennas">0,00 EUR</strong></article>
                    <article class="hq-stat"><span>Badge</span><strong id="sum-badges">0,00 EUR</strong></article>
                    <article class="hq-stat"><span>Utenti (mese)</span><strong id="sum-users">0,00 EUR</strong></article>
                    <article class="hq-stat"><span>Totale da registrare</span><strong id="sum-total">0,00 EUR</strong></article>
                </div>
                <p class="hint" id="billing-summary"></p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Registra ordine</button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>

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
    var errEl = document.getElementById('billing-form-error');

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
    function showError(msg) {
        if (!errEl) return;
        if (!msg) {
            errEl.hidden = true;
            errEl.textContent = '';
            return;
        }
        errEl.hidden = false;
        errEl.textContent = msg;
    }
    function validateInitial() {
        var u = units();
        var kind = kindEl.value;
        if (kind !== 'initial') {
            badEl.setCustomValidity('');
            antEl.setCustomValidity('');
            showError('');
            return true;
        }
        var emp = Math.max(0, Number(empEl.value || 0));
        var ant = Math.max(0, Number(antEl.value || 0));
        var bad = Math.max(0, Number(badEl.value || 0));
        var minBad = emp + u.extra;
        if (ant < 1) {
            var antMsg = 'Indica almeno 1 antenna RFID (punto di raccolta).';
            antEl.setCustomValidity(antMsg);
            badEl.setCustomValidity('');
            showError(antMsg);
            return false;
        }
        antEl.setCustomValidity('');
        if (bad < minBad) {
            var msg = 'Badge minimi: dipendenti (' + emp + ') + ' + u.extra + ' = ' + minBad + '.';
            badEl.setCustomValidity(msg);
            showError(msg);
            return false;
        }
        badEl.setCustomValidity('');
        showError('');
        return true;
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
                + '. Canone mensile previsto: ' + euros(userAmt) + ' (' + users + ' utenti).';
            validateInitial();
        } else if (kind === 'renewal') {
            userAmt = users * u.user;
            total = userAmt;
            msg = 'Rinnovo mensile: solo utenti → ' + euros(total) + '.';
            validateInitial();
        } else {
            antAmt = ant * u.antenna;
            badAmt = bad * u.badge;
            userAmt = users * u.user;
            total = antAmt + badAmt;
            msg = 'Add-on da pagare ora (antenne + badge): ' + euros(total) + '.';
            if (users > 0) {
                msg += ' Nuovi utenti: canone mensile +' + euros(userAmt) + ' (nessun addebito one-shot).';
            }
            validateInitial();
        }
        document.getElementById('sum-antennas').textContent = euros(antAmt);
        document.getElementById('sum-badges').textContent = euros(badAmt);
        document.getElementById('sum-users').textContent = euros(userAmt);
        document.getElementById('sum-total').textContent = euros(total);
        summary.textContent = msg;
    }
    form.addEventListener('submit', function (ev) {
        if (!validateInitial()) {
            ev.preventDefault();
            if (badEl.validationMessage) {
                badEl.reportValidity();
            } else if (antEl.validationMessage) {
                antEl.reportValidity();
            }
            if (errEl && !errEl.hidden) {
                errEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }
    });
    ['change', 'input'].forEach(function (ev) {
        form.addEventListener(ev, recalc);
    });
    recalc();
})();
</script>
<?php endif; ?>
<?php accLayoutEnd(); ?>
