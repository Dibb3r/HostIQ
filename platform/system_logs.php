<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
hqRequirePlatform();

// Assicura tabella audit (schema Accoglienza / HostIQ)
if (function_exists('migrateAccoglienzaSchema')) {
    // già migrato in db_connect; noop sicuro
}

$q = trim((string) ($_GET['q'] ?? ''));
$actionFilter = trim((string) ($_GET['action'] ?? ''));
$limit = 200;

$sql = 'SELECT a.*, c.name AS company_name
        FROM audit_log a
        LEFT JOIN companies c ON c.id = a.company_id
        WHERE 1=1';
$args = [];
if ($actionFilter !== '') {
    $sql .= ' AND a.action LIKE ?';
    $args[] = '%' . $actionFilter . '%';
}
if ($q !== '') {
    $sql .= ' AND (a.actor_name LIKE ? OR a.action LIKE ? OR a.entity LIKE ? OR a.meta_json LIKE ? OR a.ip_address LIKE ?)';
    $like = '%' . $q . '%';
    array_push($args, $like, $like, $like, $like, $like);
}
$sql .= ' ORDER BY a.id DESC LIMIT ' . (int) $limit;

try {
    if ($args) {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $rows = $st->fetchAll() ?: [];
    } else {
        $rows = $pdo->query($sql)->fetchAll() ?: [];
    }
} catch (Throwable $e) {
    $rows = [];
    accFlash('Tabella audit non disponibile: ' . $e->getMessage(), 'err');
}

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Log di sistema', 'platform/system_logs.php');
?>
<section class="hq-panel">
    <header class="hq-panel-head">
        <div>
            <h2>Log di sistema</h2>
            <p>Azioni rilevanti (login, utenti, settings, badge, export, billing…). Stesso concetto dei system log PrascoSD, su tabella <code>audit_log</code>.</p>
        </div>
        <div class="btn-row">
            <a class="btn" href="<?php echo e(accAppUrl('platform/email_logs.php')); ?>">Log email</a>
            <a class="btn" href="<?php echo e(accAppUrl('platform/index.php')); ?>">Dashboard</a>
        </div>
    </header>
    <?php
    hqRenderLiveFilterForm('system-logs-filter-form', 'platform/system_logs.php', [
        ['name' => 'q', 'label' => 'Cerca', 'value' => $q, 'placeholder' => 'utente, azione, IP, meta…'],
        ['name' => 'action', 'label' => 'Azione contiene', 'value' => $actionFilter, 'placeholder' => 'es. auth.login'],
    ]);
    ?>
    <?php if (!$rows): ?>
        <p class="note">Nessun evento. Dopo login o modifiche admin compariranno qui.</p>
    <?php else: ?>
        <div class="hq-table-wrap">
            <table class="hq-table">
                <thead>
                <tr>
                    <th>Quando</th>
                    <th>Chi</th>
                    <th>Azione</th>
                    <th>Entità</th>
                    <th>Tenant</th>
                    <th>IP</th>
                    <th>Dettaglio</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo e(accFormatWhen((string) $r['created_at'])); ?></td>
                        <td><?php echo e((string) ($r['actor_name'] ?: '—')); ?></td>
                        <td><code><?php echo e((string) $r['action']); ?></code></td>
                        <td class="hq-muted">
                            <?php
                            $ent = trim((string) ($r['entity'] ?? ''));
                            $eid = (int) ($r['entity_id'] ?? 0);
                            echo e($ent !== '' ? ($ent . ($eid > 0 ? ' #' . $eid : '')) : '—');
                            ?>
                        </td>
                        <td class="hq-muted"><?php echo e((string) ($r['company_name'] ?? '—')); ?></td>
                        <td class="hq-muted"><?php echo e((string) ($r['ip_address'] ?: '—')); ?></td>
                        <td class="hq-muted"><small><?php echo e(mb_substr((string) ($r['meta_json'] ?? ''), 0, 120)); ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
accLayoutEnd();
