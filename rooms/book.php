<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
$user = accUser();
if (!$user) {
    accRedirect('login.php');
}
if (!accIsAdmin() && !accCan('meetings')) {
    http_response_code(403);
    exit('Serve il privilegio «Riunioni» per creare prenotazioni.');
}

hqEnsureRoomsSchema($pdo);
$rooms = hqRooms($pdo, 0, true);
$branchId = accWorkingBranchId();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $rawAtt = (string) ($_POST['attendees'] ?? '');
    $attendees = [];
    foreach (preg_split('/[\r\n,;]+/', $rawAtt) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $name = '';
        $email = $line;
        if (preg_match('/^(.+?)\s*<([^>]+)>$/', $line, $m)) {
            $name = trim($m[1]);
            $email = trim($m[2]);
        }
        $attendees[] = [
            'email' => $email,
            'display_name' => $name,
            'kind' => 'external',
        ];
    }
    $result = hqCreateBooking($pdo, [
        'room_id' => $_POST['room_id'] ?? 0,
        'title' => $_POST['title'] ?? '',
        'starts_at' => $_POST['starts_at'] ?? '',
        'ends_at' => $_POST['ends_at'] ?? '',
        'notes' => $_POST['notes'] ?? '',
        'invite_badge' => !empty($_POST['invite_badge']),
        'teams_enabled' => !empty($_POST['teams_enabled']),
    ], $attendees, (int) $user['id']);
    if ($result['ok']) {
        accFlash('Riunione creata.');
        accRedirect('rooms/view.php?id=' . (int) $result['id']);
    }
    accFlash((string) ($result['error'] ?? 'Errore'), 'err');
}

$defaultStart = date('Y-m-d\TH:i', strtotime('+1 hour'));
$defaultEnd = date('Y-m-d\TH:i', strtotime('+2 hours'));

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Nuova riunione', 'rooms/book.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Nuova riunione</h2>
            <p>Gli esterni con «Crea badge di invito» ricevono il pass QR con il codice d’ingresso.</p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('rooms/index.php')); ?>">Torna all’agenda</a>
    </header>

    <?php if (!$rooms): ?>
        <p class="banner is-err">Nessuna sala attiva. <a href="<?php echo e(accAppUrl('admin/rooms.php')); ?>">Configura le sale</a></p>
    <?php else: ?>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <div class="hq-form-grid">
            <label>Titolo<?php echo hqFieldHelp('Oggetto della riunione / prenotazione.'); ?>
                <input name="title" required maxlength="255" placeholder="Es. Kick-off progetto">
            </label>
            <label>Sala<?php echo hqFieldHelp('Sala da prenotare (sede + nome).'); ?>
                <select name="room_id" required>
                    <?php foreach ($rooms as $r): ?>
                        <option value="<?php echo (int) $r['id']; ?>" <?php echo $branchId === (int) $r['branch_id'] ? 'selected' : ''; ?>>
                            <?php echo e((string) $r['branch_name'] . ' — ' . (string) $r['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Inizio<?php echo hqFieldHelp('Data e ora di inizio della riunione.'); ?>
                <input name="starts_at" type="datetime-local" required value="<?php echo e($defaultStart); ?>">
            </label>
            <label>Fine<?php echo hqFieldHelp('Data e ora di fine della riunione.'); ?>
                <input name="ends_at" type="datetime-local" required value="<?php echo e($defaultEnd); ?>">
            </label>
        </div>
        <label>Partecipanti (email, una per riga o separate da virgola)<?php echo hqFieldHelp('Elenco email dei partecipanti; per gli esterni può generare badge invito.'); ?>
            <textarea name="attendees" rows="5" placeholder="Mario Rossi &lt;mario@cliente.it&gt;&#10;ospite@azienda.com"></textarea>
        </label>
        <label>Note<?php echo hqFieldHelp('Note opzionali sulla prenotazione.'); ?>
            <textarea name="notes" rows="2" maxlength="2000" placeholder="Opzionale"></textarea>
        </label>
        <label class="choice">
            <input type="checkbox" name="invite_badge" value="1" checked>
            <span>Crea badge di invito (QR) per gli esterni<?php echo hqFieldHelp('Genera un QR di invito per i partecipanti esterni.'); ?></span>
        </label>
        <label class="choice">
            <input type="checkbox" name="teams_enabled" value="1">
            <span>Segna come riunione ibrida / Teams (placeholder)<?php echo hqFieldHelp('Segnalazione ibrida/Teams (funzione in evoluzione).'); ?></span>
        </label>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Prenota e invita</button>
        </div>
    </form>
    <?php endif; ?>
</section>
<?php accLayoutEnd(); ?>
