<?php
/**
 * Deploy via Git pull (solo fetch + pull --ff-only). Nessun push/commit/force.
 */

function gitPullRepoRoot(): string
{
    return realpath(dirname(__DIR__)) ?: dirname(__DIR__);
}

function gitPullBin(): string
{
    $cfg = trim((string) (accCfg('git_bin', accCfg('GIT_BIN', '')) ?? ''));
    if ($cfg !== '' && is_file($cfg)) {
        return $cfg;
    }
    if ($cfg !== '' && $cfg === 'git') {
        return 'git';
    }
    $candidates = PHP_OS_FAMILY === 'Windows'
        ? [
            'C:\\Program Files\\Git\\cmd\\git.exe',
            'C:\\Program Files\\Git\\bin\\git.exe',
            'C:\\Program Files (x86)\\Git\\cmd\\git.exe',
        ]
        : ['/usr/bin/git', '/usr/local/bin/git'];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return $cfg !== '' ? $cfg : 'git';
}

function gitPullBinaryAvailable(): bool
{
    $bin = gitPullBin();
    if ($bin !== 'git') {
        return is_file($bin);
    }
    $path = getenv('PATH') ?: '/usr/bin:/bin';
    foreach (explode(PATH_SEPARATOR, $path) as $dir) {
        $dir = trim($dir);
        if ($dir !== '' && is_file($dir . DIRECTORY_SEPARATOR . 'git')) {
            return true;
        }
    }
    return false;
}

function gitPullProcOpenDisabled(): bool
{
    $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
    return in_array('proc_open', $disabled, true);
}

/** Rimuove sequenze ANSI e maschera credenziali in URL. */
function gitPullSanitizeOutput(string $text): string
{
    $text = preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $text) ?? $text;
    $text = preg_replace(
        '#(https?://)([^/\s:@]+):([^/\s@]+)@#i',
        '$1***:***@',
        $text
    ) ?? $text;
    $text = preg_replace(
        '#(git@[^:]+:)//([^@\s]+)@#i',
        '$1***@',
        $text
    ) ?? $text;
    $text = str_replace("\r\n", "\n", $text);
    return trim($text);
}

/**
 * @return array{uid:int,name:string}|null
 */
function gitPullRepoOwner(string $repo): ?array
{
    if (!is_dir($repo) || !function_exists('fileowner')) {
        return null;
    }
    $uid = @fileowner($repo . DIRECTORY_SEPARATOR . '.git');
    if ($uid === false) {
        $uid = @fileowner($repo);
    }
    if ($uid === false) {
        return null;
    }
    $name = (string) $uid;
    if (function_exists('posix_getpwuid')) {
        $pw = @posix_getpwuid((int) $uid);
        if (is_array($pw) && !empty($pw['name'])) {
            $name = (string) $pw['name'];
        }
    }
    return ['uid' => (int) $uid, 'name' => $name];
}

function gitPullCurrentProcessUser(): string
{
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $pw = @posix_getpwuid((int) posix_geteuid());
        if (is_array($pw) && !empty($pw['name'])) {
            return (string) $pw['name'];
        }
    }
    $u = getenv('USER') ?: getenv('USERNAME');
    return is_string($u) && $u !== '' ? $u : 'unknown';
}

function gitPullRepoOwnerHome(string $repo): ?string
{
    if (!function_exists('posix_getpwuid')) {
        return null;
    }
    $owner = gitPullRepoOwner($repo);
    if (!$owner) {
        return null;
    }
    $info = @posix_getpwuid((int) $owner['uid']);
    $dir = isset($info['dir']) ? (string) $info['dir'] : '';
    return ($dir !== '' && is_dir($dir)) ? $dir : null;
}

function gitPullExpandUserPath(string $path, string $repo): string
{
    $path = trim($path, "\"'");
    if ($path === '') {
        return $path;
    }
    if ($path[0] === '~') {
        $home = gitPullRepoOwnerHome($repo) ?: '';
        if ($home !== '') {
            return $home . substr($path, 1);
        }
    }
    return $path;
}

