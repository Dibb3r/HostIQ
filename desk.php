<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/visit_form.php';

$branchId = accWorkingBranchId(isset($_GET['branch']) ? (int) $_GET['branch'] : (isset($_POST['sd_branch_id']) ? (int) $_POST['sd_branch_id'] : null));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!accVerifyCsrf($_POST['csrf'] ?? null)) {
        accFlash('Richiesta non valida.', 'err');
        accRedirect('desk.php?branch=' . $branchId);
    }
    $_POST['sd_branch_id'] = $branchId;
    $gate = null;
    $gateId = (int) ($_POST['gate_id'] ?? 0);
    if ($gateId > 0) {
        $st = $pdo->prepare('SELECT * FROM gates WHERE id = ? AND active = 1');
        $st->execute([$gateId]);
        $gate = $st->fetch() ?: null;
        if ($gate && (int) $gate['sd_branch_id'] !== $branchId) {
            accFlash('L\'ingresso scelto appartiene a un\'altra sede.', 'err');
            accRedirect('desk.php?branch=' . $branchId);
        }
    }
    $result = accOpenWalkIn($pdo, $_POST, $gate, 'reception');
    if (!empty($result['ok']) && !empty($result['visit'])) {
        if (!empty($result['warning'])) {
            accFlash((string) $result['warning'], 'ok');
        }
        $num = (string) ($result['visit']['badge_code'] ?? '');
        accFlash(
            $num !== ''
                ? ('Ingresso registrato: consegna il badge n° ' . $num . '.')
                : 'Ingresso registrato.',
            'ok'
        );
        accRedirect('index.php?branch=' . $branchId);
    }
    accFlash((string) ($result['error'] ?? 'Registrazione non riuscita.'), 'err');
    accRedirect('desk.php?branch=' . $branchId);
}

$rooms = accMeetingRooms($branchId);
$zones = accZones($pdo, $branchId);
$offices = accOffices($pdo, $branchId);
$cantiereZones = accZones($pdo, $branchId, true, false, 'cantiere');
$gates = [];
foreach (accGates($pdo) as $gate) {
    if ((int) $gate['active'] && (int) $gate['sd_branch_id'] === $branchId) {
        $gates[] = $gate;
    }
}
require __DIR__ . '/includes/layout.php';
accLayoutStart('Registra ingresso', 'desk.php');
?>
<p class="lead">Per chi arriva senza invito, o quando la reception compila al posto dell'ospite. Solo per la sede selezionata.</p>
<form method="get" class="filters">
    <label>Sede in cui ti trovi
        <select name="branch" required onchange="this.form.submit()">
            <?php foreach (accBranches() as $branch): ?>
                <option value="<?php echo (int) $branch['id']; ?>" <?php echo $branchId === (int) $branch['id'] ? 'selected' : ''; ?>><?php echo e($branch['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
</form>
<?php if ($branchId <= 0): ?>
    <p class="banner is-err">Scegli la sede prima di registrare un ingresso.</p>
<?php else: ?>
<?php
$nextBadge = accRfidNextAvailable($pdo, 0, 0, $branchId);
$deskCta = $nextBadge
    ? ('Registra e consegna il badge n° ' . (int) $nextBadge['badge_number'])
    : 'Registra (nessun badge disponibile)';
accRenderVisitForm(
    accAppUrl('desk.php?branch=' . $branchId),
    $rooms,
    $zones,
    ['sd_branch_id' => $branchId],
    '',
    true,
    $deskCta,
    false,
    false,
    false,
    $offices,
    $cantiereZones
);
?>
<script>
document.querySelectorAll('form.stack').forEach(function (form) {
    if (!form.querySelector('[name=sd_branch_id]')) {
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'sd_branch_id';
        hidden.value = '<?php echo (int) $branchId; ?>';
        form.appendChild(hidden);
    }
    if (form.querySelector('[name=gate_id]')) return;
    var wrap = document.createElement('label');
    wrap.textContent = 'Ingresso ';
    var select = document.createElement('select');
    select.name = 'gate_id';
    var empty = document.createElement('option');
    empty.value = '';
    empty.textContent = 'Non indicato';
    select.appendChild(empty);
    <?php foreach ($gates as $gate): ?>
    var option = document.createElement('option');
    option.value = '<?php echo (int) $gate['id']; ?>';
    option.textContent = <?php echo json_encode((string) $gate['name'], JSON_UNESCAPED_UNICODE); ?>;
    select.appendChild(option);
    <?php endforeach; ?>
    wrap.appendChild(select);
    var button = form.querySelector('button[type=submit]');
    form.insertBefore(wrap, button);
});
</script>
<?php endif; ?>
<?php accLayoutEnd(); ?>
