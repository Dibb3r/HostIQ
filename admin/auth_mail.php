<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('meetings')) {
    http_response_code(403);
    exit('Permesso riunioni / admin richiesto.');
}
hqRequireTenantOps();
hqEnsureTenantSchema($pdo);

$tab = strtolower(trim((string) ($_GET['tab'] ?? hqMailProvider($pdo) ?: 'microsoft')));
if (!in_array($tab, hqMailProviderIds(), true)) {
    $tab = 'microsoft';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'save');
    $provider = strtolower(trim((string) ($_POST['provider'] ?? $tab)));
    if (!in_array($provider, hqMailProviderIds(), true)) {
        $provider = 'microsoft';
    }

    if ($action === 'disable_all') {
        hqMailDeactivateAll($pdo);
        accFlash('Autenticazione aziendale disattivata.');
        accRedirect('admin/auth_mail.php?tab=' . rawurlencode($provider));
    }

    $arm = in_array($action, ['test', 'activate', 'send_test'], true);

    if ($provider === 'microsoft') {
        hqO365Save($pdo, [
            'tenant_id' => $_POST['tenant_id'] ?? '',
            'client_id' => $_POST['client_id'] ?? '',
            'client_secret' => $_POST['client_secret'] ?? '',
            'mail_from' => $_POST['mail_from'] ?? '',
            'enabled' => $arm || (hqMailProvider($pdo) === 'microsoft'),
        ], true);
        if ($action === 'test') {
            $test = hqO365TestConnection($pdo);
            if ($test['ok']) {
                hqMailActivateProvider($pdo, 'microsoft');
                accFlash('Connessione Microsoft OK: ' . ($test['display_name'] ?? 'casella verificata') . '.');
            } else {
                accFlash((string) ($test['error'] ?? 'Test fallito'), 'err');
            }
        } elseif ($action === 'activate') {
            $cfg = hqO365Config($pdo);
            if (!$cfg['configured']) {
                accFlash('Completa Tenant ID, Client ID, secret e casella mittente.', 'err');
            } else {
                hqMailActivateProvider($pdo, 'microsoft');
                accFlash('Microsoft 365 attivato come provider posta.');
            }
        } elseif ($action === 'send_test') {
            // gestito sotto, dopo save provider
        } else {
            accFlash('Configurazione Microsoft 365 salvata.');
        }
    } elseif ($provider === 'google') {
        hqGoogleMailSave($pdo, [
            'service_json' => $_POST['service_json'] ?? '',
            'client_email' => $_POST['client_email'] ?? '',
            'private_key' => $_POST['private_key'] ?? '',
            'mail_from' => $_POST['mail_from'] ?? '',
            'enabled' => $arm || (hqMailProvider($pdo) === 'google'),
        ], true);
        if ($action === 'test') {
            $test = hqGoogleMailTestConnection($pdo);
            if ($test['ok']) {
                hqMailActivateProvider($pdo, 'google');
                accFlash('Connessione Google OK: ' . ($test['display_name'] ?? 'casella verificata') . '.');
            } else {
                accFlash((string) ($test['error'] ?? 'Test fallito'), 'err');
            }
        } elseif ($action === 'activate') {
            $cfg = hqGoogleMailConfig($pdo);
            if (!$cfg['configured']) {
                accFlash('Incolla il JSON del service account (o client email + private key) e la casella mittente.', 'err');
            } else {
                hqMailActivateProvider($pdo, 'google');
                accFlash('Google Workspace attivato come provider posta.');
            }
        } elseif ($action === 'send_test') {
            // gestito sotto
        } else {
            accFlash('Configurazione Google Workspace salvata.');
        }
    } else {
        hqSmtpMailSave($pdo, [
            'host' => $_POST['host'] ?? '',
            'port' => $_POST['port'] ?? 587,
            'encryption' => $_POST['encryption'] ?? 'tls',
            'username' => $_POST['username'] ?? '',
            'password' => $_POST['password'] ?? '',
            'mail_from' => $_POST['mail_from'] ?? '',
            'mail_from_name' => $_POST['mail_from_name'] ?? '',
            'enabled' => $arm || (hqMailProvider($pdo) === 'smtp'),
        ], true);
        if ($action === 'test') {
            $test = hqSmtpMailTestConnection($pdo);
            if ($test['ok']) {
                hqMailActivateProvider($pdo, 'smtp');
                accFlash('Connessione SMTP OK: ' . ($test['display_name'] ?? 'server verificato') . '. (Non invia mail: usa «Invia prova».)');
            } else {
                accFlash((string) ($test['error'] ?? 'Test fallito'), 'err');
            }
        } elseif ($action === 'activate') {
            $cfg = hqSmtpMailConfig($pdo);
            if (!$cfg['configured']) {
                accFlash('Completa host SMTP e casella mittente.', 'err');
            } else {
                hqMailActivateProvider($pdo, 'smtp');
                accFlash('SMTP attivato come provider posta.');
            }
        } elseif ($action === 'send_test') {
            // gestito sotto
        } else {
            accFlash('Configurazione SMTP salvata.');
        }
    }

    if ($action === 'send_test') {
        hqMailActivateProvider($pdo, $provider);
        $me = accUser();
        $to = strtolower(trim((string) ($me['email'] ?? '')));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            accFlash('Il tuo utente non ha un’email valida: non posso inviarti la prova.', 'err');
            accRedirect('admin/auth_mail.php?tab=' . rawurlencode($provider));
        }
        if (!hqMailIsReady($pdo)) {
            accFlash(hqMailNotReadyMessage($pdo), 'err');
            accRedirect('admin/auth_mail.php?tab=' . rawurlencode($provider));
        }
        $product = accProductName();
        $when = date('d/m/Y H:i');
        $company = function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null;
        $cname = is_array($company) ? (string) ($company['name'] ?? 'azienda') : 'azienda';
        $subject = $product . ' · prova posta «' . $cname . '»';
        $text = "Questa è una mail di prova inviata il {$when} dal provider {$provider} dell’azienda «{$cname}».\n"
            . "Se la ricevi, la posta del tenant è operativa.\n";
        $html = '<p>Questa è una mail di prova inviata il <strong>' . e($when) . '</strong>.</p>'
            . '<p>Provider: <strong>' . e($provider) . '</strong> · Azienda: <strong>' . e($cname) . '</strong>.</p>'
            . '<p>Se la ricevi (anche in spam), la posta del cliente è operativa.</p>';
        $res = hqMailSend($pdo, $to, $subject, $text, $html, [], 'tenant_mail_test');
        if (!empty($res['ok'])) {
            accFlash('Mail di prova inviata a ' . $to . '. Controlla anche spam. Comparirà in Platform → Log email.');
        } else {
            accFlash((string) ($res['error'] ?? 'Invio prova non riuscito'), 'err');
        }
        accRedirect('admin/auth_mail.php?tab=' . rawurlencode($provider));
    }

    accRedirect('admin/auth_mail.php?tab=' . rawurlencode($provider));
}

