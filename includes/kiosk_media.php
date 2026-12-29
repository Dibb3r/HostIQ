<?php

declare(strict_types=1);

function accKioskMediaDir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'kiosk';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $deny = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($deny)) {
        file_put_contents($deny, "Require all denied\n");
    }
    return $dir;
}

function accKioskMediaEnsureCompanyColumn(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM kiosk_media LIKE 'company_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE kiosk_media ADD COLUMN company_id INT UNSIGNED NULL AFTER id');
            $pdo->exec('ALTER TABLE kiosk_media ADD INDEX idx_kiosk_media_company (company_id, active, sort_order)');
        }
    } catch (Throwable $e) {
        return;
    }
    try {
        $idx = $pdo->query("SHOW INDEX FROM kiosk_media WHERE Key_name = 'uq_kiosk_media_file'")->fetch();
        if ($idx) {
            $pdo->exec('ALTER TABLE kiosk_media DROP INDEX uq_kiosk_media_file');
        }
        $scoped = $pdo->query("SHOW INDEX FROM kiosk_media WHERE Key_name = 'uq_kiosk_media_scope'")->fetch();
        if (!$scoped) {
            $pdo->exec('ALTER TABLE kiosk_media ADD UNIQUE KEY uq_kiosk_media_scope (company_id, stored_name)');
        }
    } catch (Throwable $e) {
        // indice già allineato o righe duplicate da non bloccare
    }
    accKioskMediaBackfillCompany($pdo);
}

