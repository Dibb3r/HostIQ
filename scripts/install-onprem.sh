#!/usr/bin/env bash
# HostIQ — installazione automatica on-prem su Ubuntu
# Esegui dalla root del repo (o lascia che lo script cloni):
#   sudo bash scripts/install-onprem.sh --url https://hostiq.cliente.local --company "Acme SpA"
#
# Opzioni:
#   --url URL              APP_BASE_URL definitivo (obbligatorio in --yes)
#   --company NOME         Ragione sociale tenant (obbligatorio in --yes)
#   --slug SLUG            Slug tenant (default da nome)
#   --dir PATH             Directory installazione (default: cwd se è un repo HostIQ, altrimenti /opt/hostiq)
#   --repo URL             Clone git se --dir è vuoto (default: origin del pacchetto / GitHub Dibb3r/HostIQ)
#   --admin-user U         Utente platform (default: admin)
#   --admin-password P     Password platform (generata se omessa)
#   --ca-user U            Utente company_admin (default: azienda.admin)
#   --ca-password P        Password company_admin (generata se omessa)
#   --ca-name NOME         Nome company_admin
#   --branch NOME          Prima sede (default: Sede principale)
#   --http-port N          Porta host HTTP (default: 8090)
#   --yes                  Non interattivo (fallisce se mancano --url/--company)
#   --skip-docker          Non installare Docker (deve essere già presente)
#   --force-env            Riscrivi .env anche se esiste
#   --no-tenant            Solo stack + install.php (niente bootstrap company)
#
# Usa sempre docker-compose.onprem.yml (immagine sealed, no bind-mount source).
#
set -euo pipefail

log()  { printf '\n==> %s\n' "$*"; }
die()  { printf 'ERRORE: %s\n' "$*" >&2; exit 1; }
need() { command -v "$1" >/dev/null 2>&1 || die "Comando richiesto: $1"; }

gen_pass() {
  # ~20 char URL-safe
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -base64 18 | tr -d '\n/+=' | head -c 20
  else
    head -c 32 /dev/urandom | base64 | tr -d '\n/+=' | head -c 20
  fi
}

prompt() {
  local var="$1" msg="$2" def="${3-}"
  local cur="${!var-}"
  if [[ -n "$cur" ]]; then
    return 0
  fi
  if [[ "$YES" -eq 1 ]]; then
    [[ -n "$def" ]] && printf -v "$var" '%s' "$def" && return 0
    die "Manca $var ($msg). Usa --yes con i flag obbligatori."
  fi
  if [[ -n "$def" ]]; then
    read -r -p "$msg [$def]: " cur || true
    cur="${cur:-$def}"
  else
    read -r -p "$msg: " cur || true
  fi
  [[ -n "$cur" ]] || die "Valore obbligatorio: $msg"
  printf -v "$var" '%s' "$cur"
}

APP_URL=""
COMPANY=""
SLUG=""
INSTALL_DIR=""
REPO_URL="${HOSTIQ_REPO_URL:-https://github.com/Dibb3r/HostIQ.git}"
ADMIN_USER="admin"
ADMIN_PASS=""
CA_USER="azienda.admin"
CA_PASS=""
CA_NAME="Amministratore aziendale"
BRANCH_NAME="Sede principale"
HTTP_PORT="8090"
YES=0
SKIP_DOCKER=0
FORCE_ENV=0
NO_TENANT=0

while [[ $# -gt 0 ]]; do
  case "$1" in
    --url) APP_URL="${2-}"; shift 2 ;;
    --company) COMPANY="${2-}"; shift 2 ;;
    --slug) SLUG="${2-}"; shift 2 ;;
    --dir) INSTALL_DIR="${2-}"; shift 2 ;;
    --repo) REPO_URL="${2-}"; shift 2 ;;
    --admin-user) ADMIN_USER="${2-}"; shift 2 ;;
    --admin-password) ADMIN_PASS="${2-}"; shift 2 ;;
    --ca-user) CA_USER="${2-}"; shift 2 ;;
    --ca-password) CA_PASS="${2-}"; shift 2 ;;
    --ca-name) CA_NAME="${2-}"; shift 2 ;;
    --branch) BRANCH_NAME="${2-}"; shift 2 ;;
    --http-port) HTTP_PORT="${2-}"; shift 2 ;;
    --yes|-y) YES=1; shift ;;
    --skip-docker) SKIP_DOCKER=1; shift ;;
    --force-env) FORCE_ENV=1; shift ;;
    --no-tenant) NO_TENANT=1; shift ;;
    -h|--help)
      sed -n '2,28p' "$0"
      exit 0
      ;;
    *) die "Flag sconosciuto: $1 (usa --help)" ;;
  esac
done

if [[ "$(id -u)" -ne 0 ]]; then
  die "Esegui come root: sudo bash scripts/install-onprem.sh ..."
fi

