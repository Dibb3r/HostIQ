<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';

$p = legalProviderParty();
$core = legalPlaceholders();
$c = legalCustomerParty();
$infra = is_array($p['infra'] ?? null) ? $p['infra'] : null;
$qs = ((int) ($_GET['company_id'] ?? 0)) > 0 ? '?company_id=' . (int) $_GET['company_id'] : '';
legalPageStart('Documenti legali (bozza)', 'index.php');
?>
<p class="lead">
    Raccolta bozze per il servizio SaaS <strong><?php echo e($p['product']); ?></strong>
    fornito commercialmente da <strong><?php echo e($p['licensor_brand']); ?></strong>
    (<?php echo e($p['legal_name']); ?>)
    <?php if ($c): ?> verso <strong><?php echo e($c['label']); ?></strong><?php endif; ?>.
    <?php if (($p['channel'] ?? '') === 'partner'): ?>
        Canale indiretto: Core-One resta sub-responsabile dell’infrastruttura.
    <?php endif; ?>
    Destinate a revisione legale prima di qualsiasi pubblicazione definitiva.
</p>

<ul class="legal-index-list">
    <li>
        <a href="<?php echo e(accAppUrl('legal/privacy.php' . $qs)); ?>"><strong>Informativa privacy</strong></a>
        <span>Informativa art. 13 GDPR (ruoli Titolare/Responsabile, finalità, cookie tecnici, diritti).</span>
    </li>
    <li>
        <a href="<?php echo e(accAppUrl('legal/termini.php' . $qs)); ?>"><strong>Termini di servizio SaaS</strong></a>
        <span>Condizioni di utilizzo del servizio cloud HostIQ (bozza modello).</span>
    </li>
    <li>
        <a href="<?php echo e(accAppUrl('legal/dpa.php' . $qs)); ?>"><strong>Data Processing Agreement</strong></a>
        <span>Accordo Cliente (Titolare) ↔ Fornitore commerciale (Responsabile), con eventuale Core-One sub-processor.</span>
    </li>
    <li>
        <a href="<?php echo e(accAppUrl('legal/dpa-canale.php' . $qs)); ?>"><strong>DPA canale partner</strong></a>
        <span>Bozza Partner ↔ Core-One (art. 28.4) per le vendite indirette.</span>
    </li>
</ul>

<section class="legal-placeholders">
    <h2>Fornitore commerciale in questo contesto</h2>
    <dl class="legal-dl">
        <dt>Canale</dt><dd><?php echo ($p['channel'] ?? '') === 'partner' ? 'Vendite indirette (partner)' : 'Vendita diretta Core-One'; ?></dd>
        <dt>Ragione sociale</dt><dd><?php echo e($p['legal_name']); ?></dd>
        <dt>Marchio</dt><dd><?php echo e($p['licensor_brand']); ?></dd>
        <dt>P.IVA / C.F.</dt><dd><?php echo e($p['vat']); ?></dd>
        <dt>Sede</dt><dd><?php echo e($p['address']); ?></dd>
        <dt>Privacy</dt><dd><?php echo e($p['privacy_email']); ?></dd>
        <dt>PEC</dt><dd><?php echo e($p['pec_email'] !== '' ? $p['pec_email'] : '—'); ?></dd>
    </dl>
</section>

<?php if ($infra): ?>
<section class="legal-placeholders">
    <h2>Sub-responsabile infrastruttura (Core-One)</h2>
    <dl class="legal-dl">
        <dt>Ragione sociale</dt><dd><?php echo e((string) $infra['legal_name']); ?></dd>
        <dt>P.IVA</dt><dd><?php echo e((string) $infra['vat']); ?></dd>
        <dt>Sede</dt><dd><?php echo e((string) $infra['address']); ?></dd>
        <dt>Hosting</dt><dd><?php echo e((string) $infra['hosting_provider']); ?> — <?php echo e((string) $infra['hosting_region']); ?></dd>
    </dl>
</section>
<?php else: ?>
<section class="legal-placeholders">
    <h2>Anagrafica Core-One (vendita diretta)</h2>
    <dl class="legal-dl">
        <dt>Ragione sociale</dt><dd><?php echo e($core['legal_name']); ?></dd>
        <dt>P.IVA / C.F.</dt><dd><?php echo e($core['vat']); ?></dd>
        <dt>REA</dt><dd><?php echo e($core['rea']); ?></dd>
        <dt>Capitale sociale</dt><dd><?php echo e($core['share_capital']); ?></dd>
        <dt>Sede legale</dt><dd><?php echo e($core['address']); ?></dd>
        <dt>Hosting UE</dt><dd><?php echo e($core['hosting_provider']); ?> — <?php echo e($core['hosting_region']); ?></dd>
    </dl>
</section>
<?php endif; ?>

<?php if ($c): ?>
<section class="legal-placeholders">
    <h2>Cliente (tenant in contesto)</h2>
    <dl class="legal-dl">
        <dt>Nome commerciale</dt><dd><?php echo e($c['commercial_name'] !== '' ? $c['commercial_name'] : '—'); ?></dd>
        <dt>Ragione sociale</dt><dd><?php echo e($c['legal_name'] !== '' ? $c['legal_name'] : '—'); ?></dd>
        <dt>P.IVA</dt><dd><?php echo e($c['vat_number'] !== '' ? $c['vat_number'] : '—'); ?></dd>
        <dt>Sede</dt><dd><?php echo e($c['address_line'] !== '' ? $c['address_line'] : '—'); ?></dd>
        <dt>Modalità</dt><dd><?php echo e($c['deployment_mode'] === 'onprem' ? 'On-premises' : 'Cloud'); ?></dd>
    </dl>
</section>
<?php endif; ?>

<p class="muted">Versione bozza <?php echo e($p['draft_version']); ?> · <?php echo e($p['draft_date']); ?>.</p>
<?php
legalPageEnd();
