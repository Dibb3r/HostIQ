<?php

declare(strict_types=1);

/**
 * Adapter SW presenze dipendenti (scansione facciale ingresso).
 * Obiettivo: elenco “chi è dentro ora” per Avvia raccolta emergenza.
 *
 * Config (config.local.php → $APP_CONFIG):
 * - PRESENZE_API_URL      endpoint JSON onsite (vuoto = disabilitato)
 * - PRESENZE_API_TOKEN    bearer / API key / password basic
 * - PRESENZE_API_USER     solo auth=basic
 * - PRESENZE_API_AUTH     bearer | header | basic | query | none
 * - PRESENZE_API_HEADER   nome header/query se auth=header|query (default Authorization / token)
 * - PRESENZE_API_TIMEOUT  secondi (default 5)
 * - PRESENZE_BRANCH_PARAM query param filiale inviato all’API (es. sede, branch_id)
 * - PRESENZE_BRANCH_MAP   JSON {"1":"HQ","2":"MAG"} — mappa sd_branch_id → valore sede SW
 * - PRESENZE_JSON_PATH    percorso lista nel JSON (es. data, people, data.onsite); vuoto = auto
 * - PRESENZE_REQUIRE      1 = Avvia raccolta fallisce se API assente/ko
 *
 * Forma attesa (flessibile, alias IT/EN): id, nome, matricola/email, ultimo ingresso, sede.
 */

function accPresenzeConfigured(): bool
{
    return trim(accCfg('PRESENZE_API_URL', '')) !== '';
}

/**
 * @return array{
 *   ok:bool,
 *   configured:bool,
 *   people:list<array{
 *     external_id:string,
 *     display_name:string,
 *     email:string,
 *     matricola:string,
 *     last_entry:string,
 *     site:string,
 *     raw:array
 *   }>,
 *   error?:string,
 *   source:string
 * }
 */
function accPresenzeOnsite(int $branchId = 0, bool $bypassCache = false): array
{
    $empty = [
        'ok' => true,
        'configured' => false,
        'people' => [],
        'source' => 'none',
    ];
    if (!accPresenzeConfigured()) {
        return $empty;
    }

    $cacheKey = 'b' . max(0, $branchId);
    static $memo = [];
    if (!$bypassCache && isset($memo[$cacheKey]) && is_array($memo[$cacheKey])) {
        return $memo[$cacheKey];
    }

    $ttl = max(5, (int) accCfg('PRESENZE_CACHE_TTL', '30'));
    if (!$bypassCache) {
        $cached = accPresenzeCacheRead($cacheKey, $ttl);
        if ($cached !== null) {
            $memo[$cacheKey] = $cached;
            return $cached;
        }
    }

    $url = trim(accCfg('PRESENZE_API_URL', ''));
    $timeout = max(1, (int) accCfg('PRESENZE_API_TIMEOUT', '5'));
    $branchParam = trim(accCfg('PRESENZE_BRANCH_PARAM', ''));
    $branchValue = accPresenzeBranchValue($branchId);

    if ($branchParam !== '' && $branchValue !== '') {
        $sep = str_contains($url, '?') ? '&' : '?';
        $url .= $sep . rawurlencode($branchParam) . '=' . rawurlencode($branchValue);
    }

    $fetched = accPresenzeHttpGet($url, $timeout);
    if (!$fetched['ok']) {
        $out = [
            'ok' => false,
            'configured' => true,
            'people' => [],
            'error' => $fetched['error'] ?? 'SW presenze non raggiungibile.',
            'source' => 'api',
        ];
        // Cache breve anche gli errori per non martellare il fornitore sul poll UI
        accPresenzeCacheWrite($cacheKey, $out);
        $memo[$cacheKey] = $out;
        return $out;
    }

    $rows = accPresenzeExtractRows($fetched['json'] ?? null);
    $people = [];
    $seen = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $norm = accPresenzeNormalizeRow($row);
        if ($norm['display_name'] === '' && $norm['email'] === '' && $norm['matricola'] === '') {
            continue;
        }
        if ($branchValue !== '' && $norm['site'] !== '' && !accPresenzeSiteMatches($norm['site'], $branchValue, $branchId)) {
            continue;
        }
        $key = $norm['external_id'] !== ''
            ? $norm['external_id']
            : strtolower($norm['email'] !== '' ? $norm['email'] : ($norm['matricola'] !== '' ? $norm['matricola'] : $norm['display_name']));
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        if ($norm['external_id'] === '') {
            $norm['external_id'] = $key;
        }
        $people[] = $norm;
    }

    usort(
        $people,
        static fn (array $a, array $b): int => strcasecmp($a['display_name'], $b['display_name'])
    );

    $out = [
        'ok' => true,
        'configured' => true,
        'people' => $people,
        'source' => 'api',
    ];
    accPresenzeCacheWrite($cacheKey, $out);
    $memo[$cacheKey] = $out;
    return $out;
}

