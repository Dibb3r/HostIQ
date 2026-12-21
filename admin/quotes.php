<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequireCompanyAdmin();
hqRequireTenantOps();
hqBillingEnsureSchema($pdo);

$companyId = accWorkingCompanyId();
$company = $companyId > 0 ? hqCompanyById($pdo, $companyId) : null;
if (!$company) {
    accFlash('Nessuna azienda attiva.', 'err');
    accRedirect('admin/console.php');
}

$planId = (int) ($company['plan_id'] ?? 0);
$plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : hqBillingDefaultPlan($pdo);

// Posti attivati/fatturati: se max e billed divergono (dati legacy), mostra il maggiore.
$haveUsers = max((int) ($company['billed_users'] ?? 0), (int) ($company['max_users'] ?? 0));
if ($haveUsers <= 0) {
    $haveUsers = (int) ($plan['included_users'] ?? 0);
}
$haveAntennas = (int) ($company['antennas_qty'] ?? 0);
$haveBadges = (int) ($company['badges_qty'] ?? 0);
$antennaUnit = $plan ? (int) ($plan['antenna_cents'] ?? 0) : 0;
$badgeUnit = $plan ? (int) ($plan['badge_cents'] ?? 0) : 0;
$installUnit = $plan ? (int) ($plan['install_cents'] ?? 0) : 0;
$userMonthUnit = $plan ? (int) ($plan['user_month_cents'] ?? 0) : 0;
$planName = $plan ? (string) ($plan['name'] ?? 'Piano') : 'Nessun piano';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'request') {
            $users = (int) ($_POST['users_qty'] ?? 0);
            $antennas = (int) ($_POST['antennas_qty'] ?? 0);
            $badges = (int) ($_POST['badges_qty'] ?? 0);
            $note = trim((string) ($_POST['note'] ?? ''));
            $installQty = !empty($_POST['install']) ? 1 : 0;
            $installNote = trim((string) ($_POST['install_note'] ?? ''));
            $result = hqBillingRequestHardware($pdo, $companyId, $antennas, $badges, $note, $users, $installQty, $installNote);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Richiesta non inviata.'));
            }
            $q = $result['quote'] ?? [];
            $notify = $result['notify'] ?? [];
            $channel = (string) ($notify['channel'] ?? 'direct');
            $flash = 'Richiesta inviata. Stima listino '
                . hqBillingQuoteListEstimateLabel($q) . '.';
            if ($channel === 'partner') {
                $flash .= ' Notifica al partner commerciale: l’offerta ufficiale la emette lui.';
            } else {
                $flash .= ' Notifica inviata al fornitore.';
            }
            if (isset($notify['ok']) && empty($notify['ok'])) {
                $flash .= ' Attenzione: mail non inviata — verifica la posta del fornitore'
                    . ($channel === 'partner' ? ' / email partner.' : '.');
            }
            accFlash($flash);
        } elseif ($action === 'cancel') {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $result = hqBillingCancelOrder($pdo, $oid, $companyId);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Annullamento non riuscito.'));
            }
            accFlash('Richiesta annullata.');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('admin/quotes.php');
}

