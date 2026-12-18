<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqPartnersEnsureSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'save');
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $result = hqPartnerSave($pdo, $_POST, $id);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Salvataggio fallito.'));
            }
            $pid = (int) ($result['id'] ?? 0);
            $loginUserName = trim((string) ($_POST['login_username'] ?? ''));
            $loginFullName = trim((string) ($_POST['login_full_name'] ?? ''));
            $loginEmail = trim((string) ($_POST['login_email'] ?? ''));
            $loginPassword = (string) ($_POST['login_password'] ?? '');
            $wantsLogin = $loginUserName !== '' || $loginFullName !== '' || $loginEmail !== '' || $loginPassword !== '';
            if ($wantsLogin) {
                $userRes = hqPartnerEnsureUser(
                    $pdo,
                    $pid,
                    $loginUserName,
                    $loginFullName,
                    $loginEmail,
                    $loginPassword
                );
                if (empty($userRes['ok'])) {
                    $_SESSION['hq_partner_form_draft'] = $_POST;
                    $_SESSION['hq_partner_form_draft']['id'] = $pid;
                    $_SESSION['hq_partner_form_error'] = 'Partner salvato, ma utente login: '
                        . (string) ($userRes['error'] ?? 'errore');
                    accRedirect('platform/partners.php?edit=' . $pid);
                }
            }
            unset($_SESSION['hq_partner_form_draft'], $_SESSION['hq_partner_form_error']);
            accFlash($id > 0 ? 'Partner aggiornato.' : 'Partner creato.');
            // Chiudi il popup: niente ?edit= / ?new= dopo un salvataggio ok.
            accRedirect('platform/partners.php');
        }
        if ($action === 'assign_company') {
            $pid = (int) ($_POST['partner_id'] ?? 0);
            $cid = (int) ($_POST['company_id'] ?? 0);
            $result = hqPartnerSetCompany($pdo, $cid, $pid);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Collegamento non riuscito.'));
            }
            $name = (string) (hqCompanyById($pdo, $cid)['name'] ?? '');
            accFlash('Cliente collegato al partner: ' . $name . '.');
            accRedirect('platform/partners.php?id=' . $pid . '#clienti');
        }
        if ($action === 'unassign_company') {
            $pid = (int) ($_POST['partner_id'] ?? 0);
            $cid = (int) ($_POST['company_id'] ?? 0);
            if ($pid <= 0 || !hqPartnerOwnsCompany($pdo, $pid, $cid)) {
                throw new InvalidArgumentException('Cliente non appartenente a questo partner.');
            }
            $result = hqPartnerSetCompany($pdo, $cid, 0);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Scollegamento non riuscito.'));
            }
            accFlash('Cliente scollegato (ora vendita diretta Core-One).');
            accRedirect('platform/partners.php?id=' . $pid . '#clienti');
        }
        if ($action === 'anonymize') {
            $pid = (int) ($_POST['partner_id'] ?? 0);
            $result = hqPartnerAnonymize($pdo, $pid);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Anonimizzazione non riuscita.'));
            }
            if (function_exists('accAudit')) {
                accAudit($pdo, 'partner.anonymize', 'partner', $pid, [
                    'users_disabled' => (int) ($result['users_disabled'] ?? 0),
                ]);
            }
            accFlash('Partner anonimizzato e disattivato. I clienti restano collegati allo storico canale.');
            accRedirect('platform/partners.php');
        }
        if ($action === 'delete') {
            $pid = (int) ($_POST['partner_id'] ?? 0);
            $force = !empty($_POST['force_unassign']);
            $result = hqPartnerDelete($pdo, $pid, $force);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Eliminazione non riuscita.'));
            }
            if (function_exists('accAudit')) {
                accAudit($pdo, 'partner.delete', 'partner', $pid, [
                    'unassigned' => (int) ($result['unassigned'] ?? 0),
                ]);
            }
            $msg = 'Partner eliminato.';
            if ((int) ($result['unassigned'] ?? 0) > 0) {
                $msg .= ' ' . (int) $result['unassigned'] . ' cliente/i tornati a vendita diretta.';
            }
            accFlash($msg);
            accRedirect('platform/partners.php');
        }
    } catch (Throwable $e) {
        if ($action === 'save') {
            $_SESSION['hq_partner_form_draft'] = $_POST;
            $_SESSION['hq_partner_form_error'] = $e->getMessage();
            $keepId = (int) ($_POST['id'] ?? 0);
            accRedirect($keepId > 0
                ? ('platform/partners.php?edit=' . $keepId)
                : 'platform/partners.php?new=1');
        }
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('platform/partners.php');
}

