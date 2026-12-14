<?php

declare(strict_types=1);

/**
 * Anagrafica Fornitore (Core-One Srl) + campi ancora aperti (hosting, foro, DPO formale).
 * I documenti restano bozza non vincolante finché validati da un avvocato.
 *
 * @return array{
 *   product:string,
 *   licensor_brand:string,
 *   legal_name:string,
 *   vat:string,
 *   address:string,
 *   legal_rep:string,
 *   phone:string,
 *   privacy_email:string,
 *   pec_email:string,
 *   rea:string,
 *   share_capital:string,
 *   dpo_contact:string,
 *   hosting_provider:string,
 *   hosting_region:string,
 *   governing_law:string,
 *   court:string,
 *   draft_version:string,
 *   draft_date:string
 * }
 */
function legalPlaceholders(): array
{
    return [
        'product' => 'HostIQ',
        'licensor_brand' => 'Core-One',
        'legal_name' => 'Core-One Srl',
        'vat' => '18443011004',
        'address' => 'Via Umberto Calosso, 18 – 00155 Roma (RM)',
        'legal_rep' => 'Giuseppe Di Berardino — Amministratore Unico',
        'phone' => '+39 345 2320563',
        'privacy_email' => 'giuseppe.db@core-one.eu',
        'pec_email' => 'coreone@legalmail.it',
        'rea' => 'RM - 1784845',
        'share_capital' => '€ 10.000,00 i.v.',
        'dpo_contact' => '[DPO formale — DA COMPILARE SE NOMINATO; referente attuale: Giuseppe Di Berardino]',
        'hosting_provider' => 'Hetzner',
        'hosting_region' => 'Germania (UE)',
        'governing_law' => 'Italia',
        'court' => 'Roma',
        'draft_version' => '0.1-bozza',
        'draft_date' => '2026-12-14',
    ];
}

/**
 * Anagrafica Cliente (tenant) se c’è un contesto azienda:
 * working company in sessione, oppure ?company_id= per preview platform.
 *
 * @return array{
 *   commercial_name:string,legal_name:string,vat_number:string,tax_code:string,
 *   legal_address:string,legal_city:string,legal_postal:string,legal_country:string,
 *   pec_email:string,sdi_code:string,billing_email:string,deployment_mode:string,
 *   complete:bool,address_line:string,label:string
 * }|null
 */
function legalCustomerParty(): ?array
{
    global $pdo;
    if (!$pdo instanceof PDO || !function_exists('hqCompanyFiscalParty')) {
        return null;
    }

    $co = null;
    $qid = (int) ($_GET['company_id'] ?? 0);
    $user = function_exists('accUser') ? accUser() : null;
    if ($qid > 0 && function_exists('accIsPlatform') && $user && accIsPlatform($user) && function_exists('hqCompanyById')) {
        $co = hqCompanyById($pdo, $qid);
    }
    if (!$co && function_exists('accWorkingCompany')) {
        $co = accWorkingCompany($pdo);
    }
    if (!$co || !is_array($co)) {
        return null;
    }

    $f = hqCompanyFiscalParty($co);
    $parts = array_filter([
        $f['legal_address'],
        trim($f['legal_postal'] . ' ' . $f['legal_city']),
        $f['legal_country'] !== '' ? $f['legal_country'] : null,
    ], static fn($x) => is_string($x) && trim($x) !== '');
    $addressLine = implode(', ', $parts);
    $label = $f['legal_name'] !== ''
        ? $f['legal_name']
        : trim((string) ($co['name'] ?? 'Cliente'));

    return array_merge($f, [
        'commercial_name' => trim((string) ($co['name'] ?? '')),
        'slug' => trim((string) ($co['slug'] ?? '')),
        'address_line' => $addressLine,
        'label' => $label,
    ]);
}

function legalCustomerLabel(?array $c): string
{
    if (!$c) {
        return 'l’entità giuridica titolare dell’account tenant HostIQ';
    }
    $bits = [$c['label']];
    if ($c['vat_number'] !== '') {
        $bits[] = 'P.IVA ' . $c['vat_number'];
    }
    if ($c['tax_code'] !== '' && $c['tax_code'] !== $c['vat_number']) {
        $bits[] = 'CF ' . $c['tax_code'];
    }
    if ($c['address_line'] !== '') {
        $bits[] = $c['address_line'];
    }
    return implode(', ', $bits);
}