function accPresenzeCacheDir(): string
{
    $dir = dirname(__DIR__) . '/uploads/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function accPresenzeCachePath(string $cacheKey): string
{
    $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $cacheKey) ?: 'default';
    return accPresenzeCacheDir() . '/presenze_onsite_' . $safe . '.json';
}

function accPresenzeCacheRead(string $cacheKey, int $ttl): ?array
{
    $path = accPresenzeCachePath($cacheKey);
    if (!is_file($path)) {
        return null;
    }
    $mtime = @filemtime($path);
    if ($mtime === false || (time() - $mtime) > $ttl) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function accPresenzeCacheWrite(string $cacheKey, array $payload): void
{
    $path = accPresenzeCachePath($cacheKey);
    @file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function accPresenzeRequire(): bool
{
    return accCfg('PRESENZE_REQUIRE', '0') === '1';
}

/**
 * Meta per UI / state JSON.
 *
 * @return array{configured:bool,ok:bool,count:int,error:string,source:string,require:bool}
 */
function accPresenzeMeta(?array $onsite = null): array
{
    if ($onsite === null) {
        return [
            'configured' => accPresenzeConfigured(),
            'ok' => !accPresenzeConfigured(),
            'count' => 0,
            'error' => accPresenzeConfigured()
                ? ''
                : 'API SW presenze non configurata (PRESENZE_API_URL).',
            'source' => 'none',
            'require' => accPresenzeRequire(),
        ];
    }
    return [
        'configured' => !empty($onsite['configured']),
        'ok' => !empty($onsite['ok']),
        'count' => count($onsite['people'] ?? []),
        'error' => (string) ($onsite['error'] ?? ''),
        'source' => (string) ($onsite['source'] ?? 'none'),
        'require' => accPresenzeRequire(),
    ];
}

/**
 * Cerca badge RFID dipendente per arricchire rfid_code / badge_number.
 *
 * @param list<array<string,mixed>> $employeeBadges
 * @return array<string,mixed>|null
 */
function accPresenzeMatchRfidBadge(array $person, array $employeeBadges): ?array
{
    $email = strtolower(trim((string) ($person['email'] ?? '')));
    $name = accPresenzeNormName((string) ($person['display_name'] ?? ''));
    $matricola = strtolower(trim((string) ($person['matricola'] ?? '')));

    if ($email !== '') {
        foreach ($employeeBadges as $badge) {
            $be = strtolower(trim((string) ($badge['holder_email'] ?? '')));
            if ($be !== '' && $be === $email) {
                return $badge;
            }
        }
    }
    if ($matricola !== '') {
        foreach ($employeeBadges as $badge) {
            $notes = strtolower((string) ($badge['notes'] ?? ''));
            $bno = (string) (int) ($badge['badge_number'] ?? 0);
            if ($matricola === $bno || ($notes !== '' && str_contains($notes, $matricola))) {
                return $badge;
            }
        }
    }
    if ($name !== '') {
        foreach ($employeeBadges as $badge) {
            $bn = accPresenzeNormName((string) ($badge['holder_name'] ?? ''));
            if ($bn !== '' && $bn === $name) {
                return $badge;
            }
        }
    }
    return null;
}

/** @return list<array<string,mixed>> */
function accPresenzeEmployeeBadges(PDO $pdo): array
{
    $st = $pdo->query(
        "SELECT * FROM rfid_badges
         WHERE status = 'assigned' AND holder_kind = 'employee'
         ORDER BY holder_name ASC, badge_number ASC"
    );
    return $st ? ($st->fetchAll() ?: []) : [];
}

function accPresenzeBranchValue(int $branchId): string
{
    if ($branchId <= 0) {
        return '';
    }
    $mapRaw = trim(accCfg('PRESENZE_BRANCH_MAP', ''));
    if ($mapRaw !== '') {
        $map = json_decode($mapRaw, true);
        if (is_array($map)) {
            $key = (string) $branchId;
            if (array_key_exists($key, $map) && (string) $map[$key] !== '') {
                return (string) $map[$key];
            }
            if (array_key_exists($branchId, $map) && (string) $map[$branchId] !== '') {
                return (string) $map[$branchId];
            }
        }
    }
    $name = trim(accBranchName($branchId));
    return $name !== '' ? $name : (string) $branchId;
}

function accPresenzeSiteMatches(string $site, string $branchValue, int $branchId): bool
{
    $a = mb_strtolower(trim($site));
    $b = mb_strtolower(trim($branchValue));
    if ($a === '' || $b === '') {
        return true;
    }
    if ($a === $b || str_contains($a, $b) || str_contains($b, $a)) {
        return true;
    }
    if ($branchId > 0 && ($a === (string) $branchId || $b === (string) $branchId)) {
        return true;
    }
    return false;
}

/**
 * @return array{ok:bool,json?:mixed,error?:string,http_code?:int}
 */
function accPresenzeHttpGet(string $url, int $timeout): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'cURL non disponibile sul server.'];
    }

    $auth = strtolower(trim(accCfg('PRESENZE_API_AUTH', 'bearer')));
    if ($auth === '') {
        $auth = 'bearer';
    }
    $token = trim(accCfg('PRESENZE_API_TOKEN', ''));
    $user = trim(accCfg('PRESENZE_API_USER', ''));
    $headerName = trim(accCfg('PRESENZE_API_HEADER', ''));

    $headers = ['Accept: application/json'];

    if ($auth === 'query' && $token !== '') {
        $param = $headerName !== '' ? $headerName : 'token';
        $sep = str_contains($url, '?') ? '&' : '?';
        $url .= $sep . rawurlencode($param) . '=' . rawurlencode($token);
    } elseif ($auth === 'bearer' && $token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    } elseif ($auth === 'header' && $token !== '') {
        $name = $headerName !== '' ? $headerName : 'X-Api-Key';
        $headers[] = $name . ': ' . $token;
    } elseif ($auth === 'basic') {
        // user:token via CURLOPT_USERPWD sotto
    } elseif ($auth !== 'none' && $token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'error' => 'Impossibile inizializzare la richiesta al SW presenze.'];
    }
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => $timeout,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => 'Accoglienza-Presenze/1.0',
    ];
    if ($auth === 'basic' && ($user !== '' || $token !== '')) {
        $opts[CURLOPT_USERPWD] = $user . ':' . $token;
        $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        return ['ok' => false, 'error' => $cerr !== '' ? $cerr : 'Timeout / errore rete verso SW presenze.', 'http_code' => $code];
    }
    if ($code < 200 || $code >= 300) {
        return [
            'ok' => false,
            'error' => 'SW presenze ha risposto HTTP ' . $code . '.',
            'http_code' => $code,
        ];
    }

    $json = json_decode((string) $body, true);
    if ($json === null && trim((string) $body) !== '' && strtolower(trim((string) $body)) !== 'null') {
        return ['ok' => false, 'error' => 'Risposta SW presenze non è JSON valido.', 'http_code' => $code];
    }

    return ['ok' => true, 'json' => $json, 'http_code' => $code];
}