$allPartners = hqPartners($pdo);
$filterQ = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
if (!in_array($filterStatus, ['', 'active', 'inactive'], true)) {
    $filterStatus = '';
}
$partners = [];
foreach ($allPartners as $p) {
    if ($filterStatus !== '' && (string) ($p['status'] ?? '') !== $filterStatus) {
        continue;
    }
    if ($filterQ !== '') {
        $hay = strtolower(
            (string) ($p['firm_name'] ?? '') . ' ' . (string) ($p['legal_name'] ?? '') . ' ' .
            (string) ($p['vat_number'] ?? '') . ' ' . (string) ($p['referral_code'] ?? '')
        );
        if (!str_contains($hay, strtolower($filterQ))) {
            continue;
        }
    }
    $partners[] = $p;
}
$editId = (int) ($_GET['edit'] ?? 0);
$viewId = (int) ($_GET['id'] ?? 0);
$wantNew = isset($_GET['new']);
$wantEditForm = $editId > 0;
$partnerIdView = $editId > 0 ? $editId : $viewId;
$edit = $partnerIdView > 0 ? hqPartnerById($pdo, $partnerIdView) : null;
$formError = '';
if (!empty($_SESSION['hq_partner_form_error']) && is_string($_SESSION['hq_partner_form_error'])) {
    $formError = trim((string) $_SESSION['hq_partner_form_error']);
    unset($_SESSION['hq_partner_form_error']);
}
$draft = null;
if (!empty($_SESSION['hq_partner_form_draft']) && is_array($_SESSION['hq_partner_form_draft'])) {
    $draft = $_SESSION['hq_partner_form_draft'];
    unset($_SESSION['hq_partner_form_draft']);
    $draftId = (int) ($draft['id'] ?? 0);
    if ($draftId === $partnerIdView || ($partnerIdView <= 0 && $draftId <= 0 && $wantNew) || $formError !== '') {
        $edit = array_merge($edit ?: ['id' => $draftId], $draft);
        if ($draftId > 0) {
            $editId = $draftId;
            $partnerIdView = $draftId;
            $wantEditForm = true;
            $wantNew = false;
        } elseif ($wantNew || $formError !== '') {
            $wantEditForm = true;
        }
    }
}
$loginUser = null;
$editCompanies = [];
$unassignedCompanies = [];
if ($edit && (int) ($edit['id'] ?? 0) > 0) {
    $st = $pdo->prepare("SELECT id, username, full_name, email FROM users WHERE partner_id = ? AND role = 'partner' LIMIT 1");
    $st->execute([(int) $edit['id']]);
    $loginUser = $st->fetch() ?: null;
    $editCompanies = hqPartnerCompanies($pdo, (int) $edit['id']);
    $unassignedCompanies = hqCompaniesWithoutPartner($pdo);
}
if (is_array($draft)) {
    $loginUser = [
        'username' => (string) ($draft['login_username'] ?? ($loginUser['username'] ?? '')),
        'full_name' => (string) ($draft['login_full_name'] ?? ($loginUser['full_name'] ?? '')),
        'email' => (string) ($draft['login_email'] ?? ($loginUser['email'] ?? '')),
    ];
}
$openPartnerForm = $wantEditForm || $wantNew || $formError !== '';
$loginPasswordNeeded = is_array($draft) && trim((string) ($draft['login_password'] ?? '')) !== '';

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Vendite indirette', 'platform/partners.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Partner</h2>
            <p>
                Rivenditori che gestiscono i propri clienti HostIQ. Tu fatturi al partner (listino canale);
                il partner fattura i suoi clienti. Nelle informative appare il partner, con Core-One come sub-responsabile.
            </p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/index.php')); ?>">Dashboard</a>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('platform/partners.php?new=1')); ?>">Nuovo</a>
        </div>
    </header>
    <?php
    hqRenderLiveFilterForm('partners-filter-form', 'platform/partners.php', [
        ['name' => 'q', 'label' => 'Cerca', 'value' => $filterQ, 'placeholder' => 'Nome, P.IVA, codice…'],
        ['name' => 'status', 'label' => 'Stato', 'value' => $filterStatus, 'empty' => 'Tutti gli stati', 'options' => [
            'active' => 'active',
            'inactive' => 'inactive',
        ]],
    ]);
    ?>
    <p class="hq-muted" style="margin:0 0 12px"><?php echo count($partners); ?> partner in elenco</p>
    <?php if (!$partners): ?>
        <p class="note"><?php echo $allPartners ? 'Nessun partner con questi filtri.' : 'Nessun partner ancora.'; ?></p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr><th>Partner</th><th>Tipo</th><th>P.IVA</th><th>Codice</th><th>Core-One %</th><th>Markup %</th><th>Clienti</th><th>Stato</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($partners as $p):
                    $n = count(hqPartnerCompanies($pdo, (int) $p['id']));
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $p['firm_name']); ?></strong>
                            <div class="hq-muted"><?php echo e((string) ($p['legal_name'] ?: '—')); ?></div>
                        </td>
                        <td><?php echo (($p['kind'] ?? '') === 'office_rent') ? 'Office Rent' : 'Rivenditore'; ?></td>
                        <td><?php echo e((string) ($p['vat_number'] ?: '—')); ?></td>
                        <td><code><?php echo e((string) $p['referral_code']); ?></code></td>
                        <td><?php echo e(number_format((float) $p['commission_rate'], 2, ',', '.')); ?></td>
                        <td><?php echo e(number_format((float) ($p['reseller_markup_rate'] ?? 0), 1, ',', '.')); ?>/<?php echo e(number_format((float) ($p['reseller_markup_cap'] ?? 30), 0, ',', '.')); ?></td>
                        <td><?php echo (int) $n; ?></td>
                        <td><?php echo e((string) $p['status']); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('platform/partners.php?edit=' . (int) $p['id'])); ?>">Modifica</a>
                            <?php if (($p['status'] ?? '') !== 'inactive' || !str_starts_with((string) ($p['firm_name'] ?? ''), 'Anonimizzato')): ?>
                                <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Anonimizzare il partner «<?php echo e((string) $p['firm_name']); ?>»? Rimuove P.IVA/email/IBAN, disattiva il login; i clienti restano collegati.');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="anonymize">
                                    <input type="hidden" name="partner_id" value="<?php echo (int) $p['id']; ?>">
                                    <button class="btn" type="submit">Anonimizza</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Eliminare definitivamente il partner «<?php echo e((string) $p['firm_name']); ?>»? Se ha clienti, verranno scollegati (vendita diretta).');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="partner_id" value="<?php echo (int) $p['id']; ?>">
                                <input type="hidden" name="force_unassign" value="1">
                                <button class="btn btn-danger" type="submit">Elimina</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="partner-form" hidden data-hq-dialog<?php echo $openPartnerForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="partner-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="partner-form-title"><?php echo ((int) ($edit['id'] ?? 0) > 0) ? 'Modifica partner' : 'Nuovo partner di canale'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <?php if ($formError !== ''): ?>
                <p class="banner is-err" role="alert" style="margin-top:0"><?php echo e($formError); ?></p>
            <?php endif; ?>
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) ($edit['id'] ?? 0); ?>">
                <div class="hq-form-grid">
                    <label>Nome commerciale / studio<?php echo hqFieldHelp('Nome con cui il partner appare in elenco e in canale.'); ?>
                        <input name="firm_name" required maxlength="160" value="<?php echo e((string) ($edit['firm_name'] ?? '')); ?>">
                    </label>
                    <label>Ragione sociale (legale)<?php echo hqFieldHelp('Denominazione legale. Se vuota = nome commerciale.'); ?>
                        <input name="legal_name" maxlength="190" value="<?php echo e((string) ($edit['legal_name'] ?? '')); ?>" placeholder="Se vuoto = nome commerciale">
                    </label>
                    <label>Brand in informative<?php echo hqFieldHelp('Testo brand usato nelle informative privacy / documenti canale / totem Office Rent.'); ?>
                        <input name="brand_label" maxlength="120" value="<?php echo e((string) ($edit['brand_label'] ?? '')); ?>" placeholder="Es. Studio Rossi Hosting">
                    </label>
                    <label>Tipo canale<?php echo hqFieldHelp('reseller = rivenditore HostIQ; office_rent = landlord che affitta spazi agli affittuari.'); ?>
                        <select name="kind">
                            <option value="reseller" <?php echo (($edit['kind'] ?? 'reseller') !== 'office_rent') ? 'selected' : ''; ?>>Rivenditore</option>
                            <option value="office_rent" <?php echo (($edit['kind'] ?? '') === 'office_rent') ? 'selected' : ''; ?>>Office Rent (landlord)</option>
                        </select>
                    </label>
                    <label>Codice partner<?php echo hqFieldHelp('Codice referral univoco. Vuoto = generato automaticamente.'); ?>
                        <input name="referral_code" maxlength="32" value="<?php echo e((string) ($edit['referral_code'] ?? '')); ?>" spellcheck="false" placeholder="auto">
                    </label>
                    <label>P.IVA<?php echo hqFieldHelp('Partita IVA del partner.'); ?>
                        <input name="vat_number" maxlength="32" value="<?php echo e((string) ($edit['vat_number'] ?? '')); ?>" spellcheck="false">
                    </label>
                    <label>Codice fiscale<?php echo hqFieldHelp('Codice fiscale del partner.'); ?>
                        <input name="tax_code" maxlength="32" value="<?php echo e((string) ($edit['tax_code'] ?? '')); ?>" spellcheck="false">
                    </label>
                    <label>Sede legale<?php echo hqFieldHelp('Indirizzo della sede legale.'); ?>
                        <input name="legal_address" maxlength="255" value="<?php echo e((string) ($edit['legal_address'] ?? '')); ?>">
                    </label>
                    <label>Città<?php echo hqFieldHelp('Città della sede legale.'); ?>
                        <input name="legal_city" maxlength="120" value="<?php echo e((string) ($edit['legal_city'] ?? '')); ?>">
                    </label>
                    <label>CAP<?php echo hqFieldHelp('CAP della sede legale.'); ?>
                        <input name="legal_postal" maxlength="16" value="<?php echo e((string) ($edit['legal_postal'] ?? '')); ?>">
                    </label>
                    <label>Paese<?php echo hqFieldHelp('Codice paese ISO a 2 lettere (es. IT).'); ?>
                        <input name="legal_country" maxlength="2" value="<?php echo e((string) ($edit['legal_country'] ?? 'IT')); ?>">
                    </label>
                    <label>Email fatturazione<?php echo hqFieldHelp('Email per fatture e comunicazioni commerciali.'); ?>
                        <input name="invoice_email" type="email" maxlength="190" value="<?php echo e((string) ($edit['invoice_email'] ?? '')); ?>">
                    </label>
                    <label>Email privacy<?php echo hqFieldHelp('Contatto privacy / DPO del partner.'); ?>
                        <input name="privacy_email" type="email" maxlength="190" value="<?php echo e((string) ($edit['privacy_email'] ?? '')); ?>">
                    </label>
                    <label>PEC<?php echo hqFieldHelp('Posta elettronica certificata del partner.'); ?>
                        <input name="pec_email" type="email" maxlength="190" value="<?php echo e((string) ($edit['pec_email'] ?? '')); ?>">
                    </label>
                    <label>Telefono<?php echo hqFieldHelp('Telefono di contatto commerciale.'); ?>
                        <input name="phone" maxlength="64" value="<?php echo e((string) ($edit['phone'] ?? '')); ?>">
                    </label>
                    <label>IBAN<?php echo hqFieldHelp('IBAN per eventuali liquidazioni / bonifici.'); ?>
                        <input name="iban" maxlength="64" value="<?php echo e((string) ($edit['iban'] ?? '')); ?>" spellcheck="false">
                    </label>
                    <label>Banca<?php echo hqFieldHelp('Nome dell’istituto bancario.'); ?>
                        <input name="bank_name" maxlength="120" value="<?php echo e((string) ($edit['bank_name'] ?? '')); ?>">
                    </label>
                    <label>Margine Core-One %<?php echo hqFieldHelp('Fattura Core-One→partner = listino × questa %. Es. 50 → partner paga metà listino.'); ?>
                        <input name="commission_rate" type="number" min="0" max="100" step="0.01"
                               value="<?php echo e((string) ($edit['commission_rate'] ?? '0')); ?>">
                        <span class="hint">Quota listino fatturata da Core-One al partner.</span>
                    </label>
                    <label>Tetto markup partner %<?php echo hqFieldHelp('Massimo markup che il partner può applicare sul listino verso il cliente.'); ?>
                        <input name="reseller_markup_cap" type="number" min="0" max="100" step="0.01"
                               value="<?php echo e((string) ($edit['reseller_markup_cap'] ?? '30')); ?>">
                    </label>
                    <label>Markup partner attuale %<?php echo hqFieldHelp('Markup in vigore (il partner può abbassarlo/alzarlo entro il tetto dalla sua console).'); ?>
                        <input name="reseller_markup_rate" type="number" min="0" max="100" step="0.01"
                               value="<?php echo e((string) ($edit['reseller_markup_rate'] ?? '0')); ?>">
                        <span class="hint">Prezzo cliente = listino × (1 + markup/100).</span>
                    </label>
                    <label>Stato<?php echo hqFieldHelp('active = operativo; pending = in attivazione; inactive = disabilitato.'); ?>
                        <select name="status">
                            <?php foreach (['active', 'pending', 'inactive'] as $s): ?>
                                <option value="<?php echo $s; ?>" <?php echo (($edit['status'] ?? 'active') === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <label>Note interne<?php echo hqFieldHelp('Note operative visibili solo al team platform.'); ?>
                    <textarea name="notes" rows="2" maxlength="500"><?php echo e((string) ($edit['notes'] ?? '')); ?></textarea>
                </label>

                <fieldset class="hq-fiscal">
                    <legend>Login console partner</legend>
                    <p class="hq-muted">Account con ruolo <code>partner</code>: vede solo i tenant collegati.</p>
                    <div class="hq-form-grid">
                        <label>Username<?php echo hqFieldHelp('Username di accesso alla console partner.'); ?>
                            <input name="login_username" maxlength="80" value="<?php echo e((string) ($loginUser['username'] ?? '')); ?>" autocomplete="off">
                        </label>
                        <label>Nome completo<?php echo hqFieldHelp('Nome visualizzato dell’utente partner.'); ?>
                            <input name="login_full_name" maxlength="160" value="<?php echo e((string) ($loginUser['full_name'] ?? '')); ?>">
                        </label>
                        <label>Email<?php echo hqFieldHelp('Email dell’account partner (notifiche e recupero).'); ?>
                            <input name="login_email" type="email" maxlength="190" value="<?php echo e((string) ($loginUser['email'] ?? '')); ?>">
                        </label>
                        <label>Password <?php echo !empty($loginUser['username']) && !$loginPasswordNeeded ? '(lascia vuoto per non cambiare)' : ''; ?><?php echo hqFieldHelp('Password di accesso. In modifica, lascia vuoto per non cambiarla.'); ?>
                            <input name="login_password" type="password" minlength="8" autocomplete="new-password"
                                   <?php echo $loginPasswordNeeded ? ' required' : ''; ?>>
                            <?php if ($loginPasswordNeeded): ?>
                                <span class="hint">Per sicurezza va reinserita dopo l’errore.</span>
                            <?php endif; ?>
                        </label>
                    </div>
                </fieldset>

                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo ((int) ($edit['id'] ?? 0) > 0) ? 'Salva partner' : 'Crea partner'; ?></button>
                    <?php if ((int) ($edit['id'] ?? 0) > 0): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('platform/partners.php')); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($edit && (int) ($edit['id'] ?? 0) > 0): ?>