function legalDraftBanner(): void
{
    $p = legalPlaceholders();
    $c = legalCustomerParty();
    ?>
    <aside class="legal-draft-banner" role="note">
        <strong>Bozza non vincolante</strong>
        <p>
            Documento modello interno (versione <?php echo e($p['draft_version']); ?>,
            <?php echo e($p['draft_date']); ?>).
            Non costituisce consulenza legale né testo contrattuale definitivo.
            Va revisionato e validato da un avvocato prima di qualsiasi uso commerciale o accettazione da parte dei clienti.
            <?php if ($c): ?>
                <br>Cliente in contesto: <strong><?php echo e($c['label']); ?></strong>
                <?php if ($c['deployment_mode'] === 'onprem'): ?>
                    · modalità <strong>on-premises</strong> (queste bozze SaaS potrebbero non applicare così com’è).
                <?php endif; ?>
            <?php endif; ?>
        </p>
    </aside>
    <?php
}

function legalPageStart(string $title, string $active): void
{
    global $pdo;
    $product = accProductName();
    $theme = accBrandTheme($pdo);
    $p = legalPlaceholders();
    $nav = [
        'index.php' => 'Documenti legali',
        'termini.php' => 'Termini di servizio',
        'dpa.php' => 'DPA (GDPR art. 28)',
    ];
    $qs = '';
    $qid = (int) ($_GET['company_id'] ?? 0);
    if ($qid > 0) {
        $qs = '?company_id=' . $qid;
    }
    ?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="<?php echo e($theme['primary']); ?>">
    <title><?php echo e($title . ' — ' . $product); ?></title>
    <link rel="stylesheet" href="<?php echo e(accAppUrl('css/app.css')); ?>?v=<?php echo e((string) @filemtime(dirname(__DIR__) . '/css/app.css')); ?>">
    <?php echo accBrandThemeStyleHtml($pdo); ?>
    <?php echo accFaviconLinksHtml(); ?>
</head>
<body class="legal-page">
<a class="skip" href="#contenuto">Vai al contenuto</a>
<header class="legal-top">
    <div class="legal-top-inner">
        <a class="brand" href="<?php echo e(accAppUrl('legal/index.php' . $qs)); ?>">
            <?php echo accBrandMarkHtml($pdo); ?>
            <span>
                <strong><?php echo e($product); ?></strong>
                <small><?php echo e($p['licensor_brand']); ?> · Documenti legali (bozza)</small>
            </span>
        </a>
        <nav class="legal-nav" aria-label="Documenti legali">
            <?php foreach ($nav as $href => $label): ?>
                <a class="<?php echo $active === $href ? 'is-on' : ''; ?>" href="<?php echo e(accAppUrl('legal/' . $href . $qs)); ?>"><?php echo e($label); ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
<main class="legal-main content" id="contenuto">
    <?php legalDraftBanner(); ?>
    <article class="legal-doc panel">
        <h1><?php echo e($title); ?></h1>
    <?php
}

function legalPageEnd(): void
{
    $p = legalPlaceholders();
    $c = legalCustomerParty();
    $user = accUser();
    ?>
        <footer class="legal-doc-foot">
            <p>
                Fornitore / Responsabile (bozza):
                <strong><?php echo e($p['legal_name']); ?></strong>
                — P.IVA/C.F. <?php echo e($p['vat']); ?>,
                <?php echo e($p['address']); ?>
                (marchio <?php echo e($p['licensor_brand']); ?> · prodotto <?php echo e($p['product']); ?>).
            </p>
            <?php if ($c): ?>
                <p>
                    Cliente / Titolare (dal tenant):
                    <strong><?php echo e($c['label']); ?></strong>
                    <?php if ($c['vat_number'] !== ''): ?> · P.IVA <?php echo e($c['vat_number']); ?><?php endif; ?>
                    <?php if ($c['address_line'] !== ''): ?> · <?php echo e($c['address_line']); ?><?php endif; ?>
                </p>
            <?php else: ?>
                <p class="muted">
                    Nessun tenant in contesto: apri l’ambiente cliente oppure usa
                    <code>?company_id=…</code> da account platform per anteprima compilata.
                </p>
            <?php endif; ?>
            <p class="muted">
                Anagrafica Fornitore: Core-One Srl (bozza). Ancora aperti: DPO formale.
                Nessun timestamp di accettazione su <code>companies</code>.
            </p>
        </footer>
    </article>
    <p class="legal-back">
        <?php if ($user): ?>
            <a href="<?php echo e(accAppUrl(accIsPlatform($user) ? 'platform/index.php' : 'index.php')); ?>">Torna alla piattaforma</a>
        <?php else: ?>
            <a href="<?php echo e(accAppUrl('login.php')); ?>">Torna al login</a>
        <?php endif; ?>
        ·
        <a href="<?php echo e(accAppUrl('legal/index.php' . (((int) ($_GET['company_id'] ?? 0)) > 0 ? '?company_id=' . (int) $_GET['company_id'] : ''))); ?>">Indice legale</a>
    </p>
</main>
</body>
</html>
    <?php
}
