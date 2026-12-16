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
$selectedCompanyId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'start');
    if ($action === 'open_company') {
        $selectedCompanyId = (int) ($_POST['company_id'] ?? 0);
        $company = $selectedCompanyId > 0 ? hqCompanyById($pdo, $selectedCompanyId) : null;
        if (!$company) {
            $error = 'Cliente non trovato.';
        } else {
            accEnterTenantConsole($selectedCompanyId);
            $pname = '';
            $pid = (int) ($company['partner_id'] ?? 0);
            if ($pid > 0 && function_exists('hqPartnerById')) {
                $p = hqPartnerById($pdo, $pid);
                $pname = trim((string) ($p['firm_name'] ?? ''));
            }
            $flash = 'Ambiente cliente aperto: ' . (string) ($company['name'] ?? '');
            if ($pname !== '') {
                $flash .= ' (canale ' . $pname . ')';
            }
            accFlash($flash . '.');
            accRedirect('index.php');
        }
    } elseif ($action === 'start') {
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
               c.name AS company_name, c.partner_id AS company_partner_id,
               COALESCE(p_user.firm_name, p_co.firm_name) AS partner_name
        FROM users u
        LEFT JOIN companies c ON c.id = u.company_id
        LEFT JOIN partners p_user ON p_user.id = u.partner_id
        LEFT JOIN partners p_co ON p_co.id = c.partner_id
        WHERE u.status = 'active' AND u.id <> ?
        ORDER BY
          CASE
            WHEN u.role = 'platform' THEN 0
            WHEN u.role = 'partner' THEN 1
            WHEN c.partner_id IS NOT NULL AND c.partner_id > 0 THEN 2
            ELSE 3
          END,
          COALESCE(p_user.firm_name, p_co.firm_name, ''),
          COALESCE(c.name, ''),
          FIELD(u.role, 'platform', 'partner', 'company_admin', 'admin', 'reception'),
          u.full_name";
$st = $pdo->prepare($sql);
$st->execute([$adminId]);
$candidates = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

/** @var array<int,true> $companiesWithUsers */
$companiesWithUsers = [];
$jsUsers = [];
foreach ($candidates as $c) {
    $role = accNormalizeRole((string) ($c['role'] ?? ''));
    $cid = (int) ($c['company_id'] ?? 0);
    $pid = (int) ($c['partner_id'] ?? 0);
    $cPartnerId = (int) ($c['company_partner_id'] ?? 0);
    $partnerName = trim((string) ($c['partner_name'] ?? ''));
    if ($cid > 0) {
        $companiesWithUsers[$cid] = true;
    }

    if ($role === 'platform' || ($cid <= 0 && $role !== 'partner' && $pid <= 0)) {
        $label = 'Platform / Core-One';
    } elseif ($role === 'partner' || ($pid > 0 && $cid <= 0)) {
        $label = 'Partner · ' . ($partnerName !== '' ? $partnerName : ('#' . $pid));
    } elseif ($cPartnerId > 0) {
        $coName = (string) (($c['company_name'] ?? '') !== '' ? $c['company_name'] : ('Azienda #' . $cid));
        $label = 'Partner · ' . ($partnerName !== '' ? $partnerName : ('#' . $cPartnerId))
            . ' · cliente · ' . $coName;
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
        'kind' => 'user',
        'id' => (int) $c['id'],
        'company_id' => 0,
        'username' => $uname,
        'name' => $name,
        'group' => $label,
        'meta' => implode(' · ', $metaParts),
        'search' => mb_strtolower(trim(
            $name . ' ' . $uname . ' ' . $email . ' ' . $role . ' ' . $roleLabel . ' ' . $label . ' ' . $partnerName
        )),
    ];
}

// Clienti canale senza (o oltre agli) utenti login: apri ambiente tenant da platform.
$stCo = $pdo->query(
    "SELECT c.id, c.name, c.slug, c.partner_id, p.firm_name AS partner_name
     FROM companies c
     INNER JOIN partners p ON p.id = c.partner_id
     WHERE c.partner_id IS NOT NULL AND c.partner_id > 0
     ORDER BY p.firm_name ASC, c.name ASC"
);
$partnerCompanies = $stCo ? ($stCo->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
foreach ($partnerCompanies as $co) {
    $cid = (int) ($co['id'] ?? 0);
    if ($cid <= 0) {
        continue;
    }
    $partnerName = trim((string) ($co['partner_name'] ?? ''));
    $coName = trim((string) ($co['name'] ?? ''));
    if ($coName === '') {
        $coName = 'Azienda #' . $cid;
    }
    $label = 'Partner · ' . ($partnerName !== '' ? $partnerName : ('#' . (int) $co['partner_id']))
        . ' · cliente · ' . $coName;
    $hasUsers = isset($companiesWithUsers[$cid]);
    $jsUsers[] = [
        'kind' => 'company',
        'id' => 0,
        'company_id' => $cid,
        'username' => '',
        'name' => $coName . ($hasUsers ? ' · apri ambiente' : ' · apri ambiente (nessun login)'),
        'group' => $label,
        'meta' => $label . ' · console tenant platform',
        'search' => mb_strtolower(trim(
            $coName . ' ' . (string) ($co['slug'] ?? '') . ' ' . $partnerName . ' ' . $label
            . ' cliente partner canale ambiente'
        )),
    ];
}

// Ordina: platform → partner login → clienti canale → tenant diretti; dentro gruppo company rows dopo gli utenti
usort($jsUsers, static function (array $a, array $b): int {
    $rank = static function (array $u): int {
        $g = (string) ($u['group'] ?? '');
        if (str_starts_with($g, 'Platform')) {
            return 0;
        }
        if (str_starts_with($g, 'Partner ·') && ($u['kind'] ?? '') === 'user'
            && !str_contains($g, ' · cliente · ')) {
            return 1;
        }
        if (str_contains($g, ' · cliente · ')) {
            return 2;
        }
        return 3;
    };
    $ra = $rank($a);
    $rb = $rank($b);
    if ($ra !== $rb) {
        return $ra <=> $rb;
    }
    $cmp = strcmp((string) ($a['group'] ?? ''), (string) ($b['group'] ?? ''));
    if ($cmp !== 0) {
        return $cmp;
    }
    $ka = (string) ($a['kind'] ?? 'user') === 'company' ? 1 : 0;
    $kb = (string) ($b['kind'] ?? 'user') === 'company' ? 1 : 0;
    if ($ka !== $kb) {
        return $ka <=> $kb;
    }
    return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
});

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Simula utenti', 'platform/impersonate.php');
?>
<section class="hq-panel" style="max-width:720px">
    <h2 style="margin-top:0">Simula utenti</h2>
    <p class="hint" style="margin-top:0">
        Accedi come un utente attivo, oppure apri l’ambiente di un <strong>cliente partner</strong> (anche senza login tenant).
        Le azioni restano attribuite all’utente simulato; usa il banner per tornare al tuo account platform.
    </p>

    <?php if ($error !== ''): ?>
        <p class="banner is-err" role="alert"><?php echo e($error); ?></p>
    <?php endif; ?>

    <form method="post" autocomplete="off" id="hq-impersonate-form">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" id="hq-impersonate-action" value="start">
        <input type="hidden" name="user_id" id="hq-impersonate-user-id" value="<?php echo $selectedId > 0 ? (int) $selectedId : ''; ?>">
        <input type="hidden" name="company_id" id="hq-impersonate-company-id" value="<?php echo $selectedCompanyId > 0 ? (int) $selectedCompanyId : ''; ?>">

        <div class="form-group" style="margin:0">
            <label for="hq-impersonate-search">Utente o cliente canale</label>
            <p class="hint" style="margin:.25rem 0 .6rem">Digita per filtrare (anche nome partner / cliente), poi seleziona.</p>
            <input type="search" id="hq-impersonate-search"
                   placeholder="Filtra per partner, cliente, nome, username, email o ruolo…"
                   autocomplete="off" autofocus>
            <div id="hq-impersonate-list" class="hq-impersonate-list" role="listbox" aria-label="Utenti e clienti">
                <?php if (!$jsUsers): ?>
                    <div class="hq-impersonate-empty">Nessun altro utente o cliente disponibile.</div>
                <?php endif; ?>
            </div>
            <p id="hq-impersonate-no-match" class="hq-impersonate-empty" hidden>Nessun risultato per la ricerca.</p>
        </div>

        <button type="submit" class="btn btn-primary" id="hq-impersonate-submit" style="margin-top:1rem" disabled>
            <?php echo accIcon('users'); ?>
            <span id="hq-impersonate-submit-label">Avvia simulazione</span>
        </button>
    </form>
</section>

<script>
(function () {
    var search = document.getElementById('hq-impersonate-search');
    var list = document.getElementById('hq-impersonate-list');
    var hidden = document.getElementById('hq-impersonate-user-id');
    var hiddenCo = document.getElementById('hq-impersonate-company-id');
    var actionEl = document.getElementById('hq-impersonate-action');
    var empty = document.getElementById('hq-impersonate-no-match');
    var submit = document.getElementById('hq-impersonate-submit');
    var submitLabel = document.getElementById('hq-impersonate-submit-label');
    if (!search || !list || !hidden) return;

    var users = <?php echo json_encode($jsUsers, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var selected = hidden.value ? String(hidden.value) : '';
    var selectedCo = hiddenCo && hiddenCo.value ? String(hiddenCo.value) : '';

    function setSelected(kind, id, companyId) {
        kind = kind || 'user';
        selected = kind === 'user' && id ? String(id) : '';
        selectedCo = kind === 'company' && companyId ? String(companyId) : '';
        hidden.value = selected;
        if (hiddenCo) hiddenCo.value = selectedCo;
        if (actionEl) actionEl.value = kind === 'company' ? 'open_company' : 'start';
        if (submit) submit.disabled = !(selected || selectedCo);
        if (submitLabel) {
            submitLabel.textContent = kind === 'company' ? 'Apri ambiente cliente' : 'Avvia simulazione';
        }
        list.querySelectorAll('.hq-impersonate-row').forEach(function (row) {
            var on = kind === 'company'
                ? (row.getAttribute('data-kind') === 'company' && row.getAttribute('data-company-id') === selectedCo)
                : (row.getAttribute('data-kind') === 'user' && row.getAttribute('data-id') === selected);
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
            var kind = u.kind || 'user';
            var btn = document.createElement('button');
            btn.type = 'button';
            var isOn = kind === 'company'
                ? String(u.company_id) === selectedCo
                : String(u.id) === selected;
            btn.className = 'hq-impersonate-row' + (isOn ? ' is-selected' : '');
            btn.setAttribute('data-kind', kind);
            btn.setAttribute('data-id', String(u.id || ''));
            btn.setAttribute('data-company-id', String(u.company_id || ''));
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', isOn ? 'true' : 'false');
            btn.innerHTML =
                '<input type="radio" class="hq-impersonate-check" tabindex="-1" name="hq_imp_pick" value="' +
                (kind === 'company' ? ('c' + u.company_id) : u.id) + '"' +
                (isOn ? ' checked' : '') + '>' +
                '<span class="hq-impersonate-text"><strong></strong><small></small></span>';
            btn.querySelector('strong').textContent = u.name;
            btn.querySelector('small').textContent = u.meta;
            btn.addEventListener('click', function () {
                setSelected(kind, u.id, u.company_id);
            });
            list.appendChild(btn);
        });
        if (empty) empty.hidden = visible > 0 || users.length === 0;
        if (users.length === 0) {
            list.innerHTML = '<div class="hq-impersonate-empty">Nessun altro utente o cliente disponibile.</div>';
        }
    }

    search.addEventListener('input', function () { render(search.value); });
    render('');
    if (selected) setSelected('user', selected, 0);
    else if (selectedCo) setSelected('company', 0, selectedCo);
})();
</script>
<?php
accLayoutEnd();