<section class="hq-panel" id="clienti">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Clienti di <?php echo e((string) $edit['firm_name']); ?></h2>
            <p>Collega o scollega tenant. In alternativa puoi farlo da Platform → Aziende (campo Partner di canale).</p>
        </div>
    </header>
    <?php if (!$editCompanies): ?>
        <p class="note">Nessun cliente collegato.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Azienda</th><th>Stato</th><th>Billing</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($editCompanies as $c): ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $c['name']); ?></strong>
                            <div class="hq-muted"><?php echo e((string) $c['slug']); ?></div>
                        </td>
                        <td><?php echo e((string) $c['status']); ?></td>
                        <td><?php echo e((string) $c['billing_status']); ?></td>
                        <td>
                            <form method="post" onsubmit="return confirm('Scollegare questo cliente dal partner? Diventa vendita diretta Core-One.');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="unassign_company">
                                <input type="hidden" name="partner_id" value="<?php echo (int) $edit['id']; ?>">
                                <input type="hidden" name="company_id" value="<?php echo (int) $c['id']; ?>">
                                <button class="btn" type="submit">Scollega</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <form class="stack" method="post" style="margin-top:1rem">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="assign_company">
        <input type="hidden" name="partner_id" value="<?php echo (int) $edit['id']; ?>">
        <label>Collega cliente (vendita diretta)<?php echo hqFieldHelp('Elenco dei tenant Core-One diretti (senza partner). Collegandoli passano al canale di questo partner: lui li vede in console e li gestisce.'); ?>
            <select name="company_id" required <?php echo $unassignedCompanies ? '' : 'disabled'; ?>>
                <option value="">— Seleziona —</option>
                <?php foreach ($unassignedCompanies as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>">
                        <?php echo e((string) $c['name']); ?> (<?php echo e((string) $c['slug']); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit" <?php echo $unassignedCompanies ? '' : 'disabled'; ?>>Collega al partner</button>
        </div>
        <?php if (!$unassignedCompanies): ?>
            <p class="hint">Nessun tenant in vendita diretta da collegare. Se il cliente è già di un altro partner, scollegalo da lì (o cambia Partner in Aziende) e poi ripeti.</p>
        <?php else: ?>
            <p class="hint">Sì: un cliente tuo diretto (Partner = «Vendita diretta Core-One») può essere passato a questo partner. Dopo il collegamento sparisce dalla vendita diretta e compare nella console del partner.</p>
        <?php endif; ?>
    </form>

    <div class="btn-row" style="margin-top:1.5rem;flex-wrap:wrap;gap:8px">
        <?php if (!str_starts_with((string) ($edit['firm_name'] ?? ''), 'Anonimizzato')): ?>
            <form method="post" onsubmit="return confirm('Anonimizzare questo partner?');">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="anonymize">
                <input type="hidden" name="partner_id" value="<?php echo (int) $edit['id']; ?>">
                <button class="btn" type="submit">Anonimizza partner</button>
            </form>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('Eliminare definitivamente questo partner? I clienti collegati torneranno a vendita diretta.');">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="partner_id" value="<?php echo (int) $edit['id']; ?>">
            <input type="hidden" name="force_unassign" value="1">
            <button class="btn btn-danger" type="submit">Elimina partner</button>
        </form>
    </div>
    <p class="hint">Anonimizza = privacy (niente P.IVA/contatti, login spento, record storico). Elimina = cancella il partner; i tenant restano e tornano diretti Core-One.</p>
</section>
<?php endif; ?>
<?php accLayoutEnd(); ?>
