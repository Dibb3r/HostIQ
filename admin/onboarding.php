<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin()) {
    http_response_code(403);
    exit('Solo un responsabile azienda può aprire il wizard di configurazione.');
}
hqRequireTenantOps();

$companyId = accWorkingCompanyId();
if ($companyId <= 0) {
    accFlash('Nessuna azienda attiva.', 'err');
    accRedirect(accIsPlatform() ? 'platform/tenants.php' : 'index.php');
}

$isPlatform = accIsPlatform();
$alreadyDone = hqOnboardingCompleted($pdo, $companyId);
$steps = ['brand', 'branch', 'gate', 'mail'];
$step = strtolower(trim((string) ($_GET['step'] ?? 'brand')));
if (!in_array($step, $steps, true)) {
    $step = 'brand';
}

hqEnsureRoomsSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'skip' && $isPlatform) {
            // Platform: entra in console senza segnare il flag (il cliente dovrà completare).
            accFlash('Hai saltato il wizard: la console è aperta. Il responsabile azienda lo vedrà al primo accesso.');
            accRedirect('admin/console.php');
        }

        if ($action === 'complete') {
            $status = hqOnboardingStatus($pdo);
            if (!$status['can_complete']) {
                accFlash('Completa identità, almeno una sede e un ingresso prima di chiudere.', 'err');
                accRedirect('admin/onboarding.php?step=brand');
            }
            hqOnboardingSetCompleted($pdo, $companyId, true);
            accFlash('Configurazione iniziale completata.');
            accRedirect('admin/console.php');
        }

        if ($action === 'save_brand') {
            $name = trim((string) ($_POST['company_name'] ?? ''));
            if ($name === '') {
                throw new InvalidArgumentException('Nome azienda obbligatorio.');
            }
            accSetSetting($pdo, 'company_name', $name);
            $colors = accSaveBrandColors($pdo, $_POST);
            if (!$colors['ok']) {
                throw new InvalidArgumentException((string) ($colors['error'] ?? 'Colori non validi.'));
            }
            // Allinea anche il nome tenant se diverso
            $pdo->prepare('UPDATE companies SET name = ? WHERE id = ?')->execute([$name, $companyId]);
            if (isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1') {
                accClearCompanyLogo($pdo, $companyId);
            } elseif (!empty($_FILES['company_logo']) && (int) ($_FILES['company_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = accUploadCompanyLogo($pdo, $_FILES['company_logo'], $companyId);
                if (empty($up['ok'])) {
                    throw new InvalidArgumentException((string) ($up['error'] ?? 'Upload logo non riuscito.'));
                }
            }
            $msg = 'Identità salvata.';
            if (!$isPlatform && hqOnboardingSyncIfReady($pdo, $companyId)) {
                $msg .= ' Console sbloccata (posta opzionale).';
            }
            accFlash($msg);
            accRedirect('admin/onboarding.php?step=branch');
        }

        if ($action === 'save_branch') {
            hqSaveBranch($pdo, [
                'company_id' => $companyId,
                'name' => $_POST['name'] ?? '',
                'code' => $_POST['code'] ?? '',
                'address' => $_POST['address'] ?? '',
                'is_hq' => true,
                'status' => 'active',
                'site_kind' => $_POST['site_kind'] ?? 'office',
            ]);
            $msg = 'Sede creata.';
            if (!$isPlatform && hqOnboardingSyncIfReady($pdo, $companyId)) {
                $msg .= ' Console sbloccata (posta opzionale).';
            }
            accFlash($msg);
            accRedirect('admin/onboarding.php?step=gate');
        }

        if ($action === 'save_gate') {
            $branches = hqLocalBranches($pdo, true);
            if (!$branches) {
                throw new InvalidArgumentException('Crea prima una sede.');
            }
            $branchId = (int) ($_POST['sd_branch_id'] ?? 0);
            if ($branchId <= 0) {
                $branchId = (int) $branches[0]['id'];
            }
            accSaveGate(
                $pdo,
                (string) ($_POST['name'] ?? ''),
                $branchId,
                null,
                (string) ($_POST['camera_facing'] ?? 'environment')
            );
            $msg = 'Ingresso creato.';
            if (!$isPlatform && hqOnboardingSyncIfReady($pdo, $companyId)) {
                $msg .= ' Console sbloccata: la posta aziendale resta opzionale.';
            }
            accFlash($msg);
            accRedirect('admin/onboarding.php?step=mail');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
        accRedirect('admin/onboarding.php?step=' . rawurlencode($step));
    }
    accRedirect('admin/onboarding.php?step=' . rawurlencode($step));
}

// Tenant già con sede/ingresso/identità (es. creati da partner/seed): sblocca senza secondo click.
if (!$alreadyDone && !$isPlatform && hqOnboardingSyncIfReady($pdo, $companyId)) {
    $alreadyDone = true;
    accFlash('Configurazione base già presente: console sbloccata. Puoi chiudere il wizard o impostare la posta.');
}

$status = hqOnboardingStatus($pdo);
$theme = accBrandTheme($pdo);
$logoUrl = accCompanyLogoUrl($pdo, $companyId > 0 ? $companyId : null);
$branches = hqLocalBranches($pdo, false);
$mailProvider = function_exists('hqMailProvider') ? hqMailProvider($pdo) : '';
$mailLabel = $mailProvider !== '' && function_exists('hqMailProviderLabel')
    ? hqMailProviderLabel($mailProvider)
    : '';

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Primo accesso', 'admin/onboarding.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker">Configurazione iniziale</p>
        <h2 class="hq-title">Avvia HostIQ per la tua azienda</h2>
        <p class="hq-lead">Quattro passaggi: identità, una sede, un ingresso e (opzionale) la posta aziendale. Poi apri la console.</p>
    </div>
</section>

<?php if ($alreadyDone): ?>
    <p class="banner is-ok">Onboarding già completato. Puoi rivedere i passaggi o tornare alla <a href="<?php echo e(accAppUrl('admin/console.php')); ?>">console</a>.</p>
<?php elseif ($isPlatform): ?>
    <p class="banner hq-tenant-banner">Stai configurando un tenant come platform. Puoi completare il wizard oppure saltarlo: il responsabile azienda lo rifarà al primo accesso.</p>
<?php elseif (!empty($status['can_complete'])): ?>
    <p class="banner is-ok">Identità, sede e ingresso sono pronti. Conferma qui sotto per aprire la console (oppure verranno sbloccati al prossimo salvataggio).</p>
<?php else: ?>
    <p class="note">Completa identità, almeno una sede e un ingresso per sbloccare la console. La posta aziendale è opzionale.</p>
<?php endif; ?>

<nav class="hq-onboard-steps" aria-label="Passaggi onboarding">
    <?php
    $labels = [
        'brand' => '1. Identità',
        'branch' => '2. Sede',
        'gate' => '3. Ingresso',
        'mail' => '4. Posta',
    ];
    $doneMap = [
        'brand' => $status['brand_ok'],
        'branch' => $status['branch_ok'],
        'gate' => $status['gate_ok'],
        'mail' => $status['mail_ok'],
    ];
    foreach ($labels as $key => $lab):
        $cls = 'hq-onboard-step';
        if ($key === $step) {
            $cls .= ' is-on';
        }
        if ($doneMap[$key]) {
            $cls .= ' is-done';
        }
        ?>
        <a class="<?php echo e($cls); ?>" href="<?php echo e(accAppUrl('admin/onboarding.php?step=' . $key)); ?>">
            <?php echo e($lab); ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($step === 'brand'): ?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Identità aziendale</h2>
            <p>Nome, logo e colori usati su totem, console e mail destinate all’azienda.</p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('admin/settings.php')); ?>">Identità completa</a>
    </header>
    <form class="stack" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save_brand">
        <label>Nome azienda<?php echo hqFieldHelp('Nome visualizzato su totem, console e mail di questa azienda.'); ?>
            <input name="company_name" required maxlength="120" value="<?php echo e(accCompany($pdo)); ?>">
        </label>
        <div class="brand-logo-row">
            <div class="brand-logo-preview">
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?php echo e($logoUrl); ?>" alt="Logo aziendale">
                <?php else: ?>
                    <span class="muted">Nessun logo caricato</span>
                <?php endif; ?>
            </div>
            <div class="stack" style="flex:1">
                <label>Logo aziendale (PNG / JPG / WEBP, max 4 MB)<?php echo hqFieldHelp('Logo in console, totem e email destinate all’azienda.'); ?>
                    <input type="file" name="company_logo" accept="image/png,image/jpeg,image/webp">
                </label>
                <p class="hint">Compare in console, totem e in tutte le email all’azienda.</p>
                <?php if ($logoUrl !== ''): ?>
                    <label class="choice">
                        <input type="checkbox" name="remove_logo" value="1">
                        <span>Rimuovi logo caricato<?php echo hqFieldHelp('Elimina il logo e ripristina il marchio HostIQ.'); ?></span>
                    </label>
                <?php endif; ?>
            </div>
        </div>
        <div class="hq-form-grid brand-color-grid">
            <label>Hex primario<?php echo hqFieldHelp('Colore primario (#RRGGBB) per bottoni, focus, mail e totem.'); ?>
                <span class="color-field">
                    <input type="color" id="ob-primary-picker" name="brand_primary_hex_picker" value="<?php echo e($theme['primary']); ?>" data-sync-hex="brand_primary_hex" aria-label="Selettore colore primario">
                    <input name="brand_primary_hex" id="brand_primary_hex" maxlength="7" pattern="#?[0-9A-Fa-f]{3,6}" required value="<?php echo e($theme['primary']); ?>">
                </span>
            </label>
            <label>Hex secondario<?php echo hqFieldHelp('Colore secondario per contrasti e dettagli UI.'); ?>
                <span class="color-field">
                    <input type="color" id="ob-secondary-picker" name="brand_secondary_hex_picker" value="<?php echo e($theme['secondary']); ?>" data-sync-hex="brand_secondary_hex" aria-label="Selettore colore secondario">
                    <input name="brand_secondary_hex" id="brand_secondary_hex" maxlength="7" pattern="#?[0-9A-Fa-f]{3,6}" required value="<?php echo e($theme['secondary']); ?>">
                </span>
            </label>
            <label>Pantone primario<?php echo hqFieldHelp('Codice Pantone del colore primario (riferimento grafico).'); ?>
                <input name="brand_primary_pantone" maxlength="80" value="<?php echo e($theme['primary_pantone']); ?>" placeholder="Opzionale" data-opens-color="ob-primary-picker">
            </label>
            <label>Pantone secondario<?php echo hqFieldHelp('Codice Pantone del colore secondario.'); ?>
                <input name="brand_secondary_pantone" maxlength="80" value="<?php echo e($theme['secondary_pantone']); ?>" placeholder="Opzionale" data-opens-color="ob-secondary-picker">
            </label>
        </div>
        <div class="brand-swatches" aria-hidden="true">
            <span style="background:<?php echo e($theme['primary']); ?>"></span>
            <span style="background:<?php echo e($theme['primary_dark']); ?>"></span>
            <span style="background:<?php echo e($theme['secondary']); ?>"></span>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Salva e continua</button>
            <?php if ($status['brand_ok']): ?>
                <a class="btn" href="<?php echo e(accAppUrl('admin/onboarding.php?step=branch')); ?>">Avanti</a>
            <?php endif; ?>
        </div>
    </form>