$status = hqMailProviderStatus($pdo);
$o365 = hqO365Config($pdo);
$google = hqGoogleMailConfig($pdo);
$smtp = hqSmtpMailConfig($pdo);
$product = accProductName();
$activeErr = '';
if ($tab === 'microsoft') {
    $activeErr = $o365['last_error'];
} elseif ($tab === 'google') {
    $activeErr = $google['last_error'];
} else {
    $activeErr = $smtp['last_error'];
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Autenticazione aziendale', 'admin/auth_mail.php');
?>
<section class="hq-hero o365-hero">
    <div>
        <p class="hq-kicker"><?php echo e($product); ?> · Posta aziendale</p>
        <h2 class="hq-title">Autenticazione aziendale</h2>
        <p class="hq-lead">
            Configura la posta <strong>di questa azienda</strong> (Microsoft 365, Google Workspace o SMTP del cliente).
            Non usare l’SMTP Core-One: quello resta in Platform → Posta Core-One.
            Un solo provider attivo: inviti, emergenza e notifiche del tenant partono da qui.
        </p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat">
            <span>Provider</span>
            <strong><?php echo e($status['label']); ?></strong>
        </article>
        <article class="hq-stat">
            <span>Stato</span>
            <strong><?php echo e($status['status']); ?></strong>
        </article>
        <article class="hq-stat">
            <span>Dettaglio</span>
            <strong><?php echo e($status['detail']); ?></strong>
        </article>
    </div>
</section>

<?php if ($activeErr !== ''): ?>
    <p class="banner is-err"><?php echo e($activeErr); ?></p>
<?php endif; ?>

<nav class="auth-mail-tabs" aria-label="Provider posta">
    <?php foreach (hqMailProviderIds() as $id): ?>
        <a class="btn<?php echo $tab === $id ? ' btn-primary' : ''; ?>" href="<?php echo e(accAppUrl('admin/auth_mail.php?tab=' . rawurlencode($id))); ?>">
            <?php echo e(hqMailProviderLabel($id)); ?>
            <?php if ($status['provider'] === $id && $status['ready']): ?>
                <span class="hq-chip">attivo</span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'microsoft'): ?>
