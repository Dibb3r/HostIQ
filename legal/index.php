<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';

$p = legalPlaceholders();
legalPageStart('Documenti legali (bozza)', 'index.php');
?>
<p class="lead">
    Raccolta bozze per il servizio SaaS <strong><?php echo e($p['product']); ?></strong>
    fornito da <strong><?php echo e($p['licensor_brand']); ?></strong>
    (<?php echo e($p['legal_name']); ?>).
    Destinate a revisione legale prima di qualsiasi pubblicazione definitiva.
</p>

<ul class="legal-index-list">
    <li>
        <a href="<?php echo e(accAppUrl('legal/termini.php')); ?>"><strong>Termini di servizio SaaS</strong></a>
        <span>Condizioni di utilizzo del servizio cloud HostIQ (bozza modello).</span>
    </li>
    <li>
        <a href="<?php echo e(accAppUrl('legal/dpa.php')); ?>"><strong>Data Processing Agreement</strong></a>
        <span>Accordo sul trattamento dei dati personali ai sensi dell’art. 28 GDPR (bozza modello).</span>
    </li>
</ul>

<section class="legal-placeholders">
    <h2>Placeholder da compilare</h2>
    <dl class="legal-dl">
        <dt>Ragione sociale</dt><dd><?php echo e($p['legal_name']); ?></dd>
        <dt>P.IVA / CF</dt><dd><?php echo e($p['vat']); ?></dd>
        <dt>Sede legale UE</dt><dd><?php echo e($p['address']); ?></dd>
        <dt>Email privacy</dt><dd><?php echo e($p['privacy_email']); ?></dd>
        <dt>DPO / referente</dt><dd><?php echo e($p['dpo_contact']); ?></dd>
        <dt>Hosting UE</dt><dd><?php echo e($p['hosting_provider']); ?> — <?php echo e($p['hosting_region']); ?></dd>
        <dt>Legge / foro</dt><dd><?php echo e($p['governing_law']); ?> / <?php echo e($p['court']); ?></dd>
    </dl>
</section>
<?php
legalPageEnd();
