<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequireCompanyAdmin();
hqRequireTenantOps();
hqBillingEnsureSchema($pdo);

$companyId = accWorkingCompanyId();
$company = $companyId > 0 ? hqCompanyById($pdo, $companyId) : null;
if (!$company) {
    accFlash('Nessuna azienda attiva.', 'err');
    accRedirect('admin/console.php');
}

$planId = (int) ($company['plan_id'] ?? 0);
$plan = $planId > 0 ? hqBillingPlanById($pdo, $planId) : hqBillingDefaultPlan($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'request') {
            $antennas = (int) ($_POST['antennas_qty'] ?? 0);
            $badges = (int) ($_POST['badges_qty'] ?? 0);
            $note = trim((string) ($_POST['note'] ?? ''));
            $result = hqBillingRequestHardware($pdo, $companyId, $antennas, $badges, $note);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Richiesta non inviata.'));
            }
            $q = $result['quote'] ?? [];
            if (function_exists('hqPlatformNotify')) {
                $cname = (string) ($company['name'] ?? 'Tenant');
                $bits = [];
                if ($antennas > 0) {
                    $bits[] = $antennas . ' antenne';
                }
                if ($badges > 0) {
                    $bits[] = $badges . ' badge';
                }
                $detail = $bits ? implode(', ', $bits) : 'hardware';
                $stima = hqBillingFormatEur((int) ($q['total_cents'] ?? 0));
                hqPlatformNotify(
                    $pdo,
                    'HostIQ · richiesta preventivo HW — ' . $cname,
                    "Il cliente {$cname} ha richiesto un preventivo hardware ({$detail}).\nStima listino: {$stima}.\nNota: {$note}\nApri Platform → Pagamenti e rinnovi.",
                    '<p>Il cliente <strong>' . e($cname) . '</strong> ha richiesto un preventivo hardware.</p>'
                    . '<p><strong>' . e($detail) . '</strong> · stima listino ' . e($stima) . '</p>'
                    . ($note !== '' ? '<p>Nota: ' . e($note) . '</p>' : '')
                    . '<p>Apri <em>Platform → Pagamenti e rinnovi</em> per emettere il preventivo.</p>',
                    'Richiesta preventivo hardware'
                );
            }
            accFlash(
                'Richiesta inviata a Core-One. Stima listino '
                . hqBillingFormatEur((int) ($q['total_cents'] ?? 0))
                . ' (il preventivo ufficiale arriva dalla platform).'
            );
        } elseif ($action === 'cancel') {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $result = hqBillingCancelOrder($pdo, $oid, $companyId);
            if (empty($result['ok'])) {
                throw new InvalidArgumentException((string) ($result['error'] ?? 'Annullamento non riuscito.'));
            }
            accFlash('Richiesta annullata.');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('admin/quotes.php');
}

$orders = hqBillingOrders($pdo, $companyId);
$open = array_values(array_filter(
    $orders,
    static fn (array $o): bool => in_array((string) ($o['status'] ?? ''), ['requested', 'quoted'], true)
));

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Preventivi hardware', 'admin/quotes.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Preventivo antenne e badge</h2>
            <p>
                Richiedi antenne RFID per i punti di raccolta e/o badge aggiuntivi.
                Core-One riceve la richiesta, emette il preventivo e conferma l’ordine.
            </p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('admin/console.php')); ?>">Console</a>
            <a class="btn" href="<?php echo e(accAppUrl('admin/rfid_badges.php')); ?>">Badge</a>
        </div>
    </header>

    <div class="hq-stat-grid" style="margin-bottom:18px">
        <article class="hq-stat"><span>Antenne attuali</span><strong><?php echo (int) ($company['antennas_qty'] ?? 0); ?></strong></article>
        <article class="hq-stat"><span>Badge attuali</span><strong><?php echo (int) ($company['badges_qty'] ?? 0); ?></strong></article>
        <?php if ($plan): ?>
            <article class="hq-stat"><span>Listino antenna</span><strong><?php echo e(hqBillingFormatEur((int) $plan['antenna_cents'])); ?></strong></article>
            <article class="hq-stat"><span>Listino badge</span><strong><?php echo e(hqBillingFormatEur((int) $plan['badge_cents'])); ?></strong></article>
        <?php endif; ?>
    </div>
    <?php if ($plan): ?>
        <p class="hint">I prezzi sopra sono indicativi di listino. Il preventivo ufficiale può differire (sconti / lead time).</p>
    <?php else: ?>
        <p class="banner is-err">Nessun piano listino associato: contatta Core-One.</p>
    <?php endif; ?>
