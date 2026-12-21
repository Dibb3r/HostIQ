<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$visit = accVisitByToken($pdo, (string) ($_REQUEST['t'] ?? ''));
if (!$visit) {
    http_response_code(404);
    exit('Badge non trovato.');
}
if (($visit['category'] ?? '') === 'visitor' && ($visit['status'] ?? '') === 'in'
    && function_exists('accRfidGuestVisitAllowsGate')
    && !accRfidGuestVisitAllowsGate($visit, $gate)) {
    http_response_code(403);
    exit('L’uscita ospite si registra sull’ingresso della visita in corso.');
}
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = accCheckOut($pdo, (int) $visit['id']);
    if (!empty($result['ok'])) {
        $message = ($visit['category'] ?? '') === 'visitor'
            ? 'Uscita registrata. Riconsegna il badge in portineria.'
            : 'Uscita registrata. Il badge consulente resta a te.';
    } else {
        $message = (string) ($result['error'] ?? 'Uscita non registrata.');
    }
}
$g = urlencode((string) $gate['token']);

accKioskStart($pdo, $gate, 'Uscita', false, true);
$playlist = accKioskStageBegin($pdo, 'Uscita');
?>
        <div class="stage-panel">
            <p class="stage-kicker">Uscita</p>
            <h1 class="stage-title"><?php echo e((string) $visit['visitor_name']); ?></h1>
            <p class="stage-lead"><?php echo e(accAreaLabel((string) $visit['area'])); ?> — <?php echo e((string) $visit['place_label']); ?></p>
            <?php if ($message): ?>
                <p class="stage-banner is-ok" role="status"><?php echo e($message); ?></p>
                <button type="button" class="welcome-cta welcome-cta-out stage-cta-single" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $g)); ?>">
                    <span>Chiudi</span>
                    <?php echo accIcon('out'); ?>
                </button>
            <?php elseif (($visit['status'] ?? '') === 'in'): ?>
                <p class="stage-meta">Referente: <strong><?php echo e((string) $visit['host_name']); ?></strong></p>
                <form method="post" class="stage-actions">
                    <input type="hidden" name="g" value="<?php echo e((string) $gate['token']); ?>">
                    <input type="hidden" name="t" value="<?php echo e((string) $visit['token']); ?>">
                    <button class="welcome-cta welcome-cta-out stage-cta-single" type="submit">
                        <span>Conferma uscita</span>
                        <?php echo accIcon('out'); ?>
                    </button>
                </form>
            <?php else: ?>
                <?php $siteLexOut = function_exists('hqSiteLexiconForGate') ? hqSiteLexiconForGate($pdo, $gate) : hqSiteLexicon('office'); ?>
                <p class="stage-banner is-err"><?php echo e(ucfirst($siteLexOut['not_in'])); ?>.</p>
                <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $g)); ?>">Torna allo schermo welcome</button>
            <?php endif; ?>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
