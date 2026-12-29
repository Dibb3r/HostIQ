<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEnsureTenantSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'save');
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0) ?: null;
            $cid = hqSaveCompany($pdo, $_POST, $id);
            unset($_SESSION['hq_tenant_form_draft']);
            if (!$id) {
                // allinea settings brand se è l’unica / attiva
                accSetSetting($pdo, 'company_name', trim((string) ($_POST['name'] ?? '')));
            }
            if ($id) {
                accFlash('Azienda aggiornata.');
                accRedirect('platform/tenants.php');
            }
            accFlash(
                'Azienda creata. Prima cosa dopo il salvataggio: vai su Pagamenti e rinnovi e crea l’acquisto iniziale '
                . '(antenne + badge + utenti). È l’offerta che il cliente riceve via email e deve accettare.'
            );
            accRedirect('platform/tenants.php');
        }
        if ($action === 'switch') {
            $cid = (int) ($_POST['company_id'] ?? 0);
            if ($cid <= 0 || !hqCompanyById($pdo, $cid)) {
                throw new InvalidArgumentException('Tenant non valido.');
            }
            accEnterTenantConsole($cid);
            $name = (string) (hqCompanyById($pdo, $cid)['name'] ?? '');
            accFlash('Ambiente cliente aperto: ' . $name . '. Usa «Torna alla Platform» quando hai finito.');
            accRedirect('admin/console.php');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        if ($action === 'save') {
            $_SESSION['hq_tenant_form_draft'] = $_POST;
            $_SESSION['hq_tenant_form_error'] = $e->getMessage();
            $keepId = (int) ($_POST['id'] ?? 0);
            accRedirect($keepId > 0 ? ('platform/tenants.php?edit=' . $keepId) : 'platform/tenants.php?new=1');
        }
    }
    accRedirect('platform/tenants.php');
}

$allCompanies = hqCompanies($pdo);
$plans = hqBillingPlans($pdo, true);
$partners = hqPartners($pdo, true);

$filterQ = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
if (!in_array($filterStatus, ['', 'active', 'suspended', 'churned'], true)) {
    $filterStatus = '';
}
$filterBilling = trim((string) ($_GET['billing'] ?? ''));
if (!in_array($filterBilling, ['', 'trialing', 'ok', 'past_due', 'canceled'], true)) {
    $filterBilling = '';
}
$filterPartner = trim((string) ($_GET['partner'] ?? ''));
$companies = [];
foreach ($allCompanies as $c) {
    if ($filterStatus !== '' && (string) ($c['status'] ?? '') !== $filterStatus) {
        continue;
    }
    if ($filterBilling !== '' && (string) ($c['billing_status'] ?? '') !== $filterBilling) {
        continue;
    }
    if ($filterPartner === 'direct') {
        if ((int) ($c['partner_id'] ?? 0) > 0) {
            continue;
        }
    } elseif ($filterPartner !== '' && ctype_digit($filterPartner)) {
        if ((int) ($c['partner_id'] ?? 0) !== (int) $filterPartner) {
            continue;
        }
    }
    if ($filterQ !== '') {
        $hay = strtolower(
            (string) ($c['name'] ?? '') . ' ' . (string) ($c['slug'] ?? '') . ' ' .
            (string) ($c['vat_number'] ?? '') . ' ' . (string) ($c['legal_name'] ?? '') . ' ' .
            (string) ($c['billing_email'] ?? '')
        );
        if (!str_contains($hay, strtolower($filterQ))) {
            continue;
        }
    }
    $companies[] = $c;
}
$partnerFilterOptions = ['direct' => 'Vendita diretta Core-One'];
foreach ($partners as $pp) {
    $partnerFilterOptions[(string) (int) $pp['id']] = (string) $pp['firm_name'];
}

