<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';

$p = legalProviderParty();
$c = legalCustomerParty();
$infra = is_array($p['infra'] ?? null) ? $p['infra'] : null;
legalPageStart('Data Processing Agreement — GDPR art. 28 (bozza)', 'dpa.php');
?>
<p class="lead">
    Bozza di accordo sul trattamento dei dati personali tra
    <?php if ($c): ?>
        <strong><?php echo e($c['label']); ?></strong> (Titolare)
    <?php else: ?>
        il Cliente (Titolare)
    <?php endif; ?>
    e <?php echo e($p['legal_name']); ?> / <?php echo e($p['licensor_brand']); ?> (Responsabile)
    <?php if ($infra): ?>
        , con sub-responsabile infrastruttura <strong><?php echo e((string) $infra['legal_name']); ?></strong>
    <?php endif; ?>
    per il servizio <strong><?php echo e($p['product']); ?></strong>,
    ai sensi dell’articolo 28 del Regolamento (UE) 2016/679 (GDPR).
    Non è un DPA firmato: richiede validazione legale e personalizzazione.
</p>

<h2>1. Ruoli</h2>
<ul>
    <li><strong>Titolare del trattamento:</strong> <?php echo e(legalCustomerLabel($c)); ?>, che determina finalità e mezzi del trattamento dei dati caricati nel proprio ambiente.</li>
    <li><strong>Responsabile del trattamento:</strong> <?php echo e($p['legal_name']); ?> (<?php echo e($p['vat']); ?>), con sede in <?php echo e($p['address']); ?>, che tratta tali dati solo per erogare HostIQ secondo le istruzioni documentate del Titolare
        <?php if (($p['channel'] ?? '') === 'partner'): ?> (partner di canale / rivenditore)<?php endif; ?>.</li>
    <?php if ($infra): ?>
        <li><strong>Sub-responsabile (art. 28.4):</strong> <?php echo e((string) $infra['legal_name']); ?> (<?php echo e((string) $infra['brand']); ?>), P.IVA <?php echo e((string) $infra['vat']); ?>, che fornisce l’infrastruttura SaaS HostIQ (hosting, storage, backup, manutenzione) per conto del Responsabile.</li>
    <?php endif; ?>
</ul>
<p>
    Restano salvi i trattamenti in cui il Fornitore agisce come Titolare autonomo
    (es. dati di account amministrativi platform, fatturazione, log di sicurezza propri)
    — elenco e basi giuridiche <strong>[INFORMATIVA TITOLARE AUTONOMO — DA COMPILARE]</strong>.
</p>

<h2>2. Oggetto, durata, natura e finalità</h2>
<table class="legal-table">
    <tbody>
        <tr>
            <th>Oggetto</th>
            <td>Erogazione SaaS HostIQ: gestione visite/ospiti, anagrafiche, badge, sedi/sale, emergenza, comunicazioni operative legate al servizio.</td>
        </tr>
        <tr>
            <th>Durata</th>
            <td>Per tutta la vigenza del contratto di servizio e fino alla cancellazione/restituzione dei dati secondo §9.</td>
        </tr>
        <tr>
            <th>Natura</th>
            <td>Trattamento elettronico (hosting, storage, backup, trasmissione, supporto tecnico su istruzione).</td>
        </tr>
        <tr>
            <th>Finalità</th>
            <td>Esclusivamente quelle necessarie a fornire e mantenere HostIQ per il Titolare, inclusi supporto e sicurezza.</td>
        </tr>
    </tbody>
</table>

<h2>3. Tipologie di dati e interessati (indicative)</h2>
<p>Da confermare con il Cliente in sede di onboarding; elenco modello non esaustivo:</p>
<ul>
    <li><strong>Interessati:</strong> dipendenti/collaboratori del Cliente, visitatori/ospiti, fornitori in visita, utenti della piattaforma.</li>
    <li><strong>Categorie di dati:</strong> dati identificativi e di contatto; dati di presenza/visita; identificativi badge/RFID o QR; dati di prenotazione sale; log tecnici di accesso al servizio; eventuali note operative inserite dal Cliente.</li>
    <li><strong>Categorie particolari (art. 9 GDPR):</strong> non previste dal disegno standard HostIQ.
        Se il Cliente le inserisse, lo fa sotto propria responsabilità e con istruzioni aggiuntive scritte.</li>
</ul>

<h2>4. Istruzioni del Titolare</h2>
<p>
    Il Responsabile tratta i dati personali solo su istruzione documentata del Titolare
    (incluso il presente DPA e la configurazione del tenant), salvo obblighi di legge UE/Stato membro.
    Se un’istruzione violasse il GDPR, il Responsabile ne informa il Titolare senza darvi seguito, nei limiti di legge.
</p>

