<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();

$platformMailScope = 0; // Posta Core-One = settings globali, mai del tenant
$notifyEmail = hqPlatformNotifyEmail($pdo);
$notifyName = hqPlatformNotifyName($pdo);
$smtp = hqSmtpMailConfig($pdo, $platformMailScope);
$status = hqMailProviderStatus($pdo, $platformMailScope);
$product = accProductName();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save_notify') {
            $res = hqPlatformNotifySave(
                $pdo,
                (string) ($_POST['platform_notify_email'] ?? ''),
                (string) ($_POST['platform_notify_name'] ?? '')
            );
            if (empty($res['ok'])) {
                throw new InvalidArgumentException((string) ($res['error'] ?? 'Salvataggio non riuscito.'));
            }
            accFlash('Email notifiche Core-One salvata: ' . hqPlatformNotifyEmail($pdo));
        } elseif ($action === 'test_notify') {
            $res = hqPlatformNotifySave(
                $pdo,
                (string) ($_POST['platform_notify_email'] ?? $notifyEmail),
                (string) ($_POST['platform_notify_name'] ?? $notifyName)
            );
            if (empty($res['ok'])) {
                throw new InvalidArgumentException((string) ($res['error'] ?? 'Email non valida.'));
            }
            $test = hqPlatformNotifySendTest($pdo);
            if (empty($test['ok'])) {
                throw new InvalidArgumentException((string) ($test['error'] ?? 'Test non inviato.'));
            }
            accFlash('Mail di prova inviata a ' . (string) ($test['to'] ?? '') . '. Controlla la casella (anche spam).');
        } elseif ($action === 'save_smtp' || $action === 'test_smtp' || $action === 'activate_smtp') {
            hqSmtpMailSave($pdo, [
                'host' => $_POST['host'] ?? '',
                'port' => $_POST['port'] ?? 587,
                'encryption' => $_POST['encryption'] ?? 'tls',
                'username' => $_POST['username'] ?? '',
                'password' => $_POST['password'] ?? '',
                'mail_from' => $_POST['mail_from'] ?? '',
                'mail_from_name' => $_POST['mail_from_name'] ?? '',
                'enabled' => true,
            ], true, $platformMailScope);
            if ($action === 'test_smtp') {
                $test = hqSmtpMailTestConnection($pdo, $platformMailScope);
                if (empty($test['ok'])) {
                    throw new InvalidArgumentException((string) ($test['error'] ?? 'Verifica SMTP fallita.'));
                }
                hqMailSetSetting($pdo, 'smtp_mail_last_ok_at', date('Y-m-d H:i:s'), $platformMailScope);
                hqMailSetSetting($pdo, 'smtp_mail_last_error', '', $platformMailScope);
                accFlash('SMTP verificato.');
            } elseif ($action === 'activate_smtp') {
                $test = hqSmtpMailTestConnection($pdo, $platformMailScope);
                if (empty($test['ok'])) {
                    throw new InvalidArgumentException((string) ($test['error'] ?? 'Attiva solo dopo verifica OK.'));
                }
                hqMailActivateProvider($pdo, 'smtp', $platformMailScope);
                accFlash('SMTP Core-One attivo per le notifiche di piattaforma.');
            } else {
                accFlash('Parametri SMTP Core-One salvati.');
            }
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('platform/mail.php');
}

