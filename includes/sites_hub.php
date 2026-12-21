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

function hqSitesHubRenderTabs(string $current): void
{
    $tabs = [];
    if (hqSitesHubCanSites()) {
        $tabs['sites'] = ['Sedi', 'admin/branches.php'];
    }
    if (hqSitesHubCanGates()) {
        $tabs['gates'] = ['Ingressi', 'admin/gates.php'];
    }
    if (hqSitesHubCanBadges()) {
        $tabs['badges'] = ['Badge', 'admin/rfid_badges.php'];
    }
    if ($tabs === []) {
        return;
    }
    echo '<nav class="auth-mail-tabs" aria-label="Sedi, ingressi e badge">';
    foreach ($tabs as $id => $tab) {
        $on = $current === $id;
        echo '<a class="btn' . ($on ? ' btn-primary' : '') . '" href="' . e(accAppUrl($tab[1])) . '"'
            . ($on ? ' aria-current="page"' : '') . '>'
            . e($tab[0]) . '</a>';
    }
    echo '</nav>';
}