if [[ -r /etc/os-release ]]; then
  # shellcheck disable=SC1091
  . /etc/os-release
  case "${ID:-}:${VERSION_ID:-}" in
    ubuntu:*|debian:*) ;;
    *)
      log "OS=${ID:-unknown} — script pensato per Ubuntu; proseguo comunque."
      ;;
  esac
fi

prompt APP_URL "APP_BASE_URL (es. https://hostiq.cliente.local)"
if [[ "$NO_TENANT" -eq 0 ]]; then
  prompt COMPANY "Nome azienda / tenant"
  [[ -n "$COMPANY" ]] || die "Serve --company (oppure --no-tenant)"
fi
APP_URL="${APP_URL%/}"
[[ "$APP_URL" =~ ^https?:// ]] || die "APP_BASE_URL deve iniziare con http:// o https://"

[[ -n "$ADMIN_PASS" ]] || ADMIN_PASS="$(gen_pass)"
[[ -n "$CA_PASS" ]] || CA_PASS="$(gen_pass)"
DB_PASS="$(gen_pass)"
DB_ROOT_PASS="$(gen_pass)"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_FROM_SCRIPT="$(cd "$SCRIPT_DIR/.." && pwd)"

resolve_root() {
  if [[ -n "$INSTALL_DIR" ]]; then
    mkdir -p "$INSTALL_DIR"
    cd "$INSTALL_DIR"
    if [[ ! -f docker-compose.onprem.yml ]]; then
      need git
      log "Clone $REPO_URL → $INSTALL_DIR"
      if [[ -z "$(ls -A "$INSTALL_DIR" 2>/dev/null || true)" ]]; then
        git clone --depth 1 "$REPO_URL" "$INSTALL_DIR"
      else
        die "Directory $INSTALL_DIR non vuota e senza docker-compose.onprem.yml"
      fi
    fi
    ROOT="$(cd "$INSTALL_DIR" && pwd)"
    return
  fi
  if [[ -f "$REPO_FROM_SCRIPT/docker-compose.onprem.yml" ]]; then
    ROOT="$REPO_FROM_SCRIPT"
    return
  fi
  if [[ -f ./docker-compose.onprem.yml ]]; then
    ROOT="$(pwd)"
    return
  fi
  INSTALL_DIR="/opt/hostiq"
  mkdir -p "$INSTALL_DIR"
  need git
  log "Clone $REPO_URL → $INSTALL_DIR"
  git clone --depth 1 "$REPO_URL" "$INSTALL_DIR"
  ROOT="$INSTALL_DIR"
}

resolve_root
cd "$ROOT"
[[ -f docker-compose.onprem.yml ]] || die "docker-compose.onprem.yml non trovato in $ROOT"
[[ -f Dockerfile ]] || die "Dockerfile non trovato in $ROOT"
# Immagine sealed: codice in image, niente bind-mount del source
COMPOSE=(docker compose -f docker-compose.onprem.yml)
log "Root HostIQ: $ROOT (compose sealed: docker-compose.onprem.yml)"

install_docker() {
  if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
    log "Docker + Compose già presenti: $(docker --version)"
    return
  fi
  [[ "$SKIP_DOCKER" -eq 1 ]] && die "Docker/Compose mancanti e --skip-docker attivo"
  log "Installazione Docker Engine + Compose plugin (repo ufficiale)"
  need curl
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -y
  apt-get install -y ca-certificates curl gnupg
  install -m 0755 -d /etc/apt/keyrings
  if [[ ! -f /etc/apt/keyrings/docker.asc ]]; then
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
  fi
  local codename
  codename="$(. /etc/os-release && echo "${VERSION_CODENAME:-jammy}")"
  local arch
  arch="$(dpkg --print-architecture)"
  echo "deb [arch=${arch} signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu ${codename} stable" \
    > /etc/apt/sources.list.d/docker.list
  apt-get update -y
  apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
  systemctl enable --now docker
  docker compose version >/dev/null || die "Docker Compose plugin non disponibile dopo install"
}

install_docker

if [[ ! -f .env || "$FORCE_ENV" -eq 1 ]]; then
  log "Scrittura .env on-prem (DB solo su 127.0.0.1)"
  cat > .env <<EOF
DB_USER=hostiq
DB_NAME=hostiq
DB_PASSWORD=${DB_PASS}
DB_ROOT_PASSWORD=${DB_ROOT_PASS}

APP_BASE_URL=${APP_URL}
APP_DEPLOY_MODE=onprem

# Porte host (Compose)
APP_PORT_MAPPING=${HTTP_PORT}:80
DB_PORT_MAPPING=127.0.0.1:3310:3306
EOF
  chmod 600 .env
else
  log ".env già presente — non sovrascrivo (usa --force-env per rifarlo)"
  DB_PASS="$(grep -E '^DB_PASSWORD=' .env | head -1 | cut -d= -f2- || true)"
  DB_ROOT_PASS="$(grep -E '^DB_ROOT_PASSWORD=' .env | head -1 | cut -d= -f2- || true)"
fi

log "Avvio stack sealed (docker compose -f docker-compose.onprem.yml up -d --build)"
"${COMPOSE[@]}" up -d --build

log "Attesa healthcheck MariaDB / app"
for i in $(seq 1 60); do
  if "${COMPOSE[@]}" exec -T db healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then
    break
  fi
  if "${COMPOSE[@]}" ps --status running 2>/dev/null | grep -q hostiq_db; then
    if "${COMPOSE[@]}" exec -T db mariadb-admin ping -uroot -p"${DB_ROOT_PASS:-}" --silent >/dev/null 2>&1 \
      || "${COMPOSE[@]}" exec -T db mariadb-admin ping -uroot -p"$(grep -E '^DB_ROOT_PASSWORD=' .env | cut -d= -f2-)" --silent >/dev/null 2>&1; then
      break
    fi
  fi
  sleep 2
  [[ "$i" -eq 60 ]] && die "Timeout attesa database"
done
# Apache pronto
sleep 2

log "install.php (schema + utente platform)"
INSTALL_OUT="$("${COMPOSE[@]}" exec -T app php install.php \
  --user="$ADMIN_USER" \
  --password="$ADMIN_PASS" \
  --name='Platform Core-One' 2>&1 || true)"
printf '%s\n' "$INSTALL_OUT"
if printf '%s' "$INSTALL_OUT" | grep -qi 'Già installato'; then
  log "Nota: install già presente — password platform NON modificata da questo run"
  ADMIN_PASS='(invariata — già installato)'
fi

KIOSK_URL=""
LOGIN_URL="${APP_URL}/login.php"

if [[ "$NO_TENANT" -eq 0 ]]; then
  log "Bootstrap tenant on-prem"
  BOOT_ARGS=(
    --name="$COMPANY"
    --admin-user="$CA_USER"
    --admin-password="$CA_PASS"
    --admin-name="$CA_NAME"
    --branch="$BRANCH_NAME"
  )
  if [[ -n "$SLUG" ]]; then
    BOOT_ARGS+=(--slug="$SLUG")
  fi
  BOOT_OUT="$("${COMPOSE[@]}" exec -T app php tools/bootstrap_onprem_tenant.php "${BOOT_ARGS[@]}" 2>&1)"
  printf '%s\n' "$BOOT_OUT"
  KIOSK_URL="$(printf '%s\n' "$BOOT_OUT" | grep -E '^kiosk_url=' | head -1 | cut -d= -f2- || true)"
  LOGIN_URL="$(printf '%s\n' "$BOOT_OUT" | grep -E '^login_url=' | head -1 | cut -d= -f2- || true)"
  [[ -n "$LOGIN_URL" ]] || LOGIN_URL="${APP_URL}/login.php"
fi

CREDS="$ROOT/hostiq-onprem-credentials.txt"
umask 077
cat > "$CREDS" <<EOF
HostIQ on-prem — credenziali installazione
Data: $(date -Is)
Root: $ROOT
APP_BASE_URL: $APP_URL
APP_DEPLOY_MODE: onprem

Login: ${LOGIN_URL}

Platform (Core-One)
  user: ${ADMIN_USER}
  pass: ${ADMIN_PASS}

Company admin (cliente)
  company: ${COMPANY:-n/a}
  user: ${CA_USER}
  pass: ${CA_PASS}

Database (.env)
  DB_PASSWORD: ${DB_PASS:-vedi .env}
  DB_ROOT_PASSWORD: ${DB_ROOT_PASS:-vedi .env}

Kiosk: ${KIOSK_URL:-vedi console / gates}

Runtime sealed: codice PHP nell'image hostiq-app:onprem (no bind-mount).
Dati persistenti: volumi Docker hostiq_db_data + hostiq_uploads.

Prossimi passi manuali:
  1. Reverse proxy + TLS verso ${HTTP_PORT} (o bind locale)
  2. Logo / colori in Admin → Identità aziendale
  3. Posta (Admin → Autenticazione aziendale) se servono mail
  4. Check-in di prova + URL kiosk
  5. Backup volumi hostiq_db_data + hostiq_uploads
  6. Su SaaS Core-One: crea tenant con deployment_mode=onprem (CRM/billing)
  7. Aggiornamenti: nuovo pacchetto/tag + docker compose -f docker-compose.onprem.yml up -d --build
EOF
chmod 600 "$CREDS"

log "Installazione completata"
echo
echo "  URL:        $LOGIN_URL"
echo "  Platform:   $ADMIN_USER / (vedi file credenziali)"
[[ "$NO_TENANT" -eq 0 ]] && echo "  Company:    $CA_USER / (vedi file credenziali)"
[[ -n "$KIOSK_URL" ]] && echo "  Kiosk:      $KIOSK_URL"
echo "  Credenziali: $CREDS"
echo
echo "  Documentazione: docs/ONPREM.md"
echo
