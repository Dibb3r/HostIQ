<?php

declare(strict_types=1);

/**
 * Log invii email (stile PrascoSD email_logs).
 */

function hqMailLogEnsureSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS email_logs (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          to_email VARCHAR(190) NOT NULL,
          subject VARCHAR(255) NOT NULL DEFAULT '',
          status VARCHAR(80) NOT NULL DEFAULT '',
          provider VARCHAR(32) NOT NULL DEFAULT '',
          context VARCHAR(64) NOT NULL DEFAULT '',
          company_id INT UNSIGNED NULL,
          response_body TEXT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_email_logs_created (created_at),
          INDEX idx_email_logs_status (status),
          INDEX idx_email_logs_to (to_email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

/**
 * @param array{ok?:bool,error?:string,response?:string,http_code?:mixed} $result
 */
function hqMailLogWrite(
    PDO $pdo,
    string $to,
    string $subject,
    array $result,
    string $provider = '',
    string $context = '',
    ?int $companyId = null
): void {
    try {
        hqMailLogEnsureSchema($pdo);
        $ok = !empty($result['ok']);
        $status = $ok ? 'sent' : ('error:' . mb_substr((string) ($result['error'] ?? $result['http_code'] ?? 'fail'), 0, 60));
        $body = (string) ($result['response'] ?? $result['error'] ?? '');
        if ($companyId === null && function_exists('accWorkingCompanyId')) {
            $cid = (int) accWorkingCompanyId();
            $companyId = $cid > 0 ? $cid : null;
        }
        if ($provider === '' && function_exists('hqMailProvider')) {
            $provider = hqMailProvider($pdo);
        }
        $when = function_exists('accNow') ? accNow() : date('Y-m-d H:i:s');
        $pdo->prepare(
            'INSERT INTO email_logs (to_email, subject, status, provider, context, company_id, response_body, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            mb_substr(strtolower(trim($to)), 0, 190),
            mb_substr($subject, 0, 255),
            mb_substr($status, 0, 80),
            mb_substr($provider, 0, 32),
            mb_substr($context, 0, 64),
            $companyId,
            mb_substr($body, 0, 2000),
            $when,
        ]);
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * @return list<array<string,mixed>>
 */
function hqMailLogList(PDO $pdo, int $limit = 200, string $statusFilter = ''): array
{
    hqMailLogEnsureSchema($pdo);
    $limit = max(1, min(500, $limit));
    if ($statusFilter === 'ok') {
        $st = $pdo->query(
            "SELECT el.*, c.name AS company_name
             FROM email_logs el
             LEFT JOIN companies c ON c.id = el.company_id
             WHERE el.status LIKE 'sent%'
             ORDER BY el.id DESC LIMIT {$limit}"
        );
        return $st ? ($st->fetchAll() ?: []) : [];
    }
    if ($statusFilter === 'error') {
        $st = $pdo->query(
            "SELECT el.*, c.name AS company_name
             FROM email_logs el
             LEFT JOIN companies c ON c.id = el.company_id
             WHERE el.status NOT LIKE 'sent%'
             ORDER BY el.id DESC LIMIT {$limit}"
        );
        return $st ? ($st->fetchAll() ?: []) : [];
    }
    $st = $pdo->query(
        "SELECT el.*, c.name AS company_name
         FROM email_logs el
         LEFT JOIN companies c ON c.id = el.company_id
         ORDER BY el.id DESC LIMIT {$limit}"
    );
    return $st ? ($st->fetchAll() ?: []) : [];
}
