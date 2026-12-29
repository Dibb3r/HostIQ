<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePartner();
hqPartnersEnsureSchema($pdo);
hqBillingEnsureSchema($pdo);

$partnerId = hqCurrentPartnerId();
if (accIsPlatform() && $partnerId <= 0) {
    accFlash('Le offerte canale si gestiscono dalla console partner.', 'err');
    accRedirect('platform/partners.php');
}
$partner = hqPartnerById($pdo, $partnerId);
if (!$partner) {
    http_response_code(403);
    exit('Partner non configurato.');
}

$companies = hqPartnerCompanies($pdo, $partnerId);
$companyId = (int) ($_GET['company_id'] ?? $_POST['company_id'] ?? 0);
if ($companyId > 0 && !hqPartnerOwnsCompany($pdo, $partnerId, $companyId)) {
    $companyId = 0;
}
if ($companyId <= 0 && $companies) {
    $companyId = (int) $companies[0]['id'];
}
$company = $companyId > 0 ? hqCompanyById($pdo, $companyId) : null;
$planId = (int) ($company['plan_id'] ?? 0);
$plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : hqBillingDefaultPlan($pdo);

$editId = (int) ($_GET['edit'] ?? 0);
$editOrder = $editId > 0 ? hqBillingOrderById($pdo, $editId) : null;
if (
    $editOrder
    && (
        !hqPartnerOwnsCompany($pdo, $partnerId, (int) $editOrder['company_id'])
        || !in_array((string) ($editOrder['status'] ?? ''), ['draft', 'pending', 'quoted', 'requested'], true)
    )
) {
    $editOrder = null;
    $editId = 0;
}
if ($editOrder) {
    $companyId = (int) $editOrder['company_id'];
    $company = hqCompanyById($pdo, $companyId);
    $planId = (int) ($editOrder['plan_id'] ?? ($company['plan_id'] ?? 0));
    $plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : hqBillingDefaultPlan($pdo);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save_offer') {
            $cid = (int) ($_POST['company_id'] ?? 0);
            $oid = (int) ($_POST['order_id'] ?? 0);
            $kind = (string) ($_POST['kind'] ?? 'addon');
            $status = (string) ($_POST['status'] ?? 'quoted');
            if (!in_array($status, ['draft', 'quoted'], true)) {
                $status = 'quoted';
            }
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
                'hw_payment_mode' => (string) ($_POST['hw_payment_mode'] ?? 'upfront'),
                'hw_lease_months' => (int) ($_POST['hw_lease_months'] ?? 0),
                'note' => trim((string) ($_POST['note'] ?? '')),
                'kind' => $kind,
            ];
            if (array_key_exists('install_unit_eur', $_POST) && trim((string) $_POST['install_unit_eur']) !== '') {
                $in['install_unit_cents'] = hqBillingParseEurToCents((string) $_POST['install_unit_eur']);
            }
            if (array_key_exists('accessories_eur', $_POST)) {
                $in['accessories_amount_cents'] = trim((string) $_POST['accessories_eur']) === ''
                    ? 0
                    : hqBillingParseEurToCents((string) $_POST['accessories_eur']);
            }
            if ($oid > 0) {
                $result = hqBillingPartnerUpdateOffer($pdo, $partnerId, $oid, $in, $status);
            } else {
                $result = hqBillingPartnerPlaceOffer($pdo, $partnerId, $cid, $kind, $in, $status);
            }
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Offerta non salvata.'));
            }
            $q = $result['quote'] ?? [];
            $n = $result['notify'] ?? [];
            $msg = $status === 'quoted' ? 'Offerta inviata al cliente.' : 'Bozza salvata.';
            $msg .= ' ' . hqBillingQuoteListEstimateLabel(array_merge($q, [
                'list_total_cents' => (int) ($q['customer_total_cents'] ?? $q['list_total_cents'] ?? $q['total_cents'] ?? 0),
                'list_monthly_cents' => (int) ($q['customer_monthly_cents'] ?? $q['list_monthly_cents'] ?? $q['monthly_cents'] ?? 0),
            ]));
            if (!empty($q['channel_total_cents']) || !empty($q['channel_monthly_cents'])) {
                $msg .= ' · canale '
                    . hqBillingQuoteListEstimateLabel([
                        'kind' => (string) ($q['kind'] ?? 'addon'),
                        'list_total_cents' => (int) ($q['channel_total_cents'] ?? 0),
                        'list_monthly_cents' => (int) ($q['channel_monthly_cents'] ?? 0),
                    ]);
            }
            $msg .= '.' . hqBillingNotifyFlashSuffix($n);
            accFlash($msg);
            accRedirect('partner/quotes.php?company_id=' . (int) ($cid ?: $companyId));
        }
        if ($action === 'issue_offer') {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $order = hqBillingOrderById($pdo, $oid);
            if (!$order || !hqPartnerOwnsCompany($pdo, $partnerId, (int) $order['company_id'])) {
                throw new InvalidArgumentException('Ordine non trovato nel tuo canale.');
            }
            $fromSt = (string) ($order['status'] ?? '');
            if (!in_array($fromSt, ['draft', 'pending', 'quoted', 'requested'], true)) {
                throw new InvalidArgumentException('Questa richiesta non è più inviabile come offerta.');
            }
            $result = hqBillingPartnerUpdateOffer($pdo, $partnerId, $oid, [
                'plan_id' => (int) ($order['plan_id'] ?? 0),
                'employees_declared' => (int) ($order['employees_declared'] ?? 0),
                'users_qty' => (int) ($order['users_qty'] ?? 0),
                'antennas_qty' => (int) ($order['antennas_qty'] ?? 0),
                'badges_qty' => (int) ($order['badges_qty'] ?? 0),
                'install_qty' => (int) ($order['install_qty'] ?? 0),
                'install_unit_cents' => (int) ($order['install_unit_cents'] ?? 0),
                'install_note' => (string) ($order['install_note'] ?? ''),
                'hw_payment_mode' => (string) ($order['hw_payment_mode'] ?? 'upfront'),
                'hw_lease_months' => (int) ($order['hw_lease_months'] ?? 0),
                'kind' => (string) ($order['kind'] ?? 'addon'),
                'note' => (string) ($order['note'] ?? ''),
            ], 'quoted');
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Offerta non inviata.'));
            }
            $q = $result['quote'] ?? [];
            $msg = 'Offerta inviata al cliente. '
                . hqBillingQuoteListEstimateLabel(array_merge($q, [
                    'list_total_cents' => (int) ($q['customer_total_cents'] ?? $q['list_total_cents'] ?? 0),
                    'list_monthly_cents' => (int) ($q['customer_monthly_cents'] ?? $q['list_monthly_cents'] ?? 0),
                ]))
                . '.' . hqBillingNotifyFlashSuffix($result['notify'] ?? []);
            accFlash($msg);
            accRedirect('partner/quotes.php?company_id=' . (int) $order['company_id']);
        }
        if ($action === 'mark_paid' || $action === 'delete_order') {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $order = hqBillingOrderById($pdo, $oid);
            if (!$order || !hqPartnerOwnsCompany($pdo, $partnerId, (int) $order['company_id'])) {
                throw new InvalidArgumentException('Ordine non trovato nel tuo canale.');
            }
            if ($action === 'delete_order') {
                $result = hqBillingDeleteOrder($pdo, $oid);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Eliminazione non riuscita.'));
                }
                accFlash('Movimento eliminato.' . hqBillingNotifyFlashSuffix($result['notify'] ?? []));
            } else {
                $result = hqBillingMarkOrderPaid($pdo, $oid);
                if (empty($result['ok'])) {
                    throw new InvalidArgumentException((string) ($result['error'] ?? 'Pagamento non registrato.'));
                }
                accFlash('Segnato pagato; stock aggiornato.' . hqBillingNotifyFlashSuffix($result['notify'] ?? []));
            }
            accRedirect('partner/quotes.php?company_id=' . (int) $order['company_id']);
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'save_offer') {
            $failOid = (int) ($_POST['order_id'] ?? 0);
            $failCid = (int) ($_POST['company_id'] ?? $companyId);
            $qs = 'company_id=' . $failCid;
            $qs .= $failOid > 0 ? ('&edit=' . $failOid) : '&new=1';
            accRedirect('partner/quotes.php?' . $qs);
        }
    }
    accRedirect('partner/quotes.php?company_id=' . $companyId);
}