<section class="hq-panel o365-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Microsoft 365 / Entra ID</h2>
            <p>App registration (client credentials). Permission Application: <code>Mail.Send</code>, <code>Calendars.ReadWrite</code>, <code>User.Read.All</code> — poi Admin consent. Abilita anche calendari sale.</p>
        </div>
    </header>
    <form class="stack o365-form" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="provider" value="microsoft">
        <div class="hq-form-grid">
            <label>Directory (tenant) ID<?php echo hqFieldHelp('ID della directory Azure AD (Directory/tenant ID) dell’organizzazione Microsoft 365.'); ?>
                <input name="tenant_id" required maxlength="64" value="<?php echo e($o365['tenant_id']); ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" spellcheck="false">
            </label>
            <label>Application (client) ID<?php echo hqFieldHelp('Application (client) ID dell’app registration con permesso Mail.Send.'); ?>
                <input name="client_id" required maxlength="64" value="<?php echo e($o365['client_id']); ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" spellcheck="false">
            </label>
            <label>Client secret<?php echo hqFieldHelp('Secret dell’app. Lascia vuoto in modifica per mantenere quello già salvato.'); ?>
                <input name="client_secret" type="password" maxlength="255" value="" autocomplete="new-password" placeholder="<?php echo $o365['client_secret'] !== '' ? 'Lascia vuoto per mantenere il secret attuale' : 'Incolla il valore del secret'; ?>">
                <?php if ($o365['client_secret'] !== ''): ?>
                    <span class="hq-muted">Salvato: <?php echo e(hqO365MaskSecret($o365['client_secret'])); ?></span>
                <?php endif; ?>
            </label>
            <label>Casella mittente (UPN / email)<?php echo hqFieldHelp('Casella Microsoft da cui partono le email (UPN o indirizzo).'); ?>
                <input name="mail_from" type="email" required maxlength="190" value="<?php echo e($o365['mail_from']); ?>" placeholder="riunioni@azienda.it">
            </label>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit" name="action" value="save">Salva</button>
            <button class="btn" type="submit" name="action" value="test">Salva e verifica</button>
            <button class="btn" type="submit" name="action" value="activate">Attiva questo provider</button>
            <button class="btn" type="submit" name="action" value="send_test">Invia prova a me</button>
        </div>
    </form>