/**
 * @return list<mixed>
 */
function accPresenzeExtractRows(mixed $json): array
{
    if ($json === null) {
        return [];
    }
    if (is_array($json) && array_is_list($json)) {
        return $json;
    }
    if (!is_array($json)) {
        return [];
    }

    $path = trim(accCfg('PRESENZE_JSON_PATH', ''));
    if ($path !== '') {
        $node = accPresenzePathGet($json, $path);
        if (is_array($node)) {
            return array_is_list($node) ? $node : [];
        }
        return [];
    }

    foreach (['onsite', 'presenti', 'people', 'employees', 'dipendenti', 'data', 'items', 'results', 'rows'] as $key) {
        if (!array_key_exists($key, $json)) {
            continue;
        }
        $node = $json[$key];
        if (is_array($node) && array_is_list($node)) {
            return $node;
        }
        if (is_array($node)) {
            foreach (['onsite', 'presenti', 'people', 'employees', 'items', 'results', 'rows'] as $inner) {
                if (isset($node[$inner]) && is_array($node[$inner]) && array_is_list($node[$inner])) {
                    return $node[$inner];
                }
            }
        }
    }

    return [];
}

function accPresenzePathGet(array $json, string $path): mixed
{
    $cur = $json;
    foreach (explode('.', $path) as $seg) {
        $seg = trim($seg);
        if ($seg === '' || !is_array($cur) || !array_key_exists($seg, $cur)) {
            return null;
        }
        $cur = $cur[$seg];
    }
    return $cur;
}

