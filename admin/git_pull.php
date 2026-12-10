<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/includes/git_pull.php';

if (!accIsAdmin()) {
    http_response_code(403);
    exit('Solo un amministratore può aggiornare da GitHub.');
}

$pullOutput = '';
$pullHints = [];
$showModal = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && accVerifyCsrf($_POST['csrf'] ?? null)) {
    if (($_POST['action'] ?? '') === 'git_pull') {
        @set_time_limit(180);
        $result = gitPullExecute();
        $pullOutput = (string) ($result['output'] ?? '');
        $pullHints = $result['hints'] ?? [];
        $showModal = true;
        $branch = (string) ($result['branch'] ?? '');
        $summary = (string) ($result['summary'] ?? '');
        if (!empty($result['ok'])) {
            accFlash('Pull completato su ' . ($branch !== '' ? $branch : 'branch') . ' — ' . $summary);
        } else {
            accFlash('Pull non riuscito — ' . ($summary !== '' ? $summary : 'errore'), 'err');
        }
    }
    // Non redirect: mostriamo output in pagina.
}

$status = gitPullCollectStatus();
$canPull = !empty($status['can_pull']);

require dirname(__DIR__) . '/includes/layout.php';
accLayoutStart('Git pull', 'admin/git_pull.php');
?>
<p class="lead">In locale: commit + push su GitHub. Qui sul server: solo Pull (niente push, niente commit).</p>
<p class="hint">Esegue <code>git fetch origin</code> e <code>git pull --ff-only</code> sul branch corrente. Solo fast-forward.</p>

<div class="table-wrap" style="margin:14px 0">
<table>
    <tbody>
        <tr><th>Cartella</th><td><code><?php echo e((string) ($status['repo'] ?? '')); ?></code></td></tr>
        <tr>
            <th>Branch</th>
            <td>
                <code><?php echo e((string) (($status['branch'] ?? '') !== '' ? $status['branch'] : '—')); ?></code>
                <?php if (!empty($status['detached'])): ?> <span class="hint">detached HEAD</span><?php endif; ?>
            </td>
        </tr>
        <tr><th>Origin</th><td><code><?php echo e((string) (($status['origin_url'] ?? '') !== '' ? $status['origin_url'] : '—')); ?></code></td></tr>
        <tr><th>Ultimo commit</th><td><code><?php echo e((string) (($status['head'] ?? '') !== '' ? $status['head'] : '—')); ?></code></td></tr>
        <tr>
            <th>Upstream</th>
            <td>
                <code><?php echo e((string) (($status['upstream'] ?? '') !== '' ? $status['upstream'] : '—')); ?></code>
                <?php if ($status['ahead'] !== null || $status['behind'] !== null): ?>
                    <span class="hint">ahead <?php echo (int) ($status['ahead'] ?? 0); ?> · behind <?php echo (int) ($status['behind'] ?? 0); ?></span>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <th>Utente processo</th>
            <td>
                <code><?php echo e((string) ($status['process_user'] ?? '')); ?></code>
                <?php if (!empty($status['owner']['name'])): ?>
                    · owner cartella <code><?php echo e((string) $status['owner']['name']); ?></code>
                <?php endif; ?>
            </td>
        </tr>
        <?php if (!empty($status['ssh_key']) || !empty($status['ssh_source'])): ?>
        <tr>
            <th>Chiave SSH</th>
            <td>
                <code><?php echo e((string) ($status['ssh_key'] ?: '—')); ?></code>
                <?php if (!empty($status['ssh_source'])): ?>
                    <span class="hint">(<?php echo e((string) $status['ssh_source']); ?>)</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endif; ?>
        <tr>
            <th>git status -sb</th>
            <td><pre style="margin:0;white-space:pre-wrap;font-size:.85rem"><?php echo e((string) (($status['status_sb'] ?? '') !== '' ? $status['status_sb'] : '—')); ?></pre></td>
        </tr>
    </tbody>
</table>
</div>

<?php if (!$canPull && !empty($status['block_reason'])): ?>
    <p class="banner is-err">Pull non disponibile: <?php echo e((string) $status['block_reason']); ?></p>
<?php endif; ?>

<?php if (!empty($status['hints'])): ?>
    <div class="banner" style="background:#ecfeff;color:#0f766e">
        <strong>Suggerimenti</strong>
        <ul style="margin:.4rem 0 0;padding-left:1.2rem">
            <?php foreach ($status['hints'] as $hint): ?>
                <li><code style="white-space:pre-wrap;font-size:.82rem"><?php echo e((string) $hint); ?></code></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" style="margin-top:1rem" onsubmit="return confirm('Eseguire git pull --ff-only da origin sul branch corrente?');">
    <input type="hidden" name="csrf" value="<?php echo e(accCsrf()); ?>">
    <input type="hidden" name="action" value="git_pull">
    <button class="btn btn-primary" type="submit" <?php echo $canPull ? '' : 'disabled'; ?>>Pull</button>
</form>
<p class="hint">Se questa pagina non è ancora in produzione, fai un primo pull SSH una tantum come owner del repo, poi usa questo pulsante.</p>

<?php if ($showModal): ?>
<div class="panel" style="margin-top:18px">
    <h2 style="margin-top:0">Esito Git pull</h2>
    <?php if ($pullHints): ?>
        <div class="banner" style="background:#ecfeff;color:#0f766e;margin-bottom:10px">
            <?php foreach ($pullHints as $hint): ?>
                <div style="font-size:.85rem;margin:.2rem 0"><code><?php echo e((string) $hint); ?></code></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <pre style="white-space:pre-wrap;font-size:.85rem;background:#0f172a;color:#e2e8f0;padding:14px;border-radius:12px;overflow:auto"><?php echo e($pullOutput !== '' ? $pullOutput : '—'); ?></pre>
</div>
<?php endif; ?>
<?php accLayoutEnd(); ?>
