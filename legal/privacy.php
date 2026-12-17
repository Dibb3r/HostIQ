<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';

$p = legalProviderParty();
$core = legalPlaceholders();
$c = legalCustomerParty();
legalPageStart('Informativa privacy (bozza art. 13 GDPR)', 'privacy.php');
?>
<p class="lead">
    Informativa sul trattamento dei dati personali in relazione al servizio SaaS
    <strong><?php echo e($p['product']); ?></strong> (HostIQ) e ai siti/pagine pubbliche correlate.
    Testo <strong>bozza</strong> da far verificare a un legale prima del lancio.
</p>

<h2>1. Titolare del trattamento</h2>
<p>
    Per i dati degli <strong>ospiti, visitatori e presenti</strong> raccolti tramite totem, badge, emergenza e anagrafiche
    del Cliente, il <strong>Titolare</strong> è l’azienda Cliente (tenant)
    <?php if ($c): ?>
        — attualmente in contesto: <strong><?php echo e($c['label']); ?></strong>
        <?php if ($c['vat_number'] !== ''): ?> (P.IVA <?php echo e($c['vat_number']); ?>)<?php endif; ?>.
    <?php else: ?>
        — i cui dati anagrafici risultano dal contratto / anagrafica tenant.
    <?php endif; ?>
</p>
<p>
    Per i dati relativi al rapporto commerciale con Core-One (account platform/partner, fatturazione SaaS,
    preventivi HW verso Core-One), il Titolare è
    <strong><?php echo e($core['legal_name']); ?></strong>,
    P.IVA/C.F. <?php echo e($core['vat']); ?>,
    sede <?php echo e($core['address']); ?>,
    PEC <?php echo e($core['pec_email']); ?>,
    email privacy <a href="mailto:<?php echo e($core['privacy_email']); ?>"><?php echo e($core['privacy_email']); ?></a>.
</p>
<p>
    DPO: <?php echo e($core['dpo_contact']); ?>
    Il referente privacy operativo del Cliente (titolare) è gestito dal Cliente nelle proprie impostazioni;
    non è necessariamente lo stesso di Core-One.
</p>

<h2>2. Responsabile / sub-responsabili</h2>
<ul>
    <li>
        In vendita diretta, <strong><?php echo e($core['legal_name']); ?></strong> agisce tipicamente come
        <strong>Responsabile del trattamento</strong> (art. 28) per conto del Cliente quanto all’erogazione cloud HostIQ
        (vedi <a href="<?php echo e(accAppUrl('legal/dpa.php')); ?>">DPA</a>).
    </li>
    <li>
        In canale partner, il Partner è fornitore commerciale / Responsabile verso il Cliente;
        Core-One è <strong>sub-responsabile</strong> dell’infrastruttura
        (vedi <a href="<?php echo e(accAppUrl('legal/dpa-canale.php')); ?>">DPA canale</a>).
    </li>
    <li>
        Hosting infrastruttura: <?php echo e($core['hosting_provider']); ?>
        (<?php echo e($core['hosting_region']); ?>).
    </li>
    <li>
        Ulteriori destinatari (sub-processors del Cliente o del Fornitore, a seconda della configurazione):
        provider di posta del tenant (Microsoft / Google / SMTP), Meta WhatsApp Cloud API se attivata per allerte emergenza,
        eventuali embed YouTube scelti dal Cliente per lo schermo welcome
        <strong>[ELENCO SUB-PROCESSORS AGGIORNATO — DA COMPILARE / ALLEGARE AL DPA]</strong>.
    </li>
</ul>

