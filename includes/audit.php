<?php

declare(strict_types=1);

/**
 * Registra un’azione amministrativa rilevante.
 * Fallisce in silenzio: l’audit non deve interrompere il flusso operativo.
 *
 * @param array<string,mixed> $meta
 */
function accAudit(
    PDO $pdo,
    string $action,
    string $entity = '',
    ?int $entityId = null,
    array $meta = []
): void {
    $action = trim($action);
    if ($action === '') {
        return;
    }
    try {
        $user = function_exists('accUser') ? accUser() : null;
        $actorId = $user ? (int) ($user['id'] ?? 0) : 0;
        $actorName = '';
        if ($user) {
            $actorName = trim((string) ($user['full_name'] ?? ''));
            if ($actorName === '') {
                $actorName = trim((string) ($user['username'] ?? ''));
            }
        }
        $companyId = 0;
        if (function_exists('accWorkingCompanyId')) {
            $companyId = (int) accWorkingCompanyId();
        } elseif ($user && !empty($user['company_id'])) {
            $companyId = (int) $user['company_id'];
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $metaJson = $meta !== [] ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null;
        if ($metaJson === false) {
            $metaJson = null;
        }
        $when = function_exists('accNow') ? accNow() : date('Y-m-d H:i:s');
        $pdo->prepare(
            'INSERT INTO audit_log
                (actor_user_id, actor_name, action, entity, entity_id, company_id, ip_address, meta_json, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $actorId > 0 ? $actorId : null,
            mb_substr($actorName, 0, 160),
            mb_substr($action, 0, 64),
            mb_substr(trim($entity), 0, 64),
            $entityId !== null && $entityId > 0 ? $entityId : null,
            $companyId > 0 ? $companyId : null,
            mb_substr($ip, 0, 64),
            $metaJson,
            $when,
        ]);
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Scarica un CSV (separatore ;, BOM UTF-8 per Excel IT).
 *
 * @param list<string> $headers
 * @param list<list<scalar|null>> $rows
 */
function accCsvDownload(string $filename, array $headers, array $rows): void
{
    $safe = preg_replace('/[^a-zA-Z0-9._\-]+/', '_', $filename) ?: 'export.csv';
    if (!str_ends_with(strtolower($safe), '.csv')) {
        $safe .= '.csv';
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    if ($out === false) {
        exit;
    }
    fputcsv($out, $headers, ';');
    foreach ($rows as $row) {
        $line = [];
        foreach ($row as $cell) {
            if ($cell === null) {
                $line[] = '';
            } elseif (is_bool($cell)) {
                $line[] = $cell ? '1' : '0';
            } else {
                $line[] = (string) $cell;
            }
        }
        fputcsv($out, $line, ';');
    }
    fclose($out);
    exit;
}
