<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';
require dirname(__DIR__) . '/includes/visit_form.php';

$badgeToken = strtolower(trim((string) ($_REQUEST['b'] ?? '')));
$badge = accBadgeByToken($pdo, $badgeToken);
if (!$badge) {
    // Permanente RFID (employee/supplier) sincronizzato su badges
    $st = $pdo->prepare(
        "SELECT b.*, p.full_name, p.company, p.email, p.phone, p.category AS person_category
         FROM badges b
         LEFT JOIN people p ON p.id = b.person_id
         WHERE b.token = ? AND b.status = 'issued'
         LIMIT 1"
    );
    $st->execute([$badgeToken]);
    $badge = $st->fetch() ?: null;
}
if (!$badge) {
    http_response_code(404);
    exit('Badge permanente non riconosciuto.');
}

$rfidRow = null;
$stR = $pdo->prepare('SELECT * FROM rfid_badges WHERE digital_badge_id = ? LIMIT 1');
$stR->execute([(int) $badge['id']]);
$rfidRow = $stR->fetch() ?: null;

$holderKind = (string) ($rfidRow['holder_kind'] ?? '');
if ($rfidRow && !accRfidBadgeAllowsGate($pdo, $rfidRow, $gate)) {
    http_response_code(403);
    accKioskStart($pdo, $gate, 'Ingresso non abilitato', false, true);
    $playlist = accKioskStageBegin($pdo, 'Ingresso non abilitato');
    $gTok = urlencode((string) $gate['token']);
    ?>
        <div class="stage-panel">
            <p class="stage-kicker">Check-in</p>
            <h1 class="stage-title">Ingresso non abilitato</h1>
            <p class="stage-lead">Questo badge non è accettato su questo ingresso. Rivolgiti in reception.</p>
            <button type="button" class="welcome-cta welcome-cta-in stage-cta-single" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/scan.php?g=' . $gTok)); ?>">
                <?php echo accIcon('in'); ?><span>Riprova</span>
            </button>
        </div>
    <?php
    accKioskStageEnd($playlist);
    accKioskEnd($gate);
    exit;
}
$personCategory = (string) ($badge['person_category'] ?? $badge['category'] ?? 'consultant');
if ($holderKind === 'employee' || $personCategory === 'employee') {
    http_response_code(403);
    accKioskStart($pdo, $gate, 'Badge dipendente', false, true);
    $playlist = accKioskStageBegin($pdo, 'Badge dipendente');
    $gTok = urlencode((string) $gate['token']);
    ?>
        <div class="stage-panel">
            <p class="stage-kicker">Check-in</p>
            <h1 class="stage-title">Badge dipendente</h1>
            <p class="stage-lead">Badge assegnato a un dipendente: usa la procedura di timbratura aziendale, non il totem ospiti.</p>
            <button type="button" class="welcome-cta welcome-cta-in stage-cta-single" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/scan.php?g=' . $gTok)); ?>">
                <?php echo accIcon('in'); ?><span>Riprova</span>
            </button>
        </div>
    <?php
    accKioskStageEnd($playlist);
    accKioskEnd($gate);
    exit;
}
if ($holderKind === 'supplier') {
    $personCategory = 'supplier';
} elseif ($holderKind === 'consultant') {
    $personCategory = 'consultant';
} elseif (!in_array($personCategory, ['consultant', 'supplier'], true)) {
    $personCategory = 'consultant';
}

$kindLabel = match ($personCategory) {
    'employee' => 'Dipendente',
    'supplier' => 'Fornitore',
    default => 'Consulente',
};

$host = accBadgeHost($badge);
// RFID permanente può avere host sul record RFID se non sul badge digitale
if (!$host && $rfidRow) {
    $hostName = trim((string) ($rfidRow['host_name'] ?? ''));
    if ($hostName !== '') {
        $host = [
            'host_user_id' => null,
            'host_formazione_id' => null,
            'host_name' => $hostName,
            'host_email' => strtolower(trim((string) ($rfidRow['host_email'] ?? ''))),
            'host_phone' => trim((string) ($rfidRow['host_phone'] ?? '')),
        ];
    }
}

$error = '';
$branchId = (int) $gate['sd_branch_id'];
$open = accOpenVisitForPerson($pdo, (int) ($badge['person_id'] ?? 0));
$token = urlencode((string) $gate['token']);
$lockHost = $host !== null;