<h2>5. Obblighi del Responsabile (art. 28)</h2>
<ol>
    <li>Garantire che le persone autorizzate al trattamento siano vincolate a riservatezza.</li>
    <li>Adottare misure tecniche e organizzative adeguate (art. 32) — sintesi in §7.</li>
    <li>Non ricorrere a un altro responsabile senza autorizzazione generale o specifica del Titolare (§6).</li>
    <li>Assistere il Titolare, per quanto possibile e tenuto conto della natura del trattamento,
        nel riscontro alle richieste degli interessati.</li>
    <li>Assistere il Titolare per DPIA, consultazione preventiva e gestione violazioni, su richiesta e in misura ragionevole.</li>
    <li>Su scelta del Titolare, cancellare o restituire i dati al termine e cancellare le copie esistenti,
        salvo conservazione imposta dal diritto UE/nazionale.</li>
    <li>Mettere a disposizione le informazioni necessarie a dimostrare il rispetto dell’art. 28
        e consentire audit ragionevoli (§8).</li>
</ol>

<h2>6. Sub-responsabili</h2>
<p>
    Il Titolare autorizza in via generale il ricorso a sub-responsabili strettamente necessari all’erogazione cloud,
    a condizione di obblighi equivalenti e di informazione su modifiche rilevanti con facoltà di opposizione
    nei termini <strong>[GIORNI PER OPPOSIZIONE — DA COMPILARE]</strong>.
</p>
<ul>
    <?php if ($infra): ?>
        <li>Sub-responsabile prodotto/infrastruttura: <?php echo e((string) $infra['legal_name']); ?> (HostIQ), hosting <?php echo e((string) $infra['hosting_provider']); ?> (<?php echo e((string) $infra['hosting_region']); ?>).</li>
    <?php else: ?>
        <li>Hosting infrastrutturale UE: <?php echo e($p['hosting_provider']); ?> (<?php echo e($p['hosting_region']); ?>).</li>
    <?php endif; ?>
    <li>Altri sub-fornitori (email, monitoring, backup): <strong>[ELENCO SUB-RESPONSABILI — DA COMPILARE]</strong>.</li>
</ul>
<p>
    Trasferimenti extra-SEE: solo se muniti di garanzie adeguate (cap. V GDPR).
    Preferenza: trattamento e storage nello Spazio economico europeo.
</p>

<h2>7. Misure di sicurezza (sintesi bozza)</h2>
<ul>
    <li>Accesso autenticato agli ambienti admin; segregazione logica multi-tenant.</li>
    <li>Trasporto HTTPS; header di sicurezza applicativi.</li>
    <li>Backup e ripristino secondo policy infrastrutturale <strong>[RPO/RTO — DA COMPILARE]</strong>.</li>
    <li>Gestione privilegi e logging di eventi rilevanti, nei limiti delle funzioni prodotto.</li>
    <li>Procedura di notifica al Titolare di violazioni personali senza ingiustificato ritardo
        e, ove possibile, entro <strong>[ORE SLA BREACH NOTICE — DA COMPILARE]</strong> dalla conoscenza.</li>
</ul>
<p>
    Dettaglio tecnico aggiornato: <strong>[ALLEGATO MISURE / TOM — DA COMPILARE]</strong>.
</p>

<h2>8. Audit</h2>
<p>
    Il Titolare può richiedere informazioni e, con preavviso ragionevole e senza pregiudicare la sicurezza
    di altri clienti, audit documentali o visite concordate, non più di
    <strong>[N. AUDIT/ANNO — DA COMPILARE]</strong> salvo incidente o richiesta autorità.
</p>

<h2>9. Restituzione e cancellazione</h2>
<p>
    Alla cessazione del servizio il Titolare può richiedere esportazione dei dati del tenant entro
    <strong>[GIORNI EXPORT — DA COMPILARE]</strong>.
    Successivamente il Responsabile procede alla cancellazione dalle postazioni operative e, secondo
    i cicli di backup, dalle copie di sicurezza entro
    <strong>[GIORNI PURGE BACKUP — DA COMPILARE]</strong>, salvo obblighi di conservazione.
</p>

<h2>10. Contatti</h2>
<p>
    Responsabile: <?php echo e($p['legal_name']); ?> (<?php echo e($p['legal_rep']); ?>)<br>
    Privacy / richieste art. 28: <?php echo e($p['privacy_email']); ?> · tel. <?php echo e($p['phone']); ?><br>
    PEC: <?php echo e($p['pec_email']); ?><br>
    DPO / referente: <?php echo e($p['dpo_contact']); ?><br>
    Sede: <?php echo e($p['address']); ?> · P.IVA/C.F. <?php echo e($p['vat']); ?>
</p>

<h2>11. Legge e rinvio</h2>
<p>
    Il presente DPA integra i
    <a href="<?php echo e(accAppUrl('legal/termini.php')); ?>">Termini di servizio (bozza)</a>.
    In caso di contrasto su temi privacy prevalgono le clausole del DPA approvato.
    Legge: <?php echo e($p['governing_law']); ?>; foro: <?php echo e($p['court']); ?>.
</p>

<p class="legal-note">
    Fine bozza DPA art. 28 GDPR — HostIQ / Core-One. Da validare con un avvocato e allegare al contratto commerciale.
</p>
<?php
legalPageEnd();
