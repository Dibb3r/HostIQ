<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqBillingEnsureSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'save');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $result = hqBillingPlanDelete($pdo, $id);
        if (!empty($result['ok'])) {
            if (function_exists('accAudit')) {
                accAudit($pdo, 'billing.plan_delete', 'billing_plan', $id, [
                    'code' => (string) ($_POST['code'] ?? ''),
                    'name' => (string) ($_POST['name'] ?? ''),
                ]);
            }
            accFlash('Voce di listino eliminata.');
        } else {
            accFlash((string) ($result['error'] ?? 'Eliminazione non riuscita.'), 'err');
        }
        accRedirect('platform/plans.php');
    }

    $in = $_POST;
    $in['active'] = isset($_POST['active']) ? 1 : 0;
    $result = hqBillingPlanSave($pdo, $in, $id);
    if (!empty($result['ok'])) {
        accFlash($id > 0 ? 'Piano aggiornato.' : 'Piano creato.');
        accRedirect('platform/plans.php');
    }
    accFlash((string) ($result['error'] ?? 'Salvataggio non riuscito.'), 'err');
    accRedirect('platform/plans.php' . ($id > 0 ? '?edit=' . $id : '?new=1'));
}

$plans = hqBillingPlans($pdo, false);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId > 0 ? hqBillingPlanById($pdo, $editId) : null;
$openPlanForm = (bool) $edit || isset($_GET['new']);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Piani e listino', 'platform/plans.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head hq-toolbar">
        <div>
            <h2>Listino</h2>
            <p>
                Canone mensile = <strong>solo utenti</strong> × prezzo/utente (in offerta: display mensile, fattura annuale).
                HW = <strong>antenne outdoor IP65</strong> (punto di raccolta) + <strong>badge UHF</strong> + <strong>tablet</strong>.
                Gli <strong>accessori</strong> hanno un costo e una nota per cablaggi e il resto da acquistare.
                L’<strong>intervento</strong> di installazione/configurazione è un default di listino, modificabile in offerta.
                I piani catalogo <code>start</code>/<code>base</code>/<code>plus</code>/<code>scale</code> vengono creati se mancanti; le modifiche e le cancellazioni da questa pagina restano stabili.
            </p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/billing.php')); ?>">Pagamenti</a>
            <a class="btn btn-primary" href="<?php echo e(accAppUrl('platform/plans.php?new=1')); ?>">Nuovo</a>
        </div>
    </header>
    <div class="hq-table-wrap">
        <table class="hq-table">
            <thead>
            <tr>
                <th>Piano</th>
                <th>Utenti</th>
                <th>€/utente mese</th>
                <th>Antenna</th>
                <th>Badge</th>
                <th>Tablet</th>
                <th>Accessori</th>
                <th>Intervento</th>
                <th>Extra min</th>
                <th>Stato</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($plans as $p): ?>
                <tr>
                    <td>
                        <strong><?php echo e((string) $p['name']); ?></strong>
                        <div class="hq-muted"><?php echo e((string) $p['code']); ?></div>
                    </td>
                    <td><?php echo (int) $p['included_users']; ?></td>
                    <td><?php echo e(hqBillingFormatEur((int) $p['user_month_cents'])); ?></td>
                    <td><?php echo e(hqBillingFormatEur((int) $p['antenna_cents'])); ?></td>
                    <td><?php echo e(hqBillingFormatEur((int) $p['badge_cents'])); ?></td>
                    <td><?php echo e(hqBillingFormatEur((int) ($p['tablet_cents'] ?? 0))); ?></td>
                    <td>
                        <?php echo e(hqBillingFormatEur((int) ($p['accessories_cents'] ?? 0))); ?>
                        <?php if (trim((string) ($p['accessories_note'] ?? '')) !== ''): ?>
                            <div class="hq-muted"><?php echo e((string) $p['accessories_note']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e(hqBillingFormatEur((int) ($p['install_cents'] ?? 0))); ?></td>
                    <td>+<?php echo (int) $p['badge_extra_min']; ?></td>
                    <td><?php echo !empty($p['active']) ? 'attivo' : 'off'; ?></td>
                    <td>
                        <div class="btn-row" style="flex-wrap:wrap;gap:6px;justify-content:flex-end">
                            <a class="btn" href="<?php echo e(accAppUrl('platform/plans.php?edit=' . (int) $p['id'])); ?>">Modifica</a>
                            <form method="post" style="display:inline;margin:0" onsubmit="return confirm('Eliminare definitivamente il piano «<?php echo e((string) $p['name']); ?>» (<?php echo e((string) $p['code']); ?>)? Se è usato da tenant o ordini l’operazione verrà rifiutata.');">
                                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                                <input type="hidden" name="code" value="<?php echo e((string) $p['code']); ?>">
                                <input type="hidden" name="name" value="<?php echo e((string) $p['name']); ?>">
                                <button class="btn btn-danger" type="submit">Elimina</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="hq-glass-overlay" id="plan-form" hidden data-hq-dialog<?php echo $openPlanForm ? ' data-hq-dialog-open-on-load' : ''; ?>>
    <div class="hq-glass-dialog" role="dialog" aria-modal="true" aria-labelledby="plan-form-title">
        <header class="hq-glass-head" data-hq-dialog-drag>
            <div>
                <h2 id="plan-form-title"><?php echo $edit ? 'Modifica piano' : 'Nuovo piano'; ?></h2>
            </div>
            <button type="button" class="hq-glass-close" data-hq-dialog-close aria-label="Chiudi">&times;</button>
        </header>
        <div class="hq-glass-body">
            <form class="stack" method="post">
                <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int) ($edit['id'] ?? 0); ?>">
                <div class="hq-form-grid">
                    <label>Codice<?php echo hqFieldHelp('Identificativo tecnico univoco del piano (es. base, pro). Non usare spazi.'); ?>
                        <input name="code" required maxlength="32" spellcheck="false"
                               value="<?php echo e((string) ($edit['code'] ?? ($edit ? '' : 'base'))); ?>"
                               placeholder="base">
                    </label>
                    <label>Nome<?php echo hqFieldHelp('Nome visualizzato nel listino e nelle schermate commerciali.'); ?>
                        <input name="name" required maxlength="120"
                               value="<?php echo e((string) ($edit['name'] ?? ($edit ? '' : 'Base'))); ?>">
                    </label>
                    <label>Utenti inclusi (base)<?php echo hqFieldHelp('Numero di utenti fatturabili inclusi nel canone base del piano.'); ?>
                        <input name="included_users" type="number" min="1" max="100000"
                               value="<?php echo e((string) ($edit['included_users'] ?? 50)); ?>">
                    </label>
                    <label>Prezzo utente / mese (EUR)<?php echo hqFieldHelp('Canone mensile per ogni utente fatturabile (in euro). Display mensile; fattura annuale in offerta.'); ?>
                        <input name="user_month_eur" required inputmode="decimal"
                               value="<?php echo e(number_format(((int) ($edit['user_month_cents'] ?? 39)) / 100, 2, ',', '')); ?>"
                               placeholder="0,39">
                    </label>
                    <label>Costo antenna RFID (EUR)<?php echo hqFieldHelp('Kit antenna outdoor IP65 (reader + PoE + staffa) per punto di raccolta.'); ?>
                        <input name="antenna_eur" required inputmode="decimal"
                               value="<?php echo e(number_format(((int) ($edit['antenna_cents'] ?? 54900)) / 100, 2, ',', '')); ?>"
                               placeholder="549,00">
                    </label>
                    <label>Costo badge (EUR)<?php echo hqFieldHelp('Badge UHF programmato (encoding + kit).'); ?>
                        <input name="badge_eur" required inputmode="decimal"
                               value="<?php echo e(number_format(((int) ($edit['badge_cents'] ?? 120)) / 100, 2, ',', '')); ?>"
                               placeholder="1,20">
                    </label>
                    <label>Costo tablet (EUR)<?php echo hqFieldHelp('Tablet del totem / ingresso. In acquisto iniziale il preventivo propone 1 pezzo, modificabile.'); ?>
                        <input name="tablet_eur" inputmode="decimal"
                               value="<?php echo isset($edit['tablet_cents']) ? e(number_format(((int) $edit['tablet_cents']) / 100, 2, ',', '')) : ''; ?>"
                               placeholder="Opzionale">
                    </label>
                    <label>Costo accessori (EUR)<?php echo hqFieldHelp('Importo di listino per gli accessori della fornitura. In offerta si può modificare.'); ?>
                        <input name="accessories_eur" inputmode="decimal"
                               value="<?php echo isset($edit['accessories_cents']) ? e(number_format(((int) $edit['accessories_cents']) / 100, 2, ',', '')) : ''; ?>"
                               placeholder="Opzionale">
                    </label>
                    <label>Nota accessori<?php echo hqFieldHelp('Cosa comprende il costo accessori: cablaggi, canaline, staffe e il resto da acquistare.'); ?>
                        <textarea name="accessories_note" rows="2" maxlength="500" placeholder="Opzionale"><?php echo e((string) ($edit['accessories_note'] ?? '')); ?></textarea>
                    </label>
                    <label>Intervento installazione (EUR)<?php echo hqFieldHelp('Default di listino per installazione e configurazione. In offerta si può modificare. Vuoto = da definire.'); ?>
                        <input name="install_eur" inputmode="decimal"
                               value="<?php echo isset($edit['install_cents']) ? e(number_format(((int) $edit['install_cents']) / 100, 2, ',', '')) : ''; ?>"
                               placeholder="Opzionale">
                    </label>
                    <label>Extra badge oltre dipendenti<?php echo hqFieldHelp('Badge minimi = dipendenti + questo valore. Utile per scorte e visitatori.'); ?>
                        <input name="badge_extra_min" type="number" min="0" max="10000"
                               value="<?php echo e((string) ($edit['badge_extra_min'] ?? 20)); ?>">
                        <span class="hint">Minimo badge = dipendenti + questo valore (default 20).</span>
                    </label>
                    <label>Ordine<?php echo hqFieldHelp('Posizione nel listino: numeri più bassi compaiono prima. Es. 10, 20, 30.'); ?>
                        <input name="sort_order" type="number" value="<?php echo e((string) ($edit['sort_order'] ?? 10)); ?>">
                    </label>
                </div>
                <label class="choice">
                    <input type="checkbox" name="active" value="1" <?php echo (($edit['active'] ?? 1) ? 'checked' : ''); ?>>
                    <span>Piano attivo nel listino<?php echo hqFieldHelp('Se disattivo, il piano non è selezionabile per nuovi clienti.'); ?></span>
                </label>
                <label>Note<?php echo hqFieldHelp('Note interne sul piano (visibili agli operatori, non ai clienti finali).'); ?>
                    <textarea name="notes" rows="2" maxlength="500"><?php echo e((string) ($edit['notes'] ?? '')); ?></textarea>
                </label>
                <div class="btn-row">
                    <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva piano' : 'Crea piano'; ?></button>
                    <?php if ($edit): ?>
                        <a class="btn" href="<?php echo e(accAppUrl('platform/plans.php')); ?>">Annulla</a>
                    <?php else: ?>
                        <button type="button" class="btn" data-hq-dialog-close>Chiudi</button>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($edit): ?>
                <form method="post" style="margin-top:12px" onsubmit="return confirm('Eliminare definitivamente il piano «<?php echo e((string) $edit['name']); ?>»?');">
                    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
                    <input type="hidden" name="code" value="<?php echo e((string) $edit['code']); ?>">
                    <input type="hidden" name="name" value="<?php echo e((string) $edit['name']); ?>">
                    <button class="btn btn-danger" type="submit">Elimina piano</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php accLayoutEnd(); ?>