$preset = [
    'visitor_name' => (string) ($badge['full_name'] ?? ''),
    'company' => (string) ($badge['company'] ?? ''),
    'visitor_email' => (string) ($badge['email'] ?? ''),
    'visitor_phone' => (string) ($badge['phone'] ?? ''),
    'category' => $personCategory,
    'badge_token' => (string) $badge['token'],
    'host_name' => $host['host_name'] ?? '',
    'host_email' => $host['host_email'] ?? '',
    'host_phone' => $host['host_phone'] ?? '',
    'host_user_id' => $host['host_user_id'] ?? '',
    'host_formazione_id' => $host['host_formazione_id'] ?? '',
];
if ($open) {
    $preset['relocate'] = '1';
    $preset['area'] = (string) $open['area'];
    $preset['place_label'] = (string) $open['place_label'];
    $preset['zone_id'] = (int) ($open['zone_id'] ?? 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_POST['badge_token'] = (string) $badge['token'];
    $_POST['category'] = $personCategory;
    $_POST['visitor_name'] = (string) ($badge['full_name'] ?? '');
    if ($lockHost && $host) {
        $_POST['host_name'] = $host['host_name'];
        $_POST['host_email'] = $host['host_email'];
        $_POST['host_phone'] = $host['host_phone'];
        $_POST['host_user_id'] = $host['host_user_id'] ?? '';
        $_POST['host_formazione_id'] = $host['host_formazione_id'] ?? '';
    }
    if ($open) {
        $_POST['relocate'] = '1';
    }
    if (!$lockHost && function_exists('accFillKioskHostContacts')) {
        $_POST = accFillKioskHostContacts($_POST, $branchId);
    }
    $result = accOpenWalkIn($pdo, $_POST, $gate, 'walkin');
    if (!empty($result['ok'])) {
        header('Location: ' . accAppUrl('kiosk/index.php?g=' . $token));
        exit;
    }
    $error = (string) ($result['error'] ?? 'Ingresso non registrato.');
    // ripristina valori host digitati se non locked
    if (!$lockHost) {
        $preset['host_name'] = (string) ($_POST['host_name'] ?? '');
        $preset['host_email'] = (string) ($_POST['host_email'] ?? '');
        $preset['host_phone'] = (string) ($_POST['host_phone'] ?? '');
        $preset['host_user_id'] = (string) ($_POST['host_user_id'] ?? '');
        $preset['host_formazione_id'] = (string) ($_POST['host_formazione_id'] ?? '');
    }
}

$siteLex = function_exists('hqSiteLexiconForGate') ? hqSiteLexiconForGate($pdo, $gate) : hqSiteLexicon('office');
$lead = $open
    ? ('Sei ' . $siteLex['already_in'] . '. Aggiorna solo dove ti trovi.')
    : ($lockHost
        ? 'Badge permanente. Indica solo dove ti trovi oggi: il referente è già impostato sul badge.'
        : 'Badge permanente. Scegli il referente interno e dove ti trovi oggi.');

accKioskStart($pdo, $gate, $kindLabel, false, true);
$playlist = accKioskStageBegin($pdo, $kindLabel);
?>
        <div class="stage-panel stage-panel-wide">
            <p class="stage-kicker"><?php echo e($kindLabel); ?></p>
            <h1 class="stage-title"><?php echo e((string) ($badge['full_name'] ?? $kindLabel)); ?></h1>
            <p class="stage-lead"><?php echo e($lead); ?></p>
            <?php if ($error): ?><p class="stage-banner is-err" role="alert"><?php echo e($error); ?></p><?php endif; ?>
            <?php
            $places = accKioskPlaceLists($pdo, $branchId);
            accRenderVisitForm(
                accAppUrl('kiosk/consulente.php?g=' . $token . '&b=' . urlencode((string) $badge['token'])),
                $places['rooms'],
                $places['warehouses'],
                $preset,
                (string) $gate['token'],
                false,
                $open ? 'Aggiorna dove mi trovo' : 'Registra ingresso',
                true,
                $lockHost,
                true,
                $places['offices'],
                $places['cantieri']
            );
            ?>
            <button type="button" class="stage-back" data-kiosk-nav="<?php echo e(accAppUrl('kiosk/index.php?g=' . $token)); ?>">Annulla</button>
        </div>
<?php
accKioskStageEnd($playlist);
accKioskEnd($gate);