$notifyEmail = hqPlatformNotifyEmail($pdo);
$notifyName = hqPlatformNotifyName($pdo);
$smtp = hqSmtpMailConfig($pdo, $platformMailScope);
$status = hqMailProviderStatus($pdo, $platformMailScope);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Posta Core-One', 'platform/mail.php');
?>
<section class="hq-hero">
    <div>
        <p class="hq-kicker">Platform · notifiche operative</p>
        <h2 class="hq-title">La tua casella HostIQ</h2>
        <p class="hq-lead">
            Qui imposti <strong>dove devono arrivarti</strong> le mail di piattaforma
            (preventivi, alert piano, rinnovi, eventi tenant) e <strong>con quale SMTP</strong> HostIQ le invia.
            Non è la posta del cliente: è la tua, Core-One.
        </p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat">
            <span>Notifiche a</span>
            <strong><?php echo $notifyEmail !== '' ? e($notifyEmail) : 'non impostata'; ?></strong>
        </article>
        <article class="hq-stat">
            <span>Invio</span>
            <strong><?php echo e((string) ($status['label'] ?: 'nessun provider')); ?></strong>
        </article>
        <article class="hq-stat">
            <span>Stato</span>
            <strong><?php echo !empty($status['ready']) ? 'pronto' : 'da configurare'; ?></strong>
        </article>
    </div>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>1. Dove ricevo le notifiche</h2>
            <p>
                Indirizzo Core-One (es. <code>support@core-one.eu</code>).
                Le mail le leggi in Webmail Aruba / Outlook — HostIQ non ha una inbox.
            </p>
        </div>
    </header>
    <form class="stack" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <div class="hq-form-grid">
            <label>Email notifiche Platform<?php echo hqFieldHelp('Casella dove arrivano le notifiche operative della piattaforma.'); ?>
                <input name="platform_notify_email" type="email" required maxlength="190"
                       value="<?php echo e($notifyEmail); ?>"
                       placeholder="support@core-one.eu" autocomplete="off">
            </label>
            <label>Nome visualizzato<?php echo hqFieldHelp('Nome mostrato come destinatario / firma nelle prove di notifica.'); ?>
                <input name="platform_notify_name" maxlength="120"
                       value="<?php echo e($notifyName); ?>"
                       placeholder="Core-One · HostIQ">
            </label>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit" name="action" value="save_notify">Salva destinatario</button>
            <button class="btn" type="submit" name="action" value="test_notify">Salva e invia prova a me</button>
        </div>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>2. Come HostIQ invia (SMTP Aruba)</h2>
            <p>
                Stesso account <code>support@core-one.eu</code> come mittente.
                Senza questo passaggio le notifiche non partono.
                Valori tipici Aruba dominio: host <code>smtps.aruba.it</code>, porta <code>465</code>, crittografia <strong>ssl</strong>.
            </p>
        </div>
    </header>
    <?php if (!empty($status['detail'])): ?>
        <p class="hint">Provider attuale: <?php echo e((string) $status['detail']); ?></p>
    <?php endif; ?>
    <?php if ($smtp['last_error'] !== ''): ?>
        <p class="banner is-err" role="alert">Ultimo errore SMTP: <?php echo e($smtp['last_error']); ?></p>
    <?php endif; ?>
    <form class="stack" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <div class="hq-form-grid">
            <label>Host<?php echo hqFieldHelp('Server SMTP in uscita (es. smtps.aruba.it).'); ?>
                <input name="host" required maxlength="190" value="<?php echo e($smtp['host'] !== '' ? $smtp['host'] : 'smtps.aruba.it'); ?>" spellcheck="false">
            </label>
            <label>Porta<?php echo hqFieldHelp('Porta SMTP tipica: 465 (SSL) o 587 (STARTTLS).'); ?>
                <input name="port" type="number" min="1" max="65535" required value="<?php echo (int) ($smtp['port'] ?: 465); ?>">
            </label>
            <label>Crittografia<?php echo hqFieldHelp('Tipo di cifratura della connessione SMTP.'); ?>
                <select name="encryption">
                    <?php
                    $enc = $smtp['encryption'] !== '' ? $smtp['encryption'] : 'ssl';
                    foreach (['ssl' => 'SSL/TLS (465)', 'tls' => 'STARTTLS (587)', 'none' => 'Nessuna'] as $k => $lab):
                        ?>
                        <option value="<?php echo e($k); ?>" <?php echo $enc === $k ? 'selected' : ''; ?>><?php echo e($lab); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Username<?php echo hqFieldHelp('Utente della casella SMTP.'); ?>
                <input name="username" maxlength="190" value="<?php echo e($smtp['username'] !== '' ? $smtp['username'] : 'support@core-one.eu'); ?>" autocomplete="off">
            </label>
            <label>Password casella<?php echo hqFieldHelp('Password della casella. Lascia vuoto per mantenere quella salvata.'); ?>
                <input name="password" type="password" maxlength="255" value="" autocomplete="new-password"
                       placeholder="<?php echo $smtp['password'] !== '' ? 'Lascia vuoto per mantenere' : 'Password Aruba o password per app'; ?>">
                <?php if ($smtp['password'] !== ''): ?>
                    <span class="hq-muted">Salvata: <?php echo e(hqSmtpMaskPassword($smtp['password'])); ?></span>
                <?php endif; ?>
            </label>
            <label>Mittente (From)<?php echo hqFieldHelp('Indirizzo From delle email inviate da HostIQ Platform.'); ?>
                <input name="mail_from" type="email" required maxlength="190"
                       value="<?php echo e($smtp['mail_from'] !== '' ? $smtp['mail_from'] : 'support@core-one.eu'); ?>">
            </label>
            <label>Nome mittente<?php echo hqFieldHelp('Nome visualizzato accanto all’indirizzo From.'); ?>
                <input name="mail_from_name" maxlength="120"
                       value="<?php echo e($smtp['mail_from_name'] !== '' ? $smtp['mail_from_name'] : $product . ' · Core-One'); ?>">
            </label>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit" name="action" value="save_smtp">Salva SMTP</button>
            <button class="btn" type="submit" name="action" value="test_smtp">Salva e verifica SMTP</button>
            <button class="btn" type="submit" name="action" value="activate_smtp">Attiva SMTP</button>
        </div>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Ordine consigliato</h2>
            <ol>
                <li>Salva <strong>support@core-one.eu</strong> al punto 1.</li>
                <li>Compila SMTP Aruba al punto 2 → Verifica → Attiva.</li>
                <li>Torna al punto 1 → <strong>Salva e invia prova a me</strong> → apri Webmail Aruba.</li>
                <li>Poi configuriamo destinatari cliente/partner (Gmail di test).</li>
            </ol>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/email_logs.php')); ?>">Vedi log email</a>
            <a class="btn" href="<?php echo e(accAppUrl('platform/system_logs.php')); ?>">Log sistema</a>
            <a class="btn" href="<?php echo e(accAppUrl('platform/index.php')); ?>">Dashboard</a>
        </div>
    </header>
</section>
<?php
accLayoutEnd();