</section>

<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Nuova richiesta</h2>
            <p>Una richiesta = add-on hardware. Non modifica subito lo stock: serve conferma platform.</p>
        </div>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="request">
        <div class="hq-form-grid">
            <label>Antenne RFID (punti di raccolta)<?php echo hqFieldHelp('Quante antenne RFID richiedere in questo preventivo.'); ?>
                <input name="antennas_qty" type="number" min="0" value="1" required>
            </label>
            <label>Badge<?php echo hqFieldHelp('Quanti badge RFID richiedere in questo preventivo.'); ?>
                <input name="badges_qty" type="number" min="0" value="0">
            </label>
        </div>
        <label>Nota per Core-One<?php echo hqFieldHelp('Dettaglio per il team commerciale (sede, quantità, note).'); ?>
            <input name="note" maxlength="255" placeholder="Es. 2 antenne sede Milano + 50 badge visitatori">
        </label>
        <button class="btn btn-primary" type="submit" <?php echo $plan ? '' : 'disabled'; ?>>Invia richiesta preventivo</button>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Richieste aperte</h2></div></header>
    <?php if (!$open): ?>
        <p class="note">Nessuna richiesta aperta.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Dettaglio</th><th>Stima / preventivo</th><th>Stato</th><th>Nota</th><th>Quando</th><th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($open as $o): ?>
                    <tr>
                        <td>
                            <?php
                            $bits = [];
                            if ((int) $o['antennas_qty'] > 0) {
                                $bits[] = (int) $o['antennas_qty'] . ' antenne';
                            }
                            if ((int) $o['badges_qty'] > 0) {
                                $bits[] = (int) $o['badges_qty'] . ' badge';
                            }
                            echo e($bits ? implode(' · ', $bits) : '—');
                            ?>
                        </td>
                        <td><?php echo e(hqBillingFormatEur((int) $o['total_cents'])); ?></td>
                        <td><?php echo e(hqBillingStatusLabel((string) $o['status'])); ?></td>
                        <td class="hq-muted"><?php echo e((string) ($o['note'] ?: '—')); ?></td>
                        <td><?php echo e(accFormatWhen((string) $o['created_at'])); ?></td>
                        <td>
                            <?php if ((string) $o['status'] === 'requested'): ?>
                                <form method="post" style="display:inline" onsubmit="return confirm('Annullare questa richiesta?');">
                                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="order_id" value="<?php echo (int) $o['id']; ?>">
                                    <button class="btn" type="submit">Annulla</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Storico movimenti</h2></div></header>
    <?php if (!$orders): ?>
        <p class="note">Nessun movimento ancora.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Tipo</th><th>Dettaglio</th><th>Totale</th><th>Stato</th><th>Origine</th><th>Quando</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td><?php echo e(hqBillingOrderLabel((string) $o['kind'])); ?></td>
                        <td class="hq-muted">
                            <?php
                            $bits = [];
                            if ((int) $o['users_qty'] > 0) {
                                $bits[] = (int) $o['users_qty'] . ' utenti';
                            }
                            if ((int) $o['antennas_qty'] > 0) {
                                $bits[] = (int) $o['antennas_qty'] . ' antenne';
                            }
                            if ((int) $o['badges_qty'] > 0) {
                                $bits[] = (int) $o['badges_qty'] . ' badge';
                            }
                            echo e($bits ? implode(' · ', $bits) : '—');
                            ?>
                        </td>
                        <td><?php echo e(hqBillingFormatEur((int) $o['total_cents'])); ?></td>
                        <td><?php echo e(hqBillingStatusLabel((string) $o['status'])); ?></td>
                        <td><?php echo e((string) ($o['source'] ?? 'platform') === 'company' ? 'Cliente' : 'Platform'); ?></td>
                        <td><?php echo e(accFormatWhen((string) ($o['paid_at'] ?: $o['created_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
accLayoutEnd();
