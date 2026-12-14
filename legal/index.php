<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';

$p = legalPlaceholders();
$c = legalCustomerParty();
$qs = ((int) ($_GET['company_id'] ?? 0)) > 0 ? '?company_id=' . (int) $_GET['company_id'] : '';
legalPageStart('Documenti legali (bozza)', 'index.php');
?>
<p class="lead">
    Raccolta bozze per il servizio SaaS <strong><?php echo e($p['product']); ?></strong>
    fornito da <strong><?php echo e($p['licensor_brand']); ?></strong>
    (<?php echo e($p['legal_name']); ?>)
    <?php if ($c): ?> verso <strong><?php echo e($c['label']); ?></strong><?php endif; ?>.
    Destinate a revisione legale prima di qualsiasi pubblicazione definitiva.
</p>

<ul class="legal-index-list">
    <li>
        <a href="<?php echo e(accAppUrl('legal/termini.php' . $qs)); ?>"><strong>Termini di servizio SaaS</strong></a>
        <span>Condizioni di utilizzo del servizio cloud HostIQ (bozza modello).</span>
    </li>
    <li>
        <a href="<?php echo e(accAppUrl('legal/dpa.php' . $qs)); ?>"><strong>Data Processing Agreement</strong></a>
        <span>Accordo sul trattamento dei dati personali ai sensi dell’art. 28 GDPR (bozza modello).</span>
    </li>
</ul>

<section class="legal-placeholders">
    <h2>Fornitore (Core-One Srl)</h2>
    <dl class="legal-dl">
        <dt>Ragione sociale</dt><dd><?php echo e($p['legal_name']); ?></dd>
        <dt>P.IVA / C.F.</dt><dd><?php echo e($p['vat']); ?></dd>
        <dt>REA</dt><dd><?php echo e($p['rea']); ?></dd>
        <dt>Capitale sociale</dt><dd><?php echo e($p['share_capital']); ?></dd>
        <dt>Sede legale</dt><dd><?php echo e($p['address']); ?></dd>
        <dt>Legale rappresentante</dt><dd><?php echo e($p['legal_rep']); ?></dd>
        <dt>Telefono</dt><dd><?php echo e($p['phone']); ?></dd>
        <dt>E-mail</dt><dd><?php echo e($p['privacy_email']); ?></dd>
        <dt>PEC</dt><dd><?php echo e($p['pec_email']); ?></dd>
        <dt>DPO / referente</dt><dd><?php echo e($p['dpo_contact']); ?></dd>
        <dt>Hosting UE</dt><dd><?php echo e($p['hosting_provider']); ?> — <?php echo e($p['hosting_region']); ?></dd>
        <dt>Legge / foro</dt><dd><?php echo e($p['governing_law']); ?> / <?php echo e($p['court']); ?></dd>
    </dl>
</section>

<?php if ($c): ?>
<section class="legal-placeholders">
    <h2>Cliente (tenant in contesto)</h2>
    <dl class="legal-dl">
        <dt>Nome commerciale</dt><dd><?php echo e($c['commercial_name'] !== '' ? $c['commercial_name'] : '—'); ?></dd>
        <dt>Ragione sociale</dt><dd><?php echo e($c['legal_name'] !== '' ? $c['legal_name'] : '—'); ?></dd>
        <dt>P.IVA</dt><dd><?php echo e($c['vat_number'] !== '' ? $c['vat_number'] : '—'); ?></dd>
        <dt>CF</dt><dd><?php echo e($c['tax_code'] !== '' ? $c['tax_code'] : '—'); ?></dd>
        <dt>Sede</dt><dd><?php echo e($c['address_line'] !== '' ? $c['address_line'] : '—'); ?></dd>
        <dt>PEC / SDI</dt><dd><?php echo e(trim(($c['pec_email'] ?: '—') . ' / ' . ($c['sdi_code'] ?: '—'))); ?></dd>
        <dt>Modalità</dt><dd><?php echo e($c['deployment_mode'] === 'onprem' ? 'On-premises' : 'Cloud'); ?></dd>
        <dt>Anagrafica</dt><dd><?php echo $c['complete'] ? 'completa (minimo fattura/legale)' : 'incompleta'; ?></dd>
    </dl>
</section>
<?php else: ?>
<p class="legal-note">
    Per vedere il Cliente compilato: apri l’ambiente del tenant dalla platform, oppure
    da account platform visita <code>/legal/?company_id=ID</code>.
</p>
<?php endif; ?>
<?php
legalPageEnd();
