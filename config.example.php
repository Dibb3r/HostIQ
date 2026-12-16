<?php
/**
 * Template senza segreti. Copia in config.local.php oppure usa variabili d'ambiente Docker.
 */
$DB_HOST = getenv('DB_HOST') ?: 'db';
$DB_NAME = getenv('DB_NAME') ?: 'hostiq';
$DB_USER = getenv('DB_USER') ?: 'hostiq';
$DB_PASS = getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: 'hostiq_dev');

$APP_BASE_URL = getenv('APP_BASE_URL') ?: 'http://localhost:8090';
$APP_NAME = getenv('APP_NAME') ?: 'HostIQ';
$APP_TIMEZONE = getenv('APP_TIMEZONE') ?: 'Europe/Rome';
$APP_DEPLOY_MODE = getenv('APP_DEPLOY_MODE') ?: 'cloud'; // cloud | onprem

$PRASCO_SD_DB = ''; // opzionale: ponte sale (soft-fail se assente)
$FORMAZIONE_DB = '';

$MAIL_TEST_MODE = '1';
$MAIL_TEST_ADMIN_EMAIL = '';
$MAILGUN_API_KEY = '';
$MAILGUN_DOMAIN = '';
$MAIL_FROM = 'HostIQ <noreply@localhost>';

$APP_CONFIG = [
    'DB_HOST' => $DB_HOST,
    'DB_NAME' => $DB_NAME,
    'DB_USER' => $DB_USER,
    'DB_PASS' => $DB_PASS,
    'APP_BASE_URL' => $APP_BASE_URL,
    'APP_NAME' => $APP_NAME,
    'APP_TIMEZONE' => $APP_TIMEZONE,
    'APP_DEPLOY_MODE' => $APP_DEPLOY_MODE,
    'PRASCO_SD_DB' => $PRASCO_SD_DB,
    'FORMAZIONE_DB' => $FORMAZIONE_DB,
    'MAIL_TEST_MODE' => $MAIL_TEST_MODE,
    'MAIL_TEST_ADMIN_EMAIL' => $MAIL_TEST_ADMIN_EMAIL,
    'MAILGUN_API_KEY' => $MAILGUN_API_KEY,
    'MAILGUN_DOMAIN' => $MAILGUN_DOMAIN,
    'MAIL_FROM' => $MAIL_FROM,
    // Deprecato: usare Antenne Edge (token per-sede). Lasciare vuoto.
    'EMERGENCY_RFID_TOKEN' => '',
    'PRESENZE_API_URL' => '',
    'PRESENZE_API_TOKEN' => '',
    'PRESENZE_API_USER' => '',
    'PRESENZE_API_PASS' => '',
    'PRESENZE_JSON_PATH' => '',
    // Posta aziendale (Microsoft / Google / SMTP): Admin → Autenticazione aziendale (DB settings), non qui.
    'O365_TENANT_ID' => '',
    'O365_CLIENT_ID' => '',
    'O365_CLIENT_SECRET' => '',
];
