<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';

$p = legalProviderParty();
$core = legalPlaceholders();
$infra = hqLegalInfrastructureParty();
legalPageStart('DPA canale partner ↔ Core-One (bozza)', 'dpa-canale.php');
?>
<p class="lead">
    Bozza di accordo sul trattamento tra il <strong>Partner di canale</strong>
    (Responsabile verso i propri clienti finali / Titolari)
    e <strong><?php echo e($infra['legal_name']); ?></strong> (Sub-responsabile infrastruttura HostIQ),
    ai sensi dell’art. 28.4 GDPR. Da usare insieme al DPA Cliente↔Partner.
</p>

<h2>1. Contesto canale</h2>
<p>
    Nelle vendite indirette HostIQ, il Partner conclude il rapporto commerciale con l’azienda cliente
    e figura come Responsabile (o comunque come parte che dà istruzioni a Core-One).
    Core-One fornisce il software e l’hosting e non sostituisce il Partner nel rapporto col cliente finale.
</p>
<ul>
    <li><strong>Partner (esempio in contesto):</strong>
        <?php if (($p['channel'] ?? '') === 'partner'): ?>
            <?php echo e((string) $p['legal_name']); ?> (<?php echo e((string) $p['vat']); ?>)
        <?php else: ?>
            [ragione sociale partner — selezionare un tenant di canale o compilare in Platform → Vendite indirette]
        <?php endif; ?>
    </li>
    <li><strong>Sub-responsabile:</strong> <?php echo e($infra['legal_name']); ?> — P.IVA <?php echo e($infra['vat']); ?>, <?php echo e($infra['address']); ?>.</li>
    <li><strong>Prodotto:</strong> <?php echo e($core['product']); ?>.</li>
</ul>

<h2>2. Istruzioni e finalità</h2>
<p>
    Core-One tratta i dati dei tenant collegati al Partner solo per erogare HostIQ
    (hosting, backup, aggiornamenti, supporto tecnico su richiesta del Partner o del Cliente),
    secondo le istruzioni documentate del Partner e la configurazione del tenant.
</p>

<h2>3. Obblighi di Core-One verso il Partner</h2>
<ol>
    <li>Riservatezza del personale autorizzato.</li>
    <li>Misure di sicurezza adeguate (art. 32) coerenti con l’offerta SaaS.</li>
    <li>Divieto di usare i dati dei clienti finali per finalità proprie di marketing.</li>
    <li>Assistenza ragionevole su diritti degli interessati, breach e audit, tramite il Partner.</li>
    <li>Cancellazione/restituzione a fine rapporto secondo istruzioni del Partner / Cliente.</li>
</ol>

<h2>4. Catena verso il Cliente finale</h2>
<p>
    Il Partner garantisce di aver informato i propri clienti e di averli autorizzati
    (o di aver ottenuto autorizzazione) all’uso di Core-One come sub-responsabile,
    e di mantenere un DPA Cliente↔Partner compatibile con questa bozza.
</p>

<h2>5. Fatturazione</h2>
<p>
    I rapporti economici Core-One↔Partner (listino canale, margine) sono regolati separatamente
    e non modificano i ruoli privacy: la fattura al Partner non implica che Core-One sia
    Titolare dei dati dei visitatori del Cliente finale.
</p>

<p class="muted">
    Validare con un avvocato. Non sostituisce il DPA Cliente↔Partner né i Termini SaaS verso il Cliente.
</p>
<?php
legalPageEnd();