$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId > 0 ? hqCompanyById($pdo, $editId) : null;
$draft = null;
$formError = '';
if (!empty($_SESSION['hq_tenant_form_error'])) {
    $formError = trim((string) $_SESSION['hq_tenant_form_error']);
    unset($_SESSION['hq_tenant_form_error']);
}
if (!empty($_SESSION['hq_tenant_form_draft']) && is_array($_SESSION['hq_tenant_form_draft'])) {
    $draft = $_SESSION['hq_tenant_form_draft'];
    unset($_SESSION['hq_tenant_form_draft']);
    $draftId = (int) ($draft['id'] ?? 0);
    if ($draftId === $editId || ($editId <= 0 && $draftId <= 0 && isset($_GET['new']))) {
        $edit = array_merge($edit ?: ['id' => $draftId], $draft);
    }
}
$activeId = accWorkingCompanyId();
$defaultPlan = null;
if ($edit && (int) ($edit['plan_id'] ?? 0) > 0) {
    foreach ($plans as $p) {
        if ((int) $p['id'] === (int) $edit['plan_id']) {
            $defaultPlan = $p;
            break;
        }
    }
}
if (!$defaultPlan && $plans) {
    $defaultPlan = $plans[0];
}
$form = is_array($edit) ? $edit : [];
$defaultIncluded = max(1, (int) ($defaultPlan['included_users'] ?? 20));
$defaultPlanId = (int) ($form['plan_id'] ?? 0) ?: (int) ($defaultPlan['id'] ?? 0);
$defaultBilled = (int) ($form['billed_users'] ?? $defaultIncluded);
$defaultMax = (int) ($form['max_users'] ?? $defaultIncluded);
$isExisting = (int) ($form['id'] ?? 0) > 0;
$billingLabels = [
    'trialing' => 'trialing — in prova (non ancora a pagamento)',
    'ok' => 'ok — in regola / pagante',
    'past_due' => 'past_due — pagamento in ritardo',
    'canceled' => 'canceled — disdetto / chiuso',
];
$openForm = $isExisting || isset($_GET['new']) || $form !== [];

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Tenant HostIQ', 'platform/tenants.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Aziende</h2>
            <p>Ogni tenant è un cliente HostIQ (cloud o on-prem). I responsabili aziendali gestiscono sedi, sale e anagrafiche.</p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/index.php')); ?>">Dashboard platform</a>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('platform/tenants.php?new=1')); ?>">Nuovo</a>
        </div>
    </header>
    <?php
    hqRenderLiveFilterForm('tenants-filter-form', 'platform/tenants.php', [
        ['name' => 'q', 'label' => 'Cerca', 'value' => $filterQ, 'placeholder' => 'Nome, slug, P.IVA, email…'],
        ['name' => 'status', 'label' => 'Stato', 'value' => $filterStatus, 'empty' => 'Tutti gli stati', 'options' => [
            'active' => 'active', 'suspended' => 'suspended', 'churned' => 'churned',
        ]],
        ['name' => 'billing', 'label' => 'Billing', 'value' => $filterBilling, 'empty' => 'Tutti i billing', 'options' => [
            'trialing' => 'trialing', 'ok' => 'ok', 'past_due' => 'past_due', 'canceled' => 'canceled',
        ]],
        ['name' => 'partner', 'label' => 'Canale', 'value' => $filterPartner, 'empty' => 'Tutti i canali', 'options' => $partnerFilterOptions],
    ]);
    ?>
    <p class="hq-muted" style="margin:0 0 12px"><?php echo count($companies); ?> aziende in elenco<?php echo count($allCompanies) !== count($companies) ? ' (filtrate su ' . count($allCompanies) . ')' : ''; ?></p>
    <?php if (!$companies): ?>
        <p class="note">Nessuna azienda con questi filtri.</p>
    <?php else: ?>
    <div class="hq-table-wrap">
        <table class="hq-table">
            <thead><tr><th>Nome</th><th>Canale</th><th>Piano</th><th>Modo</th><th>Stato</th><th>Billing</th><th>Fiscale</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($companies as $c):
                $fiscal = hqCompanyFiscalParty($c);
                $pRow = hqPartnerForCompany($pdo, $c);
                ?>
                <tr>
                    <td>
                        <strong><?php echo e((string) $c['name']); ?></strong>
                        <div class="hq-muted"><?php echo e((string) $c['slug']); ?><?php echo (int) $c['id'] === $activeId ? ' · attiva in sessione' : ''; ?></div>
                    </td>
                    <td><?php echo $pRow ? e((string) $pRow['firm_name']) : 'Diretto'; ?></td>
                    <td><?php echo e(hqBillingCompanyPlanLabel($pdo, $c)); ?></td>
                    <td>
                        <?php echo e($fiscal['deployment_mode'] === 'onprem' ? 'on-prem' : 'cloud'); ?>
                        <?php if (($fiscal['deployment_mode'] ?? '') === 'onprem' && trim((string) ($c['onprem_base_url'] ?? '')) !== ''): ?>
                            <div class="hq-muted"><?php echo e((string) $c['onprem_base_url']); ?></div>
                        <?php elseif (($fiscal['deployment_mode'] ?? '') === 'onprem'): ?>
                            <div class="hq-muted">URL mancante</div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e((string) $c['status']); ?></td>
                    <td><?php echo e((string) $c['billing_status']); ?></td>
                    <td><?php echo $fiscal['complete'] ? e($fiscal['vat_number']) : 'incompleta'; ?></td>
                    <td class="btn-row">
                        <a class="btn" href="<?php echo e(accAppUrl('platform/tenants.php?edit=' . (int) $c['id'])); ?>">Modifica</a>
                        <a class="btn" href="<?php echo e(accAppUrl('legal/index.php?company_id=' . (int) $c['id'])); ?>">Anteprima legale</a>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                            <input type="hidden" name="action" value="switch">
                            <input type="hidden" name="company_id" value="<?php echo (int) $c['id']; ?>">
                            <button class="btn btn-primary" type="submit">Apri ambiente cliente</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="tenant-form" hidden data-hq-dialog<?php echo $openForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="tenant-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="tenant-form-title"><?php echo $isExisting ? 'Modifica azienda' : 'Nuova azienda'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post" id="tenant-save-form" action="<?php echo e(accAppUrl('platform/tenants.php')); ?>">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo e((string) ($form['id'] ?? 0)); ?>">
                <?php if ($formError !== ''): ?>
                    <p class="banner is-err" role="alert"><?php echo e($formError); ?></p>
                <?php endif; ?>
                <p class="hq-muted hq-form-intro">Utenti fatturati e max utenti partono dal piano. Slug: solo a-z, 0-9 e trattino (underscore convertito da solo). Billing: trialing = prova, ok = in regola, past_due = ritardo, canceled = disdetto.</p>
                <div class="hq-form-grid">
                    <label>Nome<?php echo hqFieldHelp('Nome commerciale del tenant / cliente.'); ?>
                        <input name="name" required maxlength="160" value="<?php echo e((string) ($form['name'] ?? '')); ?>" placeholder="Es. Demo SpA">
                    </label>
                    <label>Slug<?php echo hqFieldHelp('Identificativo URL-safe: solo a-z, 0-9 e trattino. Underscore convertito automaticamente.'); ?>
                        <input name="slug" id="tenant-slug" maxlength="64" value="<?php echo e((string) ($form['slug'] ?? '')); ?>"
                               placeholder="test-email" spellcheck="false" autocomplete="off"
                               pattern="[a-z0-9\-]*" title="Solo a-z, 0-9 e trattino (-).">
                    </label>
                    <label>Piano listino<?php echo hqFieldHelp('Piano commerciale: determina utenti inclusi e canone di listino.'); ?>
                        <select name="plan_id" id="tenant-plan-id">
                            <option value="0" data-included="0" data-user-cents="0" data-badge-cents="0" data-badge-extra="0" data-sort="0" data-name="">— legacy —</option>
                            <?php foreach ($plans as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>"
                                        data-included="<?php echo (int) $p['included_users']; ?>"
                                        data-user-cents="<?php echo (int) $p['user_month_cents']; ?>"
                                        data-badge-cents="<?php echo (int) $p['badge_cents']; ?>"
                                        data-badge-extra="<?php echo (int) $p['badge_extra_min']; ?>"
                                        data-sort="<?php echo (int) $p['sort_order']; ?>"
                                        data-name="<?php echo e((string) $p['name']); ?>"
                                    <?php echo $defaultPlanId === (int) $p['id'] ? 'selected' : ''; ?>>
                                    <?php echo e((string) $p['name']); ?> (<?php echo (int) $p['included_users']; ?> ut. · <?php echo e(hqBillingFormatEur((int) $p['user_month_cents'])); ?>/mese)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <input type="hidden" name="plan" value="<?php echo e((string) ($form['plan'] ?? 'trial')); ?>">
                    <label>Utenti fatturati<?php echo hqFieldHelp('Posti nel canone mensile. Si allinea al max utenti: chi attiva 25 posti ne paga 25.'); ?>
                        <input name="billed_users" id="tenant-billed-users" type="number" min="1" max="100000"
                               value="<?php echo e((string) max($defaultBilled, $defaultMax)); ?>"
                               title="Canone mensile = posti attivati">
                    </label>
                    <label>Max utenti<?php echo hqFieldHelp('Limite account nel tenant. Coincide con gli utenti fatturati (posti attivati).'); ?>
                        <input name="max_users" id="tenant-max-users" type="number" min="1" max="500"
                               value="<?php echo e((string) max($defaultBilled, $defaultMax)); ?>"
                               title="Limite account = utenti fatturati">
                    </label>
                    <p class="banner is-warn" id="tenant-plan-upsell-warn" hidden role="status" style="grid-column:1/-1;margin:0"></p>
                    <label>Modalità<?php echo hqFieldHelp('Cloud SaaS oppure installazione on-premises presso il cliente.'); ?>
                        <select name="deployment_mode" id="tenant-deployment-mode">
                            <?php foreach (['cloud' => 'Cloud (SaaS)', 'onprem' => 'On-premises'] as $dm => $dl): ?>
                                <option value="<?php echo e($dm); ?>" <?php echo (($form['deployment_mode'] ?? 'cloud') === $dm) ? 'selected' : ''; ?>><?php echo e($dl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="hq-onprem-box" id="tenant-onprem-box" <?php echo (($form['deployment_mode'] ?? 'cloud') === 'onprem') ? '' : 'hidden'; ?>>
                        <label>URL HTTPS del server cliente<?php echo hqFieldHelp('Dominio pubblico dell’installazione on-prem. Le mail di accesso e i pass useranno questo indirizzo, non la piattaforma SaaS.'); ?>
                            <input name="onprem_base_url" id="tenant-onprem-url" type="url" maxlength="255" inputmode="url"
                                   value="<?php echo e((string) ($form['onprem_base_url'] ?? '')); ?>"
                                   placeholder="https://hostiq.cliente.example"
                                   autocomplete="off" spellcheck="false"
                                   <?php echo (($form['deployment_mode'] ?? 'cloud') === 'onprem') ? 'required' : ''; ?>>
                        </label>
                        <p class="hq-muted">Gli utenti operativi si creano sul server del cliente, non su questa piattaforma.
                            Procedura: <a href="<?php echo e(accAppUrl('platform/onprem.php')); ?>">guida installazione on-premises</a>.
                        </p>
                    </div>
                    <label>Stato<?php echo hqFieldHelp('active = operativo; suspended = sospeso; churned = cessato.'); ?>
                        <select name="status">
                            <?php foreach (['active','suspended','churned'] as $s): ?>
                                <option value="<?php echo $s; ?>" <?php echo (($form['status'] ?? 'active') === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Billing<?php echo hqFieldHelp('trialing = prova; ok = in regola; past_due = ritardo; canceled = disdetto.'); ?>
                        <select name="billing_status" title="<?php echo e(implode(' · ', $billingLabels)); ?>">
                            <?php foreach (array_keys($billingLabels) as $b): ?>
                                <option value="<?php echo e($b); ?>" <?php echo (($form['billing_status'] ?? 'trialing') === $b) ? 'selected' : ''; ?>><?php echo e($b); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Email billing<?php echo hqFieldHelp('Indirizzo per fatture e comunicazioni di pagamento (opzionale).'); ?>
                        <input name="billing_email" type="email" maxlength="190" value="<?php echo e((string) ($form['billing_email'] ?? '')); ?>" placeholder="Opzionale">
                    </label>
                    <label>Partner di canale<?php echo hqFieldHelp('Partner che ha portato il cliente, oppure vendita diretta Core-One.'); ?>
                        <select name="partner_id">
                            <option value="0">— Vendita diretta Core-One —</option>
                            <?php foreach ($partners as $pp): ?>
                                <option value="<?php echo (int) $pp['id']; ?>" <?php echo (int) ($form['partner_id'] ?? 0) === (int) $pp['id'] ? 'selected' : ''; ?>>
                                    <?php echo e((string) $pp['firm_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <fieldset class="hq-fiscal">
                    <legend>Anagrafica fiscale / legale</legend>
                    <p class="hq-muted">Per fatturazione e (in seguito) documenti ToS/DPA intestati al cliente. Campi obbligatori solo in sede di fattura/contratto, non alla sola creazione trial.</p>
                    <div class="hq-form-grid">
                        <label>Ragione sociale<?php echo hqFieldHelp('Denominazione legale per fatture e contratti. Se vuoto usa il nome commerciale.'); ?>
                            <input name="legal_name" maxlength="190" value="<?php echo e((string) ($form['legal_name'] ?? '')); ?>" placeholder="Se vuoto usa il nome commerciale">
                        </label>
                        <label>P.IVA<?php echo hqFieldHelp('Partita IVA del cliente (opzionale in trial).'); ?>
                            <input name="vat_number" maxlength="32" value="<?php echo e((string) ($form['vat_number'] ?? '')); ?>" placeholder="Opzionale" spellcheck="false" autocomplete="off">
                        </label>
                        <label>Codice fiscale<?php echo hqFieldHelp('Codice fiscale (se diverso dalla P.IVA).'); ?>
                            <input name="tax_code" maxlength="32" value="<?php echo e((string) ($form['tax_code'] ?? '')); ?>" placeholder="Opzionale" spellcheck="false" autocomplete="off">
                        </label>
                        <label>Sede legale<?php echo hqFieldHelp('Indirizzo della sede legale (via e numero).'); ?>
                            <input name="legal_address" maxlength="255" value="<?php echo e((string) ($form['legal_address'] ?? '')); ?>" placeholder="Via e numero">
                        </label>
                        <label>Città<?php echo hqFieldHelp('Città della sede legale.'); ?>
                            <input name="legal_city" maxlength="120" value="<?php echo e((string) ($form['legal_city'] ?? '')); ?>" placeholder="Opzionale">
                        </label>
                        <label>CAP<?php echo hqFieldHelp('CAP della sede legale.'); ?>
                            <input name="legal_postal" maxlength="16" value="<?php echo e((string) ($form['legal_postal'] ?? '')); ?>" placeholder="Opzionale">
                        </label>
                        <label>Paese (ISO)<?php echo hqFieldHelp('Codice paese ISO a 2 lettere (es. IT).'); ?>
                            <input name="legal_country" maxlength="2" value="<?php echo e((string) ($form['legal_country'] ?? 'IT')); ?>" placeholder="IT" spellcheck="false">
                        </label>
                        <label>PEC<?php echo hqFieldHelp('Posta elettronica certificata per comunicazioni ufficiali.'); ?>
                            <input name="pec_email" type="email" maxlength="190" value="<?php echo e((string) ($form['pec_email'] ?? '')); ?>" placeholder="Opzionale">
                        </label>
                        <label>Codice SDI<?php echo hqFieldHelp('Codice destinatario fatturazione elettronica (7 caratteri).'); ?>
                            <input name="sdi_code" maxlength="7" value="<?php echo e((string) ($form['sdi_code'] ?? '')); ?>" placeholder="Opzionale" spellcheck="false" autocomplete="off">
                        </label>
                    </div>
                </fieldset>
                <label>Note interne<?php echo hqFieldHelp('Note operative visibili solo al team platform.'); ?>
                    <textarea name="notes" rows="2"><?php echo e((string) ($form['notes'] ?? '')); ?></textarea>
                </label>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $isExisting ? 'Salva' : 'Crea tenant'; ?></button>
                    <?php if ($isExisting): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
  var plan = document.getElementById('tenant-plan-id');
  var billed = document.getElementById('tenant-billed-users');
  var maxUsers = document.getElementById('tenant-max-users');
  var slug = document.getElementById('tenant-slug');
  var form = document.getElementById('tenant-save-form');
  var deploy = document.getElementById('tenant-deployment-mode');
  var onpremBox = document.getElementById('tenant-onprem-box');
  var onpremUrl = document.getElementById('tenant-onprem-url');

  function syncOnpremFields() {
    var on = deploy && deploy.value === 'onprem';
    if (onpremBox) {
      onpremBox.hidden = !on;
    }
    if (onpremUrl) {
      onpremUrl.required = !!on;
      if (!on) {
        onpremUrl.setCustomValidity('');
      }
    }
  }
  if (deploy) {
    deploy.addEventListener('change', syncOnpremFields);
    syncOnpremFields();
  }

  function normalizeSlug(v, trimEnds) {
    var out = String(v || '')
      .toLowerCase()
      .replace(/_/g, '-')
      .replace(/[^a-z0-9\-]+/g, '-')
      .replace(/-{2,}/g, '-');
    if (trimEnds) {
      out = out.replace(/^-+|-+$/g, '');
    }
    return out;
  }
  if (slug) {
    slug.addEventListener('input', function () {
      var start = slug.selectionStart;
      // Non togliere il "-" finale mentre digiti (es. test- → email)
      var next = normalizeSlug(slug.value, false);
      if (next !== slug.value) {
        slug.value = next;
        if (typeof start === 'number') {
          slug.setSelectionRange(Math.min(start, next.length), Math.min(start, next.length));
        }
      }
      slug.setCustomValidity('');
    });
    slug.addEventListener('blur', function () {
      slug.value = normalizeSlug(slug.value, true);
      slug.setCustomValidity('');
    });
  }
  if (form) {
    form.addEventListener('submit', function (ev) {
      if (slug) {
        slug.value = normalizeSlug(slug.value, true);
        if (slug.value && !/^[a-z0-9\-]+$/.test(slug.value)) {
          slug.setCustomValidity('Slug non valido: solo a-z, 0-9 e trattino (-).');
          slug.reportValidity();
          ev.preventDefault();
          return;
        }
        slug.setCustomValidity('');
      }
      if (ev.defaultPrevented) {
        return;
      }
      var submitBtn = form.querySelector('button[type=submit]');
      if (submitBtn) {
        submitBtn.disabled = true;
      }
    });
  }

  if (!plan || !billed || !maxUsers) return;
  var warn = document.getElementById('tenant-plan-upsell-warn');
  var lastIncluded = parseInt((plan.options[plan.selectedIndex] && plan.options[plan.selectedIndex].getAttribute('data-included')) || '0', 10) || 0;

  function planMeta(opt) {
    if (!opt) return null;
    var id = parseInt(opt.value, 10) || 0;
    if (id <= 0) return null;
    return {
      id: id,
      name: opt.getAttribute('data-name') || opt.textContent || '',
      included: parseInt(opt.getAttribute('data-included') || '0', 10) || 0,
      userCents: parseInt(opt.getAttribute('data-user-cents') || '0', 10) || 0,
      badgeCents: parseInt(opt.getAttribute('data-badge-cents') || '0', 10) || 0,
      badgeExtra: parseInt(opt.getAttribute('data-badge-extra') || '0', 10) || 0,
      sort: parseInt(opt.getAttribute('data-sort') || '0', 10) || 0
    };
  }

  function formatEur(cents) {
    var n = (Math.max(0, cents) / 100);
    return n.toFixed(2).replace('.', ',') + ' EUR';
  }

  function nextPlan(current) {
    if (!current) return null;
    var best = null;
    for (var i = 0; i < plan.options.length; i++) {
      var m = planMeta(plan.options[i]);
      if (!m || m.id === current.id) continue;
      var after =
        m.sort > current.sort ||
        (m.sort === current.sort && m.included > current.included) ||
        (m.sort === current.sort && m.included === current.included && m.id > current.id);
      if (!after) continue;
      if (!best) {
        best = m;
        continue;
      }
      var better =
        m.sort < best.sort ||
        (m.sort === best.sort && m.included < best.included) ||
        (m.sort === best.sort && m.included === best.included && m.id < best.id);
      if (better) best = m;
    }
    return best;
  }

  function syncSeats(from) {
    var billedVal = parseInt(billed.value, 10) || 0;
    var maxVal = parseInt(maxUsers.value, 10) || 0;
    var seats = Math.max(1, billedVal, maxVal);
    if (from === 'billed' && billedVal > 0) {
      seats = Math.max(1, billedVal);
    } else if (from === 'max' && maxVal > 0) {
      seats = Math.max(1, maxVal);
    }
    billed.value = String(seats);
    maxUsers.value = String(seats);
    return seats;
  }

  function updateUpsellWarn() {
    if (!warn) return;
    var cur = planMeta(plan.options[plan.selectedIndex]);
    var users = Math.max(parseInt(billed.value, 10) || 0, parseInt(maxUsers.value, 10) || 0);
    if (!cur || users <= 0 || users <= cur.included) {
      warn.hidden = true;
      warn.textContent = '';
      return;
    }
    var nxt = nextPlan(cur);
    if (!nxt) {
      warn.hidden = true;
      warn.textContent = '';
      return;
    }
    var monthlyCur = users * cur.userCents;
    var monthlyNext = users * nxt.userCents;
    var badgesCur = users + cur.badgeExtra;
    var badgesNext = users + nxt.badgeExtra;
    var badgesCostCur = badgesCur * cur.badgeCents;
    var badgesCostNext = badgesNext * nxt.badgeCents;
    var worseUsers = monthlyCur > monthlyNext;
    var worseBadges = badgesCostCur > badgesCostNext;
    if (!worseUsers && !worseBadges) {
      warn.hidden = true;
      warn.textContent = '';
      return;
    }
    var parts = [];
    parts.push(
      'Con ' + users + ' utenti su «' + cur.name + '» (oltre i ' + cur.included +
      ' del listino) il cliente paga più che sul piano successivo «' + nxt.name + '».'
    );
    if (worseUsers) {
      parts.push(
        'Canone mensile stimato: ' + formatEur(monthlyCur) + ' vs ' + formatEur(monthlyNext) +
        ' (−' + formatEur(monthlyCur - monthlyNext) + '/mese).'
      );
    }
    if (worseBadges) {
      parts.push(
        'Badge minimi stimati (utenti + extra): ' + formatEur(badgesCostCur) + ' vs ' + formatEur(badgesCostNext) +
        ' (−' + formatEur(badgesCostCur - badgesCostNext) + ' una tantum).'
      );
    }
    parts.push('Valuta di passare al piano successivo: non viene cambiato in automatico.');
    warn.textContent = parts.join(' ');
    warn.hidden = false;
  }

  function syncFromPlan(force) {
    var opt = plan.options[plan.selectedIndex];
    var included = parseInt((opt && opt.getAttribute('data-included')) || '0', 10) || 0;
    if (included <= 0) {
      syncSeats();
      updateUpsellWarn();
      return;
    }
    var billedVal = parseInt(billed.value, 10) || 0;
    var maxVal = parseInt(maxUsers.value, 10) || 0;
    if (force || billedVal === lastIncluded || billedVal <= 0 || maxVal === lastIncluded || maxVal <= 0) {
      billed.value = String(included);
      maxUsers.value = String(included);
    } else {
      syncSeats();
    }
    lastIncluded = included;
    updateUpsellWarn();
  }
  plan.addEventListener('change', function () { syncFromPlan(false); });
  billed.addEventListener('change', function () { syncSeats('billed'); updateUpsellWarn(); });
  maxUsers.addEventListener('change', function () { syncSeats('max'); updateUpsellWarn(); });
  billed.addEventListener('input', updateUpsellWarn);
  maxUsers.addEventListener('input', updateUpsellWarn);
  <?php if (!$isExisting): ?>
  syncFromPlan(true);
  <?php else: ?>
  syncSeats();
  updateUpsellWarn();
  <?php endif; ?>
})();
</script>
<?php accLayoutEnd(); ?>