/**
 * Legge core.sshCommand da .git/config senza eseguire git.
 */
function gitPullReadCoreSshCommand(string $repo): string
{
    $cfg = $repo . DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR . 'config';
    if (!is_readable($cfg)) {
        return '';
    }
    $lines = @file($cfg, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return '';
    }
    $inCore = false;
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === '' || str_starts_with($trim, '#') || str_starts_with($trim, ';')) {
            continue;
        }
        if (preg_match('/^\[(.+)\]$/', $trim, $m)) {
            $inCore = strtolower(trim($m[1])) === 'core';
            continue;
        }
        if ($inCore && preg_match('/^sshcommand\s*=\s*(.+)$/i', $trim, $m)) {
            return trim($m[1], " \t\"'");
        }
    }
    return '';
}

/**
 * Risolve path chiave SSH privata (config → core.sshCommand → ~/.ssh dell'owner).
 *
 * @return array{key:string,source:string,hints:list<string>}
 */
function gitPullResolveSshKey(string $repo, ?array $owner): array
{
    $hints = [];
    $configured = trim((string) (accCfg('git_ssh_key', accCfg('GIT_SSH_KEY', '')) ?? ''));
    if ($configured !== '') {
        $configured = gitPullExpandUserPath($configured, $repo);
        if (is_readable($configured)) {
            return ['key' => $configured, 'source' => 'config', 'hints' => $hints];
        }
        $hints[] = 'git_ssh_key impostata ma non leggibile da ' . gitPullCurrentProcessUser() . ': ' . $configured;
    }

    foreach (['/var/www/git-ssh/github', '/var/www/git-ssh/id_ed25519'] as $shared) {
        if (is_readable($shared)) {
            return ['key' => $shared, 'source' => 'shared', 'hints' => $hints];
        }
    }

    $sshCmd = gitPullReadCoreSshCommand($repo);
    if ($sshCmd !== '' && preg_match('/-i\s+([^\s"\']+|"[^"]+"|\'[^\']+\')/', $sshCmd, $m)) {
        $path = gitPullExpandUserPath(trim($m[1], "\"'"), $repo);
        if ($path !== '' && is_readable($path)) {
            return ['key' => $path, 'source' => 'core.sshCommand', 'hints' => $hints];
        }
        if ($path !== '') {
            $hints[] = 'core.sshCommand punta a una chiave non leggibile: ' . $path;
        }
    }

    $homeCandidates = [];
    $ownerHome = gitPullRepoOwnerHome($repo);
    if ($ownerHome) {
        $homeCandidates[] = rtrim($ownerHome, '/\\') . '/.ssh';
    }
    if ($owner && !empty($owner['name']) && !ctype_digit((string) $owner['name'])) {
        $homeCandidates[] = '/home/' . $owner['name'] . '/.ssh';
    }
    $envHome = getenv('HOME');
    if (is_string($envHome) && $envHome !== '') {
        $homeCandidates[] = rtrim($envHome, '/\\') . '/.ssh';
    }
    $homeCandidates = array_values(array_unique($homeCandidates));

    $names = ['id_ed25519_github', 'id_ed25519', 'id_rsa_github', 'id_rsa'];
    $triedReadable = [];
    foreach ($homeCandidates as $sshDir) {
        foreach ($names as $name) {
            $path = $sshDir . '/' . $name;
            $triedReadable[] = $path;
            if (is_readable($path)) {
                return ['key' => $path, 'source' => 'home:' . $sshDir, 'hints' => $hints];
            }
        }
        if (is_dir($sshDir)) {
            foreach (glob($sshDir . '/id_ed25519*') ?: [] as $path) {
                if (str_ends_with($path, '.pub')) {
                    continue;
                }
                if (is_readable($path)) {
                    return ['key' => $path, 'source' => 'home:' . $sshDir, 'hints' => $hints];
                }
                $triedReadable[] = $path;
            }
        }
        if (is_dir($sshDir) && !is_readable($sshDir)) {
            $hints[] = 'Directory SSH non leggibile da Apache: ' . $sshDir
                . ' — copia la chiave in un path leggibile (es. /var/www/git-ssh/github) e imposta git_ssh_key in config.local.php.';
        }
    }

    $exists = array_values(array_filter($triedReadable, static fn($p) => $p !== '' && is_file($p)));
    if ($exists) {
        $key = $exists[0];
        $hints[] = "Apache (" . gitPullCurrentProcessUser() . ") non può leggere la chiave SSH usata da git:\n  {$key}\n\n"
            . "Una tantum da SSH come owner del repo:\n"
            . "  sudo install -d -o www-data -g www-data -m 700 /var/www/git-ssh\n"
            . "  sudo cp " . escapeshellarg($key) . " /var/www/git-ssh/github\n"
            . "  sudo chown www-data:www-data /var/www/git-ssh/github\n"
            . "  sudo chmod 600 /var/www/git-ssh/github\n\n"
            . "Poi in config.local.php aggiungi in \$APP_CONFIG:\n"
            . "  'git_ssh_key' => '/var/www/git-ssh/github',";
    }

    return ['key' => '', 'source' => '', 'hints' => $hints];
}