/**
 * @param array<string,mixed> $row
 * @return array{
 *   external_id:string,
 *   display_name:string,
 *   email:string,
 *   matricola:string,
 *   last_entry:string,
 *   site:string,
 *   raw:array
 * }
 */
function accPresenzeNormalizeRow(array $row): array
{
    $id = accPresenzeFirstString($row, [
        'id', 'employee_id', 'user_id', 'person_id', 'badge_id', 'uid', 'codice',
    ]);
    $name = accPresenzeFirstString($row, [
        'nome', 'name', 'display_name', 'full_name', 'nominativo', 'cognome_nome',
    ]);
    if ($name === '') {
        $first = accPresenzeFirstString($row, ['first_name', 'nome_persona', 'prenome']);
        $last = accPresenzeFirstString($row, ['last_name', 'cognome', 'surname']);
        $name = trim($first . ' ' . $last);
    }
    $email = strtolower(accPresenzeFirstString($row, [
        'email', 'mail', 'e_mail', 'email_aziendale', 'holder_email',
    ]));
    $matricola = accPresenzeFirstString($row, [
        'matricola', 'badge', 'employee_code', 'codice_dipendente', 'code', 'number', 'badge_number',
    ]);
    $lastEntry = accPresenzeFirstString($row, [
        'ultimo_ingresso', 'last_entry', 'last_check_in', 'check_in_at', 'ingresso',
        'timestamp', 'ora_ingresso', 'last_in', 'in_at',
    ]);
    $site = accPresenzeFirstString($row, [
        'sede', 'site', 'branch', 'branch_name', 'location', 'sede_nome', 'sede_id', 'filiale',
    ]);

    if ($id === '' && $matricola !== '') {
        $id = $matricola;
    }
    if ($id === '' && $email !== '') {
        $id = $email;
    }

    return [
        'external_id' => mb_substr($id, 0, 80),
        'display_name' => mb_substr($name !== '' ? $name : ($email !== '' ? $email : $matricola), 0, 160),
        'email' => mb_substr($email, 0, 190),
        'matricola' => mb_substr($matricola, 0, 64),
        'last_entry' => mb_substr($lastEntry, 0, 64),
        'site' => mb_substr($site, 0, 120),
        'raw' => $row,
    ];
}

/**
 * @param array<string,mixed> $row
 * @param list<string> $keys
 */
function accPresenzeFirstString(array $row, array $keys): string
{
    foreach ($keys as $key) {
        if (!array_key_exists($key, $row) || is_array($row[$key])) {
            continue;
        }
        $val = trim((string) $row[$key]);
        if ($val !== '') {
            return $val;
        }
    }
    // case-insensitive fallback
    $lower = [];
    foreach ($row as $k => $v) {
        if (!is_array($v)) {
            $lower[strtolower((string) $k)] = $v;
        }
    }
    foreach ($keys as $key) {
        $lk = strtolower($key);
        if (!array_key_exists($lk, $lower)) {
            continue;
        }
        $val = trim((string) $lower[$lk]);
        if ($val !== '') {
            return $val;
        }
    }
    return '';
}

function accPresenzeNormName(string $name): string
{
    $name = mb_strtolower(trim($name));
    $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
    return $name;
}
