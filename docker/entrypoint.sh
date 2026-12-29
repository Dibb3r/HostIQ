#!/usr/bin/env bash
# Runtime: assicura uploads scrivibili (volume named sovrascrive la cartella in image).
set -euo pipefail

UPLOAD_ROOT=/var/www/html/uploads
mkdir -p "$UPLOAD_ROOT/brand" "$UPLOAD_ROOT/kiosk" "$UPLOAD_ROOT/cache" "$UPLOAD_ROOT/quotes"

ensure_tracked_upload() {
  local dir="$1"
  local comment="$2"
  mkdir -p "$dir"
  if [[ ! -f "$dir/.gitkeep" ]]; then
    : > "$dir/.gitkeep"
  fi
  if [[ ! -f "$dir/.htaccess" ]] || grep -qx 'Require all denied' "$dir/.htaccess"; then
    if [[ -n "$comment" ]]; then
      printf '%s\n' "$comment" 'Require all denied' > "$dir/.htaccess"
    else
      printf '%s\n' 'Require all denied' > "$dir/.htaccess"
    fi
  fi
}

ensure_tracked_upload "$UPLOAD_ROOT/brand" '# Deny direct web access to uploaded brand files (served via PHP if needed).'
ensure_tracked_upload "$UPLOAD_ROOT/kiosk" ''
ensure_tracked_upload "$UPLOAD_ROOT/cache" ''
ensure_tracked_upload "$UPLOAD_ROOT/quotes" '# Deny direct web access to archived quote PDFs (served via quote_pdf.php).'

chown -R www-data:www-data "$UPLOAD_ROOT" || true
chmod -R u+rwX,g+rwX "$UPLOAD_ROOT" || true

exec apache2-foreground