/**
 * @return array{cmd:list<string>,env:array<string,string>,as_user:?string,used_sudo:bool,hints:list<string>,ssh_key:string,ssh_source:string}
 */
function gitPullBuildInvocation(string $repo, array $gitArgs, bool $forRemote): array
{
    $bin = gitPullBin();
    $owner = gitPullRepoOwner($repo);
    $procUser = gitPullCurrentProcessUser();
    $hints = [];
    $asUser = null;
    $usedSudo = false;

    $prefix = [];
    $env = [];

    // Copia ambiente corrente (non forzare HOME=/tmp).
    foreach ($_ENV as $k => $v) {
        if (is_string($k) && is_string($v)) {
            $env[$k] = $v;
        }
    }
    foreach (['PATH', 'HOME', 'USER', 'LOGNAME', 'LANG', 'LC_ALL', 'SSH_AUTH_SOCK'] as $k) {
        $v = getenv($k);
        if (is_string($v) && $v !== '') {
            $env[$k] = $v;
        }
    }
    $env['GIT_TERMINAL_PROMPT'] = '0';
    $env['GCM_INTERACTIVE'] = 'Never';
    $env['LANG'] = $env['LANG'] ?? 'C.UTF-8';

    $isLinux = PHP_OS_FAMILY === 'Linux';
    $ssh = gitPullResolveSshKey($repo, $owner);
    $hints = array_merge($hints, $ssh['hints']);
    $gitDirWritable = is_dir($repo . DIRECTORY_SEPARATOR . '.git') && is_writable($repo . DIRECTORY_SEPARATOR . '.git');
    $canDirect = $forRemote && $ssh['key'] !== '' && $gitDirWritable;
    $needsOwnerSudo = false;
    if (
        $forRemote
        && !$canDirect
        && $isLinux
        && $owner
        && $owner['name'] !== ''
        && !ctype_digit($owner['name'])
        && $owner['name'] !== 'root'
        && $owner['name'] !== $procUser
        && in_array($procUser, ['www-data', 'apache', 'nginx', 'httpd'], true)
    ) {
        $needsOwnerSudo = true;
        $asUser = $owner['name'];
    }

    if ($needsOwnerSudo && $asUser) {
        $prefix = ['sudo', '-n', '-H', '-u', $asUser, '--'];
        $usedSudo = true;
        $home = '/home/' . $asUser;
        if (is_dir($home)) {
            $env['HOME'] = $home;
            $env['USER'] = $asUser;
            $env['LOGNAME'] = $asUser;
        }
    }

    if ($forRemote && $ssh['key'] !== '' && !$usedSudo) {
        $env['GIT_SSH_COMMAND'] = gitPullSshCommand($ssh['key']);
    } elseif ($forRemote && $ssh['key'] === '') {
        $hints[] = 'Nessuna chiave SSH risolta. Imposta git_ssh_key=/var/www/git-ssh/github in config.local.php.';
    }

    $cmd = array_merge(
        $prefix,
        [$bin, '-c', 'safe.directory=*', '-c', 'safe.directory=' . $repo, '-C', $repo],
        $gitArgs
    );

    return [
        'cmd' => $cmd,
        'env' => $env,
        'as_user' => $asUser,
        'used_sudo' => $usedSudo,
        'hints' => $hints,
        'ssh_key' => $ssh['key'],
        'ssh_source' => $ssh['source'],
    ];
}

