<?php

declare(strict_types=1);

/**
 * Profilo: cambio password (obbligatorio al primo accesso / dopo reset).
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
    if ($action === 'save_locale' && !$forcePasswordChange) {
        $locale = hqNormalizeLocale((string) ($_POST['locale'] ?? 'it'), false);
        try {
            $pdo->prepare('UPDATE users SET locale = ? WHERE id = ?')->execute([$locale, (int) $user['id']]);
            $pdo->prepare('UPDATE people SET locale = ? WHERE user_id = ?')->execute([$locale, (int) $user['id']]);
        } catch (Throwable $e) {
            // ignore
        }
        hqI18nSetAppLocale($locale);
        accRefreshSessionUser($pdo);
        $ok = __('profile.language_saved');
        $user = accUser() ?? $user;
    } elseif ($action === 'update_password') {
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
                $error = __('profile.err_current');
            }
        }
        if ($error === '' && $newPass !== $confirm) {
            $error = __('profile.err_mismatch');
        } elseif ($error === '' && strlen($newPass) < 8) {
            $error = __('profile.err_short');
        } elseif ($error === '' && accPasswordIsInitialForbidden($username, $newPass)) {
            $error = __('profile.err_initial');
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
                accFlash(__('profile.password_continue'));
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
            $ok = __('profile.password_updated');
            $forcePasswordChange = false;
            $user = accUser() ?? $user;
        }
    }
}

require __DIR__ . '/includes/layout.php';
accLayoutStart(__('profile.title'), 'profile.php');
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
            <h2><?php echo e(__('profile.force_title')); ?></h2>
            <p><?php echo e(__('profile.force_lead')); ?></p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="update_password">
        <label><?php echo e(__('profile.new')); ?><?php echo hqFieldHelp(__('profile.new_help_force')); ?>
            <input type="password" name="new_password" required minlength="8" autocomplete="new-password" autofocus>
        </label>
        <label><?php echo e(__('profile.confirm')); ?><?php echo hqFieldHelp(__('profile.confirm_help')); ?>
            <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
        </label>
        <button class="btn btn-primary" type="submit"><?php echo e(__('profile.save_password')); ?></button>
    </form>
</section>
<?php else: ?>
<section class="hq-panel" style="max-width:560px">
    <header class="hq-panel-head">
        <div>
            <h2><?php echo e(__('profile.account')); ?></h2>
            <p><?php echo e((string) ($user['full_name'] ?? '')); ?> · <?php echo e(accRoleLabel((string) ($user['role'] ?? ''))); ?></p>
        </div>
    </header>
    <form class="stack" method="post" style="margin-bottom:22px">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save_locale">
        <h3 style="margin:0"><?php echo e(__('profile.language')); ?></h3>
        <p class="hint"><?php echo e(__('profile.language_help')); ?></p>
        <label><?php echo e(__('common.language')); ?>
            <select name="locale">
                <?php foreach (hqAppLocales() as $loc): ?>
                    <option value="<?php echo e($loc); ?>" <?php echo currentLocale() === $loc ? 'selected' : ''; ?>><?php echo e(hqLocaleNativeName($loc)); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-primary" type="submit"><?php echo e(__('common.save')); ?></button>
    </form>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="update_password">
        <h3 style="margin:0"><?php echo e(__('profile.change_password')); ?></h3>
        <label><?php echo e(__('profile.current')); ?><?php echo hqFieldHelp(__('profile.current_help')); ?>
            <input type="password" name="current_password" required autocomplete="current-password">
        </label>
        <label><?php echo e(__('profile.new')); ?><?php echo hqFieldHelp(__('profile.new_help')); ?>
            <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
        </label>
        <label><?php echo e(__('profile.confirm')); ?><?php echo hqFieldHelp(__('profile.confirm_help')); ?>
            <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
        </label>
        <button class="btn btn-primary" type="submit"><?php echo e(__('profile.update_password')); ?></button>
    </form>
</section>
<?php endif; ?>
<?php accLayoutEnd(); ?>
