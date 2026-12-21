<?php

/**
 * Copia come config.local.php sul PC/box Edge (NON in git).
 * Token: Admin → Sedi → Antenne Edge (o Platform → Antenne Edge).
 */
return [
    // URL cloud HostIQ (senza slash finale)
    'api_url' => 'https://hostiq.core-one.eu/api/emergency.php',
    // Token del SINGOLO device (non più token globale)
    'device_token' => 'INCOLLA_TOKEN_DEVICE',
    // Opzionale: coda locale se offline
    'queue_file' => __DIR__ . '/queue.jsonl',
];
