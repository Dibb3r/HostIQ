<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('company')) {
    http_response_code(403);
    exit('Permesso identità aziendale / admin richiesto.');
}
hqRequireTenantOps();
hqEnsureTenantSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'settings') {
        accSetSetting($pdo, 'company_name', trim((string) ($_POST['company_name'] ?? 'Prasco')) ?: 'Prasco');
        accSetSetting($pdo, 'assembly_point', trim((string) ($_POST['assembly_point'] ?? '')));
        accSetSetting($pdo, 'notify_host', isset($_POST['notify_host']) ? '1' : '0');
        $colors = accSaveBrandColors($pdo, $_POST);
        if (!$colors['ok']) {
            accFlash((string) ($colors['error'] ?? 'Colori non validi.'), 'err');
            accRedirect('admin/settings.php');
        }
        $logoCompanyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
        if (isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1') {
            accClearCompanyLogo($pdo, $logoCompanyId > 0 ? $logoCompanyId : null);
        } elseif (!empty($_FILES['company_logo']) && (int) ($_FILES['company_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = accUploadCompanyLogo($pdo, $_FILES['company_logo'], $logoCompanyId > 0 ? $logoCompanyId : null);
            if (!$up['ok']) {
                accFlash((string) ($up['error'] ?? 'Upload logo non riuscito.'), 'err');
                accRedirect('admin/settings.php');
            }
        }
        accAudit($pdo, 'settings.update', 'settings', null, [
            'company_name' => trim((string) ($_POST['company_name'] ?? '')),
            'assembly_point' => trim((string) ($_POST['assembly_point'] ?? '')),
        ]);
        accFlash('Identità aziendale salvata. La UI usa i Pantone/hex impostati.');
    } elseif ($action === 'privacy') {
        $days = (int) ($_POST['privacy_retention_days'] ?? 365);
        if ($days < 1) {
            $days = 1;
        }
        if ($days > 3650) {
            $days = 3650;
        }
        $mode = ((string) ($_POST['privacy_retention_mode'] ?? 'anonymize')) === 'delete' ? 'delete' : 'anonymize';
        $notice = trim((string) ($_POST['privacy_notice'] ?? ''));
        if (mb_strlen($notice) > 4000) {
            $notice = mb_substr($notice, 0, 4000);
        }
        accSetSetting($pdo, 'privacy_retention_days', (string) $days);
        accSetSetting($pdo, 'privacy_retention_mode', $mode);
        accSetSetting($pdo, 'privacy_notice', $notice);
        accAudit($pdo, 'privacy.settings', 'settings', null, [
            'retention_days' => $days,
            'retention_mode' => $mode,
        ]);
        accFlash('Impostazioni privacy salvate.');
    } elseif ($action === 'privacy_purge') {
        $result = accPurgeExpiredVisits($pdo);
        $verb = ($result['mode'] ?? '') === 'delete' ? 'eliminate' : 'anonimizzate';
        accAudit($pdo, 'privacy.purge', 'visits', null, [
            'mode' => (string) ($result['mode'] ?? ''),
            'days' => (int) ($result['days'] ?? 0),
            'processed' => (int) ($result['processed'] ?? 0),
            'candidates' => (int) ($result['candidates'] ?? 0),
        ]);
        accFlash(
            'Retention eseguita: ' . (int) ($result['processed'] ?? 0) . ' visite ' . $verb
            . ' su ' . (int) ($result['candidates'] ?? 0) . ' candidate (oltre '
            . (int) ($result['days'] ?? 0) . ' giorni).'
        );
    } elseif ($action === 'password') {
        accFlash('Per cambiare la password usa Profilo.', 'err');
        accRedirect('profile.php');
    } elseif ($action === 'user') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($username === '' || $name === '') {
            accFlash('Nome e utente obbligatori.', 'err');
        } elseif ($password !== '' && strlen($password) < 8) {
            accFlash('Password minimo 8 caratteri (oppure lascia vuota).', 'err');
        } else {
            try {
                hqEnsurePasswordPolicySchema($pdo);
                $creds = accCredentialsForNewLocalUser($username, $password);
                $companyId = accWorkingCompanyId();
                $pdo->prepare(
                    'INSERT INTO users (username, password, must_change_password, full_name, email, role, company_id, status)
                     VALUES (?, ?, ?, ?, ?, \'reception\', ?, \'active\')'
                )->execute([
                    $username,
                    $creds['hash'],
                    $creds['must_change'],
                    $name,
                    $email !== '' ? $email : null,
                    $companyId > 0 ? $companyId : null,
                ]);
                $newId = (int) $pdo->lastInsertId();
                if ($newId > 0 && function_exists('hqSyncPersonFromUser')) {
                    hqSyncPersonFromUser($pdo, $newId);
                }
                accAudit($pdo, 'user.create', 'user', $newId, [
                    'username' => $username,
                    'role' => 'reception',
                    'source' => 'settings',
                ]);
                $msg = 'Utente reception creato. Password temporanea: ' . $creds['password'];
                $mail = hqNotifyNewAccountCredentials(
                    $pdo,
                    $email,
                    $name,
                    $username,
                    $creds['password'],
                    'welcome',
                    $companyId > 0 ? $companyId : null
                );
                accFlash(hqAppendCredentialEmailNotice($msg, $mail, 'welcome'));
            } catch (Throwable $e) {
                accFlash('Utente già presente.', 'err');
            }
        }
    }
    accRedirect('admin/settings.php');
}

$theme = accBrandTheme($pdo);
$logoUrl = accCompanyLogoUrl($pdo);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Identità aziendale', 'admin/settings.php');
?>
<form class="stack" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="settings">

    <h2>Azienda</h2>
    <label>Nome azienda (in portineria / totem)<?php echo hqFieldHelp('Nome mostrato su totem, reception e comunicazioni di questa azienda.'); ?>
        <input name="company_name" maxlength="120" value="<?php echo e(accCompany($pdo)); ?>">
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
            <label>Logo aziendale (PNG / JPG / WEBP, max 4 MB)<?php echo hqFieldHelp('Logo usato in console, totem e nelle email di questa azienda.'); ?>
                <input type="file" name="company_logo" accept="image/png,image/jpeg,image/webp">
            </label>
            <p class="hint">Usato in console, totem e in tutte le email destinate a questa azienda.</p>
            <?php if ($logoUrl !== ''): ?>
                <label class="choice">
                    <input type="checkbox" name="remove_logo" value="1">
                    <span>Rimuovi logo caricato (torna al mark HostIQ)<?php echo hqFieldHelp('Elimina il logo caricato e ripristina il marchio HostIQ predefinito.'); ?></span>
                </label>
            <?php endif; ?>
        </div>
    </div>

    <h2>Colori brand (Pantone → UI)</h2>
    <p class="lead" style="margin-top:0">Inserisci il codice Pantone ricevuto dal cliente e l’hex equivalente. HostIQ applica primario/secondario a bottoni, focus, mail e totem. Per nuove grafiche generate, usa questi stessi hex.</p>
    <div class="brand-color-grid">
        <label>Pantone primario<?php echo hqFieldHelp('Codice Pantone del colore primario (riferimento grafico del cliente).'); ?>
            <input name="brand_primary_pantone" maxlength="80" placeholder="es. Pantone 7488 C" value="<?php echo e($theme['primary_pantone']); ?>" data-opens-color="set-primary-picker">
        </label>
        <label>Hex primario<?php echo hqFieldHelp('Colore primario in esadecimale (#RRGGBB). Usato su bottoni, focus, mail e totem.'); ?>
            <span class="color-field">
                <input type="color" id="set-primary-picker" name="brand_primary_hex_picker" value="<?php echo e($theme['primary']); ?>" data-sync-hex="brand_primary_hex" aria-label="Selettore primario">
                <input name="brand_primary_hex" id="brand_primary_hex" maxlength="7" pattern="#?[0-9A-Fa-f]{3,6}" value="<?php echo e($theme['primary']); ?>" required>
            </span>
        </label>
        <label>Pantone secondario<?php echo hqFieldHelp('Codice Pantone del colore secondario / grigio brand.'); ?>
            <input name="brand_secondary_pantone" maxlength="80" placeholder="es. Pantone Cool Gray 10 C" value="<?php echo e($theme['secondary_pantone']); ?>" data-opens-color="set-secondary-picker">
        </label>
        <label>Hex secondario<?php echo hqFieldHelp('Colore secondario in esadecimale, per contrasti e dettagli UI.'); ?>
            <span class="color-field">
                <input type="color" id="set-secondary-picker" name="brand_secondary_hex_picker" value="<?php echo e($theme['secondary']); ?>" data-sync-hex="brand_secondary_hex" aria-label="Selettore secondario">
                <input name="brand_secondary_hex" id="brand_secondary_hex" maxlength="7" pattern="#?[0-9A-Fa-f]{3,6}" value="<?php echo e($theme['secondary']); ?>" required>
            </span>
        </label>
    </div>
    <div class="brand-swatches" aria-hidden="true">
        <span style="background:<?php echo e($theme['primary']); ?>"></span>
        <span style="background:<?php echo e($theme['primary_dark']); ?>"></span>
        <span style="background:<?php echo e($theme['secondary']); ?>"></span>
    </div>

    <label>Punto di raccolta<?php echo hqFieldHelp('Luogo di raduno in caso di emergenza, mostrato in evacuazione / sicurezza.'); ?>
        <input name="assembly_point" maxlength="255" value="<?php echo e(accAssemblyPoint($pdo)); ?>">
    </label>
    <label class="choice">
        <input type="checkbox" name="notify_host" value="1" <?php echo accSetting($pdo, 'notify_host', '1') === '1' ? 'checked' : ''; ?>>
        <span>Avvisa il referente per email quando l'ospite entra<?php echo hqFieldHelp('Invia una email al referente interno al check-in dell’ospite.'); ?></span>
    </label>
    <button class="btn btn-primary" type="submit">Salva identità</button>
</form>

<h2>Privacy e retention</h2>
<form class="stack" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="privacy">
    <p class="lead" style="margin-top:0">Testo mostrato al totem al check-in, giorni di conservazione e azione sulle visite scadute (anonimizzazione o cancellazione).</p>
    <label>Giorni di retention<?php echo hqFieldHelp('Quanti giorni conservare i dati delle visite chiuse prima di anonimizzare o eliminare.'); ?>
        <input name="privacy_retention_days" type="number" min="1" max="3650" required
               value="<?php echo e((string) accPrivacyRetentionDays($pdo)); ?>">
    </label>
    <label>Azione a scadenza<?php echo hqFieldHelp('Cosa fare sulle visite scadute: anonimizzare i dati personali oppure eliminarle.'); ?>
        <select name="privacy_retention_mode">
            <?php $retMode = accPrivacyRetentionMode($pdo); ?>
            <option value="anonymize" <?php echo $retMode === 'anonymize' ? 'selected' : ''; ?>>Anonimizza i dati personali</option>
            <option value="delete" <?php echo $retMode === 'delete' ? 'selected' : ''; ?>>Elimina le visite scadute</option>
        </select>
    </label>
    <label>Testo informativa (vuoto = testo predefinito)<?php echo hqFieldHelp('Testo privacy mostrato al totem in check-in. Vuoto = testo predefinito HostIQ.'); ?>
        <textarea name="privacy_notice" rows="5" maxlength="4000"><?php echo e(accSetting($pdo, 'privacy_notice', '')); ?></textarea>
    </label>
    <button class="btn btn-primary" type="submit">Salva privacy</button>
</form>
<form class="stack" method="post" onsubmit="return confirm('Eseguire ora la retention sulle visite scadute?');">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="privacy_purge">
    <p class="hint">Equivale a <code>php scripts/privacy_retention.php</code>. Non tocca le presenze ancora aperte.</p>
    <button class="btn" type="submit">Esegui retention ora</button>
</form>

<h2>Password account</h2>
<p class="hint">Gestione password (cambio obbligatorio al primo accesso / dopo reset) come in PrascoSD.</p>
<p><a class="btn" href="<?php echo e(accAppUrl('profile.php')); ?>">Apri Profilo</a></p>

<h2>Utente reception</h2>
<form class="stack" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="user">
    <label>Nome<?php echo hqFieldHelp('Nome e cognome dell’operatore reception.'); ?> <input name="full_name" required maxlength="160"></label>
    <label>Utente<?php echo hqFieldHelp('Username di accesso (univoco).'); ?> <input name="username" required maxlength="80"></label>
    <label>Email<?php echo hqFieldHelp('Se valorizzata, può ricevere le credenziali di primo accesso.'); ?> <input name="email" type="email" maxlength="190" placeholder="Opzionale — per invio credenziali"></label>
    <label>Password (opzionale)<?php echo hqFieldHelp('Se vuota viene generata una password temporanea casuale. Al primo accesso dovrà cambiarla.'); ?>
        <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Vuoto = password casuale">
    </label>
    <button class="btn" type="submit">Crea utente</button>
</form>
<?php accLayoutEnd(); ?>
