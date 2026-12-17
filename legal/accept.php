<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once __DIR__ . '/_common.php';
require_once dirname(__DIR__) . '/includes/legal_accept.php';

$user = accUser();
if (!$user || !accIsCompanyAdmin($user)) {
    http_response_code(403);
    exit('Solo il Responsabile azienda può accettare Termini e DPA.');
}

$co = accWorkingCompany($pdo);
if (!$co) {
    accFlash('Nessuna azienda in contesto.', 'err');
    accRedirect('index.php');
}

$version = hqLegalDocsVersion();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $ackTos = !empty($_POST['ack_tos']);
    $ackDpa = !empty($_POST['ack_dpa']);
    if (!$ackTos || !$ackDpa) {
        $error = 'Per continuare conferma entrambi i documenti (Termini e DPA).';
    } else {
        $res = hqRecordCompanyLegalAcceptance(
            $pdo,
            (int) $co['id'],
            (int) ($user['id'] ?? 0),
            $version
        );
        if (!empty($res['ok'])) {
            accFlash('Termini di servizio e DPA accettati (versione ' . $version . ').');
            if (function_exists('hqOnboardingShouldForce') && hqOnboardingShouldForce($pdo)) {
                accRedirect('admin/onboarding.php');
            }
            accRedirect('index.php');
        }
        $error = (string) ($res['error'] ?? 'Operazione non riuscita.');
    }
}

if (hqCompanyLegalAccepted($co, $version)) {
    accRedirect('index.php');
}

$p = legalProviderParty();
require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Accettazione documenti legali', 'legal/accept.php');
?>
<section class="panel stack" style="max-width:720px">
    <h1>Accettazione Termini e DPA</h1>
    <p class="lead">
        Prima di usare HostIQ come Responsabile azienda di
        <strong><?php echo e((string) ($co['name'] ?? $co['legal_name'] ?? '')); ?></strong>,
        conferma di aver letto e accettato i documenti (versione <code><?php echo e($version); ?></code>).
        L’accettazione viene registrata con data, utente e versione.
    </p>
    <?php if ($error !== ''): ?>
        <p class="banner is-err" role="alert"><?php echo e($error); ?></p>
    <?php endif; ?>
    <ul>
        <li><a href="<?php echo e(accAppUrl('legal/termini.php')); ?>" target="_blank" rel="noopener">Termini di servizio SaaS (bozza)</a></li>
        <li><a href="<?php echo e(accAppUrl('legal/dpa.php')); ?>" target="_blank" rel="noopener">Data Processing Agreement (bozza)</a></li>
        <li><a href="<?php echo e(accAppUrl('legal/privacy.php')); ?>" target="_blank" rel="noopener">Informativa privacy (bozza)</a></li>
    </ul>
    <p class="hint">
        Fornitore: <?php echo e((string) $p['legal_name']); ?> · Privacy <?php echo e((string) $p['privacy_email']); ?>.
        I testi restano bozza finché non validati da un avvocato; l’accettazione registra comunque il consenso del Cliente alla versione mostrata.
    </p>
    <form class="stack" method="post" id="hq-legal-accept-form">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <label class="choice">
            <input type="checkbox" name="ack_tos" id="hq-ack-tos" value="1" required>
            <span>Ho letto e accetto i <strong>Termini di servizio</strong> (versione <?php echo e($version); ?>).</span>
        </label>
        <label class="choice">
            <input type="checkbox" name="ack_dpa" id="hq-ack-dpa" value="1" required>
            <span>Ho letto e accetto il <strong>DPA GDPR</strong> (versione <?php echo e($version); ?>).</span>
        </label>
        <button class="btn btn-primary" type="submit" id="hq-legal-accept-submit" disabled>
            Registra accettazione
        </button>
    </form>
</section>
<script>
(function () {
    var tos = document.getElementById('hq-ack-tos');
    var dpa = document.getElementById('hq-ack-dpa');
    var btn = document.getElementById('hq-legal-accept-submit');
    if (!tos || !dpa || !btn) return;
    function sync() {
        var ok = tos.checked && dpa.checked;
        btn.disabled = !ok;
        btn.classList.toggle('is-ready', ok);
    }
    tos.addEventListener('change', sync);
    dpa.addEventListener('change', sync);
    sync();
})();
</script>
<?php
accLayoutEnd();
