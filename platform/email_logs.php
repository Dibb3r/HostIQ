<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqMailLogEnsureSchema($pdo);

$filter = (string) ($_GET['status'] ?? '');
if (!in_array($filter, ['', 'ok', 'error'], true)) {
    $filter = '';
}
$q = trim((string) ($_GET['q'] ?? ''));
$logs = hqMailLogList($pdo, 200, $filter);
if ($q !== '') {
    $ql = strtolower($q);
    $logs = array_values(array_filter($logs, static function (array $l) use ($ql): bool {
        $hay = strtolower(
            (string) ($l['to_email'] ?? '') . ' ' . (string) ($l['subject'] ?? '') . ' ' .
            (string) ($l['provider'] ?? '') . ' ' . (string) ($l['context'] ?? '') . ' ' .
            (string) ($l['company_name'] ?? '') . ' ' . (string) ($l['status'] ?? '')
        );
        return str_contains($hay, $ql);
    }));
}
$mailStatus = hqMailProviderStatus($pdo);
$cfg = function_exists('accMailSettings') ? accMailSettings() : [];
$testMode = (($cfg['MAIL_TEST_MODE'] ?? '') === '1');
$testTo = trim((string) ($cfg['MAIL_TEST_ADMIN_EMAIL'] ?? ''));
$notify = hqPlatformNotifyEmail($pdo);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Log email', 'platform/email_logs.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Log email</h2>
            <p>Invii registrati da HostIQ (SMTP / Microsoft / Google / Mailgun). Utile per vedere se parte e quando.</p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/mail.php')); ?>">Posta Core-One</a>
            <a class="btn" href="<?php echo e(accAppUrl('platform/system_logs.php')); ?>">Log sistema</a>
        </div>
    </header>
    <p class="hint">
        Provider: <strong><?php echo e((string) ($mailStatus['label'] ?: 'nessuno')); ?></strong>
        · <?php echo !empty($mailStatus['ready']) ? 'pronto' : 'non pronto'; ?>
        · Notifiche Platform: <?php echo $notify !== '' ? e($notify) : 'non impostate'; ?>
        · Test mode: <?php echo $testMode ? ('ON → ' . e($testTo !== '' ? $testTo : '—')) : 'OFF'; ?>
    </p>
    <?php
    hqRenderLiveFilterForm('email-logs-filter-form', 'platform/email_logs.php', [
        ['name' => 'q', 'label' => 'Cerca', 'value' => $q, 'placeholder' => 'Destinatario, oggetto, provider…'],
        ['name' => 'status', 'label' => 'Stato', 'value' => $filter, 'empty' => 'Tutti', 'options' => [
            'ok' => 'Inviati',
            'error' => 'Errori',
        ]],
    ]);
    ?>
    <?php if (!$logs): ?>
        <p class="note">Nessun invio registrato. Comparirà dopo «Invia prova» (Platform → Posta Core-One oppure Autenticazione aziendale del tenant).</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Quando</th>
                    <th>A</th>
                    <th>Oggetto</th>
                    <th>Provider</th>
                    <th>Contesto</th>
                    <th>Tenant</th>
                    <th>Stato</th>
                    <th>Dettaglio</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $l):
                    $ok = str_starts_with((string) ($l['status'] ?? ''), 'sent');
                    ?>
                    <tr>
                        <td><?php echo e(accFormatWhen((string) $l['created_at'])); ?></td>
                        <td><?php echo e((string) $l['to_email']); ?></td>
                        <td><?php echo e((string) $l['subject']); ?></td>
                        <td><?php echo e((string) ($l['provider'] ?: '—')); ?></td>
                        <td class="hq-muted"><?php echo e((string) ($l['context'] ?: '—')); ?></td>
                        <td class="hq-muted"><?php echo e((string) ($l['company_name'] ?? '—')); ?></td>
                        <td>
                            <span class="<?php echo $ok ? 'hq-chip' : 'hq-chip is-warn'; ?>">
                                <?php echo e((string) $l['status']); ?>
                            </span>
                        </td>
                        <td class="hq-muted"><small><?php echo e(mb_substr((string) ($l['response_body'] ?? ''), 0, 100)); ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
accLayoutEnd();
