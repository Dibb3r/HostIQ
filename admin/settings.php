<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
if (!accIsAdmin() && !accCan('company')) {
    http_response_code(403);
    exit(__('settings.denied'));
}
hqRequireTenantOps();
hqEnsureTenantSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'settings') {
        accSetSetting($pdo, 'company_name', trim((string) ($_POST['company_name'] ?? 'Azienda')) ?: 'Azienda');
        accSetSetting($pdo, 'assembly_point', trim((string) ($_POST['assembly_point'] ?? '')));
        accSetSetting($pdo, 'notify_host', isset($_POST['notify_host']) ? '1' : '0');
        $colors = accSaveBrandColors($pdo, $_POST);
        if (!$colors['ok']) {
            accFlash((string) ($colors['error'] ?? __('settings.colors_invalid')), 'err');
            accRedirect('admin/settings.php');
        }
        $logoCompanyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
        if (isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1') {
            accClearCompanyLogo($pdo, $logoCompanyId > 0 ? $logoCompanyId : null);
        } elseif (!empty($_FILES['company_logo']) && (int) ($_FILES['company_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = accUploadCompanyLogo($pdo, $_FILES['company_logo'], $logoCompanyId > 0 ? $logoCompanyId : null);
            if (!$up['ok']) {
                accFlash((string) ($up['error'] ?? __('settings.logo_fail')), 'err');
                accRedirect('admin/settings.php');
            }
        }
        accAudit($pdo, 'settings.update', 'settings', null, [
            'company_name' => trim((string) ($_POST['company_name'] ?? '')),
            'assembly_point' => trim((string) ($_POST['assembly_point'] ?? '')),
        ]);
        accFlash(__('settings.saved'));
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
        accFlash(__('settings.privacy_saved'));
    } elseif ($action === 'privacy_purge') {
        $result = accPurgeExpiredVisits($pdo);
        $verb = ($result['mode'] ?? '') === 'delete' ? __('settings.purged_deleted') : __('settings.purged_anon');
        accAudit($pdo, 'privacy.purge', 'visits', null, [
            'mode' => (string) ($result['mode'] ?? ''),
            'days' => (int) ($result['days'] ?? 0),
            'processed' => (int) ($result['processed'] ?? 0),
            'candidates' => (int) ($result['candidates'] ?? 0),
        ]);
        accFlash(__('settings.purged', [
            'processed' => (string) (int) ($result['processed'] ?? 0),
            'verb' => $verb,
            'candidates' => (string) (int) ($result['candidates'] ?? 0),
            'days' => (string) (int) ($result['days'] ?? 0),
        ]));
    } elseif ($action === 'password') {
        accFlash(__('settings.use_profile'), 'err');
        accRedirect('profile.php');
    } elseif ($action === 'user') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($username === '' || $name === '') {
            accFlash(__('console.need_name_user'), 'err');
        } elseif ($password !== '' && strlen($password) < 8) {
            accFlash(__('settings.password_min'), 'err');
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
                $msg = __('settings.rec_created', ['password' => $creds['password']]);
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
                accFlash(__('settings.user_exists'), 'err');
            }
        }
    }
    accRedirect('admin/settings.php');
}

$theme = accBrandTheme($pdo);
$logoUrl = accCompanyLogoUrl($pdo);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart(__('settings.title'), 'admin/settings.php');
?>
<form class="stack" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="settings">

    <h2><?php echo e(__('settings.company')); ?></h2>
    <label><?php echo e(__('settings.name')); ?><?php echo hqFieldHelp(__('settings.name_help')); ?>
        <input name="company_name" maxlength="120" value="<?php echo e(accCompany($pdo)); ?>">
    </label>

    <div class="brand-logo-row">
        <div class="brand-logo-preview">
            <?php if ($logoUrl !== ''): ?>
                <img src="<?php echo e($logoUrl); ?>" alt="<?php echo e(__('settings.logo')); ?>">
            <?php else: ?>
                <span class="muted"><?php echo e(__('settings.no_logo')); ?></span>
            <?php endif; ?>
        </div>
        <div class="stack" style="flex:1">
            <label><?php echo e(__('settings.logo')); ?><?php echo hqFieldHelp(__('settings.logo_help')); ?>
                <input type="file" name="company_logo" accept="image/png,image/jpeg,image/webp">
            </label>
            <p class="hint"><?php echo e(__('settings.logo_hint')); ?></p>
            <?php if ($logoUrl !== ''): ?>
                <label class="choice">
                    <input type="checkbox" name="remove_logo" value="1">
                    <span><?php echo e(__('settings.remove_logo')); ?><?php echo hqFieldHelp(__('settings.remove_logo_help')); ?></span>
                </label>
            <?php endif; ?>
        </div>
    </div>

    <h2><?php echo e(__('settings.colors')); ?></h2>
    <p class="lead" style="margin-top:0"><?php echo e(__('settings.colors_lead')); ?></p>
    <div class="brand-color-grid">
        <label><?php echo e(__('settings.pantone_primary')); ?><?php echo hqFieldHelp(__('settings.pantone_primary_help')); ?>
            <input name="brand_primary_pantone" maxlength="80" placeholder="<?php echo e(__('settings.pantone_ph')); ?>" value="<?php echo e($theme['primary_pantone']); ?>" data-opens-color="set-primary-picker">
        </label>
        <label><?php echo e(__('settings.hex_primary')); ?><?php echo hqFieldHelp(__('settings.hex_primary_help')); ?>
            <span class="color-field">
                <input type="color" id="set-primary-picker" name="brand_primary_hex_picker" value="<?php echo e($theme['primary']); ?>" data-sync-hex="brand_primary_hex" aria-label="<?php echo e(__('settings.picker_primary')); ?>">
                <input name="brand_primary_hex" id="brand_primary_hex" maxlength="7" pattern="#?[0-9A-Fa-f]{3,6}" value="<?php echo e($theme['primary']); ?>" required>
            </span>
        </label>
        <label><?php echo e(__('settings.pantone_secondary')); ?><?php echo hqFieldHelp(__('settings.pantone_secondary_help')); ?>
            <input name="brand_secondary_pantone" maxlength="80" placeholder="<?php echo e(__('settings.pantone_sec_ph')); ?>" value="<?php echo e($theme['secondary_pantone']); ?>" data-opens-color="set-secondary-picker">
        </label>
        <label><?php echo e(__('settings.hex_secondary')); ?><?php echo hqFieldHelp(__('settings.hex_secondary_help')); ?>
            <span class="color-field">
                <input type="color" id="set-secondary-picker" name="brand_secondary_hex_picker" value="<?php echo e($theme['secondary']); ?>" data-sync-hex="brand_secondary_hex" aria-label="<?php echo e(__('settings.picker_secondary')); ?>">
                <input name="brand_secondary_hex" id="brand_secondary_hex" maxlength="7" pattern="#?[0-9A-Fa-f]{3,6}" value="<?php echo e($theme['secondary']); ?>" required>
            </span>
        </label>
    </div>
    <div class="brand-swatches" aria-hidden="true">
        <span style="background:<?php echo e($theme['primary']); ?>"></span>
        <span style="background:<?php echo e($theme['primary_dark']); ?>"></span>
        <span style="background:<?php echo e($theme['secondary']); ?>"></span>
    </div>

    <label><?php echo e(__('settings.assembly')); ?><?php echo hqFieldHelp(__('settings.assembly_help')); ?>
        <input name="assembly_point" maxlength="255" value="<?php echo e(accAssemblyPoint($pdo)); ?>">
    </label>
    <label class="choice">
        <input type="checkbox" name="notify_host" value="1" <?php echo accSetting($pdo, 'notify_host', '1') === '1' ? 'checked' : ''; ?>>
        <span><?php echo e(__('settings.notify_host')); ?><?php echo hqFieldHelp(__('settings.notify_host_help')); ?></span>
    </label>
    <button class="btn btn-primary" type="submit"><?php echo e(__('settings.save_identity')); ?></button>
