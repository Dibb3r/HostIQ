<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePartner();
hqPartnersEnsureSchema($pdo);

$partnerId = hqCurrentPartnerId();
if (accIsPlatform() && $partnerId <= 0) {
    accFlash('I partner si gestiscono da Platform → Vendite indirette.', 'err');
    accRedirect('platform/partners.php');
}
$partner = hqPartnerById($pdo, $partnerId);
if (!$partner) {
    http_response_code(403);
    exit('Partner non configurato.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'switch') {
            $cid = (int) ($_POST['company_id'] ?? 0);
            if (!hqPartnerOwnsCompany($pdo, $partnerId, $cid)) {
                throw new InvalidArgumentException('Cliente non appartenente al tuo canale.');
            }
            accEnterTenantConsole($cid);
            $name = (string) (hqCompanyById($pdo, $cid)['name'] ?? '');
            accFlash('Ambiente cliente aperto: ' . $name . '.');
            accRedirect('admin/console.php');
        }
        if ($action === 'create_company' && accIsPartner()) {
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '') {
                throw new InvalidArgumentException('Nome cliente obbligatorio.');
            }
            $cid = hqSaveCompany($pdo, [
                'name' => $name,
                'slug' => (string) ($_POST['slug'] ?? ''),
                'partner_id' => $partnerId,
                'plan_id' => (int) ($_POST['plan_id'] ?? 0),
                'status' => 'active',
                'billing_status' => 'trialing',
                'deployment_mode' => 'cloud',
            ], null);
            accFlash('Cliente creato. Completa identità e onboarding nell’ambiente.');
            accEnterTenantConsole($cid);
            accRedirect('admin/onboarding.php');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('partner/index.php');
}

$companies = hqPartnerCompanies($pdo, $partnerId);
$plans = hqBillingPlans($pdo, true);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Console partner', 'partner/index.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker">Vendite indirette · HostIQ</p>
        <h2 class="hq-title"><?php echo e((string) $partner['firm_name']); ?></h2>
        <p class="hq-lead">
            Gestisci i tuoi clienti finali. Core-One fattura te; tu fatturi loro.
            Nelle informative legali e kiosk compare la tua ragione sociale, con Core-One come sub-responsabile infrastruttura.
        </p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat"><span>Clienti</span><strong><?php echo (int) count($companies); ?></strong></article>
        <article class="hq-stat"><span>Codice</span><strong><?php echo e((string) $partner['referral_code']); ?></strong></article>
        <article class="hq-stat"><span>Margine Core-One</span><strong><?php echo e(number_format((float) $partner['commission_rate'], 1, ',', '.')); ?>%</strong></article>
    </div>
</section>

<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div><h2>I tuoi clienti</h2></div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('legal/index.php')); ?>">Informative (bozza)</a>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('partner/index.php?new=1')); ?>">Nuovo</a>
        </div>
    </header>
    <?php if (!$companies): ?>
        <p class="note">Nessun cliente ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead><tr><th>Azienda</th><th>Stato</th><th>Billing</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($companies as $c): ?>
                    <tr>
                        <td>
                            <strong><?php echo e((string) $c['name']); ?></strong>
                            <div class="hq-muted"><?php echo e((string) $c['slug']); ?></div>
                        </td>
                        <td><?php echo e((string) $c['status']); ?></td>
                        <td><?php echo e((string) $c['billing_status']); ?></td>
                        <td class="btn-row">
                            <a class="btn" href="<?php echo e(accAppUrl('legal/index.php?company_id=' . (int) $c['id'])); ?>">Legale</a>
                            <a class="btn" href="<?php echo e(accAppUrl('admin/quotes.php')); ?>" onclick="return true;">Preventivi*</a>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="switch">
                                <input type="hidden" name="company_id" value="<?php echo (int) $c['id']; ?>">
                                <button class="btn btn-primary" type="submit">Apri ambiente</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="hint">* Preventivi hardware: apri prima l’ambiente cliente, poi «Preventivi hardware» in console.</p>
    <?php endif; ?>
</section>

<div class="hq-glass-overlay" id="cliente-form" hidden data-hq-dialog>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="cliente-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="cliente-form-title">Nuovo cliente</h2>
                <p class="hq-muted">Crea un tenant sotto il tuo canale. Poi apri l’ambiente per sedi, ingressi e brand.</p>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="create_company">
                <div class="hq-form-grid">
                    <label>Nome azienda<?php echo hqFieldHelp('Nome commerciale del nuovo tenant cliente.'); ?>
                        <input name="name" required maxlength="160" placeholder="Es. Cliente SpA">
                    </label>
                    <label>Slug (opzionale)<?php echo hqFieldHelp('Identificativo URL-safe. Vuoto = generato dal nome.'); ?>
                        <input name="slug" maxlength="64" spellcheck="false" placeholder="auto">
                    </label>
                    <label>Piano listino<?php echo hqFieldHelp('Piano commerciale iniziale del cliente.'); ?>
                        <select name="plan_id">
                            <option value="0">Default</option>
                            <?php foreach ($plans as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>"><?php echo e((string) $p['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit">Crea e apri onboarding</button>
                    <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>I tuoi dati in informative</h2></div></header>
    <p>
        <strong><?php echo e((string) ($partner['legal_name'] ?: $partner['firm_name'])); ?></strong>
        <?php if ($partner['vat_number']): ?> · P.IVA <?php echo e((string) $partner['vat_number']); ?><?php endif; ?>
        <?php if ($partner['privacy_email'] || $partner['invoice_email']): ?>
            · privacy <?php echo e((string) ($partner['privacy_email'] ?: $partner['invoice_email'])); ?>
        <?php endif; ?>
    </p>
    <p class="hint">
        Sub-responsabile infrastruttura (fisso): Core-One Srl — prodotto HostIQ.
        Per aggiornare anagrafica legale contatta Core-One oppure chiedi modifica da Platform.
    </p>
</section>
<?php accLayoutEnd(); ?>
