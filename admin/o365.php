<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('meetings')) {
    http_response_code(403);
    exit('Permesso riunioni / admin richiesto.');
}
hqRequireTenantOps();

$cfg = hqO365Config($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'save') {
        hqO365Save($pdo, [
            'tenant_id' => $_POST['tenant_id'] ?? '',
            'client_id' => $_POST['client_id'] ?? '',
            'client_secret' => $_POST['client_secret'] ?? '',
            'mail_from' => $_POST['mail_from'] ?? '',
            'enabled' => !empty($_POST['enabled']),
        ], true);
        accFlash('Configurazione Office 365 salvata.');
    } elseif ($action === 'test') {
        hqO365Save($pdo, [
            'tenant_id' => $_POST['tenant_id'] ?? '',
            'client_id' => $_POST['client_id'] ?? '',
            'client_secret' => $_POST['client_secret'] ?? '',
            'mail_from' => $_POST['mail_from'] ?? '',
            'enabled' => true,
        ], true);
        $test = hqO365TestConnection($pdo);
        if ($test['ok']) {
            accSetSetting($pdo, 'o365_enabled', '1');
            accFlash('Connessione OK: ' . ($test['display_name'] ?? 'casella verificata') . '.');
        } else {
            accFlash((string) ($test['error'] ?? 'Test fallito'), 'err');
        }
    } elseif ($action === 'disable') {
        accSetSetting($pdo, 'o365_enabled', '0');
        accFlash('Office 365 disattivato.', 'ok');
    }
    accRedirect('admin/o365.php');
}

$cfg = hqO365Config($pdo);
$product = accProductName();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Office 365', 'admin/o365.php');
?>
<section class="hq-hero o365-hero">
    <div>
        <p class="hq-kicker"><?php echo e($product); ?> · Microsoft Entra</p>
        <h2 class="hq-title">Autenticazione aziendale</h2>
        <p class="hq-lead">Una sola registrazione app per l’azienda: sale, calendari e mail di invito partono dalla casella Office 365 del cliente. Nessun Mailgun.</p>
    </div>
    <div class="hq-stat-grid">
        <article class="hq-stat">
            <span>Stato</span>
            <strong><?php echo $cfg['enabled'] && $cfg['configured'] ? 'Attivo' : ($cfg['configured'] ? 'Configurato' : 'Da collegare'); ?></strong>
        </article>
        <article class="hq-stat">
            <span>Ultimo test</span>
            <strong><?php echo $cfg['last_ok_at'] !== '' ? e(accFormatWhen($cfg['last_ok_at'])) : '—'; ?></strong>
        </article>
    </div>
</section>

<?php if ($cfg['last_error'] !== ''): ?>
    <p class="banner is-err"><?php echo e($cfg['last_error']); ?></p>
<?php endif; ?>

<section class="hq-panel o365-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Chiavi Entra ID (app registration)</h2>
            <p>In Azure crea un’app (tipo applicazione / client credentials). Permission Application consigliate: <code>Mail.Send</code>, <code>Calendars.ReadWrite</code>, <code>Place.Read.All</code>, <code>User.Read.All</code> — poi Admin consent.</p>
        </div>
    </header>

    <form class="stack o365-form" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <div class="hq-form-grid">
            <label>Directory (tenant) ID
                <input name="tenant_id" required maxlength="64" value="<?php echo e($cfg['tenant_id']); ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" spellcheck="false">
            </label>
            <label>Application (client) ID
                <input name="client_id" required maxlength="64" value="<?php echo e($cfg['client_id']); ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" spellcheck="false">
            </label>
            <label>Client secret
                <input name="client_secret" type="password" maxlength="255" value="" autocomplete="new-password" placeholder="<?php echo $cfg['client_secret'] !== '' ? 'Lascia vuoto per mantenere il secret attuale' : 'Incolla il valore del secret'; ?>">
                <?php if ($cfg['client_secret'] !== ''): ?>
                    <span class="hq-muted">Salvato: <?php echo e(hqO365MaskSecret($cfg['client_secret'])); ?></span>
                <?php endif; ?>
            </label>
            <label>Casella mittente (UPN / email)
                <input name="mail_from" type="email" required maxlength="190" value="<?php echo e($cfg['mail_from']); ?>" placeholder="riunioni@azienda.it">
            </label>
        </div>
        <label class="choice">
            <input type="checkbox" name="enabled" value="1" <?php echo $cfg['enabled'] ? 'checked' : ''; ?>>
            <span>Attiva invio mail e sync calendari con questa app</span>
        </label>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit" name="action" value="save">Salva</button>
            <button class="btn" type="submit" name="action" value="test">Salva e verifica connessione</button>
            <?php if ($cfg['enabled']): ?>
                <button class="btn" type="submit" name="action" value="disable">Disattiva</button>
            <?php endif; ?>
            <a class="btn" href="<?php echo e(accAppUrl('admin/branches.php')); ?>">Gestisci sedi</a>
            <a class="btn" href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">Gestisci sale</a>
        </div>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Cosa fa questa connessione</h2>
            <p>HostIQ usa le credenziali solo lato server (client credentials). Gli utenti reception non vedono i secret.</p>
        </div>
    </header>
    <ul class="o365-list">
        <li>Inviti riunione e badge QR partono dalla casella aziendale indicata.</li>
        <li>Le sale possono collegare l’email della resource mailbox Office 365.</li>
        <li>Le sedi create qui alimentano «Persone in sede» e i totem — non serve più PrascoSD.</li>
    </ul>
</section>
<?php accLayoutEnd(); ?>
