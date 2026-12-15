<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';

// Durante la simulazione l’utente di sessione non è platform: lo stop deve funzionare lo stesso.
if (hqIsImpersonating()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
        $action = (string) ($_POST['action'] ?? 'stop');
        if ($action === 'stop') {
            $res = hqStopImpersonation($pdo);
            if (!empty($res['ok'])) {
                accFlash('Simulazione terminata. Sei di nuovo sul tuo account platform.');
            } else {
                accFlash((string) ($res['error'] ?? 'Impossibile terminare la simulazione.'), 'err');
            }
            accRedirect('platform/impersonate.php');
        }
    }
    accRedirect(hqImpersonationHomePath(accUser() ?? []));
}

hqRequirePlatform();
hqEnsureTenantSchema($pdo);
if (function_exists('hqPartnersEnsureSchema')) {
    hqPartnersEnsureSchema($pdo);
}

$error = '';
$selectedId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'start');
    if ($action === 'start') {
        $selectedId = (int) ($_POST['user_id'] ?? 0);
        $res = hqStartImpersonation($pdo, accUser() ?? [], $selectedId);
        if (!empty($res['ok'])) {
            accFlash('Simulazione avviata: stai vedendo HostIQ come l’utente selezionato.');
            accRedirect(hqImpersonationHomePath($res['user'] ?? []));
        }
        $error = (string) ($res['error'] ?? 'Impossibile avviare la simulazione.');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = 'Sessione scaduta: riprova.';
}

$adminId = (int) (accUser()['id'] ?? 0);
$sql = "SELECT u.id, u.username, u.full_name, u.email, u.role, u.company_id, u.partner_id,
               c.name AS company_name, p.firm_name AS partner_name
        FROM users u
        LEFT JOIN companies c ON c.id = u.company_id
        LEFT JOIN partners p ON p.id = u.partner_id
        WHERE u.status = 'active' AND u.id <> ?
        ORDER BY
          CASE
            WHEN u.role = 'platform' THEN 0
            WHEN u.role = 'partner' THEN 1
            ELSE 2
          END,
          COALESCE(c.name, p.firm_name, ''),
          FIELD(u.role, 'platform', 'partner', 'company_admin', 'admin', 'reception'),
          u.full_name";