/**
 * Esegue un comando git con proc_open.
 *
 * @param list<string> $gitArgs argomenti dopo `git` (es. ['status','-sb'])
 * @return array{ok:bool,code:int,stdout:string,stderr:string,combined:string,cmd_display:string,hints:list<string>,used_sudo:bool,as_user:?string}
 */
function gitPullRun(string $repo, array $gitArgs, int $timeoutSec = 60, bool $forRemote = false): array
{
    if (gitPullProcOpenDisabled()) {
        return [
            'ok' => false,
            'code' => 127,
            'stdout' => '',
            'stderr' => 'proc_open è disabilitato in PHP (disable_functions).',
            'combined' => 'proc_open è disabilitato in PHP (disable_functions).',
            'cmd_display' => 'git ' . implode(' ', $gitArgs),
            'hints' => [],
            'used_sudo' => false,
            'as_user' => null,
        ];
    }

    $inv = gitPullBuildInvocation($repo, $gitArgs, $forRemote);
    $cmd = $inv['cmd'];
    $env = $inv['env'];
    $timeoutSec = max(5, min(300, $timeoutSec));

    $cmdDisplay = gitPullSanitizeOutput(implode(' ', array_map(static function ($p) {
        return preg_match('/[\s"\']/', (string) $p) ? escapeshellarg((string) $p) : (string) $p;
    }, $cmd)));

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $opts = [];
    if (PHP_OS_FAMILY === 'Windows') {
        $opts['bypass_shell'] = true;
    }
    $process = @proc_open($cmd, $descriptors, $pipes, $repo, $env, $opts);
    if (!is_resource($process)) {
        return [
            'ok' => false,
            'code' => -1,
            'stdout' => '',
            'stderr' => 'proc_open fallito (git non eseguibile o sudo negato).',
            'combined' => 'proc_open fallito (git non eseguibile o sudo negato).',
            'cmd_display' => $cmdDisplay,
            'hints' => array_merge($inv['hints'], gitPullSudoersHint($inv['as_user'])),
            'used_sudo' => $inv['used_sudo'],
            'as_user' => $inv['as_user'],
        ];
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $start = microtime(true);
    $timedOut = false;
    $statusExit = null;

    while (true) {
        $status = proc_get_status($process);
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        if (!$status['running']) {
            if (isset($status['exitcode']) && (int) $status['exitcode'] >= 0) {
                $statusExit = (int) $status['exitcode'];
            }
            break;
        }
        if ((microtime(true) - $start) > $timeoutSec) {
            $timedOut = true;
            proc_terminate($process, 9);
            break;
        }
        usleep(50000);
    }

    $stdout .= (string) stream_get_contents($pipes[1]);
    $stderr .= (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    // PHP 8.2: dopo proc_get_status, proc_close può restituire -1 anche se git è uscito 0.
    if (!$timedOut && $code === -1 && $statusExit !== null) {
        $code = $statusExit;
    }
    if ($timedOut) {
        $stderr .= ($stderr !== '' ? "\n" : '') . 'Timeout dopo ' . $timeoutSec . 's.';
        $code = 124;
    }

    $stdout = gitPullSanitizeOutput($stdout);
    $stderr = gitPullSanitizeOutput($stderr);
    $combined = trim($stdout . ($stderr !== '' ? ($stdout !== '' ? "\n" : '') . $stderr : ''));

    $hints = $inv['hints'];
    $sudoDenied = !$timedOut && $code !== 0 && $inv['used_sudo']
        && (stripos($combined, "I'm afraid I can't do that") !== false
            || stripos($combined, 'a password is required') !== false
            || stripos($combined, 'not allowed to execute') !== false);
    if ($sudoDenied && $forRemote) {
        $retry = gitPullRunDirect($repo, $gitArgs, $timeoutSec);
        if ($retry['ok']) {
            return $retry;
        }
        $retryOut = (string) ($retry['combined'] ?? '');
        $hints = array_merge($hints, $retry['hints'], gitPullSudoersHint($inv['as_user']));
        if (
            stripos($retryOut, 'FETCH_HEAD') !== false
            || stripos($retryOut, 'Permission denied') !== false
            || stripos($retryOut, 'unable to unlink') !== false
        ) {
            $hints = array_merge($hints, gitPullGitDirPermHint());
        }
        return [
            'ok' => false,
            'code' => (int) $code,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'combined' => $combined . "\n\n--- retry senza sudo ---\n" . $retryOut,
            'cmd_display' => $cmdDisplay . "\n→ " . $retry['cmd_display'],
            'hints' => array_values(array_unique($hints)),
            'used_sudo' => true,
            'as_user' => $inv['as_user'],
        ];
    }
    if ($sudoDenied) {
        $hints = array_merge($hints, gitPullSudoersHint($inv['as_user']));
    }
    if (
        stripos($combined, 'unable to unlink') !== false
        || stripos($combined, 'FETCH_HEAD') !== false
        || stripos($combined, 'Permission denied') !== false
    ) {
        $hints = array_merge($hints, gitPullGitDirPermHint(), gitPullTreePermHint());
    }

    return [
        'ok' => !$timedOut && $code === 0,
        'code' => (int) $code,
        'stdout' => $stdout,
        'stderr' => $stderr,
        'combined' => $combined,
        'cmd_display' => $cmdDisplay,
        'hints' => $hints,
        'used_sudo' => $inv['used_sudo'],
        'as_user' => $inv['as_user'],
    ];
}

/**
 * @return list<string>
 */
function gitPullSshCommand(string $keyPath): string
{
    $cmd = 'ssh';
    $config = '/var/www/git-ssh/config';
    if (is_readable($config)) {
        $cmd .= ' -F ' . escapeshellarg($config);
    }
    return $cmd
        . ' -i ' . escapeshellarg($keyPath)
        . ' -o BatchMode=yes -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new'
        . ' -o UserKnownHostsFile=/tmp/hostiq-github-known-hosts';
}

/**
 * Fetch/pull come www-data, lo stesso percorso delle altre app.
 *
 * @param list<string> $gitArgs
 * @return array{ok:bool,code:int,stdout:string,stderr:string,combined:string,cmd_display:string,hints:list<string>,used_sudo:bool,as_user:?string}
 */
function gitPullRunDirect(string $repo, array $gitArgs, int $timeoutSec): array
{
    $ssh = gitPullResolveSshKey($repo, gitPullRepoOwner($repo));
    if ($ssh['key'] === '') {
        return [
            'ok' => false,
            'code' => 1,
            'stdout' => '',
            'stderr' => 'Nessuna chiave SSH leggibile da ' . gitPullCurrentProcessUser(),
            'combined' => 'Nessuna chiave SSH leggibile da ' . gitPullCurrentProcessUser(),
            'cmd_display' => '(direct skipped)',
            'hints' => $ssh['hints'],
            'used_sudo' => false,
            'as_user' => null,
        ];
    }
    $env = [];
    foreach ($_ENV as $k => $v) {
        if (is_string($k) && is_string($v)) {
            $env[$k] = $v;
        }
    }
    foreach (['PATH', 'HOME', 'USER', 'LOGNAME', 'LANG', 'LC_ALL'] as $k) {
        $v = getenv($k);
        if (is_string($v) && $v !== '') {
            $env[$k] = $v;
        }
    }
    $env['GIT_TERMINAL_PROMPT'] = '0';
    $env['GCM_INTERACTIVE'] = 'Never';
    $env['LANG'] = $env['LANG'] ?? 'C.UTF-8';
    $env['GIT_SSH_COMMAND'] = gitPullSshCommand($ssh['key']);
    $cmd = array_merge(
        [gitPullBin(), '-c', 'safe.directory=*', '-c', 'safe.directory=' . $repo, '-C', $repo, '-c', 'core.sshCommand=' . $env['GIT_SSH_COMMAND']],
        $gitArgs
    );
    $cmdDisplay = gitPullSanitizeOutput(implode(' ', array_map(static function ($p) {
        return preg_match('/[\s"\']/', (string) $p) ? escapeshellarg((string) $p) : (string) $p;
    }, $cmd)));
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = @proc_open($cmd, $descriptors, $pipes, $repo, $env);
    if (!is_resource($process)) {
        return [
            'ok' => false,
            'code' => -1,
            'stdout' => '',
            'stderr' => 'proc_open fallito (git diretto).',
            'combined' => 'proc_open fallito (git diretto).',
            'cmd_display' => $cmdDisplay,
            'hints' => [],
            'used_sudo' => false,
            'as_user' => null,
        ];
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout = '';
    $stderr = '';
    $start = microtime(true);
    $timedOut = false;
    $statusExit = null;
    while (true) {
        $status = proc_get_status($process);
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        if (!$status['running']) {
            if (isset($status['exitcode']) && (int) $status['exitcode'] >= 0) {
                $statusExit = (int) $status['exitcode'];
            }
            break;
        }
        if ((microtime(true) - $start) > $timeoutSec) {
            $timedOut = true;
            proc_terminate($process, 9);
            break;
        }
        usleep(50000);
    }
    $stdout .= (string) stream_get_contents($pipes[1]);
    $stderr .= (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    if (!$timedOut && $code === -1 && $statusExit !== null) {
        $code = $statusExit;
    }
    if ($timedOut) {
        $stderr .= ($stderr !== '' ? "\n" : '') . 'Timeout dopo ' . $timeoutSec . 's.';
        $code = 124;
    }
    $stdout = gitPullSanitizeOutput($stdout);
    $stderr = gitPullSanitizeOutput($stderr);
    $combined = trim($stdout . ($stderr !== '' ? ($stdout !== '' ? "\n" : '') . $stderr : ''));
    $directHints = [];
    if (stripos($combined, 'unable to unlink') !== false) {
        $directHints = gitPullTreePermHint();
    }
    return [
        'ok' => !$timedOut && $code === 0,
        'code' => (int) $code,
        'stdout' => $stdout,
        'stderr' => $stderr,
        'combined' => $combined,
        'cmd_display' => $cmdDisplay,
        'hints' => $directHints,
        'used_sudo' => false,
        'as_user' => null,
    ];
}

function gitPullTreePermHint(): array
{
    return [
        'Apache legge il sito ma non può sostituire i file: le cartelle sono 755 dell’utente di deploy.',
        'Una tantum da SSH, dentro la cartella HostIQ:',
        'bash scripts/fix-web-tree-perms.sh',
        'Poi: git checkout -- . && git pull --ff-only origin main',
        'I file restano 644. Non usare chmod -R 2775: l’altra volta ha reso il sito Forbidden.',
    ];
}

/** Permessi .git per fetch/pull da www-data. */
function gitPullGitDirPermHint(): array
{
    $repo = gitPullRepoRoot();
    return [
        'www-data non può scrivere in .git (FETCH_HEAD Permission denied).',
        'Una tantum da SSH, con l’utente di deploy:',
        'sudo chgrp -R www-data ' . $repo . '/.git',
        'sudo chmod -R g+rwX ' . $repo . '/.git',
        'sudo find ' . $repo . '/.git -type d -exec chmod g+s {} +',
        'Poi riprova Git pull da questa pagina.',
    ];
}

function gitPullSudoersHint(?string $asUser): array
{
    return array_merge(
        [
            'HostIQ non può usare sudo come ' . ($asUser ?: 'deploy') . ': www-data non è autorizzato.',
            'Le altre app aggiornano da Apache perché .git è scrivibile dal gruppo www-data e la chiave è in /var/www/git-ssh/github.',
        ],
        gitPullGitDirPermHint()
    );
}

/**
 * @return array<string,mixed>
 */
function gitPullCollectStatus(): array
{
    $repo = gitPullRepoRoot();
    $owner = gitPullRepoOwner($repo);
    $procUser = gitPullCurrentProcessUser();
    $gitDir = $repo . DIRECTORY_SEPARATOR . '.git';

    $info = [
        'repo' => $repo,
        'has_git' => is_dir($gitDir),
        'process_user' => $procUser,
        'owner' => $owner,
        'branch' => '',
        'detached' => false,
        'upstream' => '',
        'origin_url' => '',
        'head' => '',
        'status_sb' => '',
        'ahead' => null,
        'behind' => null,
        'can_pull' => false,
        'block_reason' => '',
        'hints' => [],
        'ssh_key' => '',
        'ssh_source' => '',
        'steps' => [],
    ];

    if (!$info['has_git']) {
        $info['block_reason'] = 'cartella .git assente — il codice non è un clone Git.';
        return $info;
    }
    if (!gitPullBinaryAvailable()) {
        $info['block_reason'] = 'git non è installato in questo ambiente. Nel container Docker va incluso git (e openssh-client per origin SSH).';
        return $info;
    }

    $ssh = gitPullResolveSshKey($repo, $owner);
    $info['ssh_key'] = $ssh['key'];
    $info['ssh_source'] = $ssh['source'];
    $info['hints'] = $ssh['hints'];

    $rev = gitPullRun($repo, ['rev-parse', '--abbrev-ref', 'HEAD'], 15, false);
    $info['steps'][] = ['label' => 'branch', 'result' => $rev];
    $branch = trim($rev['stdout']);
    if (!$rev['ok'] || $branch === '') {
        $detail = trim((string) ($rev['combined'] ?? ''));
        $info['block_reason'] = 'impossibile determinare il branch corrente.'
            . ($detail !== '' ? ' ' . $detail : '');
        $info['hints'] = array_merge($info['hints'], $rev['hints']);
        return $info;
    }
    if ($branch === 'HEAD') {
        $info['detached'] = true;
        $info['branch'] = 'HEAD (detached)';
        $info['block_reason'] = 'HEAD detached — impossibile fare pull --ff-only in sicurezza.';
        return $info;
    }
    if (!preg_match('/^[A-Za-z0-9._\/-]+$/', $branch)) {
        $info['block_reason'] = 'nome branch non valido.';
        $info['branch'] = $branch;
        return $info;
    }
    $info['branch'] = $branch;

    $head = gitPullRun($repo, ['log', '-1', '--pretty=format:%h %an — %s (%ci)'], 15, false);
    $info['steps'][] = ['label' => 'log', 'result' => $head];
    $info['head'] = $head['ok'] ? $head['stdout'] : '';

    $origin = gitPullRun($repo, ['remote', 'get-url', 'origin'], 15, false);
    $info['steps'][] = ['label' => 'origin', 'result' => $origin];
    $info['origin_url'] = $origin['ok'] ? gitPullSanitizeOutput($origin['stdout']) : '';

    $st = gitPullRun($repo, ['status', '-sb'], 15, false);
    $info['steps'][] = ['label' => 'status', 'result' => $st];
    $info['status_sb'] = $st['ok'] ? $st['stdout'] : $st['combined'];

    // Parse ahead/behind from status -sb first line: ## main...origin/main [ahead 1, behind 2]
    if (preg_match('/\[([^\]]+)\]/', $info['status_sb'], $m)) {
        $info['ahead'] = preg_match('/ahead (\d+)/', $m[1], $a) ? (int) $a[1] : 0;
        $info['behind'] = preg_match('/behind (\d+)/', $m[1], $b) ? (int) $b[1] : 0;
    } elseif (str_contains($info['status_sb'], '...')) {
        $info['ahead'] = 0;
        $info['behind'] = 0;
    }

    $up = gitPullRun($repo, ['rev-parse', '--abbrev-ref', '--symbolic-full-name', '@{u}'], 15, false);
    if ($up['ok']) {
        $info['upstream'] = trim($up['stdout']);
    }

    $info['can_pull'] = true;
    return $info;
}

/**
 * fetch + pull --ff-only sul branch corrente.
 *
 * @return array{ok:bool,output:string,steps:list<array>,hints:list<string>,branch:string,summary:string}
 */
function gitPullExecute(): array
{
    $status = gitPullCollectStatus();
    $repo = (string) $status['repo'];
    $branch = (string) $status['branch'];
    $hints = $status['hints'];
    $steps = [];

    $pre = gitPullRun($repo, ['status', '-sb'], 15, false);
    $steps[] = ['title' => 'git status -sb (prima)', 'result' => $pre];

    if (!$status['can_pull']) {
        return [
            'ok' => false,
            'output' => formatGitPullSteps($steps) . "\n\nBlocco: " . ($status['block_reason'] ?: 'pull non consentito'),
            'steps' => $steps,
            'hints' => $hints,
            'branch' => $branch,
            'summary' => 'bloccato',
        ];
    }

    $fetch = gitPullRun($repo, ['fetch', 'origin'], 120, true);
    $steps[] = ['title' => 'git fetch origin', 'result' => $fetch];
    $hints = array_merge($hints, $fetch['hints']);
    if (!$fetch['ok']) {
        return [
            'ok' => false,
            'output' => formatGitPullSteps($steps),
            'steps' => $steps,
            'hints' => array_values(array_unique($hints)),
            'branch' => $branch,
            'summary' => 'fetch fallito (exit ' . $fetch['code'] . ')',
        ];
    }

    $pull = gitPullRun($repo, ['pull', '--ff-only', 'origin', $branch], 120, true);
    $steps[] = ['title' => 'git pull --ff-only origin ' . $branch, 'result' => $pull];
    $hints = array_merge($hints, $pull['hints']);
    if (!$pull['ok']) {
        return [
            'ok' => false,
            'output' => formatGitPullSteps($steps),
            'steps' => $steps,
            'hints' => array_values(array_unique($hints)),
            'branch' => $branch,
            'summary' => 'pull fallito (exit ' . $pull['code'] . ')',
        ];
    }

    $post = gitPullRun($repo, ['status', '-sb'], 15, false);
    $steps[] = ['title' => 'git status -sb (dopo)', 'result' => $post];

    $summary = trim($pull['stdout'] !== '' ? $pull['stdout'] : 'Already up to date.');
    if (function_exists('mb_substr')) {
        $summary = mb_substr($summary, 0, 200);
    } else {
        $summary = substr($summary, 0, 200);
    }
    return [
        'ok' => true,
        'output' => formatGitPullSteps($steps),
        'steps' => $steps,
        'hints' => array_values(array_unique($hints)),
        'branch' => $branch,
        'summary' => $summary,
    ];
}

/**
 * @param list<array{title:string,result:array}> $steps
 */
function formatGitPullSteps(array $steps): string
{
    $blocks = [];
    foreach ($steps as $step) {
        $r = $step['result'];
        $line = '### ' . $step['title'] . "\n$ " . ($r['cmd_display'] ?? '') . "\n";
        $body = (string) ($r['combined'] ?? '');
        if ($body === '') {
            $body = '(nessun output)';
        }
        $line .= $body . "\n[exit " . (int) ($r['code'] ?? -1) . ']';
        $blocks[] = $line;
    }
    return implode("\n\n", $blocks);
}