</section>
<?php elseif ($tab === 'google'): ?>
<section class="hq-panel o365-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Google Workspace</h2>
            <p>Crea un service account in Google Cloud, abilita <strong>domain-wide delegation</strong>, in Admin Console autorizza gli scope <code>https://www.googleapis.com/auth/gmail.send</code> e <code>…/gmail.readonly</code>. La casella mittente è l’utente impersonato.</p>
        </div>
    </header>
    <form class="stack o365-form" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="provider" value="google">
        <label>JSON service account (incolla il file chiave)<?php echo hqFieldHelp('Incolla il JSON della chiave service account Google. In alternativa usa email e private key sotto.'); ?>
            <textarea name="service_json" rows="6" spellcheck="false" placeholder='{"type":"service_account","client_email":"...","private_key":"-----BEGIN PRIVATE KEY-----\n..."}'></textarea>
            <span class="hq-muted">In alternativa compila client email e private key sotto. Lascia vuoto il JSON se aggiorni solo la casella.</span>
        </label>
        <div class="hq-form-grid">
            <label>Client email (service account)<?php echo hqFieldHelp('Email del service account (…@….iam.gserviceaccount.com).'); ?>
                <input name="client_email" maxlength="190" value="<?php echo e($google['client_email']); ?>" placeholder="hostiq@progetto.iam.gserviceaccount.com" spellcheck="false">
            </label>
            <label>Casella mittente (utente Workspace)<?php echo hqFieldHelp('Utente Workspace impersonato come mittente delle email.'); ?>
                <input name="mail_from" type="email" required maxlength="190" value="<?php echo e($google['mail_from']); ?>" placeholder="riunioni@azienda.it">
            </label>
        </div>
        <label>Private key (PEM)<?php echo hqFieldHelp('Chiave privata PEM del service account. Lascia vuoto per mantenere quella salvata.'); ?>
            <textarea name="private_key" rows="4" spellcheck="false" placeholder="<?php echo $google['private_key'] !== '' ? 'Lascia vuoto per mantenere la chiave attuale' : '-----BEGIN PRIVATE KEY-----'; ?>"></textarea>
            <?php if ($google['private_key'] !== ''): ?>
                <span class="hq-muted">Salvata: <?php echo e(hqGoogleMailMaskKey($google['private_key'])); ?></span>
            <?php endif; ?>
        </label>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit" name="action" value="save">Salva</button>
            <button class="btn" type="submit" name="action" value="test">Salva e verifica</button>
            <button class="btn" type="submit" name="action" value="activate">Attiva questo provider</button>
            <button class="btn" type="submit" name="action" value="send_test">Invia prova a me</button>
        </div>
    </form>