$orders = hqBillingOrders($pdo, $companyId);
$open = array_values(array_filter(
    $orders,
    static fn (array $o): bool => in_array((string) ($o['status'] ?? ''), ['requested', 'quoted'], true)
));
$channelPartner = function_exists('hqPartnerForCompany') ? hqPartnerForCompany($pdo, $company) : null;
$isPartnerChannel = is_array($channelPartner)
    && (string) ($channelPartner['status'] ?? '') === 'active';

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Preventivi hardware', 'admin/quotes.php');
?>
<section class="hq-panel hq-quote-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Preventivo add-on</h2>
            <p>
                Partiamo da ciò che hai già con il piano <strong><?php echo e($planName); ?></strong>.
                <?php if ($isPartnerChannel): ?>
                    La richiesta va al tuo <strong>partner commerciale</strong>
                    (<?php echo e((string) ($channelPartner['firm_name'] ?? 'partner')); ?>):
                    è lui che emette l’offerta ai suoi prezzi. Non c’è un «Accetta» in app: dopo l’offerta ufficiale, stock e canone si aggiornano quando il partner (o Core-One) segna il pagamento.
                <?php else: ?>
                    Indica quanto aggiungere. Non c’è un «Accetta» in app: stock e canone si aggiornano quando Core-One emette l’offerta e segna il pagamento.
                <?php endif; ?>
            </p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('admin/console.php')); ?>">Console</a>
            <a class="btn" href="<?php echo e(accAppUrl('admin/rfid_badges.php')); ?>">Badge</a>
        </div>
    </header>

    <?php if (!$plan): ?>
        <p class="banner is-err">Nessun piano listino associato: contatta il fornitore.</p>
    <?php else: ?>
        <form class="stack hq-quote-form" method="post" id="hq-quote-form"
              data-have-users="<?php echo $haveUsers; ?>"
              data-have-antennas="<?php echo $haveAntennas; ?>"
              data-have-badges="<?php echo $haveBadges; ?>"
              data-antenna-cents="<?php echo $antennaUnit; ?>"
              data-badge-cents="<?php echo $badgeUnit; ?>"
              data-install-cents="<?php echo $installUnit; ?>"
              data-user-month-cents="<?php echo $userMonthUnit; ?>">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <input type="hidden" name="action" value="request">

            <div class="hq-table-wrap">
                <table class="hq-table hq-quote-matrix">
                    <thead>
                    <tr>
                        <th>Voce</th>
                        <th>Hai oggi</th>
                        <th>Aggiungi</th>
                        <th>Dopo pagamento</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                        <td>
                            <strong>Utenti fatturati</strong>
                            <div class="hq-muted">Canone mensile <?php echo e(hqBillingFormatEur($userMonthUnit)); ?> / utente</div>
                        </td>
                        <td><strong id="hq-have-users"><?php echo $haveUsers; ?></strong></td>
                        <td>
                            <label class="hq-quote-qty">
                                <span class="sr-only">Utenti da aggiungere</span>
                                <input name="users_qty" id="hq-add-users" type="number" min="0" step="1" value="0"
                                       inputmode="numeric" aria-label="Utenti da aggiungere"
                                       title="Utenti fatturati da aggiungere al piano">
                            </label>
                        </td>
                        <td><strong id="hq-after-users"><?php echo $haveUsers; ?></strong></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Antenne RFID</strong>
                            <div class="hq-muted">Listino <?php echo e(hqBillingFormatEur($antennaUnit)); ?> / antenna</div>
                        </td>
                        <td><strong id="hq-have-antennas"><?php echo $haveAntennas; ?></strong></td>
                        <td>
                            <label class="hq-quote-qty">
                                <span class="sr-only">Antenne da aggiungere</span>
                                <input name="antennas_qty" id="hq-add-antennas" type="number" min="0" step="1" value="0"
                                       inputmode="numeric" aria-label="Antenne da aggiungere"
                                       title="Antenne RFID da aggiungere">
                            </label>
                        </td>
                        <td><strong id="hq-after-antennas"><?php echo $haveAntennas; ?></strong></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Badge</strong>
                            <div class="hq-muted">Listino <?php echo e(hqBillingFormatEur($badgeUnit)); ?> / badge</div>
                        </td>
                        <td><strong id="hq-have-badges"><?php echo $haveBadges; ?></strong></td>
                        <td>
                            <label class="hq-quote-qty">
                                <span class="sr-only">Badge da aggiungere</span>
                                <input name="badges_qty" id="hq-add-badges" type="number" min="0" step="1" value="0"
                                       inputmode="numeric" aria-label="Badge da aggiungere"
                                       title="Badge RFID da aggiungere">
                            </label>
                        </td>
                        <td><strong id="hq-after-badges"><?php echo $haveBadges; ?></strong></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Intervento installazione / configurazione</strong>
                            <div class="hq-muted">
                                <?php if ($installUnit > 0): ?>
                                    Listino <?php echo e(hqBillingFormatEur($installUnit)); ?> · modificabile in offerta
                                <?php else: ?>
                                    Importo definito in offerta dal fornitore
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>—</td>
                        <td>
                            <label class="choice">
                                <input type="checkbox" name="install" id="hq-add-install" value="1">
                                <span>Richiedi</span>
                            </label>
                        </td>
                        <td id="hq-after-install">—</td>
                    </tr>
                    </tbody>
                </table>
            </div>
            <label>Dettaglio intervento<?php echo hqFieldHelp('Sede, orari o cosa va configurato. L’importo ufficiale lo conferma l’offerta.'); ?>
                <input name="install_note" id="hq-install-note" maxlength="255" placeholder="Opzionale">
            </label>

            <div class="hq-quote-summary" aria-live="polite">
                <div>
                    <span>Stima hardware (one-shot, IVA esclusa)</span>
                    <strong id="hq-quote-oneshot">0,00 EUR</strong>
                </div>
                <div>
                    <span>Canone mensile in più (IVA esclusa)</span>
                    <strong id="hq-quote-monthly">0,00 EUR / mese</strong>
                </div>
            </div>
            <p class="hint">
                Prezzi di listino <strong>IVA esclusa</strong> (B2B). Lo stock si aggiorna solo a pagamento registrato dal fornitore (Segna pagato), non con un’accettazione in-app.
                Gli utenti aggiuntivi non hanno costo one-shot: aumentano il canone mensile.
            </p>

            <label>Note per il fornitore<?php echo hqFieldHelp('Sede, quantità, urgenza o altri dettagli per il commerciale.'); ?>
                <input name="note" maxlength="255" placeholder="Es. 2 antenne sede Milano + 50 badge visitatori">
            </label>
            <button class="btn btn-primary" type="submit" id="hq-quote-submit" disabled>Invia richiesta preventivo</button>
        </form>
    <?php endif; ?>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Richieste aperte</h2><p>In attesa di offerta (quoted) o di registrazione pagamento dal fornitore.</p></div></header>
    <?php if (!$open): ?>
        <p class="note">Nessuna richiesta aperta.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Dettaglio</th><th>Stima / preventivo</th><th>Stato</th><th>Nota</th><th>Quando</th><th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($open as $o): ?>
                    <tr>
                        <td>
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
                            if ((int) ($o['install_qty'] ?? 0) > 0) {
                                $bits[] = 'intervento';
                            }
                            echo e($bits ? implode(' · ', $bits) : '—');
                            ?>
                        </td>
                        <td><?php echo e(hqBillingOrderCustomerFacingTotalLabel($pdo, $o)); ?></td>
                        <td><?php echo e(hqBillingStatusLabel((string) $o['status'])); ?></td>
                        <td class="hq-muted"><?php echo e((string) ($o['note'] ?: '—')); ?></td>
                        <td><?php echo e(accFormatWhen((string) $o['created_at'])); ?></td>
                        <td class="btn-row">
                            <?php echo hqBillingPdfButton($o); ?>
                            <?php if ((string) $o['status'] === 'requested'): ?>
                                <form method="post" style="display:inline" onsubmit="return confirm('Annullare questa richiesta?');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="order_id" value="<?php echo (int) $o['id']; ?>">
                                    <button class="btn" type="submit">Annulla</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Storico movimenti</h2></div></header>
    <?php if (!$orders): ?>
        <p class="note">Nessun movimento ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Tipo</th><th>Dettaglio</th><th>Totale</th><th>Stato</th><th>Origine</th><th>Quando</th><th></th>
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
                            if ((int) ($o['install_qty'] ?? 0) > 0) {
                                $bits[] = 'intervento';
                            }
                            echo e($bits ? implode(' · ', $bits) : '—');
                            ?>
                        </td>
                        <td><?php echo e(hqBillingOrderCustomerFacingTotalLabel($pdo, $o)); ?></td>
                        <td><?php echo e(hqBillingStatusLabel((string) $o['status'])); ?></td>
                        <td><?php
                            $src = (string) ($o['source'] ?? 'platform');
                            echo e(match ($src) {
                                'company' => 'Cliente',
                                'partner' => 'Partner',
                                default => 'Platform',
                            });
                        ?></td>
                        <td><?php echo e(accFormatWhen((string) ($o['paid_at'] ?: $o['created_at']))); ?></td>
                        <td><?php echo hqBillingPdfButton($o); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php hqBillingRenderOrderHistory($pdo, $companyId); ?>