</section>
<?php endif; ?>

<?php if ($step === 'branch'): ?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Almeno una sede</h2>
            <p>Serve per presenti, ingressi e sale. <?php echo (int) $status['branch_count']; ?> sede/i già configurate.</p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Gestisci sedi</a>
    </header>
    <?php if ($status['branch_ok']): ?>
        <ul class="hq-onboard-list">
            <?php foreach ($branches as $b): ?>
                <li>
                    <strong><?php echo e($b['name']); ?></strong>
                    · <?php echo e(hqSiteLexicon((string) ($b['site_kind'] ?? 'office'))['branch_label']); ?>
                    <?php if ($b['address'] !== ''): ?> — <?php echo e($b['address']); ?><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="btn-row">
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/onboarding.php?step=gate')); ?>">Continua</a>
        </div>
    <?php else: ?>
        <form class="stack" method="post">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <input type="hidden" name="action" value="save_branch">
            <div class="hq-form-grid">
                <label>Nome sede<?php echo hqFieldHelp('Nome della sede o del cantiere principale da creare ora.'); ?>
                    <input name="name" required maxlength="160" placeholder="Es. Sede Milano / Cantiere Nord">
                </label>
                <label>Codice<?php echo hqFieldHelp('Sigla breve opzionale (es. MI).'); ?>
                    <input name="code" maxlength="32" placeholder="Opzionale">
                </label>
                <label>Tipo sede<?php echo hqFieldHelp('Ufficio, magazzino o cantiere: stessi flussi, testi e grafica totem diversi.'); ?>
                    <select name="site_kind">
                        <option value="office">Ufficio</option>
                        <option value="warehouse">Magazzino</option>
                        <option value="cantiere">Cantiere</option>
                    </select>
                </label>
                <label>Indirizzo<?php echo hqFieldHelp('Indirizzo della sede (opzionale).'); ?>
                    <input name="address" maxlength="255" placeholder="Opzionale">
                </label>
            </div>
            <button class="btn btn-primary" type="submit">Crea sede principale</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($step === 'gate'): ?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Primo ingresso (totem)</h2>
            <p>Ogni tablet ha un ingresso collegato a una sede. <?php echo (int) $status['gate_count']; ?> ingresso/i attivi.</p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('admin/gates.php')); ?>">Gestisci ingressi</a>
    </header>
    <?php if (!$status['branch_ok']): ?>
        <p class="banner is-err">Crea prima una sede, poi l’ingresso.</p>
        <a class="btn" href="<?php echo e(accAppUrl('admin/onboarding.php?step=branch')); ?>">Torna alle sedi</a>
    <?php elseif ($status['gate_ok']): ?>
        <p class="banner is-ok">Hai già almeno un ingresso. Puoi aggiungerne altri dalla pagina Ingressi.</p>
        <div class="btn-row">
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/onboarding.php?step=mail')); ?>">Continua</a>
        </div>
    <?php else: ?>
        <form class="stack" method="post">
            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
            <input type="hidden" name="action" value="save_gate">
            <label>Nome ingresso<?php echo hqFieldHelp('Nome del totem / punto di accesso (es. Portineria).'); ?>
                <input name="name" required maxlength="120" placeholder="Es. Portineria">
            </label>
            <label>Sede<?php echo hqFieldHelp('Sede a cui collegare questo ingresso.'); ?>
                <select name="sd_branch_id" required>
                    <?php foreach ($branches as $b): ?>
                        <?php if (($b['status'] ?? 'active') !== 'active') {
                            continue;
                        } ?>
                        <option value="<?php echo (int) $b['id']; ?>"><?php echo e($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Fotocamera del tablet<?php echo hqFieldHelp('Di solito posteriore in portineria; frontale su PC di prova.'); ?>
                <select name="camera_facing">
                    <option value="environment" selected>Posteriore</option>
                    <option value="user">Frontale</option>
                </select>
            </label>
            <button class="btn btn-primary" type="submit">Crea ingresso</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($step === 'mail'): ?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Autenticazione / posta aziendale</h2>
            <p>Microsoft 365, Google Workspace o SMTP: un provider per inviti, emergenza e notifiche. Consigliato, non obbligatorio per chiudere il wizard.</p>
        </div>
    </header>
    <?php if ($status['mail_ok']): ?>
        <p class="banner is-ok">Provider attivo: <?php echo e($mailLabel !== '' ? $mailLabel : $mailProvider); ?>.</p>
    <?php else: ?>
        <p class="note">Nessun provider attivo. Puoi configurarlo ora o più tardi dalla console.</p>
    <?php endif; ?>
    <div class="btn-row">
        <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/auth_mail.php')); ?>">Apri autenticazione aziendale</a>
        <a class="btn" href="<?php echo e(accAppUrl('admin/onboarding.php?step=brand')); ?>">Torna all’inizio</a>
    </div>
</section>
<?php endif; ?>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Chiusura</h2>
            <p>
                Obbligatori: identità <?php echo $status['brand_ok'] ? '✓' : '·'; ?>,
                sede <?php echo $status['branch_ok'] ? '✓' : '·'; ?>,
                ingresso <?php echo $status['gate_ok'] ? '✓' : '·'; ?>.
                Posta: <?php echo $status['mail_ok'] ? 'configurata' : 'opzionale'; ?>.
            </p>
        </div>
    </header>
    <div class="btn-row">
        <?php if ($alreadyDone): ?>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('admin/console.php')); ?>">Vai alla console</a>
        <?php elseif ($status['can_complete']): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="complete">
                <button class="btn btn-primary" type="submit">Completa e apri console</button>
            </form>
        <?php else: ?>
            <button class="btn btn-primary" type="button" disabled>Completa (mancano passaggi)</button>
        <?php endif; ?>
        <?php if ($isPlatform && !$alreadyDone): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="skip">
                <button class="btn" type="submit">Salta (solo platform)</button>
            </form>
        <?php endif; ?>
        <?php if (!$alreadyDone && $isPlatform): ?>
            <a class="btn" href="<?php echo e(accAppUrl('admin/console.php')); ?>">Vai alla console</a>
        <?php endif; ?>
    </div>
</section>
<?php accLayoutEnd(); ?>
