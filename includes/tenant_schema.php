<?php

declare(strict_types=1);

/** Multi-azienda HostIQ: tenant (companies) + pagamenti + ruoli platform/company. */
function migrateHostIqTenantSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS companies (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          slug VARCHAR(64) NOT NULL,
          name VARCHAR(160) NOT NULL,
          plan ENUM('trial','starter','business','enterprise') NOT NULL DEFAULT 'trial',
          status ENUM('active','suspended','churned') NOT NULL DEFAULT 'active',
          billing_status ENUM('trialing','ok','past_due','canceled') NOT NULL DEFAULT 'trialing',
          billing_email VARCHAR(190) NOT NULL DEFAULT '',
          max_users INT UNSIGNED NOT NULL DEFAULT 10,
          notes TEXT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_companies_slug (slug),
          INDEX idx_companies_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS company_payments (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          company_id INT UNSIGNED NOT NULL,
          amount_cents INT NOT NULL DEFAULT 0,
          currency CHAR(3) NOT NULL DEFAULT 'EUR',
          status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
          period_label VARCHAR(64) NOT NULL DEFAULT '',
          paid_at DATETIME NULL,
          note VARCHAR(255) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_pay_company (company_id, created_at),
          CONSTRAINT fk_hq_pay_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // users.company_id
    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'company_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE users ADD COLUMN company_id INT UNSIGNED NULL AFTER privileges');
            $pdo->exec('ALTER TABLE users ADD INDEX idx_users_company (company_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Expand roles: keep legacy admin as company admin synonym
    try {
        $pdo->exec(
            "ALTER TABLE users
             MODIFY role ENUM('platform','company_admin','admin','reception') NOT NULL DEFAULT 'reception'"
        );
    } catch (Throwable $e) {
        // ignore
    }

    // people.company_id + categories
    try {
        $col = $pdo->query("SHOW COLUMNS FROM people LIKE 'company_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE people ADD COLUMN company_id INT UNSIGNED NULL AFTER id');
            $pdo->exec('ALTER TABLE people ADD INDEX idx_people_company (company_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $pdo->exec(
            "ALTER TABLE people
             MODIFY category ENUM('visitor','consultant','employee','supplier','client') NOT NULL DEFAULT 'visitor'"
        );
    } catch (Throwable $e) {
        // ignore
    }

    // branches.company_id
    try {
        $col = $pdo->query("SHOW COLUMNS FROM branches LIKE 'company_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE branches ADD COLUMN company_id INT UNSIGNED NULL AFTER id');
            $pdo->exec('ALTER TABLE branches ADD INDEX idx_branches_company (company_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Wizard primo accesso company_admin
    try {
        $obCol = $pdo->query("SHOW COLUMNS FROM companies LIKE 'onboarding_completed'")->fetch();
        if (!$obCol) {
            $pdo->exec(
                "ALTER TABLE companies
                 ADD COLUMN onboarding_completed TINYINT(1) NOT NULL DEFAULT 0 AFTER notes"
            );
            // Tenant già presenti: non bloccare la console
            $pdo->exec('UPDATE companies SET onboarding_completed = 1');
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Ensure at least one company from settings.company_name
    $count = (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();
    if ($count === 0) {
        $name = 'Azienda';
        try {
            $st = $pdo->prepare('SELECT svalue FROM settings WHERE skey = ?');
            $st->execute(['company_name']);
            $v = $st->fetchColumn();
            if (is_string($v) && trim($v) !== '') {
                $name = trim($v);
            }
        } catch (Throwable $e) {
            // ignore
        }
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?: 'azienda';
        $slug = trim($slug, '-') ?: 'azienda';
        $pdo->prepare(
            "INSERT INTO companies (slug, name, plan, status, billing_status) VALUES (?,?, 'trial', 'active', 'trialing')"
        )->execute([$slug, $name]);
        $cid = (int) $pdo->lastInsertId();
        try {
            $pdo->exec('UPDATE users SET company_id = ' . $cid . ' WHERE company_id IS NULL AND role <> \'platform\'');
            $pdo->exec('UPDATE branches SET company_id = ' . $cid . ' WHERE company_id IS NULL');
            $pdo->exec('UPDATE people SET company_id = ' . $cid . ' WHERE company_id IS NULL');
        } catch (Throwable $e) {
            // ignore
        }
    }
}
