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
        if ($action === 'issue_quote' || $action === 'mark_paid' || $action === 'cancel_order' || $action === 'delete_order') {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $order = hqBillingOrderById($pdo, $oid);
            if (!$order) {
                throw new InvalidArgumentException('Richiesta/ordine non trovato.');
            }
            $cid = (int) $order['company_id'];
            if ($action === 'delete_order') {
                $result = hqBillingDeleteOrder($pdo, $oid);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Eliminazione non riuscita.'));
                }
                $n = $result['notify'] ?? [];
                $flash = 'Movimento eliminato.'
                    . hqBillingNotifyFlashSuffix($n);
                accFlash($flash);
            } elseif ($action === 'issue_quote') {
                $antennaCents = array_key_exists('antenna_unit_eur', $_POST)
                    ? hqBillingParseEurToCents((string) $_POST['antenna_unit_eur'])
                    : (int) ($_POST['antenna_unit_cents'] ?? $order['antenna_unit_cents']);
                $badgeCents = array_key_exists('badge_unit_eur', $_POST)
                    ? hqBillingParseEurToCents((string) $_POST['badge_unit_eur'])
                    : (int) ($_POST['badge_unit_cents'] ?? $order['badge_unit_cents']);
                $issueIn = [
                    'users_qty' => (int) ($_POST['users_qty'] ?? $order['users_qty'] ?? 0),
                    'antennas_qty' => (int) ($_POST['antennas_qty'] ?? $order['antennas_qty']),
                    'badges_qty' => (int) ($_POST['badges_qty'] ?? $order['badges_qty']),
                    'antenna_unit_cents' => $antennaCents,
                    'badge_unit_cents' => $badgeCents,
                    'hw_payment_mode' => (string) ($_POST['hw_payment_mode'] ?? $order['hw_payment_mode'] ?? 'upfront'),
                    'hw_lease_months' => (int) ($_POST['hw_lease_months'] ?? $order['hw_lease_months'] ?? 0),
                    'note' => trim((string) ($_POST['note'] ?? $order['note'] ?? '')),
                ];
                if (array_key_exists('install_qty', $_POST) || array_key_exists('install_unit_eur', $_POST) || isset($_POST['install'])) {
                    $issueIn['install_qty'] = (!empty($_POST['install']) || (int) ($_POST['install_qty'] ?? 0) > 0) ? 1 : 0;
                    if (array_key_exists('install_unit_eur', $_POST)) {
                        $issueIn['install_unit_cents'] = hqBillingParseEurToCents((string) $_POST['install_unit_eur']);
                        $issueIn['install_amount_cents'] = $issueIn['install_qty'] * $issueIn['install_unit_cents'];
                    }
                    $issueIn['install_note'] = trim((string) ($_POST['install_note'] ?? $order['install_note'] ?? ''));
                }
                $result = hqBillingIssueQuote($pdo, $oid, $issueIn);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Preventivo non confermato.'));
                }
                $q = $result['quote'] ?? [];
                $n = $result['notify'] ?? [];
                $flash = 'Preventivo confermato: ' . hqBillingFormatEur((int) ($q['total_cents'] ?? 0)) . '.'
                    . hqBillingNotifyFlashSuffix($n);
                accFlash($flash);
            } elseif ($action === 'mark_paid') {
                $result = hqBillingMarkOrderPaid($pdo, $oid);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Pagamento non registrato.'));
                }
                $n = $result['notify'] ?? [];
                $flash = 'Ordine segnato come pagato; stock aggiornato.'
                    . hqBillingNotifyFlashSuffix($n);
                accFlash($flash);
            } else {
                $result = hqBillingCancelOrder($pdo, $oid);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Annullamento non riuscito.'));
                }
                $n = $result['notify'] ?? [];
                $flash = 'Richiesta/ordine annullato.'
                    . hqBillingNotifyFlashSuffix($n);
                accFlash($flash);
            }
        } else {
            if ($cid <= 0 || !hqCompanyById($pdo, $cid)) {
                throw new InvalidArgumentException('Azienda non valida.');
            }
            if ($action === 'order' || $action === 'update_order') {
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
                    'tablets_qty' => (int) ($_POST['tablets_qty'] ?? 0),
                    'accessories_note' => trim((string) ($_POST['accessories_note'] ?? '')),
                    'install_qty' => !empty($_POST['install']) ? 1 : 0,
                    'install_note' => trim((string) ($_POST['install_note'] ?? '')),
                    'branch_id' => (int) ($_POST['branch_id'] ?? 0),
                ];
                if (array_key_exists('accessories_eur', $_POST)) {
                    $in['accessories_amount_cents'] = trim((string) $_POST['accessories_eur']) === ''
                        ? 0
                        : hqBillingParseEurToCents((string) $_POST['accessories_eur']);
                }
                if (array_key_exists('install_unit_eur', $_POST) && trim((string) $_POST['install_unit_eur']) !== '') {
                    $in['install_unit_cents'] = hqBillingParseEurToCents((string) $_POST['install_unit_eur']);
                }
                $in += [
                    'hw_payment_mode' => (string) ($_POST['hw_payment_mode'] ?? 'upfront'),
                    'hw_lease_months' => (int) ($_POST['hw_lease_months'] ?? 0),
                    'source' => 'platform',
                ];
                if ($action === 'update_order') {
                    $oid = (int) ($_POST['order_id'] ?? 0);
                    $result = hqBillingUpdateOrder($pdo, $oid, $kind, $in, $status, $period, $note);
                    if (empty($result['ok'])) {
                        throw new InvalidArgumentException((string) ($result['error'] ?? 'Modifica non riuscita.'));
                    }
                    $q = $result['quote'] ?? [];
                    $n = $result['notify'] ?? [];
                    $msg = hqBillingOrderLabel($kind) . ' aggiornato.';
                    if ($kind === 'initial') {
                        $msg .= ' Totale ' . hqBillingFormatEur((int) ($q['total_cents'] ?? 0))
                            . ' · canone ' . hqBillingFormatEur((int) ($q['monthly_cents'] ?? 0)) . '.';
                    }
                    $msg .= hqBillingNotifyFlashSuffix($n);
                    accFlash($msg);
                } else {
                    $result = hqBillingPlaceOrder($pdo, $cid, $kind, $in, $status, $period, $note);
                    if (empty($result['ok'])) {
                        throw new InvalidArgumentException((string) ($result['error'] ?? 'Ordine non riuscito.'));
                    }
                    $q = $result['quote'] ?? [];
                    $msg = hqBillingOrderLabel($kind) . ' registrato.';
                    if ($kind === 'initial') {
                        $msg .= ' Totale iniziale ' . hqBillingFormatEur((int) ($q['total_cents'] ?? 0))
                            . ' · canone mensile ' . hqBillingFormatEur((int) ($q['monthly_cents'] ?? 0)) . '.';
                        if ($status === 'draft') {
                            $msg .= ' È una bozza: dalla lista Ordini usa «Modifica», «Invia offerta» o «Segna pagato».';
                        } elseif ($status === 'pending') {
                            $msg .= ' In attesa: dalla lista puoi modificare, inviare l’offerta o segnare pagato.';
                        }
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
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'order' || $action === 'update_order') {
            $_SESSION['hq_billing_form_draft'] = $_POST;
            $keepCid = (int) ($_POST['company_id'] ?? $cid ?? 0);
            $keepOid = (int) ($_POST['order_id'] ?? 0);
            $editQ = ($action === 'update_order' && $keepOid > 0) ? ('&edit=' . $keepOid) : '&new=1';
            accRedirect('platform/billing.php?company_id=' . $keepCid . $editQ . '&tab=orders');
        }
    }
    if ($action === 'order' || $action === 'update_order') {
        unset($_SESSION['hq_billing_form_draft']);
    }
    $redirCid = (int) ($_POST['company_id'] ?? $cid ?? $companyId);
    $redirTab = (string) ($_POST['return_tab'] ?? '');
    if (!in_array($redirTab, ['requests', 'orders', 'payments'], true)) {
        $redirTab = in_array($action, ['issue_quote', 'mark_paid', 'cancel_order', 'delete_order'], true) ? 'requests' : 'orders';
    }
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
$editOrderId = (int) ($billingDraft['order_id'] ?? ($_GET['edit'] ?? 0));
$editOrder = null;
if ($editOrderId > 0 && $billingDraft === []) {
    $editOrder = hqBillingOrderById($pdo, $editOrderId);
    if (
        !$editOrder
        || (int) ($editOrder['company_id'] ?? 0) !== $companyId
        || !in_array((string) ($editOrder['status'] ?? ''), ['draft', 'pending'], true)
    ) {
        $editOrder = null;
        $editOrderId = 0;
    } else {
        $billingDraft = [
            'kind' => (string) $editOrder['kind'],
            'employees_declared' => (int) $editOrder['employees_declared'],
            'users_qty' => (int) $editOrder['users_qty'],
            'antennas_qty' => (int) $editOrder['antennas_qty'],
            'badges_qty' => (int) $editOrder['badges_qty'],
            'tablets_qty' => (int) ($editOrder['tablets_qty'] ?? 0),
            'accessories_amount_cents' => (int) ($editOrder['accessories_amount_cents'] ?? 0),
            'accessories_note' => (string) ($editOrder['accessories_note'] ?? ''),
            'install_qty' => (int) ($editOrder['install_qty'] ?? 0),
            'install_unit_cents' => (int) ($editOrder['install_unit_cents'] ?? 0),
            'install_note' => (string) ($editOrder['install_note'] ?? ''),
            'period_label' => (string) $editOrder['period_label'],
            'status' => (string) $editOrder['status'],
            'note' => (string) ($editOrder['note'] ?? ''),
            'plan_id' => (int) $editOrder['plan_id'],
            'hw_payment_mode' => (string) ($editOrder['hw_payment_mode'] ?? 'upfront'),
            'hw_lease_months' => (int) ($editOrder['hw_lease_months'] ?? 24),
            'branch_id' => (int) ($editOrder['branch_id'] ?? 0),
            'order_id' => $editOrderId,
        ];
    }
} elseif ($editOrderId > 0) {
    // POST fallito: tieni order_id dalla sessione
    $editOrder = hqBillingOrderById($pdo, $editOrderId);
}
$isEditingOrder = $editOrderId > 0 && (
    $editOrder !== null
    || in_array((string) ($billingDraft['status'] ?? ''), ['draft', 'pending'], true)
);
$openBillingForm = (isset($_GET['new']) || $isEditingOrder || $billingDraft !== []) && $company && $plan;
$formKind = (string) ($billingDraft['kind'] ?? 'initial');
$formEmployees = (int) ($billingDraft['employees_declared'] ?? $employeesDefault);
$formUsers = (int) ($billingDraft['users_qty'] ?? $usersDefault);
$formAntennas = (int) ($billingDraft['antennas_qty'] ?? 1);
$formBadges = (int) ($billingDraft['badges_qty'] ?? $minBadges);
$formTablets = array_key_exists('tablets_qty', $billingDraft)
    ? (int) $billingDraft['tablets_qty']
    : ($formKind === 'initial' ? 1 : 0);
$formAccessories = array_key_exists('accessories_amount_cents', $billingDraft)
    ? (int) $billingDraft['accessories_amount_cents']
    : (int) ($plan['accessories_cents'] ?? 0);
$formAccessoriesNote = array_key_exists('accessories_note', $billingDraft)
    ? (string) $billingDraft['accessories_note']
    : (string) ($plan['accessories_note'] ?? '');
$formInstall = array_key_exists('install_qty', $billingDraft)
    ? ((int) $billingDraft['install_qty'] > 0)
    : ($formKind === 'initial');
$formInstallUnit = array_key_exists('install_unit_cents', $billingDraft)
    ? (int) $billingDraft['install_unit_cents']
    : (int) ($plan['install_cents'] ?? 0);
$formInstallNote = (string) ($billingDraft['install_note'] ?? '');
$formPeriod = (string) ($billingDraft['period_label'] ?? date('Y-m'));
$formStatus = (string) ($billingDraft['status'] ?? ($isEditingOrder ? 'draft' : 'paid'));
$formNote = (string) ($billingDraft['note'] ?? '');
$formPlanId = (int) ($billingDraft['plan_id'] ?? ($plan['id'] ?? 0));
$formHwMode = (string) ($billingDraft['hw_payment_mode'] ?? 'upfront');
if ($formHwMode !== 'lease') {
    $formHwMode = 'upfront';
}
$formLeaseMonths = (int) ($billingDraft['hw_lease_months'] ?? 24);
if (!in_array($formLeaseMonths, [12, 24, 36], true)) {
    $formLeaseMonths = 24;
}
$companyBranches = $companyId > 0 && function_exists('hqLocalBranches')
    ? hqLocalBranches($pdo, true, $companyId)
    : [];
$needBranchChoice = count($companyBranches) > 1;
$formBranchId = (int) ($billingDraft['branch_id'] ?? 0);
if ($formKind === 'initial') {
    $minBadges = $plan ? hqBillingMinBadges($plan, $formEmployees) : $minBadges;
}
$hasInitialPaid = false;
$hasInitialOffer = false; // quoted | pending | paid
$initialDraft = null;
if ($orders) {
    foreach ($orders as $o) {
        if ((string) ($o['kind'] ?? '') !== 'initial') {
            continue;
        }
        $st = (string) ($o['status'] ?? '');
        if ($st === 'paid') {
            $hasInitialPaid = true;
            $hasInitialOffer = true;
        } elseif (in_array($st, ['quoted', 'pending'], true)) {
            $hasInitialOffer = true;
        } elseif ($st === 'draft' && $initialDraft === null) {
            $initialDraft = $o;
        }
    }
}
$hasPaidMaterial = $company ? hqBillingCompanyHasPaidMaterial($pdo, $company) : false;
if ($hasPaidMaterial) {
    $hasInitialPaid = true;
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
    if ((int) ($row['tablets_qty'] ?? 0) > 0) {
        $bits[] = (int) $row['tablets_qty'] . ' tablet';
    }
    if ((int) ($row['accessories_amount_cents'] ?? 0) > 0) {
        $bits[] = 'accessori';
    }
    if ((int) ($row['install_qty'] ?? 0) > 0) {
        $bits[] = 'intervento';
    }
    $branchName = trim((string) ($row['branch_name'] ?? ''));
    if ($branchName !== '') {
        $bits[] = 'sede ' . $branchName;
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
                <a class="btn btn-primary" href="<?php echo e(accAppUrl($billingBase . '&new=1')); ?>">Nuovo preventivo</a>
            <?php endif; ?>
        </div>
    </header>

    <?php if (!$companies): ?>
        <p class="note">Crea prima un tenant.</p>
    <?php elseif ($company && $plan): ?>
        <?php if ($initialDraft && !$hasInitialOffer): ?>
            <p class="banner is-warn hq-billing-alert" role="status">
                <strong>Hai già una bozza di acquisto iniziale.</strong>
                Non crearne un’altra: modificala, inviala come offerta oppure segna pagato.
                <span class="hq-billing-alert-actions">
                    <a class="btn" href="<?php echo e(accAppUrl($billingBase . '&edit=' . (int) $initialDraft['id'] . '&tab=orders')); ?>">Modifica</a>
                    <form method="post" class="hq-billing-alert-actions">
                        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                        <input type="hidden" name="order_id" value="<?php echo (int) $initialDraft['id']; ?>">
                        <input type="hidden" name="company_id" value="<?php echo (int) $companyId; ?>">
                        <input type="hidden" name="return_tab" value="orders">
                        <button class="btn btn-primary" type="submit" name="action" value="issue_quote">Invia offerta</button>
                        <button class="btn" type="submit" name="action" value="mark_paid">Segna pagato</button>
                        <button class="btn" type="submit" name="action" value="delete_order"
                                onclick="return confirm('Eliminare definitivamente questa bozza?');">Elimina</button>
                    </form>
                </span>
            </p>
        <?php elseif (!$hasInitialOffer && !$hasPaidMaterial): ?>
            <p class="banner is-warn hq-billing-alert" role="status">
                <strong>Offerta iniziale mancante.</strong>
                Registra un «Acquisto iniziale» (poi Invia offerta → email al cliente).
                <?php if (!$openBillingForm): ?>
                    <a class="btn" href="<?php echo e(accAppUrl($billingBase . '&new=1')); ?>">Crea ora</a>
                <?php endif; ?>
            </p>
        <?php elseif ($hasInitialOffer && !$hasInitialPaid): ?>
            <p class="banner hq-billing-alert" role="status">
                Offerta iniziale in corso (non ancora pagata). Dalla lista Ordini puoi aggiornare o segnare pagato.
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
            · tablet <?php echo e(hqBillingFormatEur((int) ($plan['tablet_cents'] ?? 0))); ?>
            · accessori <?php echo e(hqBillingFormatEur((int) ($plan['accessories_cents'] ?? 0))); ?>
            · intervento <?php echo e(hqBillingFormatEur((int) ($plan['install_cents'] ?? 0))); ?>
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
                                <td><?php echo e(hqBillingOrderCustomerFacingTotalLabel($pdo, $req)); ?></td>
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
                            <th>Tipo</th><th>Dettaglio</th><th>Cliente</th><th>Totale cliente</th><th>Canale</th><th>Mensile</th><th>Stato</th><th>Origine</th><th>Quando</th><th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orders as $o):
                            $oStatus = (string) ($o['status'] ?? '');
                            $oKind = (string) ($o['kind'] ?? '');
                            $oActionable = in_array($oStatus, ['draft', 'pending', 'quoted', 'requested'], true);
                            $oDeletable = $oActionable
                                || $oStatus === 'canceled'
                                || ($oStatus === 'paid' && $oKind === 'initial');
                            $delConfirm = ($oStatus === 'paid' && $oKind === 'initial')
                                ? 'Eliminare l’acquisto iniziale pagato? Verranno azzerati utenti/antenne/badge fatturati sul tenant.'
                                : 'Eliminare definitivamente questo movimento?';
                            $custTot = (int) ($o['customer_total_cents'] ?? 0);
                            $hwMode = (string) ($o['hw_payment_mode'] ?? 'upfront');
                            $hwLeaseMonths = (int) ($o['hw_lease_months'] ?? 0);
                            $hwLeaseMonthly = (int) ($o['hw_lease_monthly_cents'] ?? 0);
                            if ($custTot <= 0 && $hwMode !== 'lease') {
                                $custTot = (int) ($o['total_cents'] ?? 0);
                            }
                            $chanTot = (int) ($o['channel_total_cents'] ?? 0);
                            if ($chanTot <= 0) {
                                $chanTot = (int) ($o['list_total_cents'] ?? $custTot);
                            }
                            $custLabel = $hwMode === 'lease' && $hwLeaseMonths > 0
                                ? (($custTot > 0 ? hqBillingFormatEur($custTot) . ' + ' : '')
                                    . 'Noleggio ' . $hwLeaseMonths . '× ' . hqBillingFormatEur($hwLeaseMonthly))
                                : hqBillingFormatEur($custTot);
                            $src = (string) ($o['source'] ?? 'platform');
                            $srcLabel = match ($src) {
                                'company' => 'Cliente',
                                'partner' => 'Partner',
                                default => 'Platform',
                            };
                            ?>
                            <tr>
                                <td><?php echo e(hqBillingOrderLabel($oKind)); ?></td>
                                <td class="hq-muted"><?php echo e($hqBillingQtyBits($o)); ?></td>
                                <td><?php echo e((string) (($o['company_name'] ?? '') !== '' ? $o['company_name'] : ($company['name'] ?? ''))); ?></td>
                                <td><?php echo e($custLabel); ?></td>
                                <td><?php echo e(hqBillingFormatEur($chanTot)); ?></td>
                                <td><?php echo e(hqBillingFormatEur((int) $o['monthly_cents'])); ?></td>
                                <td><?php echo e(hqBillingStatusLabel($oStatus)); ?></td>
                                <td><?php echo e($srcLabel); ?></td>
                                <td><?php echo e(accFormatWhen((string) ($o['paid_at'] ?: $o['created_at']))); ?></td>
                                <td class="btn-row">
                                    <?php echo hqBillingPdfButton($o); ?>
                                    <?php if ($oActionable || $oDeletable): ?>
                                        <form method="post" class="btn-row">
                                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                            <input type="hidden" name="order_id" value="<?php echo (int) $o['id']; ?>">
                                            <input type="hidden" name="company_id" value="<?php echo (int) $companyId; ?>">
                                            <input type="hidden" name="return_tab" value="orders">
                                            <?php if (in_array($oStatus, ['draft', 'pending'], true)): ?>
                                                <a class="btn" href="<?php echo e(accAppUrl($billingBase . '&edit=' . (int) $o['id'] . '&tab=orders')); ?>">Modifica</a>
                                            <?php endif; ?>
                                            <?php if (in_array($oStatus, ['draft', 'pending', 'requested'], true)): ?>
                                                <button class="btn btn-primary" type="submit" name="action" value="issue_quote"
                                                        title="Emette preventivo e invia email al cliente">Invia offerta</button>
                                            <?php endif; ?>
                                            <?php if (in_array($oStatus, ['draft', 'pending', 'quoted'], true)): ?>
                                                <button class="btn" type="submit" name="action" value="mark_paid">Segna pagato</button>
                                            <?php endif; ?>
                                            <?php if ($oDeletable): ?>
                                                <button class="btn" type="submit" name="action" value="delete_order"
                                                        onclick="return confirm(<?php echo json_encode($delConfirm, JSON_UNESCAPED_UNICODE); ?>);">Elimina</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php else: ?>
                                        <span class="hq-muted">—</span>
                                    <?php endif; ?>
                                </td>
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
                    <label>Prezzo antenna (EUR, IVA esclusa)<?php echo hqFieldHelp('Kit antenna outdoor IP65 (reader+PoE+staffa), es. 549,00 IVA esclusa.'); ?>
                        <input name="antenna_unit_eur" inputmode="decimal"
                               value="<?php echo e(hqBillingEurInputValue((int) $req['antenna_unit_cents'])); ?>"
                               placeholder="549,00">
                    </label>
                    <label>Prezzo badge (EUR, IVA esclusa)<?php echo hqFieldHelp('Badge UHF programmato, es. 1,20 IVA esclusa.'); ?>
                        <input name="badge_unit_eur" inputmode="decimal"
                               value="<?php echo e(hqBillingEurInputValue((int) $req['badge_unit_cents'])); ?>"
                               placeholder="1,20">
                    </label>
                    <label>Intervento<?php echo hqFieldHelp('Installazione e configurazione. Default di listino, modificabile qui.'); ?>
                        <select name="install_qty">
                            <option value="0" <?php echo (int) ($req['install_qty'] ?? 0) < 1 ? 'selected' : ''; ?>>Non incluso</option>
                            <option value="1" <?php echo (int) ($req['install_qty'] ?? 0) > 0 ? 'selected' : ''; ?>>Incluso</option>
                        </select>
                    </label>
                    <label>Importo intervento (EUR, IVA esclusa)<?php echo hqFieldHelp('Lascia il listino oppure correggi l’importo di questa offerta.'); ?>
                        <input name="install_unit_eur" inputmode="decimal"
                               value="<?php echo e(hqBillingEurInputValue((int) ($req['install_unit_cents'] ?? 0))); ?>"
                               placeholder="Opzionale">
                    </label>
                </div>
                <?php
                $reqKind = (string) ($req['kind'] ?? '');
                $reqHwMode = (string) ($req['hw_payment_mode'] ?? 'upfront');
                if ($reqHwMode !== 'lease') {
                    $reqHwMode = 'upfront';
                }
                $reqLeaseMonths = (int) ($req['hw_lease_months'] ?? 24);
                if (!in_array($reqLeaseMonths, [12, 24, 36], true)) {
                    $reqLeaseMonths = 24;
                }
                ?>
                <?php if ($reqKind !== 'renewal'): ?>
                    <label>Pagamento HW<?php echo hqFieldHelp('Noleggio: il cliente paga l’HW a rate; il canale resta 100% listino.'); ?>
                        <select name="hw_payment_mode">
                            <option value="upfront" <?php echo $reqHwMode === 'upfront' ? 'selected' : ''; ?>>Acquisto one-shot</option>
                            <option value="lease" <?php echo $reqHwMode === 'lease' ? 'selected' : ''; ?>>Noleggio operativo</option>
                        </select>
                    </label>
                    <label>Durata noleggio
                        <select name="hw_lease_months">
                            <option value="12" <?php echo $reqLeaseMonths === 12 ? 'selected' : ''; ?>>12 mesi</option>
                            <option value="24" <?php echo $reqLeaseMonths === 24 ? 'selected' : ''; ?>>24 mesi</option>
                            <option value="36" <?php echo $reqLeaseMonths === 36 ? 'selected' : ''; ?>>36 mesi</option>
                        </select>
                    </label>
                <?php endif; ?>
                <label>Dettaglio intervento<?php echo hqFieldHelp('Cosa comprende installazione e configurazione.'); ?>
                    <input name="install_note" maxlength="255" value="<?php echo e((string) ($req['install_note'] ?? '')); ?>" placeholder="Opzionale">
                </label>
                <label>Nota preventivo<?php echo hqFieldHelp('Nota commerciale sul preventivo ufficiale.'); ?>
                    <input name="note" maxlength="255" value="<?php echo e((string) ($req['note'] ?? '')); ?>">
                </label>
                <input type="hidden" name="return_tab" value="requests">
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
    <div class="hq-glass-dialog hq-billing-order-dialog" role="dialog" aria-modal="true" aria-labelledby="billing-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="billing-form-title"><?php echo $isEditingOrder ? 'Modifica preventivo' : 'Nuovo preventivo'; ?></h2>
                <p class="hq-muted">
                    Cliente: <?php echo e((string) ($company['name'] ?? '')); ?>.
                    <?php if ($isEditingOrder): ?>
                        Aggiorna quantità, piano o stato; poi salva. L’offerta parte solo con «Invia offerta».
                    <?php elseif (!$hasInitialPaid): ?>
                        Acquisto iniziale → offerta email al cliente.
                    <?php else: ?>
                        Un nuovo acquisto iniziale vale per una sede. Totale one-shot (antenne + badge); canone mensile separato.
                    <?php endif; ?>
                </p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack hq-billing-order-form" method="post" id="billing-order-form"
                  data-user-cents="<?php echo (int) $plan['user_month_cents']; ?>"
                  data-antenna-cents="<?php echo (int) $plan['antenna_cents']; ?>"
                  data-badge-cents="<?php echo (int) $plan['badge_cents']; ?>"
                  data-install-cents="<?php echo (int) ($plan['install_cents'] ?? 0); ?>"
                  data-tablet-cents="<?php echo (int) ($plan['tablet_cents'] ?? 0); ?>"
                  data-accessories-cents="<?php echo (int) ($plan['accessories_cents'] ?? 0); ?>"
                  data-accessories-note="<?php echo e((string) ($plan['accessories_note'] ?? '')); ?>"
                  data-badge-extra="<?php echo (int) $plan['badge_extra_min']; ?>">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="<?php echo $isEditingOrder ? 'update_order' : 'order'; ?>">
                <?php if ($isEditingOrder): ?>
                    <input type="hidden" name="company_id" value="<?php echo (int) $companyId; ?>">
                    <input type="hidden" name="order_id" value="<?php echo (int) $editOrderId; ?>">
                    <input type="hidden" name="return_tab" value="orders">
                <?php endif; ?>
                <p class="banner is-err" id="billing-form-error" hidden role="alert"></p>
                <div class="hq-form-grid hq-form-grid-3">
                    <label>Cliente<?php echo hqFieldHelp('Azienda per cui stai facendo il preventivo. Cambiandola si riapre il form con i dati di quel cliente.'); ?>
                        <?php if ($isEditingOrder): ?>
                            <input type="text" value="<?php echo e((string) ($company['name'] ?? '')); ?>" readonly>
                        <?php else: ?>
                            <select name="company_id" id="billing-client" required>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) $c['id'] === $companyId ? 'selected' : ''; ?>>
                                        <?php echo e((string) $c['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </label>
                    <label class="billing-field-branch"<?php echo ($needBranchChoice && $formKind === 'initial') ? '' : ' hidden'; ?>>Sede<?php echo hqFieldHelp('Sede per cui vale questo acquisto iniziale. Obbligatoria se il cliente ha più sedi.'); ?>
                        <select name="branch_id" id="billing-branch" data-needed="<?php echo $needBranchChoice ? '1' : '0'; ?>"<?php echo ($needBranchChoice && $formKind === 'initial') ? '' : ' disabled'; ?>>
                            <option value="">Seleziona la sede</option>
                            <?php foreach ($companyBranches as $branch): ?>
                                <option value="<?php echo (int) $branch['id']; ?>" <?php echo (int) $branch['id'] === $formBranchId ? 'selected' : ''; ?>>
                                    <?php echo e((string) $branch['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Tipo<?php echo hqFieldHelp('initial = avvio; addon = extras; renewal = rinnovo mensile utenti.'); ?>
                        <select name="kind" id="billing-kind">
                            <option value="initial" <?php echo $formKind === 'initial' ? 'selected' : ''; ?>>Acquisto iniziale</option>
                            <option value="addon" <?php echo $formKind === 'addon' ? 'selected' : ''; ?>>Add-on</option>
                            <option value="renewal" <?php echo $formKind === 'renewal' ? 'selected' : ''; ?>>Rinnovo mensile</option>
                        </select>
                    </label>
                    <label>Piano<?php echo hqFieldHelp('Piano usato per prezzi unitari di questa registrazione.'); ?>
                        <select name="plan_id" id="billing-plan" data-is-new="<?php echo $isEditingOrder ? '0' : '1'; ?>">
                            <?php foreach ($plans as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>"
                                    <?php echo (int) $p['id'] === $formPlanId ? 'selected' : ''; ?>
                                    data-user-cents="<?php echo (int) $p['user_month_cents']; ?>"
                                    data-antenna-cents="<?php echo (int) $p['antenna_cents']; ?>"
                                    data-badge-cents="<?php echo (int) $p['badge_cents']; ?>"
                                    data-install-cents="<?php echo (int) ($p['install_cents'] ?? 0); ?>"
                                    data-tablet-cents="<?php echo (int) ($p['tablet_cents'] ?? 0); ?>"
                                    data-accessories-cents="<?php echo (int) ($p['accessories_cents'] ?? 0); ?>"
                                    data-accessories-note="<?php echo e((string) ($p['accessories_note'] ?? '')); ?>"
                                    data-badge-extra="<?php echo (int) $p['badge_extra_min']; ?>"
                                    data-included="<?php echo (int) $p['included_users']; ?>">
                                    <?php echo e((string) $p['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Stato<?php echo hqFieldHelp('Pagato = applica subito stock. In attesa = ordine non saldato. Bozza = solo interna (poi Invia offerta).'); ?>
                        <select name="status">
                            <option value="paid" <?php echo $formStatus === 'paid' ? 'selected' : ''; ?>>Pagato (applica subito)</option>
                            <option value="pending" <?php echo $formStatus === 'pending' ? 'selected' : ''; ?>>In attesa</option>
                            <option value="draft" <?php echo $formStatus === 'draft' ? 'selected' : ''; ?>>Bozza</option>
                        </select>
                    </label>
                    <label class="billing-field-employees">Dipendenti<?php echo hqFieldHelp('Dichiarati (base minimo badge). Non confondere con utenti fatturati.'); ?>
                        <input name="employees_declared" id="billing-employees" type="number" min="0"
                               value="<?php echo (int) $formEmployees; ?>">
                    </label>
                    <label class="billing-field-users">Utenti fatturati<?php echo hqFieldHelp('In iniziale/rinnovo = utenti fatturati; in add-on = utenti aggiuntivi.'); ?>
                        <input name="users_qty" id="billing-users" type="number" min="0"
                               value="<?php echo (int) $formUsers; ?>">
                    </label>
                    <label>Periodo<?php echo hqFieldHelp('Es. 2026-12 per rinnovi e report.'); ?>
                        <input name="period_label" maxlength="64" value="<?php echo e($formPeriod); ?>" placeholder="2026-12">
                    </label>
                    <label class="billing-field-antennas">Antenne RFID<?php echo hqFieldHelp('Punti di raccolta in questa registrazione.'); ?>
                        <input name="antennas_qty" id="billing-antennas" type="number" min="0" value="<?php echo (int) $formAntennas; ?>">
                    </label>
                    <label class="billing-field-badges">Badge<?php echo hqFieldHelp('In iniziale: minimo = dipendenti + extra piano.'); ?>
                        <input name="badges_qty" id="billing-badges" type="number" min="0" value="<?php echo (int) $formBadges; ?>">
                        <span class="hint">Min. <span id="billing-min-badges"><?php echo (int) $minBadges; ?></span></span>
                    </label>
                    <label class="billing-field-tablets">Tablet<?php echo hqFieldHelp('Quantità tablet. Il prezzo unitario arriva dal listino del piano.'); ?>
                        <input name="tablets_qty" id="billing-tablets" type="number" min="0" value="<?php echo (int) $formTablets; ?>">
                    </label>
                    <label class="billing-field-accessories">Costo accessori (EUR)<?php echo hqFieldHelp('Default di listino, modificabile su questo preventivo.'); ?>
                        <input name="accessories_eur" id="billing-accessories-eur" inputmode="decimal"
                               value="<?php echo $formAccessories > 0 ? e(hqBillingEurInputValue($formAccessories)) : ''; ?>"
                               placeholder="Opzionale">
                    </label>
                    <label class="billing-field-accessories">Nota accessori<?php echo hqFieldHelp('Cablaggi e resto da acquistare. Arriva dalla nota del piano.'); ?>
                        <input name="accessories_note" id="billing-accessories-note" maxlength="500"
                               value="<?php echo e($formAccessoriesNote); ?>" placeholder="Opzionale">
                    </label>
                    <label class="billing-field-install">Intervento<?php echo hqFieldHelp('Installazione e configurazione: one-shot, anche se l’HW è a noleggio.'); ?>
                        <select name="install" id="billing-install">
                            <option value="0" <?php echo !$formInstall ? 'selected' : ''; ?>>Non incluso</option>
                            <option value="1" <?php echo $formInstall ? 'selected' : ''; ?>>Incluso</option>
                        </select>
                    </label>
                    <label class="billing-field-install">Importo intervento (EUR)<?php echo hqFieldHelp('Default di listino, modificabile su questo movimento.'); ?>
                        <input name="install_unit_eur" id="billing-install-eur" inputmode="decimal"
                               value="<?php echo e(hqBillingEurInputValue($formInstallUnit)); ?>"
                               placeholder="Opzionale">
                    </label>
                    <label class="billing-field-install">Dettaglio intervento
                        <input name="install_note" maxlength="255" value="<?php echo e($formInstallNote); ?>" placeholder="Opzionale">
                    </label>
                    <label>Nota<?php echo hqFieldHelp('Nota interna (opzionale).'); ?>
                        <input name="note" maxlength="255" value="<?php echo e($formNote); ?>" placeholder="Opzionale">
                    </label>
                    <label class="billing-field-hw-pay">Pagamento HW<?php echo hqFieldHelp('Noleggio: il cliente paga rate; tu rientri subito del listino HW (canale = 100%).'); ?>
                        <select name="hw_payment_mode" id="billing-hw-mode">
                            <option value="upfront" <?php echo $formHwMode === 'upfront' ? 'selected' : ''; ?>>Acquisto one-shot</option>
                            <option value="lease" <?php echo $formHwMode === 'lease' ? 'selected' : ''; ?>>Noleggio operativo</option>
                        </select>
                    </label>
                    <label class="billing-field-hw-lease">Durata noleggio
                        <select name="hw_lease_months" id="billing-hw-months">
                            <option value="12" <?php echo $formLeaseMonths === 12 ? 'selected' : ''; ?>>12 mesi</option>
                            <option value="24" <?php echo $formLeaseMonths === 24 ? 'selected' : ''; ?>>24 mesi</option>
                            <option value="36" <?php echo $formLeaseMonths === 36 ? 'selected' : ''; ?>>36 mesi</option>
                        </select>
                    </label>
                </div>

                <div class="hq-billing-totals-strip" id="billing-totals">
                    <span>Antenne <strong id="sum-antennas">0,00 EUR</strong></span>
                    <span>Badge <strong id="sum-badges">0,00 EUR</strong></span>
                    <span>Tablet <strong id="sum-tablets">0,00 EUR</strong></span>
                    <span>Accessori <strong id="sum-accessories">0,00 EUR</strong></span>
                    <span>Intervento <strong id="sum-install">0,00 EUR</strong></span>
                    <span>Utenti/mese <strong id="sum-users">0,00 EUR</strong></span>
                    <span class="is-total">Totale <strong id="sum-total">0,00 EUR</strong></span>
                </div>
                <p class="hint">Importi <strong>IVA esclusa</strong> (listino B2B).</p>
                <p class="hint hq-billing-summary" id="billing-summary"></p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">
                        <?php echo $isEditingOrder ? 'Salva modifiche' : 'Registra preventivo'; ?>
                    </button>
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
            install: Number(opt.getAttribute('data-install-cents') || form.getAttribute('data-install-cents') || 0),
            tablet: Number(opt.getAttribute('data-tablet-cents') || form.getAttribute('data-tablet-cents') || 0),
            accessories: Number(opt.getAttribute('data-accessories-cents') || form.getAttribute('data-accessories-cents') || 0),
            accessoriesNote: opt.getAttribute('data-accessories-note') || form.getAttribute('data-accessories-note') || '',
            extra: Number(opt.getAttribute('data-badge-extra') || form.getAttribute('data-badge-extra') || 20),
            included: Number(opt.getAttribute('data-included') || 100)
        };
    }
    function eurInput(cents) {
        return (Math.max(0, cents) / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/\s/g, '');
    }
    function parseEurInput(raw) {
        var s = String(raw || '').trim().replace(/\s/g, '').replace(',', '.');
        if (s === '') return null;
        var n = Number(s);
        return isFinite(n) ? Math.round(Math.max(0, n) * 100) : null;
    }
    function syncFromPlan() {
        var u = units();
        var kind = kindEl.value;
        var emp = Math.max(0, Number(empEl.value || 0));
        var minBad = emp + u.extra;
        var installEurEl = document.getElementById('billing-install-eur');

        if (kind === 'initial' || kind === 'renewal') {
            usersEl.value = String(u.included);
        }
        if (kind === 'initial') {
            badEl.value = String(minBad);
        }
        if (kind !== 'renewal' && installEurEl) {
            installEurEl.value = u.install > 0 ? eurInput(u.install) : '';
        }
        var tabletsEl = document.getElementById('billing-tablets');
        var accEurEl = document.getElementById('billing-accessories-eur');
        var accNoteEl = document.getElementById('billing-accessories-note');
        if (kind === 'initial' && tabletsEl) {
            tabletsEl.value = '1';
        }
        if (kind === 'addon' && tabletsEl) {
            tabletsEl.value = '0';
        }
        if (kind !== 'renewal' && accEurEl) {
            accEurEl.value = (kind === 'initial' && u.accessories > 0) ? eurInput(u.accessories) : '';
        }
        if (kind !== 'renewal' && accNoteEl) {
            accNoteEl.value = kind === 'initial' ? u.accessoriesNote : '';
        }
        minEl.textContent = String(minBad);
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
    function validateInitial(strict) {
        var u = units();
        var kind = kindEl.value;
        var branchEl = document.getElementById('billing-branch');
        if (kind !== 'initial') {
            badEl.setCustomValidity('');
            antEl.setCustomValidity('');
            if (branchEl) branchEl.setCustomValidity('');
            showError('');
            return true;
        }
        if (strict && branchEl && branchEl.getAttribute('data-needed') === '1' && !branchEl.disabled && !branchEl.value) {
            var branchMsg = 'Seleziona la sede per cui stai facendo l’acquisto iniziale.';
            branchEl.setCustomValidity(branchMsg);
            showError(branchMsg);
            return false;
        }
        if (branchEl) branchEl.setCustomValidity('');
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
        var branchWrap = document.querySelector('.billing-field-branch');
        var branchEl = document.getElementById('billing-branch');
        var branchOn = kind === 'initial' && branchEl && branchEl.getAttribute('data-needed') === '1';
        if (branchWrap) branchWrap.hidden = !branchOn;
        if (branchEl) {
            branchEl.disabled = !branchOn;
            branchEl.required = false;
        }
        setVisible('.billing-field-antennas', kind !== 'renewal');
        setVisible('.billing-field-badges', kind !== 'renewal');
        setVisible('.billing-field-users', true);
        setVisible('.billing-field-hw-pay', kind !== 'renewal');
        setVisible('.billing-field-install', kind !== 'renewal');
        setVisible('.billing-field-tablets', kind !== 'renewal');
        setVisible('.billing-field-accessories', kind !== 'renewal');
        var hwModeEl = document.getElementById('billing-hw-mode');
        var hwMonthsEl = document.getElementById('billing-hw-months');
        var hwMode = hwModeEl ? hwModeEl.value : 'upfront';
        var hwMonths = hwMonthsEl ? Math.max(1, Number(hwMonthsEl.value || 24)) : 24;
        setVisible('.billing-field-hw-lease', kind !== 'renewal' && hwMode === 'lease');

        var installOn = kind !== 'renewal' && document.getElementById('billing-install')
            && document.getElementById('billing-install').value === '1';
        var installEurEl = document.getElementById('billing-install-eur');
        var installAmt = 0;
        if (installOn) {
            var rawInst = installEurEl ? String(installEurEl.value || '').replace(',', '.') : '';
            installAmt = rawInst !== '' ? Math.round(Math.max(0, Number(rawInst) || 0) * 100) : u.install;
        }
        var tabletsEl = document.getElementById('billing-tablets');
        var accEurEl = document.getElementById('billing-accessories-eur');
        var tablets = kind === 'renewal' ? 0 : Math.max(0, Number(tabletsEl && tabletsEl.value || 0));
        var tabletAmt = tablets * u.tablet;
        var accAmt = 0;
        if (kind !== 'renewal' && accEurEl) {
            var rawAcc = String(accEurEl.value || '').replace(',', '.');
            accAmt = rawAcc !== '' ? Math.round(Math.max(0, Number(rawAcc) || 0) * 100) : 0;
        }
        var antAmt = 0, badAmt = 0, userAmt = 0, total = 0, hwTotal = 0, msg = '';
        if (kind === 'initial') {
            antAmt = ant * u.antenna;
            badAmt = bad * u.badge;
            userAmt = users * u.user;
            hwTotal = antAmt + badAmt + tabletAmt + accAmt;
            total = hwTotal + installAmt;
            msg = 'Totale iniziale (antenne + badge + tablet + accessori + intervento): ' + euros(total)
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
            hwTotal = antAmt + badAmt + tabletAmt + accAmt;
            total = hwTotal + installAmt;
            msg = 'Add-on da pagare ora (antenne + badge + tablet + accessori + intervento): ' + euros(total) + '.';
            if (users > 0) {
                msg += ' Nuovi utenti: canone mensile +' + euros(userAmt) + ' (nessun addebito one-shot).';
            }
            validateInitial();
        }
        if (kind !== 'renewal' && hwMode === 'lease' && hwTotal > 0) {
            var leaseM = Math.ceil(hwTotal / hwMonths);
            msg += ' Noleggio operativo: ' + hwMonths + ' rate da ' + euros(leaseM)
                + ' (canone mese ≈ ' + euros(userAmt + leaseM) + '). Intervento resta one-shot.';
            document.getElementById('sum-total').textContent = euros(installAmt) + ' + ' + hwMonths + '× ' + euros(leaseM);
        } else {
            document.getElementById('sum-total').textContent = euros(total);
        }
        document.getElementById('sum-antennas').textContent = euros(antAmt);
        document.getElementById('sum-badges').textContent = euros(badAmt);
        var sumTablets = document.getElementById('sum-tablets');
        if (sumTablets) sumTablets.textContent = euros(tabletAmt);
        var sumAcc = document.getElementById('sum-accessories');
        if (sumAcc) sumAcc.textContent = euros(accAmt);
        var sumInstall = document.getElementById('sum-install');
        if (sumInstall) sumInstall.textContent = euros(installAmt);
        document.getElementById('sum-users').textContent = euros(userAmt);
        summary.textContent = msg;
    }
    form.addEventListener('submit', function (ev) {
        if (!validateInitial(true)) {
            ev.preventDefault();
            var branchEl = document.getElementById('billing-branch');
            if (branchEl && branchEl.validationMessage) {
                branchEl.reportValidity();
            } else if (badEl.validationMessage) {
                badEl.reportValidity();
            } else if (antEl.validationMessage) {
                antEl.reportValidity();
            }
            if (errEl && !errEl.hidden) {
                errEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }
    });
    planEl.addEventListener('change', function () {
        syncFromPlan();
        recalc();
    });
    kindEl.addEventListener('change', function () {
        if (planEl.getAttribute('data-is-new') === '1') {
            syncFromPlan();
        }
        recalc();
    });
    var clientEl = document.getElementById('billing-client');
    if (clientEl) {
        clientEl.addEventListener('change', function () {
            var url = new URL(window.location.href);
            url.searchParams.set('company_id', clientEl.value);
            url.searchParams.set('new', '1');
            url.searchParams.delete('edit');
            window.location.href = url.toString();
        });
    }
    ['change', 'input'].forEach(function (ev) {
        form.addEventListener(ev, function (e) {
            if (e && e.target === planEl) return;
            recalc();
        });
    });
    recalc();
})();
</script>
<?php endif; ?>
<?php if ($companyId > 0) { hqBillingRenderOrderHistory($pdo, $companyId); } ?>
<?php accLayoutEnd(); ?>
