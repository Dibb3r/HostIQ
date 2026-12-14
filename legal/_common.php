<?php

declare(strict_types=1);

/**
 * Placeholder societari / hosting UE — da sostituire prima della validazione legale.
 * Non sono dati verificati: restano marcati come bozza.
 *
 * @return array{
 *   product:string,
 *   licensor_brand:string,
 *   legal_name:string,
 *   vat:string,
 *   address:string,
 *   privacy_email:string,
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
        'legal_name' => '[RAGIONE SOCIALE — DA COMPILARE]',
        'vat' => '[P.IVA / CF — DA COMPILARE]',
        'address' => '[SEDE LEGALE NELL’UE — DA COMPILARE]',
        'privacy_email' => '[EMAIL PRIVACY — DA COMPILARE]',
        'dpo_contact' => '[CONTATTO DPO / REFERENTE PRIVACY — DA COMPILARE, SE NOMINATO]',
        'hosting_provider' => '[FORNITORE HOSTING UE — DA COMPILARE]',
        'hosting_region' => '[REGIONE / PAESE UE DI TRATTAMENTO — DA COMPILARE]',
        'governing_law' => 'Italia',
        'court' => '[FORO COMPETENTE — DA COMPILARE]',
        'draft_version' => '0.1-bozza',
        'draft_date' => '2026-12-14',
    ];
}

function legalDraftBanner(): void
{
    $p = legalPlaceholders();
    ?>
    <aside class="legal-draft-banner" role="note">
        <strong>Bozza non vincolante</strong>
        <p>
            Documento modello interno (versione <?php echo e($p['draft_version']); ?>,
            <?php echo e($p['draft_date']); ?>).
            Non costituisce consulenza legale né testo contrattuale definitivo.
            Va revisionato e validato da un avvocato prima di qualsiasi uso commerciale o accettazione da parte dei clienti.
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
        <a class="brand" href="<?php echo e(accAppUrl('legal/index.php')); ?>">
            <?php echo accBrandMarkHtml($pdo); ?>
            <span>
                <strong><?php echo e($product); ?></strong>
                <small><?php echo e($p['licensor_brand']); ?> · Documenti legali (bozza)</small>
            </span>
        </a>
        <nav class="legal-nav" aria-label="Documenti legali">
            <?php foreach ($nav as $href => $label): ?>
                <a class="<?php echo $active === $href ? 'is-on' : ''; ?>" href="<?php echo e(accAppUrl('legal/' . $href)); ?>"><?php echo e($label); ?></a>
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
    $user = accUser();
    ?>
        <footer class="legal-doc-foot">
            <p>
                Titolare / Fornitore (bozza):
                <strong><?php echo e($p['legal_name']); ?></strong>
                (marchio commerciale <?php echo e($p['licensor_brand']); ?>).
                Prodotto: <?php echo e($p['product']); ?>.
            </p>
            <p class="muted">
                Placeholder aperti: sede, P.IVA, email privacy, DPO, hosting UE, foro.
                Nessun timestamp di accettazione su <code>companies</code> (schema non presente).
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
        <a href="<?php echo e(accAppUrl('legal/index.php')); ?>">Indice legale</a>
    </p>
</main>
</body>
</html>
    <?php
}