<script>
(function () {
    var form = document.getElementById('hq-quote-form');
    if (!form) return;

    var haveUsers = parseInt(form.getAttribute('data-have-users') || '0', 10) || 0;
    var haveAntennas = parseInt(form.getAttribute('data-have-antennas') || '0', 10) || 0;
    var haveBadges = parseInt(form.getAttribute('data-have-badges') || '0', 10) || 0;
    var antennaCents = parseInt(form.getAttribute('data-antenna-cents') || '0', 10) || 0;
    var badgeCents = parseInt(form.getAttribute('data-badge-cents') || '0', 10) || 0;
    var installCents = parseInt(form.getAttribute('data-install-cents') || '0', 10) || 0;
    var userMonthCents = parseInt(form.getAttribute('data-user-month-cents') || '0', 10) || 0;

    var addUsers = document.getElementById('hq-add-users');
    var addAntennas = document.getElementById('hq-add-antennas');
    var addBadges = document.getElementById('hq-add-badges');
    var addInstall = document.getElementById('hq-add-install');
    var afterUsers = document.getElementById('hq-after-users');
    var afterAntennas = document.getElementById('hq-after-antennas');
    var afterBadges = document.getElementById('hq-after-badges');
    var afterInstall = document.getElementById('hq-after-install');
    var oneshotEl = document.getElementById('hq-quote-oneshot');
    var monthlyEl = document.getElementById('hq-quote-monthly');
    var submitBtn = document.getElementById('hq-quote-submit');

    function qty(el) {
        var n = parseInt((el && el.value) || '0', 10);
        return isFinite(n) && n > 0 ? n : 0;
    }

    function eur(cents) {
        var v = (Math.max(0, cents) / 100).toFixed(2).replace('.', ',');
        return v + ' EUR';
    }

    function refresh() {
        var u = qty(addUsers);
        var a = qty(addAntennas);
        var b = qty(addBadges);
        var inst = addInstall && addInstall.checked ? 1 : 0;
        afterUsers.textContent = String(haveUsers + u);
        afterAntennas.textContent = String(haveAntennas + a);
        afterBadges.textContent = String(haveBadges + b);
        if (afterInstall) {
            afterInstall.textContent = inst ? (installCents > 0 ? eur(installCents) : 'In offerta') : '—';
        }
        var one = a * antennaCents + b * badgeCents + (inst ? installCents : 0);
        oneshotEl.textContent = (inst && installCents <= 0)
            ? (eur(one) + ' + intervento da definire')
            : eur(one);
        monthlyEl.textContent = eur(u * userMonthCents) + ' / mese';
        submitBtn.disabled = (u + a + b + inst) < 1;
    }

    [addUsers, addAntennas, addBadges, addInstall].forEach(function (el) {
        if (!el) return;
        el.addEventListener('input', refresh);
        el.addEventListener('change', refresh);
    });
    refresh();
})();
</script>
<?php
accLayoutEnd();
