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
        'privacy_email' => 'privacy@core-one.eu',
        'pec_email' => 'coreone@legalmail.it',
        'rea' => 'RM - 1784845',
        'share_capital' => '€ 10.000,00 i.v.',
        'dpo_contact' => 'DPO non nominato. Contatto privacy Core-One: privacy@core-one.eu. Il referente privacy del Cliente (titolare) è indicato nelle impostazioni del tenant.',
        'hosting_provider' => 'Hetzner',
        'hosting_region' => 'Germania (UE)',
        'governing_law' => 'Italia',
        'court' => 'Roma',
        'draft_version' => '0.2-bozza',
        'draft_date' => '2026-12-14',
    ];
}

/**
 * Fornitore commerciale verso il Cliente (partner di canale oppure Core-One diretto).
 * In canale, Core-One resta sub-responsabile infrastruttura (hqLegalInfrastructureParty).
 *
 * @return array<string,mixed>
 */
function legalProviderParty(): array
{
    global $pdo;
    $core = legalPlaceholders();
    if ($pdo instanceof PDO && function_exists('hqLegalCommercialParty')) {
        $co = null;
        $qid = (int) ($_GET['company_id'] ?? 0);
        $user = function_exists('accUser') ? accUser() : null;
        if ($qid > 0 && function_exists('hqCompanyById')) {
            if (($user && function_exists('accIsPlatform') && accIsPlatform($user))
                || ($user && function_exists('accIsPartner') && accIsPartner($user) && function_exists('hqPartnerOwnsCompany')
                    && hqPartnerOwnsCompany($pdo, accUserPartnerId($user), $qid))) {
                $co = hqCompanyById($pdo, $qid);
            }
        }
        if (!$co && function_exists('accWorkingCompany')) {
            $co = accWorkingCompany($pdo);
        }
        $comm = hqLegalCommercialParty($pdo, $co);
        if (($comm['mode'] ?? '') === 'partner') {
            return array_merge($core, [
                'channel' => 'partner',
                'licensor_brand' => (string) $comm['brand'],
                'legal_name' => (string) $comm['legal_name'],
                'vat' => (string) ($comm['vat'] !== '' ? $comm['vat'] : '[P.IVA partner — DA COMPILARE]'),
                'address' => (string) ($comm['address'] !== '' ? $comm['address'] : '[Sede partner — DA COMPILARE]'),
                'privacy_email' => (string) ($comm['privacy_email'] !== '' ? $comm['privacy_email'] : $core['privacy_email']),
                'pec_email' => (string) ($comm['pec_email'] !== '' ? $comm['pec_email'] : ''),
                'phone' => (string) ($comm['phone'] !== '' ? $comm['phone'] : ''),
                'legal_rep' => '[Rappresentante legale partner — DA COMPILARE]',
                'partner_id' => (int) ($comm['partner_id'] ?? 0),
                'firm_name' => (string) ($comm['firm_name'] ?? ''),
                'infra' => function_exists('hqLegalInfrastructureParty') ? hqLegalInfrastructureParty() : $core,
            ]);
        }
    }
    return array_merge($core, [
        'channel' => 'direct',
        'partner_id' => 0,
        'infra' => null,
    ]);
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
    if ($qid > 0 && function_exists('hqCompanyById') && $user) {
        $allow = (function_exists('accIsPlatform') && accIsPlatform($user))
            || (function_exists('accIsPartner') && accIsPartner($user)
                && function_exists('hqPartnerOwnsCompany')
                && hqPartnerOwnsCompany($pdo, accUserPartnerId($user), $qid));
        if ($allow) {
            $co = hqCompanyById($pdo, $qid);
        }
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
    $p = legalProviderParty();
    $c = legalCustomerParty();
    ?>
    <aside class="legal-draft-banner" role="note">
        <strong>Bozza non vincolante</strong>
        <p>
            Documento modello interno (versione <?php echo e($p['draft_version']); ?>,
            <?php echo e($p['draft_date']); ?>).
            Non costituisce consulenza legale né testo contrattuale definitivo.
            Va revisionato e validato da un avvocato prima di qualsiasi uso commerciale o accettazione da parte dei clienti.
            <?php if (($p['channel'] ?? '') === 'partner'): ?>
                <br>Canale <strong>vendite indirette</strong>: fornitore commerciale
                <strong><?php echo e((string) $p['legal_name']); ?></strong>;
                infrastruttura HostIQ = <strong>Core-One</strong> (sub-responsabile).
            <?php endif; ?>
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
    $p = legalProviderParty();
    $nav = [
        'index.php' => 'Documenti legali',
        'privacy.php' => 'Informativa privacy',
        'termini.php' => 'Termini di servizio',
        'dpa.php' => 'DPA (GDPR art. 28)',
        'dpa-canale.php' => 'DPA canale (partner)',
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
                <small><?php echo e((string) $p['licensor_brand']); ?> · Documenti legali (bozza)</small>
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
    $p = legalProviderParty();
    $c = legalCustomerParty();
    $user = accUser();
    $infra = $p['infra'] ?? null;
    ?>
        <footer class="legal-doc-foot">
            <p>
                Fornitore commerciale / Responsabile verso il Cliente (bozza):
                <strong><?php echo e((string) $p['legal_name']); ?></strong>
                — P.IVA/C.F. <?php echo e((string) $p['vat']); ?>,
                <?php echo e((string) $p['address']); ?>
                (marchio <?php echo e((string) $p['licensor_brand']); ?> · prodotto <?php echo e((string) $p['product']); ?>).
            </p>
            <?php if (($p['channel'] ?? '') === 'partner' && is_array($infra)): ?>
                <p>
                    Sub-responsabile infrastruttura HostIQ:
                    <strong><?php echo e((string) $infra['legal_name']); ?></strong>
                    (<?php echo e((string) $infra['brand']); ?>)
                    — P.IVA <?php echo e((string) $infra['vat']); ?>,
                    <?php echo e((string) $infra['address']); ?>.
                    Hosting: <?php echo e((string) $infra['hosting_provider']); ?>
                    (<?php echo e((string) $infra['hosting_region']); ?>).
                </p>
            <?php endif; ?>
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
                    <code>?company_id=…</code> da account platform/partner per anteprima compilata.
                </p>
            <?php endif; ?>
            <p class="muted">
                Bozza canale: vendita diretta = Core-One; vendita indiretta = partner + Core-One sub-processor.
                Validare con un avvocato. L’accettazione Termini/DPA da parte del Responsabile azienda è registrata sul tenant quando prevista.
            </p>
        </footer>
    </article>
    <p class="legal-back">
        <?php if ($user): ?>
            <?php
            $back = 'index.php';
            if (function_exists('accIsPlatform') && accIsPlatform($user)) {
                $back = 'platform/index.php';
            } elseif (function_exists('accIsPartner') && accIsPartner($user)) {
                $back = 'partner/index.php';
            }
            ?>
            <a href="<?php echo e(accAppUrl($back)); ?>">Torna alla piattaforma</a>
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