</section>
<?php else: ?>
<section class="hq-panel o365-panel">
    <header class="hq-panel-head">
        <div>
            <h2>SMTP generico</h2>
            <p>Per hosting, relay o app password (es. smtp.gmail.com / smtp.office365.com). Solo invio mail — niente sync calendari sale. «Verifica» controlla solo login; «Invia prova» spedisce davvero una mail.</p>
        </div>
    </header>
    <form class="stack o365-form" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="provider" value="smtp">
        <div class="hq-form-grid">
            <label>Host<?php echo hqFieldHelp('Hostname del server SMTP (es. smtp.azienda.it).'); ?>
                <input name="host" required maxlength="190" value="<?php echo e($smtp['host']); ?>" placeholder="smtp.azienda.it" spellcheck="false">
            </label>
            <label>Porta<?php echo hqFieldHelp('Porta SMTP tipica: 587 (STARTTLS) o 465 (SSL).'); ?>
                <input name="port" type="number" min="1" max="65535" required value="<?php echo (int) $smtp['port']; ?>">
            </label>
            <label>Crittografia<?php echo hqFieldHelp('Tipo di cifratura della connessione SMTP.'); ?>
                <select name="encryption">
                    <option value="tls" <?php echo $smtp['encryption'] === 'tls' ? 'selected' : ''; ?>>STARTTLS (587)</option>
                    <option value="ssl" <?php echo $smtp['encryption'] === 'ssl' ? 'selected' : ''; ?>>SSL/TLS (465)</option>
                    <option value="none" <?php echo $smtp['encryption'] === 'none' ? 'selected' : ''; ?>>Nessuna</option>
                </select>
            </label>
            <label>Username<?php echo hqFieldHelp('Utente SMTP. Opzionale se il relay è aperto o filtrato per IP.'); ?>
                <input name="username" maxlength="190" value="<?php echo e($smtp['username']); ?>" placeholder="Opzionale se il relay è open/IP" autocomplete="off">
            </label>
            <label>Password<?php echo hqFieldHelp('Password o app password SMTP. Lascia vuoto per mantenere quella salvata.'); ?>
                <input name="password" type="password" maxlength="255" value="" autocomplete="new-password" placeholder="<?php echo $smtp['password'] !== '' ? 'Lascia vuoto per mantenere la password attuale' : 'Password o app password'; ?>">
                <?php if ($smtp['password'] !== ''): ?>
                    <span class="hq-muted">Salvata: <?php echo e(hqSmtpMaskPassword($smtp['password'])); ?></span>
                <?php endif; ?>
            </label>
            <label>Casella mittente<?php echo hqFieldHelp('Indirizzo From usato nelle email in uscita. Su Aruba di solito deve coincidere con lo username (o un alias autorizzato).'); ?>
                <input name="mail_from" type="email" required maxlength="190" value="<?php echo e($smtp['mail_from']); ?>" placeholder="noreply@azienda.it">
            </label>
            <label>Nome mittente<?php echo hqFieldHelp('Nome visualizzato accanto all’indirizzo From.'); ?>
                <input name="mail_from_name" maxlength="120" value="<?php echo e($smtp['mail_from_name']); ?>" placeholder="<?php echo e($product); ?>">
            </label>
        </div>
        <?php
        $smtpUser = strtolower(trim((string) ($smtp['username'] ?? '')));
        $smtpFrom = strtolower(trim((string) ($smtp['mail_from'] ?? '')));
        if ($smtpUser !== '' && $smtpFrom !== '' && $smtpUser !== $smtpFrom):
            ?>
            <p class="banner is-err" role="status">
                Username (<strong><?php echo e($smtpUser); ?></strong>) e casella mittente (<strong><?php echo e($smtpFrom); ?></strong>) sono diversi.
                Su Aruba l’invio spesso fallisce o viene scartato: allinea il mittente allo username (o usa un alias autorizzato).
            </p>
        <?php endif; ?>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit" name="action" value="save">Salva</button>
            <button class="btn" type="submit" name="action" value="test">Salva e verifica</button>
            <button class="btn" type="submit" name="action" value="activate">Attiva questo provider</button>
            <button class="btn" type="submit" name="action" value="send_test">Invia prova a me</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Note</h2>
            <p>I secret restano solo lato server. Gli utenti reception non li vedono.</p>
        </div>
        <?php if ($status['ready']): ?>
            <form method="post" class="btn-row">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="provider" value="<?php echo e($tab); ?>">
                <button class="btn" type="submit" name="action" value="disable_all">Disattiva provider attivo</button>
            </form>
        <?php endif; ?>
    </header>
    <ul class="o365-list">
        <li><strong>Microsoft 365</strong> — mail Graph + (futuro) eventi calendario sulle resource mailbox.</li>
        <li><strong>Google Workspace</strong> — mail Gmail API ora; sync Calendar sale in un secondo step.</li>
        <li><strong>SMTP</strong> — solo consegna messaggi (inviti, emergenza, notifiche host).</li>
        <li>Mailgun resta eventuale fallback da env HostIQ, non dalla console cliente.</li>
    </ul>
    <div class="btn-row" style="margin-top:1rem">
        <a class="btn" href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Gestisci sedi</a>
        <a class="btn" href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">Gestisci sale</a>
    </div>
</section>
<?php accLayoutEnd(); ?>
