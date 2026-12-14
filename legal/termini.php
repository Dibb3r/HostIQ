<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';

$p = legalProviderParty();
$c = legalCustomerParty();
$infra = is_array($p['infra'] ?? null) ? $p['infra'] : null;
legalPageStart('Termini di servizio SaaS (bozza)', 'termini.php');
?>
<p class="lead">
    Bozza di condizioni generali per l’uso del servizio cloud
    <strong><?php echo e($p['product']); ?></strong>
    offerto da <strong><?php echo e($p['licensor_brand']); ?></strong>
    (<?php echo e($p['legal_name']); ?>)
    <?php if ($c): ?> a <strong><?php echo e($c['label']); ?></strong><?php endif; ?>.
    <?php if (($p['channel'] ?? '') === 'partner'): ?>
        Canale indiretto: il rapporto commerciale è con il partner; l’infrastruttura è erogata da Core-One.
    <?php endif; ?>
    Testo modello: non firmare né pubblicare come definitivo senza validazione legale.
</p>

<h2>1. Oggetto e parti</h2>
<p>
    I presenti Termini regolano l’accesso e l’uso della piattaforma SaaS HostIQ
    (registro ospiti, badge, reception, emergenza, sale e relative funzioni amministrative)
    fornita in modalità cloud dal Fornitore commerciale al Cliente (azienda tenant).
</p>
<ul>
    <li><strong>Fornitore commerciale:</strong> <?php echo e($p['legal_name']); ?> (marchio <?php echo e($p['licensor_brand']); ?>), <?php echo e($p['vat']); ?>, <?php echo e($p['address']); ?>.</li>
    <?php if ($infra): ?>
        <li><strong>Fornitore infrastruttura (sub-fornitore):</strong> <?php echo e((string) $infra['legal_name']); ?> (<?php echo e((string) $infra['brand']); ?>), prodotto HostIQ, hosting <?php echo e((string) $infra['hosting_provider']); ?> (<?php echo e((string) $infra['hosting_region']); ?>).</li>
    <?php endif; ?>
    <li><strong>Cliente:</strong> <?php echo e(legalCustomerLabel($c)); ?>.</li>
    <li><strong>Utenti:</strong> persone autorizzate dal Cliente ad accedere al tenant.</li>
</ul>

<h2>2. Descrizione del servizio</h2>
<p>
    HostIQ è un software-as-a-service multi-tenant. Le funzionalità disponibili dipendono dal piano
    sottoscritto e dalle configurazioni del Cliente. Il Fornitore può aggiornare l’interfaccia
    e le funzioni per motivi di sicurezza, conformità o miglioramento del prodotto, dando
    ragionevole preavviso per modifiche materiali che riducano in modo sostanziale le funzionalità
    incluse nel piano.
</p>

<h3>2.1 Modalità di erogazione</h3>
<p>
    Il servizio cloud è ospitato presso: <?php echo e($p['hosting_provider']); ?>,
    regione/paese di trattamento: <?php echo e($p['hosting_region']); ?>.
    Questi campi sono placeholder fino a conferma contrattuale dell’infrastruttura UE.
</p>

<h2>3. Account, accessi e responsabilità del Cliente</h2>
<ul>
    <li>Il Cliente è responsabile della correttezza dei dati inseriti e della gestione degli utenti del proprio tenant.</li>
    <li>Credenziali e token di accesso devono essere custoditi con diligenza; attività compiute con account del Cliente si presumono effettuate sotto la sua responsabilità.</li>
    <li>Il Cliente garantisce di avere base giuridica e istruzioni adeguate per i dati personali che carica o fa trattare tramite HostIQ (vedi DPA).</li>
    <li>È vietato usare il servizio per finalità illecite, per ledere diritti di terzi o per tentare di eludere misure di sicurezza.</li>
</ul>

<h2>4. Prove gratuite, piani e pagamenti</h2>
<p>
    Eventuali periodi di trial, listini e rinnovi sono indicati nella console platform / documentazione commerciale.
    Il mancato pagamento può comportare sospensione o limitazione del tenant secondo le condizioni economiche
    separatamente concordate. <em>Questa sezione bozza non sostituisce un contratto commerciale o un listino firmato.</em>
</p>

