#!/usr/bin/env bash
# Runtime: assicura uploads scrivibili (volume named sovrascrive la cartella in image).
set -euo pipefail

UPLOAD_ROOT=/var/www/html/uploads
mkdir -p "$UPLOAD_ROOT/brand" "$UPLOAD_ROOT/kiosk" "$UPLOAD_ROOT/cache" "$UPLOAD_ROOT/quotes"

deny_htaccess() {
  local dir="$1"
  if [[ ! -f "$dir/.htaccess" ]]; then
    printf '%s\n' 'Require all denied' > "$dir/.htaccess"
  fi
}

deny_htaccess "$UPLOAD_ROOT/brand"
deny_htaccess "$UPLOAD_ROOT/kiosk"
deny_htaccess "$UPLOAD_ROOT/cache"
deny_htaccess "$UPLOAD_ROOT/quotes"

chown -R www-data:www-data "$UPLOAD_ROOT" || true
chmod -R u+rwX,g+rwX "$UPLOAD_ROOT" || true

exec apache2-foreground