<h2>3. Categorie di dati e finalità</h2>
<table class="legal-table">
    <thead>
        <tr><th>Categoria</th><th>Esempi</th><th>Finalità</th><th>Base giuridica (bozza)</th></tr>
    </thead>
    <tbody>
        <tr>
            <td>Visitatori / ospiti</td>
            <td>Nome, contatti, referente, sede/cantiere, orari visita, ack privacy</td>
            <td>Gestione accessi, sicurezza persone, emergenza</td>
            <td>Legittimo interesse / obblighi di sicurezza del Titolare; consenso dove richiesto per ack informativa</td>
        </tr>
        <tr>
            <td>Badge RFID / anagrafiche</td>
            <td>Identificativi badge, ruolo (ospite/dipendente/fornitore…), referente</td>
            <td>Controllo accessi e tracciamento presenza</td>
            <td>Esecuzione misure organizzative del Titolare / legittimo interesse</td>
        </tr>
        <tr>
            <td>Utenti applicativi</td>
            <td>Username, email, ruolo, log accessi</td>
            <td>Autenticazione e amministrazione del servizio</td>
            <td>Esecuzione contratto / misure precontrattuali (B2B)</td>
        </tr>
        <tr>
            <td>Fatturazione / preventivi</td>
            <td>Dati fiscali azienda, contatti billing</td>
            <td>Contratto SaaS / HW, adempimenti fiscali</td>
            <td>Contratto; obbligo di legge (conservazione fiscale)</td>
        </tr>
        <tr>
            <td>Log tecnici</td>
            <td>IP, user-agent, audit eventi, esiti invio email</td>
            <td>Sicurezza, debug, accountability</td>
            <td>Legittimo interesse; obbligo art. 32 GDPR</td>
        </tr>
    </tbody>
</table>

<h2>4. Cookie e tecnologie simili</h2>
<p>
    HostIQ utilizza il cookie di sessione tecnico <code>HOSTIQSESSID</code> (HttpOnly, Secure su HTTPS, SameSite=Lax)
    necessario al funzionamento dell’area autenticata e del totem. Non sono presenti cookie di profilazione
    né strumenti di analytics di terze parti.
</p>
<p>
    Se il Cliente carica video YouTube nello schermo welcome, il browser può contattare domini Google/YouTube
    (anche in modalità <em>youtube-nocookie</em>). Tali contenuti devono essere solo video pubblicati dall’azienda Cliente;
    l’uso è sotto responsabilità del Titolare. Font e librerie UI sono self-hosted ove possibile per limitare trasferimenti.
</p>

<h2>5. Conservazione</h2>
<p>
    I dati di visita sono soggetti alla policy di retention configurabile dal Cliente
    (default tipico 365 giorni, poi anonimizzazione o cancellazione — vedi impostazioni privacy).
    I dati fiscali/contrattuali possono essere conservati per i termini di legge
    <strong>[es. 10 anni — DA CONFERMARE CON LEGALE/COMMERCIALISTA]</strong>.
    Log tecnici: <strong>[retention log — DA COMPILARE]</strong>.
</p>

<h2>6. Trasferimenti extra-UE</h2>
<p>
    L’hosting dichiarato è in UE (<?php echo e($core['hosting_provider']); ?>, <?php echo e($core['hosting_region']); ?>).
    L’uso di Microsoft, Google o Meta da parte del Cliente può comportare trasferimenti secondo le condizioni
    di tali fornitori (SCC / Data Privacy Framework ove applicabile)
    <strong>[DA DETTAGLIARE NEL REGISTRO / DPA]</strong>.
</p>

<h2>7. Diritti degli interessati</h2>
<p>
    Gli interessati possono esercitare accesso, rettifica, cancellazione, limitazione, opposizione e portabilità
    rivolgendosi al <strong>Titolare</strong> (Cliente) tramite reception / referente privacy aziendale.
    Il Cliente può usare gli strumenti admin HostIQ (anonimizzazione, retention, export dati) per dare seguito alle richieste.
    Reclamo: Garante per la protezione dei dati personali — <a href="https://www.garanteprivacy.it" rel="noopener">garanteprivacy.it</a>.
</p>

<h2>8. Contatti</h2>
<p>
    Privacy Core-One (infrastruttura / rapporto SaaS):
    <a href="mailto:<?php echo e($core['privacy_email']); ?>"><?php echo e($core['privacy_email']); ?></a>
    · PEC <?php echo e($core['pec_email']); ?>
    · tel. <?php echo e($core['phone']); ?>.
</p>

<p class="legal-note">
    Fine bozza Informativa privacy HostIQ / Core-One — da validare con un avvocato.
    Nessun effetto vincolante finché non sostituita da versione approvata.
</p>
<?php
legalPageEnd();