$orders = $companyId > 0 ? hqBillingOrders($pdo, $companyId) : [];
$openForm = isset($_GET['new']) || $editOrder !== null;

$markup = (float) ($partner['reseller_markup_rate'] ?? 0);
$cap = (float) ($partner['reseller_markup_cap'] ?? 30);
$commission = (float) ($partner['commission_rate'] ?? 0);
$listAnt = $plan ? (int) $plan['antenna_cents'] : 0;
$listBadge = $plan ? (int) $plan['badge_cents'] : 0;
$listUser = $plan ? (int) $plan['user_month_cents'] : 0;
$listInstall = $plan ? (int) ($plan['install_cents'] ?? 0) : 0;

$formKind = (string) ($editOrder['kind'] ?? 'addon');
$formUsers = (int) ($editOrder['users_qty'] ?? 0);
$formAntennas = (int) ($editOrder['antennas_qty'] ?? ($formKind === 'initial' ? 1 : 0));
$formBadges = (int) ($editOrder['badges_qty'] ?? 0);
$formTablets = $editOrder
    ? (int) ($editOrder['tablets_qty'] ?? 0)
    : ($formKind === 'initial' ? 1 : 0);
$formAccessories = $editOrder
    ? (int) ($editOrder['accessories_amount_cents'] ?? 0)
    : ($formKind === 'initial' ? (int) ($plan['accessories_cents'] ?? 0) : 0);
