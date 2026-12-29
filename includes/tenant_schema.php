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
          legal_name VARCHAR(190) NOT NULL DEFAULT '',
          vat_number VARCHAR(32) NOT NULL DEFAULT '',
          tax_code VARCHAR(32) NOT NULL DEFAULT '',
          legal_address VARCHAR(255) NOT NULL DEFAULT '',
          legal_city VARCHAR(120) NOT NULL DEFAULT '',
          legal_postal VARCHAR(16) NOT NULL DEFAULT '',
          legal_country CHAR(2) NOT NULL DEFAULT 'IT',
          pec_email VARCHAR(190) NOT NULL DEFAULT '',
          sdi_code VARCHAR(7) NOT NULL DEFAULT '',
          deployment_mode ENUM('cloud','onprem') NOT NULL DEFAULT 'cloud',
          onprem_base_url VARCHAR(255) NOT NULL DEFAULT '',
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
          status ENUM('pending','paid','failed','refunded','canceled') NOT NULL DEFAULT 'pending',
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

    // Settings per tenant (posta Microsoft/Google/SMTP del cliente, non Core-One)
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS company_settings (
              company_id INT UNSIGNED NOT NULL,
              skey VARCHAR(64) NOT NULL,
              svalue TEXT NULL,
              PRIMARY KEY (company_id, skey),
              INDEX idx_company_settings_key (skey),
              CONSTRAINT fk_hq_company_settings_co FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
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

    // Accettazione Termini SaaS + DPA da company_admin (timestamp + utente + versione bozza)
    $legalCols = [
        'legal_tos_accepted_at' => "ALTER TABLE companies ADD COLUMN legal_tos_accepted_at DATETIME NULL DEFAULT NULL",
        'legal_tos_accepted_by' => "ALTER TABLE companies ADD COLUMN legal_tos_accepted_by INT UNSIGNED NULL DEFAULT NULL",
        'legal_tos_version' => "ALTER TABLE companies ADD COLUMN legal_tos_version VARCHAR(32) NOT NULL DEFAULT ''",
        'legal_dpa_accepted_at' => "ALTER TABLE companies ADD COLUMN legal_dpa_accepted_at DATETIME NULL DEFAULT NULL",
        'legal_dpa_accepted_by' => "ALTER TABLE companies ADD COLUMN legal_dpa_accepted_by INT UNSIGNED NULL DEFAULT NULL",
        'legal_dpa_version' => "ALTER TABLE companies ADD COLUMN legal_dpa_version VARCHAR(32) NOT NULL DEFAULT ''",
    ];
    foreach ($legalCols as $col => $sql) {
        try {
            $exists = $pdo->query('SHOW COLUMNS FROM companies LIKE ' . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    // Anagrafica fiscale / legale cliente (fatturazione + future bozze ToS/DPA)
    $fiscalCols = [
        'legal_name' => "ALTER TABLE companies ADD COLUMN legal_name VARCHAR(190) NOT NULL DEFAULT '' AFTER billing_email",
        'vat_number' => "ALTER TABLE companies ADD COLUMN vat_number VARCHAR(32) NOT NULL DEFAULT '' AFTER legal_name",
        'tax_code' => "ALTER TABLE companies ADD COLUMN tax_code VARCHAR(32) NOT NULL DEFAULT '' AFTER vat_number",
        'legal_address' => "ALTER TABLE companies ADD COLUMN legal_address VARCHAR(255) NOT NULL DEFAULT '' AFTER tax_code",
        'legal_city' => "ALTER TABLE companies ADD COLUMN legal_city VARCHAR(120) NOT NULL DEFAULT '' AFTER legal_address",
        'legal_postal' => "ALTER TABLE companies ADD COLUMN legal_postal VARCHAR(16) NOT NULL DEFAULT '' AFTER legal_city",
        'legal_country' => "ALTER TABLE companies ADD COLUMN legal_country CHAR(2) NOT NULL DEFAULT 'IT' AFTER legal_postal",
        'pec_email' => "ALTER TABLE companies ADD COLUMN pec_email VARCHAR(190) NOT NULL DEFAULT '' AFTER legal_country",
        'sdi_code' => "ALTER TABLE companies ADD COLUMN sdi_code VARCHAR(7) NOT NULL DEFAULT '' AFTER pec_email",
        'deployment_mode' => "ALTER TABLE companies ADD COLUMN deployment_mode ENUM('cloud','onprem') NOT NULL DEFAULT 'cloud' AFTER sdi_code",
        'onprem_base_url' => "ALTER TABLE companies ADD COLUMN onprem_base_url VARCHAR(255) NOT NULL DEFAULT '' AFTER deployment_mode",
    ];
    foreach ($fiscalCols as $col => $sql) {
        try {
            $exists = $pdo->query('SHOW COLUMNS FROM companies LIKE ' . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    // Logo cliente per tenant (file in uploads/brand)
    try {
        $logoCol = $pdo->query("SHOW COLUMNS FROM companies LIKE 'logo_file'")->fetch();
        if (!$logoCol) {
            $pdo->exec(
                "ALTER TABLE companies
                 ADD COLUMN logo_file VARCHAR(64) NOT NULL DEFAULT '' AFTER name"
            );
            // Migrazione da settings.company_logo (legacy globale) sul primo tenant
            try {
                $legacy = '';
                $st = $pdo->prepare('SELECT svalue FROM settings WHERE skey = ? LIMIT 1');
                $st->execute(['company_logo']);
                $legacy = trim((string) ($st->fetchColumn() ?: ''));
                if ($legacy !== '' && preg_match('/^[a-f0-9]{32}\.(png|jpe?g|webp)$/i', $legacy)) {
                    $firstId = (int) $pdo->query('SELECT id FROM companies ORDER BY id ASC LIMIT 1')->fetchColumn();
                    if ($firstId > 0) {
                        $pdo->prepare(
                            "UPDATE companies SET logo_file = ? WHERE id = ? AND logo_file = ''"
                        )->execute([$legacy, $firstId]);
                    }
                }
            } catch (Throwable $e) {
                // ignore
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Soft alert + grace 7gg: data primo superamento utenti fatturati
    try {
        $ovCol = $pdo->query("SHOW COLUMNS FROM companies LIKE 'users_overage_notified'")->fetch();
        if (!$ovCol) {
            $pdo->exec(
                "ALTER TABLE companies
                 ADD COLUMN users_overage_notified TINYINT(1) NOT NULL DEFAULT 0
                 AFTER onboarding_completed"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $ovSince = $pdo->query("SHOW COLUMNS FROM companies LIKE 'users_overage_since'")->fetch();
        if (!$ovSince) {
            $pdo->exec(
                "ALTER TABLE companies
                 ADD COLUMN users_overage_since DATETIME NULL
                 AFTER users_overage_notified"
            );
            // Tenant già in overage (flag): avvia grace da ora
            try {
                $pdo->exec(
                    'UPDATE companies SET users_overage_since = NOW()
                     WHERE users_overage_notified = 1 AND users_overage_since IS NULL'
                );
            } catch (Throwable $e) {
                // ignore
            }
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $ovEnf = $pdo->query("SHOW COLUMNS FROM companies LIKE 'users_overage_enforced_notified'")->fetch();
        if (!$ovEnf) {
            $pdo->exec(
                "ALTER TABLE companies
                 ADD COLUMN users_overage_enforced_notified TINYINT(1) NOT NULL DEFAULT 0
                 AFTER users_overage_since"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Blocco anagrafiche oltre piano
    try {
        $stCol = $pdo->query("SHOW COLUMNS FROM people LIKE 'status'")->fetch();
        if (!$stCol) {
            $pdo->exec(
                "ALTER TABLE people
                 ADD COLUMN status ENUM('active','blocked') NOT NULL DEFAULT 'active' AFTER category"
            );
            $pdo->exec('ALTER TABLE people ADD INDEX idx_people_status (status)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Ruoli sicurezza / responsabilità (RLS, RSPP, …) sull’anagrafica
    try {
        $srCol = $pdo->query("SHOW COLUMNS FROM people LIKE 'safety_roles'")->fetch();
        if (!$srCol) {
            $pdo->exec(
                "ALTER TABLE people
                 ADD COLUMN safety_roles VARCHAR(255) NOT NULL DEFAULT '' AFTER status"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Un login e la sua anagrafica restano la stessa identità anche se cambia l’email.
    try {
        $uidCol = $pdo->query("SHOW COLUMNS FROM people LIKE 'user_id'")->fetch();
        if (!$uidCol) {
            $pdo->exec('ALTER TABLE people ADD COLUMN user_id INT UNSIGNED NULL AFTER company_id');
            $pdo->exec('ALTER TABLE people ADD UNIQUE KEY uq_people_user (user_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Bootstrap legacy mono-tenant: crea un’azienda solo se non c’è già platform SaaS.
    // Altrimenti un wipe lascia companies=0 e settings.company_name ricreerebbe il tenant fantasma.
    $count = (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();
    if ($count === 0) {
        $hasPlatform = 0;
        try {
            $hasPlatform = (int) $pdo->query(
                "SELECT COUNT(*) FROM users WHERE role IN ('platform','admin')"
            )->fetchColumn();
        } catch (Throwable $e) {
            $hasPlatform = 0;
        }
        if ($hasPlatform === 0) {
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
}
