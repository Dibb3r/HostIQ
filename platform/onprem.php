<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('On-premises', 'platform/tenants.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Installare HostIQ on-premises</h2>
            <p>Checklist per te (Core-One) quando un tenant è marcato On-premises. Il database operativo è sul server del cliente, non su questa piattaforma SaaS.</p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">Torna ai tenant</a>
    </header>

    <ol class="hq-onprem-steps">
        <li>
            <strong>Crea o aggiorna il tenant</strong> in Platform → Tenant, modalità <em>On-premises</em>, e inserisci l’URL HTTPS pubblico del server cliente.
            Quell’indirizzo finisce nelle mail di accesso e nei pass. Senza URL le mail non devono puntare a questa piattaforma.
        </li>
        <li>
            <strong>Prepara la macchina Ubuntu</strong> del cliente (Docker, DNS, TLS sul reverse proxy). Guida tecnica: <code>docs/ONPREM.md</code> nel pacchetto.
        </li>
        <li>
            <strong>Installa lo stack sealed</strong> sul server cliente:
            <pre>sudo bash scripts/install-onprem.sh \
  --url https://hostiq.cliente.example \
  --company "Nome Cliente" \
  --yes</pre>
            Lo script usa <code>docker-compose.onprem.yml</code>, crea il tenant locale e salva le credenziali in <code>hostiq-onprem-credentials.txt</code>.
        </li>
        <li>
            <strong>Crea gli utenti sul server del cliente</strong>, non da questa Platform.
            Gli account creati qui restano nel database SaaS: il login on-prem non li trova.
            Dopo l’installazione, apri <code>https://dominio-cliente/login.php</code>, entra come platform locale e crea gli accessi (o falli creare al company_admin).
        </li>
        <li>
            <strong>Allinea l’URL</strong> se il dominio cambia: aggiorna il tenant SaaS e <code>APP_BASE_URL</code> sul server, poi reinvia le credenziali dal server cliente.
        </li>
        <li>
            <strong>Collaudo</strong>: login sul dominio cliente, branding, sede, kiosk, check-in di prova, posta se serve. Backup dei volumi DB e uploads.
        </li>
    </ol>

    <p class="hq-muted">Riferimento completo di go-live: file <code>docs/ONPREM.md</code> nel repository / pacchetto consegnato.</p>
</section>
<style>
.hq-onprem-steps { margin: 0; padding-left: 1.2rem; display: grid; gap: 14px; }
.hq-onprem-steps pre {
    margin: 8px 0 0;
    padding: 10px 12px;
    background: #0f172a;
    color: #e2e8f0;
    border-radius: 8px;
    overflow: auto;
    font-size: 0.85rem;
}
</style>
<?php
accLayoutEnd();
