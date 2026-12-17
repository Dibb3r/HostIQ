<?php

declare(strict_types=1);

/** Versione documenti legali corrente (allineata a legalPlaceholders draft_version). */
function hqLegalDocsVersion(): string
{
    if (function_exists('legalPlaceholders')) {
        $p = legalPlaceholders();
        return (string) ($p['draft_version'] ?? '0.2-bozza');
    }
    $common = dirname(__DIR__) . '/legal/_common.php';
    if (is_file($common)) {
        require_once $common;
        if (function_exists('legalPlaceholders')) {
            $p = legalPlaceholders();
            return (string) ($p['draft_version'] ?? '0.2-bozza');
        }
    }
    return '0.2-bozza';
}

/**
 * True se il tenant ha accettato ToS+DPA alla versione corrente.
 *
 * @param array<string,mixed>|null $company
 */
function hqCompanyLegalAccepted(?array $company, ?string $version = null): bool
{
    if (!$company) {
        return true;
    }
    $version = $version ?? hqLegalDocsVersion();
    $tosAt = trim((string) ($company['legal_tos_accepted_at'] ?? ''));
    $dpaAt = trim((string) ($company['legal_dpa_accepted_at'] ?? ''));
    $tosVer = trim((string) ($company['legal_tos_version'] ?? ''));
    $dpaVer = trim((string) ($company['legal_dpa_version'] ?? ''));
    return $tosAt !== '' && $dpaAt !== '' && $tosVer === $version && $dpaVer === $version;
}

function hqLegalAcceptShouldForce(PDO $pdo): bool
{
    $user = accUser();
    if (!$user || !function_exists('accIsCompanyAdmin') || !accIsCompanyAdmin($user)) {
        return false;
    }
    if (function_exists('hqIsImpersonating') && hqIsImpersonating()) {
        return false;
    }
    if (function_exists('accIsPlatform') && accIsPlatform($user)) {
        return false;
    }
    if (function_exists('accIsPartner') && accIsPartner($user)) {
        return false;
    }
    $co = function_exists('accWorkingCompany') ? accWorkingCompany($pdo) : null;
    if (!$co) {
        return false;
    }
    return !hqCompanyLegalAccepted($co);
}

/**
 * @return array{ok:bool,error?:string}
 */
function hqRecordCompanyLegalAcceptance(PDO $pdo, int $companyId, int $userId, string $version): array
{
    if ($companyId <= 0 || $userId <= 0) {
        return ['ok' => false, 'error' => 'Contesto non valido.'];
    }
    $version = trim($version) !== '' ? trim($version) : hqLegalDocsVersion();
    $now = function_exists('accNow') ? accNow() : date('Y-m-d H:i:s');
    try {
        $pdo->prepare(
            'UPDATE companies SET
                legal_tos_accepted_at = ?, legal_tos_accepted_by = ?, legal_tos_version = ?,
                legal_dpa_accepted_at = ?, legal_dpa_accepted_by = ?, legal_dpa_version = ?
             WHERE id = ?'
        )->execute([$now, $userId, $version, $now, $userId, $version, $companyId]);
        if (function_exists('accAudit')) {
            accAudit($pdo, 'legal.accept', 'company', $companyId, [
                'user_id' => $userId,
                'version' => $version,
                'docs' => ['termini', 'dpa'],
            ]);
        }
        return ['ok' => true];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Registrazione accettazione non riuscita.'];
    }
}
