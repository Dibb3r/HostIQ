<?php

declare(strict_types=1);

/** Schema nativo HostIQ: sedi, sale, prenotazioni. */
function migrateHostIqRoomsSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS branches (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          code VARCHAR(32) NOT NULL DEFAULT '',
          name VARCHAR(160) NOT NULL,
          is_hq TINYINT(1) NOT NULL DEFAULT 0,
          status ENUM('active','inactive') NOT NULL DEFAULT 'active',
          site_kind ENUM('office','warehouse','cantiere') NOT NULL DEFAULT 'office',
          address VARCHAR(255) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_branches_code (code),
          INDEX idx_branches_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $siteKindCol = $pdo->query("SHOW COLUMNS FROM branches LIKE 'site_kind'")->fetch();
        if (!$siteKindCol) {
            $pdo->exec(
                "ALTER TABLE branches
                 ADD COLUMN site_kind ENUM('office','warehouse','cantiere') NOT NULL DEFAULT 'office' AFTER status"
            );
        } else {
            $type = strtolower((string) ($siteKindCol['Type'] ?? ''));
            if (!str_contains($type, 'warehouse')) {
                $pdo->exec(
                    "ALTER TABLE branches
                     MODIFY COLUMN site_kind ENUM('office','warehouse','cantiere') NOT NULL DEFAULT 'office'"
                );
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Allerta WhatsApp / punto raccolta per sede
    $branchAlertCols = [
        'assembly_point' => "ALTER TABLE branches ADD COLUMN assembly_point VARCHAR(255) NOT NULL DEFAULT '' AFTER address",
        'alert_message' => "ALTER TABLE branches ADD COLUMN alert_message TEXT NULL AFTER assembly_point",
        'assembly_photo_path' => "ALTER TABLE branches ADD COLUMN assembly_photo_path VARCHAR(255) NOT NULL DEFAULT '' AFTER alert_message",
        'assembly_photo_token' => "ALTER TABLE branches ADD COLUMN assembly_photo_token VARCHAR(64) NOT NULL DEFAULT '' AFTER assembly_photo_path",
        'alert_mode' => "ALTER TABLE branches ADD COLUMN alert_mode ENUM('button','auto') NOT NULL DEFAULT 'button' AFTER assembly_photo_token",
    ];
    foreach ($branchAlertCols as $col => $sql) {
        try {
            $exists = $pdo->query('SHOW COLUMNS FROM branches LIKE ' . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS meeting_rooms (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          branch_id INT UNSIGNED NOT NULL,
          name VARCHAR(191) NOT NULL,
          location VARCHAR(255) NOT NULL DEFAULT '',
          capacity INT UNSIGNED NULL,
          o365_email VARCHAR(191) NULL,
          google_email VARCHAR(191) NULL,
          is_active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          INDEX idx_mr_branch (branch_id),
          INDEX idx_mr_active (is_active),
          CONSTRAINT fk_hq_mr_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS meeting_bookings (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          room_id INT UNSIGNED NOT NULL,
          branch_id INT UNSIGNED NOT NULL,
          title VARCHAR(255) NOT NULL,
          starts_at DATETIME NOT NULL,
          ends_at DATETIME NOT NULL,
          created_by INT UNSIGNED NOT NULL,
          status VARCHAR(32) NOT NULL DEFAULT 'confirmed',
          teams_enabled TINYINT(1) NOT NULL DEFAULT 0,
          invite_badge TINYINT(1) NOT NULL DEFAULT 0,
          teams_join_url VARCHAR(512) NULL,
          o365_event_id VARCHAR(191) NULL,
          google_event_id VARCHAR(191) NULL,
          google_calendar_id VARCHAR(191) NULL,
          notes TEXT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          INDEX idx_mb_room_time (room_id, starts_at, ends_at),
          INDEX idx_mb_branch_time (branch_id, starts_at),
          INDEX idx_mb_status (status),
          CONSTRAINT fk_hq_mb_room FOREIGN KEY (room_id) REFERENCES meeting_rooms(id) ON DELETE RESTRICT,
          CONSTRAINT fk_hq_mb_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT,
          CONSTRAINT fk_hq_mb_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS meeting_booking_attendees (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          booking_id INT UNSIGNED NOT NULL,
          user_id INT UNSIGNED NULL,
          email VARCHAR(191) NOT NULL,
          display_name VARCHAR(191) NOT NULL DEFAULT '',
          kind VARCHAR(16) NOT NULL DEFAULT 'external',
          INDEX idx_mba_booking (booking_id),
          INDEX idx_mba_user (user_id),
          CONSTRAINT fk_hq_mba_booking FOREIGN KEY (booking_id) REFERENCES meeting_bookings(id) ON DELETE CASCADE,
          CONSTRAINT fk_hq_mba_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $roomCalCols = [
        'google_email' => "ALTER TABLE meeting_rooms ADD COLUMN google_email VARCHAR(191) NULL AFTER o365_email",
        'google_event_id' => "ALTER TABLE meeting_bookings ADD COLUMN google_event_id VARCHAR(191) NULL AFTER o365_event_id",
        'google_calendar_id' => "ALTER TABLE meeting_bookings ADD COLUMN google_calendar_id VARCHAR(191) NULL AFTER google_event_id",
    ];
    foreach ($roomCalCols as $col => $sql) {
        try {
            $table = $col === 'google_email' ? 'meeting_rooms' : 'meeting_bookings';
            $exists = $pdo->query('SHOW COLUMNS FROM ' . $table . ' LIKE ' . $pdo->quote($col))->fetch();
            if (!$exists) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    $defaults = [
        'o365_tenant_id' => '',
        'o365_client_id' => '',
        'o365_client_secret' => '',
        'o365_mail_from' => '',
        'o365_enabled' => '0',
        'o365_last_ok_at' => '',
        'o365_last_error' => '',
    ];
    $ins = $pdo->prepare('INSERT IGNORE INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $ins->execute([$k, $v]);
    }
}