</form>

<h2><?php echo e(__('settings.privacy')); ?></h2>
<form class="stack" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="privacy">
    <p class="lead" style="margin-top:0"><?php echo e(__('settings.privacy_lead')); ?></p>
    <label><?php echo e(__('settings.retention_days')); ?><?php echo hqFieldHelp(__('settings.retention_days_help')); ?>
        <input name="privacy_retention_days" type="number" min="1" max="3650" required
               value="<?php echo e((string) accPrivacyRetentionDays($pdo)); ?>">
    </label>
    <label><?php echo e(__('settings.retention_action')); ?><?php echo hqFieldHelp(__('settings.retention_action_help')); ?>
        <select name="privacy_retention_mode">
            <?php $retMode = accPrivacyRetentionMode($pdo); ?>
            <option value="anonymize" <?php echo $retMode === 'anonymize' ? 'selected' : ''; ?>><?php echo e(__('settings.anonymize')); ?></option>
            <option value="delete" <?php echo $retMode === 'delete' ? 'selected' : ''; ?>><?php echo e(__('settings.delete_expired')); ?></option>
        </select>
    </label>
    <label><?php echo e(__('settings.notice')); ?><?php echo hqFieldHelp(__('settings.notice_help')); ?>
        <textarea name="privacy_notice" rows="5" maxlength="4000"><?php echo e(accSetting($pdo, 'privacy_notice', '')); ?></textarea>
    </label>
    <button class="btn btn-primary" type="submit"><?php echo e(__('settings.save_privacy')); ?></button>
</form>
<form class="stack" method="post" onsubmit="return confirm(<?php echo json_encode(__('settings.purge_confirm'), JSON_UNESCAPED_UNICODE); ?>);">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="privacy_purge">
    <p class="hint"><?php echo e(__('settings.purge_hint')); ?></p>
    <button class="btn" type="submit"><?php echo e(__('settings.purge_now')); ?></button>
</form>

<h2><?php echo e(__('settings.password')); ?></h2>
<p class="hint"><?php echo e(__('settings.password_hint')); ?></p>
<p><a class="btn" href="<?php echo e(accAppUrl('profile.php')); ?>"><?php echo e(__('settings.open_profile')); ?></a></p>

<h2><?php echo e(__('settings.reception_user')); ?></h2>
<form class="stack" method="post">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="user">
    <label><?php echo e(__('console.name')); ?><?php echo hqFieldHelp(__('settings.rec_name_help')); ?> <input name="full_name" required maxlength="160"></label>
    <label><?php echo e(__('console.username')); ?><?php echo hqFieldHelp(__('settings.rec_user_help')); ?> <input name="username" required maxlength="80"></label>
    <label><?php echo e(__('console.email')); ?><?php echo hqFieldHelp(__('settings.rec_email_help')); ?> <input name="email" type="email" maxlength="190" placeholder="<?php echo e(__('settings.rec_email_ph')); ?>"></label>
    <label><?php echo e(__('console.password_opt')); ?><?php echo hqFieldHelp(__('settings.rec_password_help')); ?>
        <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="<?php echo e(__('console.password_random')); ?>">
    </label>
    <button class="btn" type="submit"><?php echo e(__('console.create_user')); ?></button>
</form>
<?php accLayoutEnd(); ?>