$formAccessoriesNote = $editOrder
    ? (string) ($editOrder['accessories_note'] ?? '')
    : ($formKind === 'initial' ? (string) ($plan['accessories_note'] ?? '') : '');
$formInstall = $editOrder
    ? ((int) ($editOrder['install_qty'] ?? 0) > 0)
    : ($formKind === 'initial');
$formInstallUnit = $editOrder
    ? (int) ($editOrder['install_unit_cents'] ?? $listInstall)
    : $listInstall;
$formInstallNote = (string) ($editOrder['install_note'] ?? '');
$formEmployees = (int) ($editOrder['employees_declared'] ?? (int) ($company['employees_declared'] ?? 0));
$formNote = (string) ($editOrder['note'] ?? '');
$formStatus = (string) ($editOrder['status'] ?? 'quoted');
if (!in_array($formStatus, ['draft', 'quoted'], true)) {
    $formStatus = 'quoted';
}
$formHwMode = (string) ($editOrder['hw_payment_mode'] ?? 'upfront');
if ($formHwMode !== 'lease') {
    $formHwMode = 'upfront';
}
$formLeaseMonths = (int) ($editOrder['hw_lease_months'] ?? 24);
if (!in_array($formLeaseMonths, [12, 24, 36], true)) {
    $formLeaseMonths = 24;
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Offerte canale', 'partner/quotes.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Offerte ai tuoi clienti</h2>
            <p>
                Cliente = listino + markup (<?php echo e(number_format($markup, 1, ',', '.')); ?>%).
                HW: Core-One ti fattura il <strong>100% listino</strong> (recupero materiale).
                Canone SaaS: ti fattura il <?php echo e(number_format($commission, 1, ',', '.')); ?>% del listino.
                Opzionale: noleggio operativo HW al cliente.
            </p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('partner/index.php')); ?>">Console</a>
            <?php if ($company && $plan): ?>
                <a class="btn btn-primary" href="<?php echo e(accAppUrl('partner/quotes.php?company_id=' . $companyId . '&new=1')); ?>">Nuova offerta</a>
            <?php endif; ?>
        </div>
    </header>

    <form method="get" class="hq-billing-company" style="margin-bottom:12px">
        <label>Cliente
            <select name="company_id" onchange="this.form.submit()">
                <?php foreach ($companies as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) $c['id'] === $companyId ? 'selected' : ''; ?>>
                        <?php echo e((string) $c['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>

    <?php if (!$companies): ?>
        <p class="note">Crea prima un cliente dalla console partner.</p>
    <?php elseif (!$plan): ?>
        <p class="banner is-err">Nessun piano listino sul cliente: assegnalo in creazione o chiedi a Core-One.</p>
    <?php else: ?>
        <p class="hq-muted">
            Listino: ant. <?php echo e(hqBillingFormatEur($listAnt)); ?> ·
            badge <?php echo e(hqBillingFormatEur($listBadge)); ?> ·
            intervento <?php echo e(hqBillingFormatEur($listInstall)); ?> ·
            utente/mese <?php echo e(hqBillingFormatEur($listUser)); ?>
            · markup max <?php echo e(number_format($cap, 1, ',', '.')); ?>%
            (modificabile in <a href="<?php echo e(accAppUrl('partner/index.php#anagrafica')); ?>">Anagrafica</a>)
        </p>

        <?php if (!$orders): ?>
            <p class="note">Nessuna offerta/ordine per questo cliente.</p>
        <?php else: ?>
            <div class="hq-table-wrap">
                <table class="hq-table hq-billing-table">
                    <thead>
                    <tr>
                        <th>Tipo</th><th>Dettaglio</th><th>Cliente</th><th>Canale</th><th>Stato</th><th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($orders as $o):
                        $st = (string) ($o['status'] ?? '');
                        $amounts = hqBillingResolveOrderAmounts($pdo, $o);
                        $custLabel = hqBillingOrderCustomerFacingTotalLabel($pdo, $o);
                        $chanLabel = hqBillingQuoteListEstimateLabel([
                            'kind' => (string) ($o['kind'] ?? 'addon'),
                            'list_total_cents' => (int) ($amounts['channel_total_cents'] ?? 0),
                            'list_monthly_cents' => (int) ($amounts['channel_monthly_cents'] ?? 0),
                        ]);
                        $editable = in_array($st, ['draft', 'pending', 'quoted', 'requested'], true);
                        $canIssue = in_array($st, ['draft', 'pending', 'requested'], true);
                        ?>
                        <tr>
                            <td><?php echo e(hqBillingOrderLabel((string) $o['kind'])); ?></td>
                            <td class="hq-muted">
                                <?php
                                $bits = [];
                                if ((int) ($o['users_qty'] ?? 0) > 0) {
                                    $bits[] = (int) $o['users_qty'] . ' ut.';
                                }
                                if ((int) ($o['antennas_qty'] ?? 0) > 0) {
                                    $bits[] = (int) $o['antennas_qty'] . ' ant.';
                                }
                                if ((int) ($o['badges_qty'] ?? 0) > 0) {
                                    $bits[] = (int) $o['badges_qty'] . ' badge';
                                }
                                if ((int) ($o['install_qty'] ?? 0) > 0) {
                                    $bits[] = 'intervento';
                                }
                                echo e($bits ? implode(' · ', $bits) : '—');
                                ?>
                            </td>
                            <td><?php echo e($custLabel); ?></td>
                            <td><?php echo e($chanLabel); ?></td>
                            <td><?php echo e(hqBillingStatusLabel($st)); ?></td>
                            <td class="btn-row">
                                <?php echo hqBillingPdfButton($o); ?>
                                <?php if ($editable): ?>
                                    <a class="btn" href="<?php echo e(accAppUrl('partner/quotes.php?company_id=' . $companyId . '&edit=' . (int) $o['id'])); ?>">Modifica</a>
                                    <form method="post" class="btn-row">
                                        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                        <input type="hidden" name="order_id" value="<?php echo (int) $o['id']; ?>">
                                        <input type="hidden" name="company_id" value="<?php echo (int) $companyId; ?>">
                                        <?php if ($canIssue): ?>
                                            <button class="btn btn-primary" type="submit" name="action" value="issue_offer"
                                                    title="Emette il preventivo e notifica il cliente">Invia offerta</button>
                                        <?php endif; ?>
                                        <?php if (in_array($st, ['draft', 'quoted', 'pending'], true)): ?>
                                            <button class="btn" type="submit" name="action" value="mark_paid">Segna pagato</button>
                                        <?php endif; ?>
                                        <button class="btn" type="submit" name="action" value="delete_order"
                                                onclick="return confirm('Eliminare questo movimento?');">Elimina</button>
                                    </form>
                                <?php elseif (!hqBillingOrderHasPdf($o) && !in_array($st, ['quoted', 'paid', 'canceled'], true)): ?>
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
</section>

<?php if ($company && $plan): ?>
<div class="hq-glass-overlay" id="partner-offer-form" hidden data-hq-dialog<?php echo $openForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog hq-billing-order-dialog" role="dialog" aria-modal="true" aria-labelledby="partner-offer-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="partner-offer-title"><?php echo $editId > 0 ? 'Modifica offerta' : 'Nuova offerta'; ?></h2>
                <p class="hq-muted"><?php echo e((string) $company['name']); ?> · markup <?php echo e(number_format($markup, 1, ',', '.')); ?>%</p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack hq-billing-order-form" method="post" id="partner-offer-form-el"
                  data-list-antenna="<?php echo (int) $listAnt; ?>"
                  data-list-badge="<?php echo (int) $listBadge; ?>"
                  data-list-user="<?php echo (int) $listUser; ?>"
                  data-list-install="<?php echo (int) $listInstall; ?>"
                  data-markup="<?php echo htmlspecialchars((string) $markup, ENT_QUOTES, 'UTF-8'); ?>"
                  data-commission="<?php echo htmlspecialchars((string) $commission, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save_offer">
                <input type="hidden" name="company_id" value="<?php echo (int) $companyId; ?>">
                <?php if ($editId > 0): ?>
                    <input type="hidden" name="order_id" value="<?php echo (int) $editId; ?>">
                <?php endif; ?>
                <input type="hidden" name="plan_id" value="<?php echo (int) ($plan['id'] ?? 0); ?>">
                <div class="hq-form-grid hq-form-grid-3">
                    <label>Tipo
                        <select name="kind" id="po-kind">
                            <option value="initial" <?php echo $formKind === 'initial' ? 'selected' : ''; ?>>Acquisto iniziale</option>
                            <option value="addon" <?php echo $formKind === 'addon' ? 'selected' : ''; ?>>Add-on</option>
                            <option value="renewal" <?php echo $formKind === 'renewal' ? 'selected' : ''; ?>>Rinnovo mensile</option>
                        </select>
                    </label>
                    <label>Stato
                        <select name="status">
                            <option value="quoted" <?php echo $formStatus === 'quoted' ? 'selected' : ''; ?>>Invia offerta (quoted)</option>
                            <option value="draft" <?php echo $formStatus === 'draft' ? 'selected' : ''; ?>>Bozza</option>
                        </select>
                    </label>
                    <label>Dipendenti (iniziale)
                        <input name="employees_declared" id="po-emp" type="number" min="0" value="<?php echo (int) $formEmployees; ?>">
                    </label>
                    <label>Utenti
                        <input name="users_qty" id="po-users" type="number" min="0" value="<?php echo (int) $formUsers; ?>">
                    </label>
                    <label>Antenne
                        <input name="antennas_qty" id="po-ant" type="number" min="0" value="<?php echo (int) $formAntennas; ?>">
                    </label>
                    <label>Badge
                        <input name="badges_qty" id="po-bad" type="number" min="0" value="<?php echo (int) $formBadges; ?>">
                    </label>
                    <label>Tablet
                        <input name="tablets_qty" type="number" min="0" value="<?php echo (int) $formTablets; ?>">
                    </label>
                    <label>Costo accessori (EUR)
                        <input name="accessories_eur" inputmode="decimal"
                               value="<?php echo $formAccessories > 0 ? e(hqBillingEurInputValue($formAccessories)) : ''; ?>"
                               placeholder="Opzionale">
                    </label>
                    <label>Nota accessori
                        <input name="accessories_note" maxlength="500" value="<?php echo e($formAccessoriesNote); ?>" placeholder="Opzionale">
                    </label>
                    <label class="po-field-install">Intervento
                        <select name="install" id="po-install">
                            <option value="0" <?php echo !$formInstall ? 'selected' : ''; ?>>Non incluso</option>
                            <option value="1" <?php echo $formInstall ? 'selected' : ''; ?>>Incluso</option>
                        </select>
                    </label>
                    <label class="po-field-install">Importo intervento (EUR, listino)
                        <input name="install_unit_eur" id="po-install-eur" inputmode="decimal"
                               value="<?php echo e(hqBillingEurInputValue($formInstallUnit)); ?>"
                               placeholder="Opzionale">
                    </label>
                    <label class="po-field-hw-pay">Pagamento HW
                        <select name="hw_payment_mode" id="po-hw-mode">
                            <option value="upfront" <?php echo $formHwMode === 'upfront' ? 'selected' : ''; ?>>Acquisto one-shot</option>
                            <option value="lease" <?php echo $formHwMode === 'lease' ? 'selected' : ''; ?>>Noleggio operativo</option>
                        </select>
                    </label>
                    <label class="po-field-hw-lease">Durata noleggio
                        <select name="hw_lease_months" id="po-hw-months">
                            <option value="12" <?php echo $formLeaseMonths === 12 ? 'selected' : ''; ?>>12 mesi</option>
                            <option value="24" <?php echo $formLeaseMonths === 24 ? 'selected' : ''; ?>>24 mesi</option>
                            <option value="36" <?php echo $formLeaseMonths === 36 ? 'selected' : ''; ?>>36 mesi</option>
                        </select>
                    </label>
                </div>
                <label class="po-field-install">Dettaglio intervento
                    <input name="install_note" maxlength="255" value="<?php echo e($formInstallNote); ?>" placeholder="Opzionale">
                </label>
                <label>Nota
                    <input name="note" maxlength="255" value="<?php echo e($formNote); ?>" placeholder="Opzionale">
                </label>
                <div class="hq-billing-totals-strip" id="po-totals">
                    <span>Listino HW <strong id="po-sum-list">0,00 EUR</strong></span>
                    <span>Cliente one-shot <strong id="po-sum-cust">0,00 EUR</strong></span>
                    <span>Canale HW 100% <strong id="po-sum-chan">0,00 EUR</strong></span>
                    <span class="is-total">Canone cliente <strong id="po-sum-cust-m">0,00 EUR / mese</strong></span>
                </div>
                <p class="hint" id="po-summary"></p>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Invia / salva offerta</button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    var form = document.getElementById('partner-offer-form-el');
    if (!form) return;
    var listA = Number(form.getAttribute('data-list-antenna') || 0);
    var listB = Number(form.getAttribute('data-list-badge') || 0);
    var listU = Number(form.getAttribute('data-list-user') || 0);
    var listI = Number(form.getAttribute('data-list-install') || 0);
    var markup = Number(form.getAttribute('data-markup') || 0);
    var commission = Number(form.getAttribute('data-commission') || 0);
    function euros(cents) {
        return (cents / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' EUR';
    }
    function setVisible(sel, on) {
        document.querySelectorAll(sel).forEach(function (el) {
            el.style.display = on ? '' : 'none';
            el.querySelectorAll('input,select').forEach(function (inp) { inp.disabled = !on; });
        });
    }
    function recalc() {
        var kind = document.getElementById('po-kind').value;
        var users = Math.max(0, Number(document.getElementById('po-users').value || 0));
        var ant = Math.max(0, Number(document.getElementById('po-ant').value || 0));
        var bad = Math.max(0, Number(document.getElementById('po-bad').value || 0));
        var hwModeEl = document.getElementById('po-hw-mode');
        var hwMonthsEl = document.getElementById('po-hw-months');
        var hwMode = hwModeEl ? hwModeEl.value : 'upfront';
        var hwMonths = hwMonthsEl ? Math.max(1, Number(hwMonthsEl.value || 24)) : 24;
        setVisible('.po-field-hw-pay', kind !== 'renewal');
        setVisible('.po-field-hw-lease', kind !== 'renewal' && hwMode === 'lease');
        setVisible('.po-field-install', kind !== 'renewal');
        var installOn = kind !== 'renewal' && document.getElementById('po-install')
            && document.getElementById('po-install').value === '1';
        var installEurEl = document.getElementById('po-install-eur');
        var installAmt = 0;
        if (installOn) {
            var rawInst = installEurEl ? String(installEurEl.value || '').replace(',', '.') : '';
            installAmt = rawInst !== '' ? Math.round(Math.max(0, Number(rawInst) || 0) * 100) : listI;
        }
        var listTotal = 0, listMonthly = 0, msg = '';
        var custMEl = document.getElementById('po-sum-cust-m');
        if (kind === 'renewal') {
            listTotal = users * listU;
            listMonthly = listTotal;
            msg = 'Rinnovo: canone SaaS (margine Core-One sul ricorrente).';
            var cust = Math.round(listTotal * (1 + markup / 100));
            var chan = Math.round(listTotal * (commission / 100));
            document.getElementById('po-sum-list').textContent = euros(0);
            document.getElementById('po-sum-cust').textContent = euros(0);
            document.getElementById('po-sum-chan').textContent = euros(0);
            if (custMEl) custMEl.textContent = euros(cust) + ' / mese';
            document.getElementById('po-summary').textContent = msg
                + ' Cliente ' + euros(cust) + ' / mese · canale ' + euros(chan) + ' / mese.';
            return;
        }
        if (kind === 'initial') {
            listTotal = ant * listA + bad * listB;
            listMonthly = users * listU;
            msg = 'Iniziale: HW a listino pieno verso Core-One; canone con margine.';
        } else {
            listTotal = ant * listA + bad * listB;
            listMonthly = users * listU;
            msg = 'Add-on: HW 100% canale; utenti solo canone.';
        }
        var hwList = listTotal;
        listTotal += installAmt;
        var custHw = Math.round(hwList * (1 + markup / 100));
        var custInstall = Math.round(installAmt * (1 + markup / 100));
        var chan = listTotal; // HW + intervento: canale = 100% listino
        var custM = Math.round(listMonthly * (1 + markup / 100));
        var chanM = Math.round(listMonthly * (commission / 100));
        var custShow = custHw + custInstall;
        var leaseM = 0;
        if (hwMode === 'lease' && custHw > 0) {
            leaseM = Math.ceil(custHw / hwMonths);
            custShow = custInstall;
            msg += ' Noleggio ' + hwMonths + '× ' + euros(leaseM) + '. Intervento one-shot ' + euros(custInstall) + '.';
        }
        document.getElementById('po-sum-list').textContent = euros(listTotal);
        document.getElementById('po-sum-cust').textContent = hwMode === 'lease' && leaseM > 0
            ? ((custInstall > 0 ? euros(custInstall) + ' + ' : '') + hwMonths + '× ' + euros(leaseM))
            : euros(custShow);
        document.getElementById('po-sum-chan').textContent = euros(chan);
        if (custMEl) custMEl.textContent = euros(custM) + ' / mese';
        document.getElementById('po-summary').textContent = msg
            + ' Canone cliente ' + euros(custM) + ' · canone canale ' + euros(chanM) + '.';
    }
    form.addEventListener('input', recalc);
    form.addEventListener('change', recalc);
    recalc();
})();
</script>
<?php endif; ?>
<?php if ($companyId > 0) { hqBillingRenderOrderHistory($pdo, $companyId); } ?>
<?php accLayoutEnd(); ?>