function accKioskMediaBackfillCompany(PDO $pdo): void
{
    try {
        $pending = $pdo->query(
            "SELECT id, created_at FROM kiosk_media
             WHERE company_id IS NULL AND (partner_id IS NULL OR partner_id = 0)"
        )->fetchAll() ?: [];
    } catch (Throwable $e) {
        try {
            $pending = $pdo->query(
                'SELECT id, created_at FROM kiosk_media WHERE company_id IS NULL'
            )->fetchAll() ?: [];
        } catch (Throwable $e2) {
            return;
        }
    }
    if (!$pending) {
        return;
    }
    $audit = $pdo->prepare(
        "SELECT company_id FROM audit_log
         WHERE entity = 'kiosk_media' AND entity_id = ? AND company_id IS NOT NULL AND company_id > 0
         ORDER BY id ASC LIMIT 1"
    );
    $assign = $pdo->prepare('UPDATE kiosk_media SET company_id = ? WHERE id = ? AND company_id IS NULL');
    $companiesAt = $pdo->prepare('SELECT id FROM companies WHERE created_at <= ? ORDER BY id');
    foreach ($pending as $row) {
        $mediaId = (int) ($row['id'] ?? 0);
        if ($mediaId <= 0) {
            continue;
        }
        $companyId = 0;
        try {
            $audit->execute([$mediaId]);
            $companyId = (int) ($audit->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            $companyId = 0;
        }
        if ($companyId <= 0) {
            try {
                $companiesAt->execute([(string) ($row['created_at'] ?? '')]);
                $ids = array_map('intval', $companiesAt->fetchAll(PDO::FETCH_COLUMN) ?: []);
                if (count($ids) === 1) {
                    $companyId = $ids[0];
                }
            } catch (Throwable $e) {
                $companyId = 0;
            }
        }
        if ($companyId > 0) {
            $assign->execute([$companyId, $mediaId]);
        }
    }
}

function accKioskMediaScopeCompanyId(): int
{
    return function_exists('hqScopeCompanyId') ? hqScopeCompanyId() : 0;
}

function accKioskMediaGateScope(PDO $pdo, string $token): array
{
    $token = strtolower(trim($token));
    if ($token === '') {
        return ['company_id' => 0, 'partner_id' => 0];
    }
    try {
        $st = $pdo->prepare(
            'SELECT g.partner_id, b.company_id
             FROM gates g
             LEFT JOIN branches b ON b.id = g.sd_branch_id
             WHERE g.token = ? AND g.active = 1
             LIMIT 1'
        );
        $st->execute([$token]);
        $row = $st->fetch() ?: [];
    } catch (Throwable $e) {
        return ['company_id' => 0, 'partner_id' => 0];
    }
    return [
        'company_id' => (int) ($row['company_id'] ?? 0),
        'partner_id' => (int) ($row['partner_id'] ?? 0),
    ];
}

/** @param array<string,mixed> $row */
function accKioskMediaCanAccess(PDO $pdo, array $row, bool $activeOnly): bool
{
    if ($activeOnly && !(int) ($row['active'] ?? 0)) {
        return false;
    }
    $partnerId = (int) ($row['partner_id'] ?? 0);
    $token = (string) ($_GET['g'] ?? '');
    if ($partnerId > 0) {
        if ($token !== '') {
            $gate = accKioskMediaGateScope($pdo, $token);
            return (int) $gate['partner_id'] === $partnerId;
        }
        return function_exists('accIsPartner') && accIsPartner()
            && function_exists('accUserPartnerId') && accUserPartnerId() === $partnerId;
    }
    $mediaCompany = (int) ($row['company_id'] ?? 0);
    if ($mediaCompany <= 0) {
        return false;
    }
    if ($token !== '') {
        $gate = accKioskMediaGateScope($pdo, $token);
        return (int) $gate['company_id'] === $mediaCompany;
    }
    if (!function_exists('accUser') || !accUser()) {
        return false;
    }
    return accKioskMediaScopeCompanyId() === $mediaCompany;
}

/** @param array<string,mixed> $row */
function accKioskMediaAssertWritable(array $row): void
{
    $partnerId = (int) ($row['partner_id'] ?? 0);
    if ($partnerId > 0) {
        if (!function_exists('accIsPartner') || !accIsPartner()
            || !function_exists('accUserPartnerId') || accUserPartnerId() !== $partnerId) {
            throw new InvalidArgumentException('Media non trovato.');
        }
        return;
    }
    $scope = accKioskMediaScopeCompanyId();
    if ($scope <= 0 || (int) ($row['company_id'] ?? 0) !== $scope) {
        throw new InvalidArgumentException('Media non trovato.');
    }
}

/** @return list<array<string,mixed>> */
function accKioskMediaList(PDO $pdo, bool $activeOnly = true): array
{
    accKioskMediaEnsureCompanyColumn($pdo);
    $companyId = accKioskMediaScopeCompanyId();
    if ($companyId <= 0) {
        return [];
    }
    // Media partner (Office Rent building) restano fuori dalla playlist tenant.
    $hasPartner = false;
    try {
        $hasPartner = (bool) $pdo->query("SHOW COLUMNS FROM kiosk_media LIKE 'partner_id'")->fetch();
    } catch (Throwable $e) {
        $hasPartner = false;
    }
    $sql = 'SELECT * FROM kiosk_media WHERE company_id = ?';
    $args = [$companyId];
    if ($activeOnly) {
        $sql .= ' AND active = 1';
    }
    if ($hasPartner) {
        $sql .= ' AND (partner_id IS NULL OR partner_id = 0)';
    }
    $sql .= ' ORDER BY sort_order, id';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll() ?: [];
}

function accKioskMediaById(PDO $pdo, int $id, bool $activeOnly = true): ?array
{
    accKioskMediaEnsureCompanyColumn($pdo);
    if ($id <= 0) {
        return null;
    }
    $sql = 'SELECT * FROM kiosk_media WHERE id = ?';
    if ($activeOnly) {
        $sql .= ' AND active = 1';
    }
    $st = $pdo->prepare($sql);
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function accKioskMediaUrl(int $id): string
{
    $url = accAppUrl('media.php?id=' . $id);
    $gate = $GLOBALS['hq_kiosk_gate'] ?? null;
    $token = is_array($gate) ? trim((string) ($gate['token'] ?? '')) : '';
    if ($token !== '') {
        $url .= '&g=' . rawurlencode($token);
    }
    return $url;
}

function accKioskMediaPath(array $row): string
{
    if (($row['kind'] ?? '') === 'youtube') {
        return '';
    }
    $name = (string) ($row['stored_name'] ?? '');
    if ($name === '' || !preg_match('/^[a-f0-9]{32}\.[a-z0-9]+$/', $name)) {
        return '';
    }
    return accKioskMediaDir() . DIRECTORY_SEPARATOR . $name;
}

/** Estrae l'ID video da URL YouTube o da un ID già pulito. */
function accYoutubeVideoId(string $input): ?string
{
    $input = trim($input);
    if ($input === '') {
        return null;
    }
    if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $input)) {
        return $input;
    }
    if (preg_match('~(?:youtube\.com/watch\?(?:[^#]*&)?v=|youtube\.com/embed/|youtube\.com/shorts/|youtu\.be/)([a-zA-Z0-9_-]{11})~i', $input, $m)) {
        return $m[1];
    }
    if (preg_match('~v=([a-zA-Z0-9_-]{11})~', $input, $m)) {
        return $m[1];
    }
    return null;
}

