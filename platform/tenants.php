<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();
hqEnsureTenantSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? 'save');
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0) ?: null;
            $cid = hqSaveCompany($pdo, $_POST, $id);
            if (!$id) {
                // allinea settings brand se è l’unica / attiva
                accSetSetting($pdo, 'company_name', trim((string) ($_POST['name'] ?? '')));
            }
            accFlash($id ? 'Azienda aggiornata.' : 'Azienda creata.');
            accRedirect('platform/tenants.php?edit=' . $cid);
        }
        if ($action === 'switch') {
            $cid = (int) ($_POST['company_id'] ?? 0);
            if ($cid <= 0 || !hqCompanyById($pdo, $cid)) {
                throw new InvalidArgumentException('Tenant non valido.');
            }
            accEnterTenantConsole($cid);
            $name = (string) (hqCompanyById($pdo, $cid)['name'] ?? '');
            accFlash('Ambiente cliente aperto: ' . $name . '. Usa «Torna alla Platform» quando hai finito.');
            accRedirect('admin/console.php');
        }
    } catch (Throwable $e) {
        accFlash($e->getMessage(), 'err');
    }
    accRedirect('platform/tenants.php');
}

$companies = hqCompanies($pdo);
$plans = hqBillingPlans($pdo, true);
$editId = (int) ($_GET['edit'] ?? 0);
$edit = $editId > 0 ? hqCompanyById($pdo, $editId) : null;
$activeId = accWorkingCompanyId();

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Tenant HostIQ', 'platform/tenants.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2><?php echo $edit ? 'Modifica azienda' : 'Nuova azienda'; ?></h2>
            <p>Ogni tenant è un cliente HostIQ (cloud o on-prem). I responsabili aziendali gestiscono sedi, sale e anagrafiche.</p>
        </div>
        <a class="btn" href="<?php echo e(accAppUrl('platform/index.php')); ?>">Dashboard platform</a>
    </header>
    <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo e((string) ($edit['id'] ?? 0)); ?>">
        <div class="hq-form-grid">
            <label>Nome
                <input name="name" required maxlength="160" value="<?php echo e((string) ($edit['name'] ?? '')); ?>" placeholder="Es. Demo SpA">
            </label>
            <label>Slug
                <input name="slug" maxlength="64" value="<?php echo e((string) ($edit['slug'] ?? '')); ?>" placeholder="demo" spellcheck="false">
            </label>
            <label>Piano listino
                <select name="plan_id">
                    <option value="0">— legacy —</option>
                    <?php foreach ($plans as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>" <?php echo (int) ($edit['plan_id'] ?? 0) === (int) $p['id'] ? 'selected' : ''; ?>>
                            <?php echo e((string) $p['name']); ?> (<?php echo (int) $p['included_users']; ?> ut. · <?php echo e(hqBillingFormatEur((int) $p['user_month_cents'])); ?>/mese)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <input type="hidden" name="plan" value="<?php echo e((string) ($edit['plan'] ?? 'trial')); ?>">
            <label>Utenti fatturati
                <input name="billed_users" type="number" min="1" max="100000"
                       value="<?php echo e((string) ($edit['billed_users'] ?? ($edit['max_users'] ?? 100))); ?>">
            </label>
            <label>Stato
                <select name="status">
                    <?php foreach (['active','suspended','churned'] as $s): ?>
                        <option value="<?php echo $s; ?>" <?php echo (($edit['status'] ?? 'active') === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Billing
                <select name="billing_status">
                    <?php foreach (['trialing','ok','past_due','canceled'] as $b): ?>
                        <option value="<?php echo $b; ?>" <?php echo (($edit['billing_status'] ?? 'trialing') === $b) ? 'selected' : ''; ?>><?php echo $b; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Email billing
                <input name="billing_email" type="email" maxlength="190" value="<?php echo e((string) ($edit['billing_email'] ?? '')); ?>">
            </label>
            <label>Max utenti
                <input name="max_users" type="number" min="1" max="500" value="<?php echo e((string) ($edit['max_users'] ?? 10)); ?>">
            </label>
        </div>
        <label>Note interne
            <textarea name="notes" rows="2"><?php echo e((string) ($edit['notes'] ?? '')); ?></textarea>
        </label>
        <div class="btn-row">
            <button class="btn btn-primary" type="submit"><?php echo $edit ? 'Salva' : 'Crea tenant'; ?></button>
            <?php if ($edit): ?><a class="btn" href="<?php echo e(accAppUrl('platform/tenants.php')); ?>">Annulla</a><?php endif; ?>
        </div>
    </form>
</section>

<section class="hq-panel">
    <header class="hq-panel-head"><div><h2>Aziende</h2></div></header>
    <div class="hq-table-wrap">
        <table class="hq-table">
            <thead><tr><th>Nome</th><th>Piano</th><th>Stato</th><th>Billing</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($companies as $c): ?>
                <tr>
                    <td>
                        <strong><?php echo e((string) $c['name']); ?></strong>
                        <div class="hq-muted"><?php echo e((string) $c['slug']); ?><?php echo (int) $c['id'] === $activeId ? ' · attiva in sessione' : ''; ?></div>
                    </td>
                    <td><?php echo e((string) $c['plan']); ?></td>
                    <td><?php echo e((string) $c['status']); ?></td>
                    <td><?php echo e((string) $c['billing_status']); ?></td>
                    <td class="btn-row">
                        <a class="btn" href="<?php echo e(accAppUrl('platform/tenants.php?edit=' . (int) $c['id'])); ?>">Modifica</a>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
                            <input type="hidden" name="action" value="switch">
                            <input type="hidden" name="company_id" value="<?php echo (int) $c['id']; ?>">
                            <button class="btn btn-primary" type="submit">Apri ambiente cliente</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php accLayoutEnd(); ?>