<h2>5. Livelli di servizio e supporto (bozza)</h2>
<p>
    Disponibilità target, finestre di manutenzione e canali di supporto
    <strong>[SLA / SUPPORT POLICY — DA COMPILARE]</strong>.
    Il Fornitore si impegna a interventi ragionevoli su incidenti di sicurezza e guasti bloccanti,
    senza garantire in questa bozza percentuali di uptime specifiche.
</p>

<h2>6. Proprietà intellettuale</h2>
<p>
    HostIQ, marchi software, codice e documentazione del prodotto restano di proprietà di
    <strong>Core-One</strong> / Core-One Srl o dei rispettivi licenzianti
    <?php if (($p['channel'] ?? '') === 'partner'): ?>
        (il Partner può usare marchi propri solo per la propria offerta commerciale, non sul codice HostIQ)
    <?php endif; ?>.
    Al Cliente è concessa una licenza limitata, non esclusiva, non trasferibile, di usare il servizio
    per la durata del rapporto, nei limiti del piano. I contenuti e i dati del Cliente restano del Cliente.
</p>

<h2>7. Dati personali e sicurezza</h2>
<p>
    Per i trattamenti in cui il Fornitore agisce come responsabile del trattamento per conto del Cliente
    si applicano il <a href="<?php echo e(accAppUrl('legal/dpa.php')); ?>">Data Processing Agreement (bozza)</a>
    e le misure di sicurezza ivi descritte in modo generale.
    Contatti privacy: <?php echo e($p['privacy_email']); ?>; DPO/referente: <?php echo e($p['dpo_contact']); ?>.
</p>

<h2>8. Confidenzialità</h2>
<p>
    Ciascuna parte si impegna a non divulgare informazioni riservate dell’altra ricevute in relazione al servizio,
    salvo obblighi di legge, necessità operative strette verso sub-fornitori vincolati, o consenso.
</p>

<h2>9. Garanzie e limitazioni di responsabilità (bozza)</h2>
<p>
    Il servizio è fornito «così com’è» nei limiti consentiti dalla legge applicabile.
    Nella misura massima consentita, il Fornitore non risponde di danni indiretti, lucro cessante,
    perdita di dati non imputabile a dolo o colpa grave, o interruzioni dovute a cause di forza maggiore
    o a fatti del Cliente / terzi. Un eventuale tetto di responsabilità
    <strong>[CAP CONTRATTUALE — DA COMPILARE]</strong> va definito con l’avvocato e nel contratto commerciale.
</p>

<h2>10. Sospensione e recesso</h2>
<ul>
    <li>Il Fornitore può sospendere l’accesso in caso di rischio sicurezza, violazione grave dei Termini o inadempimento di pagamento.</li>
    <li>Alla cessazione, il Cliente può richiedere esportazione/restituzione dei dati secondo le tempistiche
        <strong>[RETENTION / EXPORT WINDOW — DA COMPILARE]</strong>; trascorso tale periodo i dati del tenant possono essere cancellati.</li>
</ul>

<h2>11. Modifiche ai Termini</h2>
<p>
    Il Fornitore può aggiornare questi Termini pubblicando una nuova versione in-app.
    Per modifiche sostanziali si prevede un preavviso ragionevole
    <strong>[GIORNI DI PREAVVISO — DA COMPILARE]</strong>.
    L’uso continuato dopo l’entrata in vigore può costituire accettazione, se previsto dalla legge e dal contratto definitivo.
</p>

<h2>12. Legge applicabile e foro</h2>
<p>
    Legge applicabile: <?php echo e($p['governing_law']); ?>.
    Foro competente: <?php echo e($p['court']); ?>.
    Restano salve norme imperative a tutela del Cliente consumatore, se applicabili (tipicamente B2B).
</p>

<h2>13. Contatti</h2>
<p>
    Fornitore: <?php echo e($p['legal_name']); ?> (<?php echo e($p['legal_rep']); ?>)<br>
    Per questioni contrattuali e privacy: <?php echo e($p['privacy_email']); ?> · tel. <?php echo e($p['phone']); ?><br>
    PEC: <?php echo e($p['pec_email']); ?><br>
    Sede: <?php echo e($p['address']); ?> · P.IVA/C.F. <?php echo e($p['vat']); ?> · REA <?php echo e($p['rea']); ?>
</p>

<p class="legal-note">
    Fine bozza Termini di servizio SaaS HostIQ / Core-One — da validare con un avvocato.
    Nessun effetto vincolante finché non sostituita da versione approvata e, se previsto, accettata dal Cliente.
</p>
<?php
legalPageEnd();
