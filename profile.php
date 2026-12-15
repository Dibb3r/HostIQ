<?php

declare(strict_types=1);

/**
 * Profilo: cambio password (obbligatorio al primo accesso / dopo reset — stile PrascoSD).
 */
require_once __DIR__ . '/db_connect.php';

$user = accUser();
if (!$user) {
    accRedirect('login.php');
}

hqEnsurePasswordPolicySchema($pdo);
$forcePasswordChange = accMustForcePasswordChange($user) || !empty($_GET['required']);
$error = '';
$ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'update_password');
    if ($action === 'update_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $st = $pdo->prepare('SELECT password, username FROM users WHERE id = ? LIMIT 1');
        $st->execute([(int) $user['id']]);
        $row = $st->fetch() ?: [];
        $stored = (string) ($row['password'] ?? '');
        $username = (string) ($row['username'] ?? $user['username'] ?? '');

        if (!$forcePasswordChange) {
            if ($stored === '' || !password_verify($current, $stored)) {
                $error = 'Password attuale non corretta.';
            }
        }
        if ($error === '' && $newPass !== $confirm) {
            $error = 'Le nuove password non coincidono.';
        } elseif ($error === '' && strlen($newPass) < 8) {
            $error = 'La nuova password deve avere almeno 8 caratteri.';
        } elseif ($error === '' && accPasswordIsInitialForbidden($username, $newPass)) {
            $error = 'Non puoi riusare la password iniziale automatica. Scegline una personale.';
        } elseif ($error === '') {
            $wasForced = $forcePasswordChange;
            accSetUserPassword($pdo, (int) $user['id'], $newPass, true);
            accRefreshSessionUser($pdo);
            if (function_exists('accAudit')) {
                accAudit($pdo, 'user.password', 'user', (int) $user['id'], [
                    'forced' => $wasForced,
                ]);
            }
            if ($wasForced) {
                accFlash('Password aggiornata. Puoi continuare.');
                if (accIsPlatform()) {
                    accRedirect('platform/index.php');
                }
                if (function_exists('accIsPartner') && accIsPartner()) {
                    accRedirect('partner/index.php');
                }
                if (function_exists('hqOnboardingShouldForce') && hqOnboardingShouldForce($pdo)) {
                    accRedirect('admin/onboarding.php');
                }
                accRedirect('index.php');
            }
            $ok = 'Password aggiornata.';
            $forcePasswordChange = false;
            $user = accUser() ?? $user;
        }
    }
}

require __DIR__ . '/includes/layout.php';
accLayoutStart('Profilo', 'profile.php');
?>
<?php if ($ok !== ''): ?>
    <p class="banner is-ok" role="status"><?php echo e($ok); ?></p>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <p class="banner is-err" role="alert"><?php echo e($error); ?></p>
<?php endif; ?>

<?php if ($forcePasswordChange): ?>
<section class="hq-panel" style="max-width:520px">
    <header class="hq-panel-head">
        <div>
            <h2>Cambio password obbligatorio</h2>
            <p>Al primo accesso (o dopo un ripristino) imposta una password personale. Non puoi riusare quella temporanea.</p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="update_password">
        <label>Nuova password<?php echo hqFieldHelp('Scegli una password personale (min. 8 caratteri). Non riusare quella temporanea.'); ?>
            <input type="password" name="new_password" required minlength="8" autocomplete="new-password" autofocus>
        </label>
        <label>Conferma password<?php echo hqFieldHelp('Ripeti la nuova password per conferma.'); ?>
            <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
        </label>
        <button class="btn btn-primary" type="submit">Salva password</button>
    </form>
</section>
<?php else: ?>
<section class="hq-panel" style="max-width:560px">
    <header class="hq-panel-head">
        <div>
            <h2>Il tuo account</h2>
            <p><?php echo e((string) ($user['full_name'] ?? '')); ?> · <?php echo e(accRoleLabel((string) ($user['role'] ?? ''))); ?></p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="update_password">
        <h3 style="margin:0">Cambia password</h3>
        <label>Password attuale<?php echo hqFieldHelp('La password che usi oggi per accedere.'); ?>
            <input type="password" name="current_password" required autocomplete="current-password">
        </label>
        <label>Nuova password<?php echo hqFieldHelp('Nuova password (min. 8 caratteri).'); ?>
            <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
        </label>
        <label>Conferma password<?php echo hqFieldHelp('Ripeti la nuova password per conferma.'); ?>
            <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
        </label>
        <button class="btn btn-primary" type="submit">Aggiorna password</button>
    </form>
</section>
<?php endif; ?>
<?php accLayoutEnd(); ?>
