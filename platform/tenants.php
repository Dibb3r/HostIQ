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
            if (!$id) {
                // allinea settings brand se è l’unica / attiva
                accSetSetting($pdo, 'company_name', trim((string) ($_POST['name'] ?? '')));
            }
            accFlash($id ? 'Azienda aggiornata.' : 'Azienda creata.');
            accRedirect('platform/tenants.php?edit=' . $cid);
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
    }
    accRedirect('platform/tenants.php');
}

$companies = hqCompanies($pdo);
$plans = hqBillingPlans($pdo, true);
$partners = hqPartners($pdo, true);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId > 0 ? hqCompanyById($pdo, $editId) : null;
$activeId = accWorkingCompanyId();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Tenant HostIQ', 'platform/tenants.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2><?php echo $edit ? 'Modifica azienda' : 'Nuova azienda'; ?></h2>
            <p>Ogni tenant è un cliente HostIQ (cloud o on-prem). I responsabili aziendali gestiscono sedi, sale e anagrafiche.</p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('platform/index.php')); ?>">Dashboard platform</a>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
        <div class="hq-form-grid">
            <label>Nome
                <input name="name" required maxlength="160" value="<?php echo e((string) ($edit['name'] ?? '')); ?>" placeholder="Es. Demo SpA">
            </label>
            <label>Slug
                <input name="slug" maxlength="64" value="<?php echo e((string) ($edit['slug'] ?? '')); ?>" placeholder="demo" spellcheck="false">
            </label>
            <label>Piano listino
                <select name="plan_id">
                    <option value="0">— legacy —</option>
                    <?php foreach ($plans as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>" <?php echo (int) ($edit['plan_id'] ?? 0) === (int) $p['id'] ? 'selected' : ''; ?>>
                            <?php echo e((string) $p['name']); ?> (<?php echo (int) $p['included_users']; ?> ut. · <?php echo e(hqBillingFormatEur((int) $p['user_month_cents'])); ?>/mese)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <input type="hidden" name="plan" value="<?php echo e((string) ($edit['plan'] ?? 'trial')); ?>">
            <label>Utenti fatturati
                <input name="billed_users" type="number" min="1" max="100000"
                       value="<?php echo e((string) ($edit['billed_users'] ?? ($edit['max_users'] ?? 100))); ?>">
            </label>
            <label>Stato
                <select name="status">
                    <?php foreach (['active','suspended','churned'] as $s): ?>
                        <option value="<?php echo $s; ?>" <?php echo (($edit['status'] ?? 'active') === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Billing
                <select name="billing_status">
                    <?php foreach (['trialing','ok','past_due','canceled'] as $b): ?>
                        <option value="<?php echo $b; ?>" <?php echo (($edit['billing_status'] ?? 'trialing') === $b) ? 'selected' : ''; ?>><?php echo $b; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Email billing
                <input name="billing_email" type="email" maxlength="190" value="<?php echo e((string) ($edit['billing_email'] ?? '')); ?>" placeholder="Opzionale">
            </label>
            <label>Partner di canale
                <select name="partner_id">
                    <option value="0">— Vendita diretta Core-One —</option>
                    <?php foreach ($partners as $pp): ?>
                        <option value="<?php echo (int) $pp['id']; ?>" <?php echo (int) ($edit['partner_id'] ?? 0) === (int) $pp['id'] ? 'selected' : ''; ?>>
                            <?php echo e((string) $pp['firm_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Max utenti
                <input name="max_users" type="number" min="1" max="500" value="<?php echo e((string) ($edit['max_users'] ?? 10)); ?>">
            </label>
            <label>Modalità
                <select name="deployment_mode">
                    <?php foreach (['cloud' => 'Cloud (SaaS)', 'onprem' => 'On-premises'] as $dm => $dl): ?>
                        <option value="<?php echo e($dm); ?>" <?php echo (($edit['deployment_mode'] ?? 'cloud') === $dm) ? 'selected' : ''; ?>><?php echo e($dl); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <fieldset class="hq-fiscal">
            <legend>Anagrafica fiscale / legale</legend>
            <p class="hq-muted">Per fatturazione e (in seguito) documenti ToS/DPA intestati al cliente. Campi obbligatori solo in sede di fattura/contratto, non alla sola creazione trial.</p>
            <div class="hq-form-grid">
                <label>Ragione sociale
                    <input name="legal_name" maxlength="190" value="<?php echo e((string) ($edit['legal_name'] ?? '')); ?>" placeholder="Se vuoto usa il nome commerciale">
                </label>
                <label>P.IVA
                    <input name="vat_number" maxlength="32" value="<?php echo e((string) ($edit['vat_number'] ?? '')); ?>" placeholder="Opzionale" spellcheck="false" autocomplete="off">
                </label>
                <label>Codice fiscale
                    <input name="tax_code" maxlength="32" value="<?php echo e((string) ($edit['tax_code'] ?? '')); ?>" placeholder="Opzionale" spellcheck="false" autocomplete="off">
                </label>
                <label>Sede legale
                    <input name="legal_address" maxlength="255" value="<?php echo e((string) ($edit['legal_address'] ?? '')); ?>" placeholder="Via e numero">
                </label>
                <label>Città
                    <input name="legal_city" maxlength="120" value="<?php echo e((string) ($edit['legal_city'] ?? '')); ?>" placeholder="Opzionale">
                </label>
                <label>CAP
                    <input name="legal_postal" maxlength="16" value="<?php echo e((string) ($edit['legal_postal'] ?? '')); ?>" placeholder="Opzionale">
                </label>
                <label>Paese (ISO)
                    <input name="legal_country" maxlength="2" value="<?php echo e((string) ($edit['legal_country'] ?? 'IT')); ?>" placeholder="IT" spellcheck="false">
                </label>
                <label>PEC
                    <input name="pec_email" type="email" maxlength="190" value="<?php echo e((string) ($edit['pec_email'] ?? '')); ?>" placeholder="Opzionale">
                </label>
                <label>Codice SDI
                    <input name="sdi_code" maxlength="7" value="<?php echo e((string) ($edit['sdi_code'] ?? '')); ?>" placeholder="Opzionale" spellcheck="false" autocomplete="off">
                </label>
            </div>
        </fieldset>
        <label>Note interne
            <textarea name="notes" rows="2"><?php echo e((string) ($edit['notes'] ?? '')); ?></textarea>
        </label>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva' : 'Crea tenant'; ?></button>
            <?php if ($edit): ?><a class="btn" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">Annulla</a><?php endif; ?>
        </div>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Aziende</h2></div></header>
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
                    <td><?php echo e((string) $c['plan']); ?></td>
                    <td><?php echo e($fiscal['deployment_mode'] === 'onprem' ? 'on-prem' : 'cloud'); ?></td>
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
</section>
<?php accLayoutEnd(); ?>
