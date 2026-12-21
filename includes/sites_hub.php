<?php

declare(strict_types=1);

function hqSitesHubCanSites(): bool
{
    return accIsAdmin();
}

function hqSitesHubCanGates(): bool
{
    return accIsAdmin() || accCan('gates');
}

function hqSitesHubCanBadges(): bool
{
    return accIsAdmin() || accCan('badges');
}

function hqSitesHubCanZones(): bool
{
    return accIsAdmin();
}

function hqSitesHubCanEdge(): bool
{
    return accIsAdmin();
}

/** @return list<string> */
function hqSitesHubPages(): array
{
    return [
        'admin/branches.php',
        'admin/gates.php',
        'admin/zones.php',
        'admin/rfid_badges.php',
        'admin/edge_devices.php',
    ];
}

function hqSitesHubRenderTabs(string $current): void
{
    $tabs = [];
    if (hqSitesHubCanSites()) {
        $tabs['sites'] = ['Sedi', 'admin/branches.php'];
    }
    if (hqSitesHubCanGates()) {
        $tabs['gates'] = ['Ingressi', 'admin/gates.php'];
    }
    if (hqSitesHubCanZones()) {
        $tabs['zones'] = ['Zone', 'admin/zones.php'];
    }
    if (hqSitesHubCanBadges()) {
        $tabs['badges'] = ['Badge', 'admin/rfid_badges.php'];
    }
    if (hqSitesHubCanEdge()) {
        $tabs['edge'] = ['Antenne Edge', 'admin/edge_devices.php'];
    }
    if ($tabs === []) {
        return;
    }
    echo '<nav class="auth-mail-tabs" aria-label="Sedi, ingressi, zone, badge e antenne">';
    foreach ($tabs as $id => $tab) {
        $on = $current === $id;
        echo '<a class="btn' . ($on ? ' btn-primary' : '') . '" href="' . e(accAppUrl($tab[1])) . '"'
            . ($on ? ' aria-current="page"' : '') . '>'
            . e($tab[0]) . '</a>';
    }
    echo '</nav>';
}
