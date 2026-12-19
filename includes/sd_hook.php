<?php

declare(strict_types=1);

/**
 * Hook sale: quando parte (o si reinvia) l'invito di una riunione,
 * se invite_badge è attivo (ri)invia la mail HostIQ con QR agli esterni.
 * Non deve interrompere l'invio del calendario.
 */
function hostiqOnMeetingInvites(PDO $sd, array $booking, array $attendees, bool $cancelled): void
{
    $root = dirname(__DIR__);
    require_once $root . '/includes/config_load.php';
    require_once $root . '/includes/helpers.php';
    require_once $root . '/includes/schema.php';
    require_once $root . '/includes/qr.php';
    require_once $root . '/includes/mailer.php';
    require_once $root . '/includes/visits.php';

    $pdo = new PDO(
        'mysql:host=' . accCfg('DB_HOST', 'localhost') . ';dbname=' . accCfg('DB_NAME', 'hostiq') . ';charset=utf8mb4',
        accCfg('DB_USER', 'root'),
        accCfg('DB_PASS', ''),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    migrateHostIqSchema($pdo);
    if ($cancelled) {
        $booking['status'] = 'cancelled';
    }
    accSyncBooking($pdo, $booking, $attendees, $cancelled ? null : $sd);
}
