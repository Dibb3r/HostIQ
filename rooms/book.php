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
$companyId = function_exists('accWorkingCompanyId') ? accWorkingCompanyId() : 0;
$internalPicker = hqMeetingInternalPicker($pdo, $companyId, $user);
$onlineKind = hqOnlineMeetingKind($pdo);
$onlineLabel = $onlineKind === 'meet' ? 'Aggiungi Google Meet' : 'Aggiungi riunione Teams';
$onlineHelp = $onlineKind === 'meet'
    ? 'Crea il link Meet e lo scrive sull’invito e sul calendario Google.'
    : 'Crea il link Teams e lo scrive sull’invito e sul calendario Microsoft 365.';

$form = [
    'room_id' => 0,
    'title' => '',
    'starts_at' => date('Y-m-d\TH:i', strtotime('+1 hour')),
    'ends_at' => date('Y-m-d\TH:i', strtotime('+2 hours')),
    'notes' => '',
    'external_emails' => '',
    'attendee_keys' => [],
    'invite_badge' => 1,
    'teams_enabled' => 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $keys = $_POST['attendee_keys'] ?? [];
    if (!is_array($keys)) {
        $keys = [];
    }
    $form = [
        'room_id' => (int) ($_POST['room_id'] ?? 0),
        'title' => trim((string) ($_POST['title'] ?? '')),
        'starts_at' => (string) ($_POST['starts_at'] ?? ''),
        'ends_at' => (string) ($_POST['ends_at'] ?? ''),
        'notes' => trim((string) ($_POST['notes'] ?? '')),
        'external_emails' => trim((string) ($_POST['external_emails'] ?? '')),
        'attendee_keys' => array_map('strval', $keys),
        'invite_badge' => !empty($_POST['invite_badge']) ? 1 : 0,
        'teams_enabled' => ($onlineKind !== '' && !empty($_POST['teams_enabled'])) ? 1 : 0,
    ];
    $attendees = hqParseBookingAttendeesFromPost($pdo, $_POST, $companyId, $user);
    $result = hqCreateBooking($pdo, [
        'room_id' => $form['room_id'],
        'title' => $form['title'],
        'starts_at' => $form['starts_at'],
        'ends_at' => $form['ends_at'],
        'notes' => $form['notes'],
        'invite_badge' => !empty($form['invite_badge']),
        'teams_enabled' => !empty($form['teams_enabled']),
    ], $attendees, (int) $user['id']);
    if ($result['ok']) {
        accFlash('Riunione creata.');
        accRedirect('rooms/view.php?id=' . (int) $result['id']);
    }
    accFlash((string) ($result['error'] ?? 'Errore'), 'err');
}

$selectedKeys = array_fill_keys($form['attendee_keys'], true);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Nuova riunione', 'rooms/book.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Nuova riunione</h2>
            <p>Scegli i colleghi dall’elenco. Gli esterni con «Crea badge di invito» ricevono il pass QR con il codice d’ingresso.</p>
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
                <input name="title" required maxlength="255" value="<?php echo e($form['title']); ?>" placeholder="Es. Kick-off progetto">
            </label>
            <label>Sala<?php echo hqFieldHelp('Sala da prenotare (sede + nome).'); ?>
                <select name="room_id" required>
                    <option value="">—</option>
                    <?php foreach ($rooms as $r): ?>
                        <option value="<?php echo (int) $r['id']; ?>" <?php echo ((int) $form['room_id'] === (int) $r['id'] || ((int) $form['room_id'] === 0 && $branchId === (int) $r['branch_id'])) ? 'selected' : ''; ?>>
                            <?php echo e((string) $r['branch_name'] . ' — ' . (string) $r['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Inizio<?php echo hqFieldHelp('Data e ora di inizio della riunione.'); ?>
                <input name="starts_at" type="datetime-local" required value="<?php echo e(str_replace(' ', 'T', $form['starts_at'])); ?>">
            </label>
            <label>Fine<?php echo hqFieldHelp('Data e ora di fine della riunione.'); ?>
                <input name="ends_at" type="datetime-local" required value="<?php echo e(str_replace(' ', 'T', $form['ends_at'])); ?>">
            </label>
        </div>

        <fieldset class="stack">
            <legend>Personale interno<?php echo hqFieldHelp('Dipendenti in Anagrafiche (e utenti login) con email. L’organizzatore sei tu.'); ?></legend>
            <?php if (!$internalPicker): ?>
                <p class="hint">Nessun collega con email in anagrafica. Aggiungi i dipendenti in <a href="<?php echo e(accAppUrl('admin/people.php')); ?>">Anagrafiche</a>.</p>
            <?php else: ?>
                <input type="search" id="rooms-attendee-search" class="hq-people-search" placeholder="Cerca per nome o email" autocomplete="off">
                <div id="rooms-attendee-list" class="hq-people-box">
                    <?php foreach ($internalPicker as $row): ?>
                        <label class="hq-people-row" data-search="<?php echo e($row['search']); ?>">
                            <input type="checkbox" name="attendee_keys[]" value="<?php echo e($row['key']); ?>"
                                <?php echo isset($selectedKeys[$row['key']]) ? 'checked' : ''; ?>>
                            <span>
                                <?php echo e($row['full_name']); ?>
                                <span class="hq-muted"><?php echo e($row['email']); ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <p id="rooms-attendee-empty" class="hq-muted" hidden>Nessun collega corrisponde alla ricerca.</p>
                </div>
            <?php endif; ?>
        </fieldset>

        <label>Esterni (email)<?php echo hqFieldHelp('Una per riga o separate da virgola. Opzionale: Nome &lt;email&gt;. Ricevono QR se il badge invito è attivo.'); ?>
            <textarea name="external_emails" rows="4" placeholder="ospite@cliente.it"><?php echo e($form['external_emails']); ?></textarea>
        </label>
        <label>Note<?php echo hqFieldHelp('Note opzionali sulla prenotazione.'); ?>
            <textarea name="notes" rows="2" maxlength="2000" placeholder="Opzionale"><?php echo e($form['notes']); ?></textarea>
        </label>
        <label class="choice">
            <input type="checkbox" name="invite_badge" value="1" <?php echo !empty($form['invite_badge']) ? 'checked' : ''; ?>>
            <span>Crea badge di invito (QR) per gli esterni<?php echo hqFieldHelp('Genera un QR di invito solo per i partecipanti esterni. I colleghi interni ricevono l’invito riunione, senza pass ospite.'); ?></span>
        </label>
        <?php if ($onlineKind !== ''): ?>
        <label class="choice">
            <input type="checkbox" name="teams_enabled" value="1" <?php echo !empty($form['teams_enabled']) ? 'checked' : ''; ?>>
            <span><?php echo e($onlineLabel); ?><?php echo hqFieldHelp($onlineHelp); ?></span>
        </label>
        <?php endif; ?>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit">Prenota e invita</button>
        </div>
    </form>
    <?php endif; ?>
</section>
<script>
(function () {
    var search = document.getElementById('rooms-attendee-search');
    var list = document.getElementById('rooms-attendee-list');
    var empty = document.getElementById('rooms-attendee-empty');
    if (!search || !list) return;
    search.addEventListener('input', function () {
        var q = (search.value || '').toLowerCase().trim();
        var shown = 0;
        list.querySelectorAll('.hq-people-row').forEach(function (row) {
            var blob = (row.getAttribute('data-search') || '');
            var ok = q === '' || blob.indexOf(q) !== -1;
            row.hidden = !ok;
            if (ok) shown++;
        });
        if (empty) empty.hidden = shown > 0;
    });
})();
</script>
<?php accLayoutEnd(); ?>
