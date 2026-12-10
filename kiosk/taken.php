<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$visit = accVisitByToken($pdo, (string) ($_GET['t'] ?? ''));
if (!$visit || ($visit['status'] ?? '') !== 'in') {
    http_response_code(404);
    exit('Ingresso non trovato.');
}
$number = trim((string) ($visit['badge_code'] ?? ''));
if ($number === '' && !empty($visit['rfid_badge_id'])) {
    $rfid = accRfidBadgeById($pdo, (int) $visit['rfid_badge_id']);
    $number = $rfid ? (string) (int) $rfid['badge_number'] : '';
}
$g = urlencode((string) $gate['token']);

accKioskStart($pdo, $gate, 'Badge assegnato', false, true);
$playlist = accKioskStageBegin($pdo, 'Badge');
?>
        <div class="stage-panel">
            <p class="stage-kicker">Ingresso confermato</p>
            <h1 class="stage-title"><?php echo e((string) $visit['visitor_name']); ?></h1>
            <?php if ($number !== ''): ?>
                <p class="stage-lead">Prendi il badge fisico</p>
                <p style="font-size:clamp(3.5rem,12vw,6rem);font-weight:700;margin:8px 0 18px;letter-spacing:.04em">
                    n° <?php echo e($number); ?>
                </p>
                <p class="hint">Riconsegnalo in uscita al totem o in reception.</p>
            <?php else: ?>
                <p class="stage-lead">Ingresso registrato. Chiedi il badge in reception.</p>
            <?php endif; ?>
            <button type="button" class="welcome-cta welcome-cta-in stage-cta-single" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $g)); ?>">
                <?php echo accIcon('in'); ?><span>Fine</span>
            </button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
