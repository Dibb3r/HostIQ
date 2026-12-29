<?php

declare(strict_types=1);

function migrateHostIqSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          username VARCHAR(80) NOT NULL,
          password VARCHAR(255) NOT NULL,
          full_name VARCHAR(160) NOT NULL,
          email VARCHAR(190) NULL,
          role ENUM('admin','reception') NOT NULL DEFAULT 'reception',
          privileges VARCHAR(255) NOT NULL DEFAULT '',
          status ENUM('active','inactive') NOT NULL DEFAULT 'active',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_users_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $privCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'privileges'")->fetch();
        if (!$privCol) {
            $pdo->exec(
                "ALTER TABLE users
                 ADD COLUMN privileges VARCHAR(255) NOT NULL DEFAULT '' AFTER role"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS login_attempts (
          ip_address VARCHAR(64) NOT NULL PRIMARY KEY,
          attempts INT UNSIGNED NOT NULL DEFAULT 0,
          last_attempt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS settings (
          skey VARCHAR(64) NOT NULL PRIMARY KEY,
          svalue TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Default brand tenant — override da Admin → Identità aziendale
    $brandDefaults = [
        'company_name' => 'Azienda',
        'brand_primary_hex' => '#52ae32',
        'brand_secondary_hex' => '#545857',
        'brand_primary_pantone' => '',
        'brand_secondary_pantone' => '',
    ];
    $insBrand = $pdo->prepare(
        'INSERT IGNORE INTO settings (skey, svalue) VALUES (?, ?)'
    );
    foreach ($brandDefaults as $k => $v) {
        $insBrand->execute([$k, $v]);
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS gates (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(120) NOT NULL,
          sd_branch_id INT UNSIGNED NOT NULL DEFAULT 0,
          token CHAR(48) NOT NULL,
          camera_facing ENUM('user','environment') NOT NULL DEFAULT 'environment',
          active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_gate_token (token)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $camCol = $pdo->query("SHOW COLUMNS FROM gates LIKE 'camera_facing'")->fetch();
        if (!$camCol) {
            $pdo->exec(
                "ALTER TABLE gates
                 ADD COLUMN camera_facing ENUM('user','environment') NOT NULL DEFAULT 'environment'
                 AFTER token"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS zones (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          sd_branch_id INT UNSIGNED NOT NULL DEFAULT 0,
          kind ENUM('warehouse','office','cantiere') NOT NULL DEFAULT 'warehouse',
          name VARCHAR(120) NOT NULL,
          sort_order INT NOT NULL DEFAULT 0,
          active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_zones_branch (sd_branch_id, active),
          INDEX idx_zones_kind (kind, sd_branch_id, active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $kindCol = $pdo->query("SHOW COLUMNS FROM zones LIKE 'kind'")->fetch();
        if (!$kindCol) {
            $pdo->exec(
                "ALTER TABLE zones
                 ADD COLUMN kind ENUM('warehouse','office','cantiere') NOT NULL DEFAULT 'warehouse' AFTER sd_branch_id"
            );
            $pdo->exec('UPDATE zones SET kind = \'warehouse\' WHERE kind IS NULL OR kind = \'\'');
        } else {
            $type = strtolower((string) ($kindCol['Type'] ?? ''));
            if (!str_contains($type, 'cantiere')) {
                $pdo->exec(
                    "ALTER TABLE zones
                     MODIFY COLUMN kind ENUM('warehouse','office','cantiere') NOT NULL DEFAULT 'warehouse'"
                );
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS people (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          full_name VARCHAR(160) NOT NULL,
          company VARCHAR(160) NOT NULL DEFAULT '',
          email VARCHAR(190) NOT NULL DEFAULT '',
          phone VARCHAR(60) NOT NULL DEFAULT '',
          category ENUM('visitor','consultant','employee','supplier','client') NOT NULL DEFAULT 'visitor',
          status ENUM('active','blocked') NOT NULL DEFAULT 'active',
          safety_roles VARCHAR(255) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          INDEX idx_people_email (email),
          INDEX idx_people_name (full_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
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

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS badges (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          code VARCHAR(32) NOT NULL,
          token CHAR(48) NOT NULL,
          category ENUM('visitor','consultant','employee','supplier','client') NOT NULL,
          person_id INT UNSIGNED NULL,
          status ENUM('issued','returned','retired') NOT NULL DEFAULT 'issued',
          host_user_id INT UNSIGNED NULL,
          host_formazione_id INT UNSIGNED NULL,
          host_name VARCHAR(160) NOT NULL DEFAULT '',
          host_email VARCHAR(190) NOT NULL DEFAULT '',
          host_phone VARCHAR(60) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_badge_code (code),
          UNIQUE KEY uq_badge_token (token),
          INDEX idx_badge_person (person_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $badgeHostCols = [
        'host_user_id' => "ALTER TABLE badges ADD COLUMN host_user_id INT UNSIGNED NULL AFTER status",
        'host_formazione_id' => "ALTER TABLE badges ADD COLUMN host_formazione_id INT UNSIGNED NULL AFTER host_user_id",
        'host_name' => "ALTER TABLE badges ADD COLUMN host_name VARCHAR(160) NOT NULL DEFAULT '' AFTER host_formazione_id",
        'host_email' => "ALTER TABLE badges ADD COLUMN host_email VARCHAR(190) NOT NULL DEFAULT '' AFTER host_name",
        'host_phone' => "ALTER TABLE badges ADD COLUMN host_phone VARCHAR(60) NOT NULL DEFAULT '' AFTER host_email",
    ];
    foreach ($badgeHostCols as $col => $sql) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM badges LIKE " . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS visits (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          person_id INT UNSIGNED NULL,
          badge_id INT UNSIGNED NULL,
          badge_code VARCHAR(32) NOT NULL DEFAULT '',
          category ENUM('visitor','consultant','employee','supplier','client') NOT NULL DEFAULT 'visitor',
          source ENUM('invite','walkin','reception') NOT NULL DEFAULT 'walkin',
          status ENUM('expected','in','out','cancelled') NOT NULL DEFAULT 'expected',
          gate_id INT UNSIGNED NULL,
          sd_branch_id INT UNSIGNED NOT NULL DEFAULT 0,
          branch_name VARCHAR(160) NOT NULL DEFAULT '',
          host_user_id INT UNSIGNED NULL,
          host_formazione_id INT UNSIGNED NULL,
          host_name VARCHAR(160) NOT NULL,
          host_email VARCHAR(190) NOT NULL DEFAULT '',
          host_phone VARCHAR(60) NOT NULL DEFAULT '',
          area ENUM('office','warehouse','cantiere') NOT NULL DEFAULT 'office',
          place_label VARCHAR(191) NOT NULL DEFAULT '',
          zone_id INT UNSIGNED NULL,
          sd_booking_id INT UNSIGNED NULL,
          sd_attendee_id INT UNSIGNED NULL,
          title VARCHAR(255) NOT NULL DEFAULT '',
          visitor_name VARCHAR(160) NOT NULL,
          visitor_email VARCHAR(190) NOT NULL DEFAULT '',
          company VARCHAR(160) NOT NULL DEFAULT '',
          visitor_phone VARCHAR(60) NOT NULL DEFAULT '',
          expected_from DATETIME NULL,
          expected_until DATETIME NULL,
          token CHAR(48) NOT NULL,
          invite_code CHAR(8) NULL,
          qr_sent_at DATETIME NULL,
          checked_in_at DATETIME NULL,
          checked_out_at DATETIME NULL,
          notes VARCHAR(500) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_visit_token (token),
          UNIQUE KEY uq_visit_invite_code (invite_code),
          UNIQUE KEY uq_visit_attendee (sd_booking_id, sd_attendee_id),
          INDEX idx_visit_status (status, sd_branch_id),
          INDEX idx_visit_in (checked_in_at),
          INDEX idx_visit_booking (sd_booking_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $areaCol = $pdo->query("SHOW COLUMNS FROM visits LIKE 'area'")->fetch(PDO::FETCH_ASSOC);
        $areaType = strtolower((string) ($areaCol['Type'] ?? ''));
        if ($areaType !== '' && !str_contains($areaType, 'cantiere')) {
            $pdo->exec(
                "ALTER TABLE visits
                 MODIFY COLUMN area ENUM('office','warehouse','cantiere') NOT NULL DEFAULT 'office'"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS kiosk_media (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          company_id INT UNSIGNED NULL,
          kind ENUM('image','video','youtube') NOT NULL,
          stored_name VARCHAR(80) NOT NULL,
          original_name VARCHAR(190) NOT NULL DEFAULT '',
          mime VARCHAR(80) NOT NULL DEFAULT '',
          sort_order INT NOT NULL DEFAULT 0,
          active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_kiosk_media_scope (company_id, stored_name),
          INDEX idx_kiosk_media_active (active, kind, sort_order),
          INDEX idx_kiosk_media_company (company_id, active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $kindCol = $pdo->query("SHOW COLUMNS FROM kiosk_media LIKE 'kind'")->fetch(PDO::FETCH_ASSOC);
        $type = (string) ($kindCol['Type'] ?? '');
        if ($type !== '' && stripos($type, 'youtube') === false) {
            $pdo->exec(
                "ALTER TABLE kiosk_media
                 MODIFY kind ENUM('image','video','youtube') NOT NULL"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $codeCol = $pdo->query("SHOW COLUMNS FROM visits LIKE 'invite_code'")->fetch(PDO::FETCH_ASSOC);
        if (!$codeCol) {
            $pdo->exec(
                "ALTER TABLE visits
                 ADD COLUMN invite_code CHAR(8) NULL AFTER token,
                 ADD UNIQUE KEY uq_visit_invite_code (invite_code)"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $rfidCol = $pdo->query("SHOW COLUMNS FROM visits LIKE 'rfid_badge_id'")->fetch(PDO::FETCH_ASSOC);
        if (!$rfidCol) {
            $pdo->exec('ALTER TABLE visits ADD COLUMN rfid_badge_id INT UNSIGNED NULL AFTER badge_id');
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Visite / badge digitali: stesse categorie anagrafiche (fornitori al totem, ecc.)
    $visitCatWanted = "enum('visitor','consultant','employee','supplier','client')";
    try {
        $visitCat = $pdo->query("SHOW COLUMNS FROM visits LIKE 'category'")->fetch(PDO::FETCH_ASSOC);
        $visitType = strtolower((string) ($visitCat['Type'] ?? ''));
        if ($visitType !== '' && $visitType !== $visitCatWanted) {
            $pdo->exec(
                "ALTER TABLE visits
                 MODIFY category ENUM('visitor','consultant','employee','supplier','client') NOT NULL DEFAULT 'visitor'"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $badgeCat = $pdo->query("SHOW COLUMNS FROM badges LIKE 'category'")->fetch(PDO::FETCH_ASSOC);
        $badgeType = strtolower((string) ($badgeCat['Type'] ?? ''));
        if ($badgeType !== '' && $badgeType !== $visitCatWanted) {
            $pdo->exec(
                "ALTER TABLE badges
                 MODIFY category ENUM('visitor','consultant','employee','supplier','client') NOT NULL"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS rfid_badges (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          company_id INT UNSIGNED NULL,
          badge_number INT UNSIGNED NOT NULL,
          rfid_code VARCHAR(64) NOT NULL,
          holder_kind ENUM('pool','employee','consultant','supplier','client') NOT NULL DEFAULT 'pool',
          status ENUM('available','in_use','assigned','retired') NOT NULL DEFAULT 'available',
          visit_id INT UNSIGNED NULL,
          digital_badge_id INT UNSIGNED NULL,
          person_id INT UNSIGNED NULL,
          holder_name VARCHAR(160) NOT NULL DEFAULT '',
          holder_email VARCHAR(190) NOT NULL DEFAULT '',
          holder_phone VARCHAR(60) NOT NULL DEFAULT '',
          holder_company VARCHAR(160) NOT NULL DEFAULT '',
          host_person_id INT UNSIGNED NULL,
          host_name VARCHAR(160) NOT NULL DEFAULT '',
          host_email VARCHAR(190) NOT NULL DEFAULT '',
          host_phone VARCHAR(60) NOT NULL DEFAULT '',
          notes VARCHAR(255) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_rfid_company_number (company_id, badge_number),
          UNIQUE KEY uq_rfid_company_code (company_id, rfid_code),
          INDEX idx_rfid_status (status, badge_number),
          INDEX idx_rfid_kind (holder_kind, status, badge_number),
          INDEX idx_rfid_visit (visit_id),
          INDEX idx_rfid_company (company_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $rfidExtra = [
        'company_id' => "ALTER TABLE rfid_badges ADD COLUMN company_id INT UNSIGNED NULL AFTER id",
        'holder_kind' => "ALTER TABLE rfid_badges ADD COLUMN holder_kind ENUM('pool','employee','consultant','supplier','client') NOT NULL DEFAULT 'pool' AFTER rfid_code",
        'digital_badge_id' => "ALTER TABLE rfid_badges ADD COLUMN digital_badge_id INT UNSIGNED NULL AFTER visit_id",
        'person_id' => "ALTER TABLE rfid_badges ADD COLUMN person_id INT UNSIGNED NULL AFTER digital_badge_id",
        'holder_name' => "ALTER TABLE rfid_badges ADD COLUMN holder_name VARCHAR(160) NOT NULL DEFAULT '' AFTER person_id",
        'holder_email' => "ALTER TABLE rfid_badges ADD COLUMN holder_email VARCHAR(190) NOT NULL DEFAULT '' AFTER holder_name",
        'holder_phone' => "ALTER TABLE rfid_badges ADD COLUMN holder_phone VARCHAR(60) NOT NULL DEFAULT '' AFTER holder_email",
        'holder_company' => "ALTER TABLE rfid_badges ADD COLUMN holder_company VARCHAR(160) NOT NULL DEFAULT '' AFTER holder_phone",
        'host_person_id' => "ALTER TABLE rfid_badges ADD COLUMN host_person_id INT UNSIGNED NULL AFTER holder_company",
        'host_name' => "ALTER TABLE rfid_badges ADD COLUMN host_name VARCHAR(160) NOT NULL DEFAULT '' AFTER host_person_id",
        'host_email' => "ALTER TABLE rfid_badges ADD COLUMN host_email VARCHAR(190) NOT NULL DEFAULT '' AFTER host_name",
        'host_phone' => "ALTER TABLE rfid_badges ADD COLUMN host_phone VARCHAR(60) NOT NULL DEFAULT '' AFTER host_email",
    ];
    foreach ($rfidExtra as $col => $sql) {
        try {
            $exists = $pdo->query('SHOW COLUMNS FROM rfid_badges LIKE ' . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    try {
        $stCol = $pdo->query("SHOW COLUMNS FROM rfid_badges LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
        $type = (string) ($stCol['Type'] ?? '');
        if ($type !== '' && stripos($type, 'assigned') === false) {
            $pdo->exec(
                "ALTER TABLE rfid_badges
                 MODIFY status ENUM('available','in_use','assigned','retired') NOT NULL DEFAULT 'available'"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $hk = $pdo->query("SHOW COLUMNS FROM rfid_badges LIKE 'holder_kind'")->fetch(PDO::FETCH_ASSOC);
        $hkType = strtolower((string) ($hk['Type'] ?? ''));
        if ($hkType !== '' && !str_contains($hkType, 'client')) {
            $pdo->exec(
                "ALTER TABLE rfid_badges
                 MODIFY COLUMN holder_kind ENUM('pool','employee','consultant','supplier','client') NOT NULL DEFAULT 'pool'"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    // Unicità numero/codice per azienda (non globale): valgono in tutte le sedi/cantieri del tenant
    try {
        $idx = $pdo->query("SHOW INDEX FROM rfid_badges WHERE Key_name = 'uq_rfid_company_number'")->fetch();
        if (!$idx) {
            try {
                $pdo->exec('ALTER TABLE rfid_badges DROP INDEX uq_rfid_number');
            } catch (Throwable $e) {
                // già assente
            }
            $pdo->exec(
                'ALTER TABLE rfid_badges ADD UNIQUE KEY uq_rfid_company_number (company_id, badge_number)'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $idx = $pdo->query("SHOW INDEX FROM rfid_badges WHERE Key_name = 'uq_rfid_company_code'")->fetch();
        if (!$idx) {
            try {
                $pdo->exec('ALTER TABLE rfid_badges DROP INDEX uq_rfid_code');
            } catch (Throwable $e) {
                // già assente
            }
            $pdo->exec(
                'ALTER TABLE rfid_badges ADD UNIQUE KEY uq_rfid_company_code (company_id, rfid_code)'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $aclCol = $pdo->query("SHOW COLUMNS FROM rfid_badges LIKE 'gate_acl'")->fetch();
        if (!$aclCol) {
            $pdo->exec(
                'ALTER TABLE rfid_badges ADD COLUMN gate_acl TINYINT(1) NOT NULL DEFAULT 0 AFTER notes'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS rfid_badge_gates (
              badge_id INT UNSIGNED NOT NULL,
              gate_id INT UNSIGNED NOT NULL,
              PRIMARY KEY (badge_id, gate_id),
              INDEX idx_rbg_gate (gate_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // ignore
    }
    if (function_exists('accRfidBackfillGateAcl')) {
        try {
            accRfidBackfillGateAcl($pdo);
        } catch (Throwable $e) {
            // ignore
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS emergency_events (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          sd_branch_id INT UNSIGNED NOT NULL DEFAULT 0,
          status ENUM('active','closed') NOT NULL DEFAULT 'active',
          assembly_point VARCHAR(255) NOT NULL DEFAULT '',
          started_by VARCHAR(160) NOT NULL DEFAULT '',
          started_at DATETIME NOT NULL,
          closed_at DATETIME NULL,
          notes VARCHAR(500) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_emergency_active (status, sd_branch_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS emergency_people (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          event_id INT UNSIGNED NOT NULL,
          person_key VARCHAR(64) NOT NULL,
          kind ENUM('visitor','consultant','employee','supplier','other') NOT NULL DEFAULT 'visitor',
          display_name VARCHAR(160) NOT NULL,
          company VARCHAR(160) NOT NULL DEFAULT '',
          host_name VARCHAR(160) NOT NULL DEFAULT '',
          host_phone VARCHAR(60) NOT NULL DEFAULT '',
          place_label VARCHAR(191) NOT NULL DEFAULT '',
          area VARCHAR(32) NOT NULL DEFAULT '',
          badge_number VARCHAR(32) NOT NULL DEFAULT '',
          rfid_code VARCHAR(64) NOT NULL DEFAULT '',
          visit_id INT UNSIGNED NULL,
          rfid_badge_id INT UNSIGNED NULL,
          status ENUM('missing','safe') NOT NULL DEFAULT 'missing',
          confirm_source ENUM('','manual','rfid','both') NOT NULL DEFAULT '',
          muster_point VARCHAR(255) NOT NULL DEFAULT '',
          confirmed_at DATETIME NULL,
          confirmed_by VARCHAR(160) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_emergency_person (event_id, person_key),
          INDEX idx_emergency_status (event_id, status),
          INDEX idx_emergency_rfid (event_id, rfid_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $epPhone = $pdo->query("SHOW COLUMNS FROM emergency_people LIKE 'phone'")->fetch();
        if (!$epPhone) {
            $pdo->exec(
                "ALTER TABLE emergency_people ADD COLUMN phone VARCHAR(60) NOT NULL DEFAULT '' AFTER host_phone"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS audit_log (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          actor_user_id INT UNSIGNED NULL,
          actor_name VARCHAR(160) NOT NULL DEFAULT '',
          action VARCHAR(64) NOT NULL,
          entity VARCHAR(64) NOT NULL DEFAULT '',
          entity_id INT UNSIGNED NULL,
          company_id INT UNSIGNED NULL,
          ip_address VARCHAR(64) NOT NULL DEFAULT '',
          meta_json TEXT NULL,
          INDEX idx_audit_created (created_at),
          INDEX idx_audit_action (action),
          INDEX idx_audit_actor (actor_user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Privacy: ack al check-in + soft anonymize / retention
    $visitPrivacyCols = [
        'privacy_ack_at' => "ALTER TABLE visits ADD COLUMN privacy_ack_at DATETIME NULL AFTER notes",
        'privacy_ack_by' => "ALTER TABLE visits ADD COLUMN privacy_ack_by VARCHAR(160) NOT NULL DEFAULT '' AFTER privacy_ack_at",
        'anonymized_at' => "ALTER TABLE visits ADD COLUMN anonymized_at DATETIME NULL AFTER privacy_ack_by",
    ];
    foreach ($visitPrivacyCols as $col => $sql) {
        try {
            $exists = $pdo->query('SHOW COLUMNS FROM visits LIKE ' . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS privacy_acks (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              visit_id INT UNSIGNED NOT NULL,
              person_id INT UNSIGNED NULL,
              ack_name VARCHAR(160) NOT NULL DEFAULT '',
              source VARCHAR(32) NOT NULL DEFAULT 'kiosk',
              gate_id INT UNSIGNED NULL,
              acknowledged_at DATETIME NOT NULL,
              UNIQUE KEY uq_privacy_visit (visit_id),
              INDEX idx_privacy_at (acknowledged_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // ignore
    }
    $privacyDefaults = [
        'privacy_retention_days' => '365',
        'privacy_retention_mode' => 'anonymize',
        'privacy_notice' => '',
    ];
    $insPrivacy = $pdo->prepare('INSERT IGNORE INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ($privacyDefaults as $k => $v) {
        $insPrivacy->execute([$k, $v]);
    }

    require_once __DIR__ . '/rooms_schema.php';
    migrateHostIqRoomsSchema($pdo);

    require_once __DIR__ . '/tenant_schema.php';
    migrateHostIqTenantSchema($pdo);
}