$st = $pdo->prepare($sql);
$st->execute([$adminId]);
$candidates = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$jsUsers = [];
foreach ($candidates as $c) {
    $role = accNormalizeRole((string) ($c['role'] ?? ''));
    $cid = (int) ($c['company_id'] ?? 0);
    $pid = (int) ($c['partner_id'] ?? 0);
    if ($role === 'platform' || ($cid <= 0 && $role !== 'partner')) {
        $label = 'Platform / Core-One';
    } elseif ($role === 'partner' || ($pid > 0 && $cid <= 0)) {
        $label = 'Partner · ' . (string) (($c['partner_name'] ?? '') !== '' ? $c['partner_name'] : ('#' . $pid));
    } else {
        $label = (string) (($c['company_name'] ?? '') !== '' ? $c['company_name'] : ('Azienda #' . $cid));
    }

    $name = trim((string) ($c['full_name'] ?? ''));
    if ($name === '') {
        $name = (string) ($c['username'] ?? '');
    }
    $email = trim((string) ($c['email'] ?? ''));
    $uname = (string) ($c['username'] ?? '');
    $roleLabel = accRoleLabel((string) ($c['role'] ?? ''));
    $metaParts = [$label, $roleLabel];
    if ($email !== '') {
        $metaParts[] = $email;
    }
    $metaParts[] = '@' . $uname;
    $jsUsers[] = [
        'id' => (int) $c['id'],
        'username' => $uname,
        'name' => $name,
        'group' => $label,
        'meta' => implode(' · ', $metaParts),
        'search' => mb_strtolower(trim($name . ' ' . $uname . ' ' . $email . ' ' . $role . ' ' . $roleLabel . ' ' . $label)),
    ];
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Simula utenti', 'platform/impersonate.php');
?>
<section class="hq-panel" style="max-width:720px">
    <h2 style="margin-top:0">Simula utenti</h2>
    <p class="hint" style="margin-top:0">
        Accedi con la visualizzazione e i permessi di un utente attivo, suddivisi per azienda.
        Le azioni restano attribuite all’utente simulato; usa il banner arancione per tornare al tuo account platform.
    </p>

    <?php if ($error !== ''): ?>
        <p class="banner is-err" role="alert"><?php echo e($error); ?></p>
    <?php endif; ?>

    <form method="post" autocomplete="off" id="hq-impersonate-form">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="start">
        <input type="hidden" name="user_id" id="hq-impersonate-user-id" value="<?php echo $selectedId > 0 ? (int) $selectedId : ''; ?>">

        <div class="form-group" style="margin:0">
            <label for="hq-impersonate-search">Utente</label>
            <p class="hint" style="margin:.25rem 0 .6rem">Digita per filtrare, poi seleziona l’utente da simulare.</p>
            <input type="search" id="hq-impersonate-search"
                   placeholder="Filtra per azienda, nome, username, email o ruolo…"
                   autocomplete="off" autofocus>
            <div id="hq-impersonate-list" class="hq-impersonate-list" role="listbox" aria-label="Utenti">
                <?php if (!$jsUsers): ?>
                    <div class="hq-impersonate-empty">Nessun altro utente attivo disponibile.</div>
                <?php endif; ?>
            </div>
            <p id="hq-impersonate-no-match" class="hq-impersonate-empty" hidden>Nessun utente corrisponde alla ricerca.</p>
        </div>

        <button type="submit" class="btn btn-primary" id="hq-impersonate-submit" style="margin-top:1rem" disabled>
            <?php echo accIcon('users'); ?>
            Avvia simulazione
        </button>
    </form>
</section>

<script>
(function () {
    var search = document.getElementById('hq-impersonate-search');
    var list = document.getElementById('hq-impersonate-list');
    var hidden = document.getElementById('hq-impersonate-user-id');
    var empty = document.getElementById('hq-impersonate-no-match');
    var submit = document.getElementById('hq-impersonate-submit');
    if (!search || !list || !hidden) return;

    var users = <?php echo json_encode($jsUsers, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var selected = hidden.value ? String(hidden.value) : '';

    function setSelected(id) {
        selected = id ? String(id) : '';
        hidden.value = selected;
        if (submit) submit.disabled = !selected;
        list.querySelectorAll('.hq-impersonate-row').forEach(function (row) {
            var on = row.getAttribute('data-id') === selected;
            row.classList.toggle('is-selected', on);
            var radio = row.querySelector('input[type="radio"]');
            if (radio) radio.checked = on;
        });
    }

    function render(q) {
        q = (q || '').trim().toLowerCase();
        list.innerHTML = '';
        var visible = 0;
        var lastGroup = null;
        users.forEach(function (u) {
            if (q && (u.search || '').indexOf(q) === -1) return;
            visible++;
            if (u.group !== lastGroup) {
                lastGroup = u.group;
                var h = document.createElement('div');
                var isPlatform = (u.group || '').indexOf('Platform') === 0;
                var isPartner = (u.group || '').indexOf('Partner') === 0;
                h.className = 'hq-impersonate-group' + (isPlatform ? ' is-platform' : (isPartner ? ' is-partner' : ' is-tenant'));
                h.textContent = u.group;
                list.appendChild(h);
            }
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'hq-impersonate-row' + (String(u.id) === selected ? ' is-selected' : '');
            btn.setAttribute('data-id', String(u.id));
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', String(u.id) === selected ? 'true' : 'false');
            btn.innerHTML =
                '<input type="radio" class="hq-impersonate-check" tabindex="-1" name="hq_imp_pick" value="' + u.id + '"' +
                (String(u.id) === selected ? ' checked' : '') + '>' +
                '<span class="hq-impersonate-text"><strong></strong><small></small></span>';
            btn.querySelector('strong').textContent = u.name;
            btn.querySelector('small').textContent = u.meta;
            btn.addEventListener('click', function () { setSelected(u.id); });
            list.appendChild(btn);
        });
        if (empty) empty.hidden = visible > 0 || users.length === 0;
        if (users.length === 0) {
            list.innerHTML = '<div class="hq-impersonate-empty">Nessun altro utente attivo disponibile.</div>';
        }
    }

    search.addEventListener('input', function () { render(search.value); });
    render('');
    if (selected) setSelected(selected);
})();
</script>
<?php
accLayoutEnd();