function accYoutubeEmbedUrl(string $videoId, bool $autoplay = false): string
{
    $q = http_build_query([
        'autoplay' => $autoplay ? '1' : '0',
        'mute' => '1',
        'controls' => '0',
        'playsinline' => '1',
        'rel' => '0',
        'modestbranding' => '1',
        'enablejsapi' => '1',
        'origin' => (isset($_SERVER['HTTP_HOST']) ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] : ''),
    ]);
    return 'https://www.youtube-nocookie.com/embed/' . rawurlencode($videoId) . '?' . $q;
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function accKioskMediaAddYoutube(PDO $pdo, string $url, int $partnerId = 0): array
{
    $videoId = accYoutubeVideoId($url);
    if ($videoId === null) {
        return ['ok' => false, 'error' => 'Link YouTube non valido. Usa un URL tipo https://youtu.be/… o https://www.youtube.com/watch?v=…'];
    }
    accKioskMediaEnsureCompanyColumn($pdo);
    $companyId = $partnerId > 0 ? 0 : accKioskMediaScopeCompanyId();
    if ($partnerId <= 0 && $companyId <= 0) {
        return ['ok' => false, 'error' => 'Tenant non selezionato.'];
    }
    $stored = 'yt_' . $videoId . ($partnerId > 0 ? ('_p' . $partnerId) : '');
    if ($partnerId > 0) {
        $exists = $pdo->prepare('SELECT id FROM kiosk_media WHERE stored_name = ? AND partner_id = ? LIMIT 1');
        $exists->execute([$stored, $partnerId]);
    } else {
        $exists = $pdo->prepare('SELECT id FROM kiosk_media WHERE stored_name = ? AND company_id = ? LIMIT 1');
        $exists->execute([$stored, $companyId]);
    }
    if ($exists->fetch()) {
        return ['ok' => false, 'error' => 'Questo video YouTube è già in elenco.'];
    }
    if ($partnerId > 0 && function_exists('hqOrEnsureKioskMediaPartnerColumn')) {
        hqOrEnsureKioskMediaPartnerColumn($pdo);
    }
    if ($partnerId > 0) {
        $orderSt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM kiosk_media WHERE partner_id = ?');
        $orderSt->execute([$partnerId]);
    } else {
        $orderSt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM kiosk_media WHERE company_id = ?');
        $orderSt->execute([$companyId]);
    }
    $order = (int) $orderSt->fetchColumn();
    $label = mb_substr(trim($url), 0, 180);
    if ($partnerId > 0) {
        $pdo->prepare(
            'INSERT INTO kiosk_media (partner_id, kind, stored_name, original_name, mime, sort_order, active)
             VALUES (?, \'youtube\', ?, ?, \'video/youtube\', ?, 1)'
        )->execute([$partnerId, $stored, $label, $order]);
    } else {
        $pdo->prepare(
            'INSERT INTO kiosk_media (company_id, kind, stored_name, original_name, mime, sort_order, active)
             VALUES (?, \'youtube\', ?, ?, \'video/youtube\', ?, 1)'
        )->execute([$companyId, $stored, $label, $order]);
    }
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function accKioskYoutubeIdFromRow(array $row): string
{
    $stored = (string) ($row['stored_name'] ?? '');
    if (str_starts_with($stored, 'yt_')) {
        $rest = substr($stored, 3);
        // partner-scoped: yt_{id}_p{partnerId}
        if (preg_match('/^([a-zA-Z0-9_-]{11})(?:_p\d+)?$/', $rest, $m)) {
            return $m[1];
        }
        return substr($rest, 0, 11);
    }
    return accYoutubeVideoId((string) ($row['original_name'] ?? '')) ?? '';
}

/**
 * @param array<string,mixed> $file Elemento di $_FILES
 * @return array{ok:bool,error?:string,id?:int}
 */
function accParseIniBytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    $unit = strtolower(substr($value, -1));
    $num = (float) $value;
    return (int) match ($unit) {
        'g' => $num * 1024 * 1024 * 1024,
        'm' => $num * 1024 * 1024,
        'k' => $num * 1024,
        default => $num,
    };
}

function accUploadTooLargeMessage(): string
{
    $postMax = accParseIniBytes((string) ini_get('post_max_size'));
    $fileMax = accParseIniBytes((string) ini_get('upload_max_filesize'));
    $limit = min($postMax ?: PHP_INT_MAX, $fileMax ?: PHP_INT_MAX);
    $mb = $limit < PHP_INT_MAX ? (int) floor($limit / (1024 * 1024)) : 250;
    return "Il file supera il limite del server ({$mb} MB). Riduci il video oppure alza upload_max_filesize e post_max_size in PHP.";
}

function accKioskMediaUpload(PDO $pdo, array $file, int $partnerId = 0): array
{
    $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        $msg = match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => accUploadTooLargeMessage(),
            UPLOAD_ERR_PARTIAL => 'Caricamento interrotto. Riprova.',
            UPLOAD_ERR_NO_FILE => 'Nessun file selezionato.',
            default => 'Caricamento non riuscito.',
        };
        return ['ok' => false, 'error' => $msg];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'File non valido.'];
    }
    $size = (int) ($file['size'] ?? 0);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) ($finfo->file($tmp) ?: '');
    $map = [
        'image/jpeg' => ['image', 'jpg', 12 * 1024 * 1024],
        'image/png' => ['image', 'png', 12 * 1024 * 1024],
        'image/webp' => ['image', 'webp', 12 * 1024 * 1024],
        'video/mp4' => ['video', 'mp4', 250 * 1024 * 1024],
        'video/webm' => ['video', 'webm', 250 * 1024 * 1024],
    ];
    if (!isset($map[$mime])) {
        return ['ok' => false, 'error' => 'Formato non supportato. Usa JPG, PNG, WEBP, MP4 o WEBM.'];
    }
    [$kind, $ext, $max] = $map[$mime];
    if ($size <= 0 || $size > $max) {
        $mb = (int) round($max / (1024 * 1024));
        return ['ok' => false, 'error' => "File troppo grande (max {$mb} MB)."];
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = accKioskMediaDir() . DIRECTORY_SEPARATOR . $stored;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'error' => 'Salvataggio file non riuscito.'];
    }
    if ($kind === 'video' && $ext === 'mp4') {
        accKioskMediaFaststart($dest);
    }
    if ($partnerId > 0 && function_exists('hqOrEnsureKioskMediaPartnerColumn')) {
        hqOrEnsureKioskMediaPartnerColumn($pdo);
    }
    accKioskMediaEnsureCompanyColumn($pdo);
    $companyId = $partnerId > 0 ? 0 : accKioskMediaScopeCompanyId();
    if ($partnerId <= 0 && $companyId <= 0) {
        @unlink($dest);
        return ['ok' => false, 'error' => 'Tenant non selezionato.'];
    }
    if ($partnerId > 0) {
        $orderSt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM kiosk_media WHERE partner_id = ?');
        $orderSt->execute([$partnerId]);
    } else {
        $orderSt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM kiosk_media WHERE company_id = ?');
        $orderSt->execute([$companyId]);
    }
    $order = (int) $orderSt->fetchColumn();
    $original = mb_substr(basename((string) ($file['name'] ?? 'media')), 0, 180);
    if ($partnerId > 0) {
        $pdo->prepare(
            'INSERT INTO kiosk_media (partner_id, kind, stored_name, original_name, mime, sort_order, active)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        )->execute([$partnerId, $kind, $stored, $original, $mime, $order]);
    } else {
        $pdo->prepare(
            'INSERT INTO kiosk_media (company_id, kind, stored_name, original_name, mime, sort_order, active)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        )->execute([$companyId, $kind, $stored, $original, $mime, $order]);
    }
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function accFfmpegBin(): ?string
{
    $candidates = ['ffmpeg', '/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'];
    foreach ($candidates as $bin) {
        $cmd = $bin === 'ffmpeg'
            ? 'ffmpeg -version'
            : escapeshellarg($bin) . ' -version';
        $out = [];
        $code = 1;
        @exec($cmd . ' 2>&1', $out, $code);
        if ($code === 0) {
            return $bin;
        }
    }
    return null;
}

/**
 * Sposta l'atomo moov in testa così il totem può partire subito (senza scaricare tutti i MB).
 * @return array{ok:bool,error?:string,method?:string}
 */
function accKioskMediaFaststart(string $path): array
{
    if (!is_file($path) || !preg_match('/\.mp4$/i', $path)) {
        return ['ok' => false, 'error' => 'Solo file MP4.'];
    }
    $ffmpeg = accFfmpegBin();
    if ($ffmpeg !== null) {
        $tmp = $path . '.faststart.mp4';
        @unlink($tmp);
        $cmd = ($ffmpeg === 'ffmpeg' ? 'ffmpeg' : escapeshellarg($ffmpeg))
            . ' -y -i ' . escapeshellarg($path)
            . ' -c copy -movflags +faststart '
            . escapeshellarg($tmp) . ' 2>&1';
        $out = [];
        $code = 1;
        @exec($cmd, $out, $code);
        if ($code === 0 && is_file($tmp) && filesize($tmp) > 1000) {
            if (!@rename($tmp, $path)) {
                @copy($tmp, $path);
                @unlink($tmp);
            }
            return ['ok' => true, 'method' => 'ffmpeg'];
        }
        @unlink($tmp);
    }
    return accKioskMediaFaststartPhp($path);
}

/**
 * Fallback senza ffmpeg: riscrive l'MP4 con moov prima di mdat.
 * @return array{ok:bool,error?:string,method?:string}
 */
function accKioskMediaFaststartPhp(string $path): array
{
    $size = filesize($path);
    if ($size === false || $size < 16 || $size > 512 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'File non idoneo all’ottimizzazione.'];
    }
    $fp = fopen($path, 'rb');
    if ($fp === false) {
        return ['ok' => false, 'error' => 'Impossibile leggere il video.'];
    }
    $atoms = [];
    $offset = 0;
    while ($offset + 8 <= $size) {
        fseek($fp, $offset);
        $header = fread($fp, 8);
        if ($header === false || strlen($header) < 8) {
            break;
        }
        $len = unpack('N', substr($header, 0, 4))[1];
        $type = substr($header, 4, 4);
        if ($len === 1) {
            $ext = fread($fp, 8);
            if ($ext === false || strlen($ext) < 8) {
                break;
            }
            $parts = unpack('N2', $ext);
            $len = ($parts[1] << 32) + $parts[2];
        } elseif ($len === 0) {
            $len = $size - $offset;
        }
        if ($len < 8 || $offset + $len > $size) {
            break;
        }
        $atoms[] = ['type' => $type, 'offset' => $offset, 'size' => $len];
        $offset += $len;
    }
    fclose($fp);

    $moov = null;
    $mdat = null;
    foreach ($atoms as $atom) {
        if ($atom['type'] === 'moov') {
            $moov = $atom;
        }
        if ($atom['type'] === 'mdat') {
            $mdat = $atom;
        }
    }
    if (!$moov || !$mdat) {
        return ['ok' => false, 'error' => 'Struttura MP4 non riconosciuta.'];
    }
    if ($moov['offset'] < $mdat['offset']) {
        return ['ok' => true, 'method' => 'already'];
    }

    $tmp = $path . '.reorder.mp4';
    $in = fopen($path, 'rb');
    $out = fopen($tmp, 'wb');
    if ($in === false || $out === false) {
        if ($in) {
            fclose($in);
        }
        if ($out) {
            fclose($out);
        }
        return ['ok' => false, 'error' => 'Riscrittura MP4 non riuscita.'];
    }

    // ftyp + altri atomi (tranne mdat/moov) + moov + mdat
    foreach ($atoms as $atom) {
        if ($atom['type'] === 'mdat' || $atom['type'] === 'moov') {
            continue;
        }
        fseek($in, $atom['offset']);
        stream_copy_to_stream($in, $out, $atom['size']);
    }
    fseek($in, $moov['offset']);
    stream_copy_to_stream($in, $out, $moov['size']);
    fseek($in, $mdat['offset']);
    stream_copy_to_stream($in, $out, $mdat['size']);
    fclose($in);
    fclose($out);

    if (!is_file($tmp) || filesize($tmp) < 1000) {
        @unlink($tmp);
        return ['ok' => false, 'error' => 'Ottimizzazione MP4 non riuscita.'];
    }
    if (!@rename($tmp, $path)) {
        @copy($tmp, $path);
        @unlink($tmp);
    }
    return ['ok' => true, 'method' => 'php'];
}

function accKioskMediaOptimizeById(PDO $pdo, int $id): array
{
    $row = accKioskMediaById($pdo, $id, false);
    if ($row) {
        accKioskMediaAssertWritable($row);
    }
    if (!$row || ($row['kind'] ?? '') !== 'video') {
        return ['ok' => false, 'error' => 'Ottimizzazione disponibile solo per video file (non YouTube).'];
    }
    $path = accKioskMediaPath($row);
    if ($path === '' || !is_file($path)) {
        return ['ok' => false, 'error' => 'File video assente.'];
    }
    return accKioskMediaFaststart($path);
}

function accKioskMediaSetActive(PDO $pdo, int $id, bool $active): void
{
    $row = accKioskMediaById($pdo, $id, false);
    if (!$row) {
        throw new InvalidArgumentException('Media non trovato.');
    }
    accKioskMediaAssertWritable($row);
    $pdo->prepare('UPDATE kiosk_media SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
}

function accKioskMediaDelete(PDO $pdo, int $id): void
{
    $row = accKioskMediaById($pdo, $id, false);
    if (!$row) {
        throw new InvalidArgumentException('Media non trovato.');
    }
    accKioskMediaAssertWritable($row);
    $path = accKioskMediaPath($row);
    $pdo->prepare('DELETE FROM kiosk_media WHERE id = ?')->execute([$id]);
    if ($path !== '' && is_file($path)) {
        @unlink($path);
    }
}

/** @return array{mode:string,items:list<array<string,mixed>>} */
function accKioskWelcomePlaylist(PDO $pdo): array
{
    $rows = accKioskMediaList($pdo, true);
    $motion = array_values(array_filter(
        $rows,
        static fn (array $r): bool => in_array(($r['kind'] ?? ''), ['video', 'youtube'], true)
    ));
    $images = array_values(array_filter($rows, static fn (array $r): bool => ($r['kind'] ?? '') === 'image'));
    if ($motion) {
        return ['mode' => 'video', 'items' => $motion];
    }
    if ($images) {
        return ['mode' => 'images', 'items' => $images];
    }
    return ['mode' => 'none', 'items' => []];
}

/** @param array{mode:string,items:list<array<string,mixed>>} $playlist */
function accKioskRenderMediaLayer(array $playlist): void
{
    $multiVideo = ($playlist['mode'] ?? '') === 'video' && count($playlist['items']) > 1;
    $needsYtApi = false;
    ?>
    <div class="welcome-media" data-welcome-media data-mode="<?php echo e($playlist['mode']); ?>">
        <?php if ($playlist['mode'] === 'video'): ?>
            <div class="welcome-fallback" aria-hidden="true"></div>
            <?php foreach ($playlist['items'] as $i => $item): ?>
                <?php if (($item['kind'] ?? '') === 'youtube'): ?>
                    <?php
                    $needsYtApi = true;
                    $ytId = accKioskYoutubeIdFromRow($item);
                    ?>
                    <div class="welcome-video welcome-yt<?php echo $i === 0 ? ' is-on' : ''; ?>"
                         data-video-slide
                         data-kind="youtube"
                         data-youtube-id="<?php echo e($ytId); ?>"
                         data-youtube-loop="<?php echo $multiVideo ? '0' : '1'; ?>"></div>
                <?php else: ?>
                    <video class="welcome-video<?php echo $i === 0 ? ' is-on' : ''; ?>"
                           muted playsinline webkit-playsinline
                           <?php echo $multiVideo ? '' : 'loop '; ?>
                           preload="auto"
                           <?php echo $i === 0 ? 'autoplay ' : ''; ?>
                           src="<?php echo e(accKioskMediaUrl((int) $item['id'])); ?>"
                           data-welcome-video
                           data-video-slide
                           data-kind="file">
                        <source src="<?php echo e(accKioskMediaUrl((int) $item['id'])); ?>" type="<?php echo e((string) $item['mime']); ?>">
                    </video>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($needsYtApi): ?>
                <script src="https://www.youtube.com/iframe_api" async></script>
            <?php endif; ?>
        <?php elseif ($playlist['mode'] === 'images'): ?>
            <?php foreach ($playlist['items'] as $i => $image): ?>
                <img class="welcome-slide<?php echo $i === 0 ? ' is-on' : ''; ?>"
                     src="<?php echo e(accKioskMediaUrl((int) $image['id'])); ?>"
                     alt=""
                     data-slide>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="welcome-fallback" aria-hidden="true"></div>
        <?php endif; ?>
    </div>
    <div class="welcome-veil" aria-hidden="true"></div>
    <?php
}

/** @param array{mode:string,items:list<array<string,mixed>>} $playlist */
function accKioskRenderMediaScript(array $playlist): void
{
    if (($playlist['mode'] ?? '') !== 'images' || count($playlist['items'] ?? []) < 2) {
        return;
    }
    ?>
<script>
(function () {
    var slides = Array.prototype.slice.call(document.querySelectorAll('[data-slide]'));
    if (slides.length < 2) return;
    var i = 0;
    setInterval(function () {
        slides[i].classList.remove('is-on');
        i = (i + 1) % slides.length;
        slides[i].classList.add('is-on');
    }, 6500);
})();
</script>
    <?php
}
