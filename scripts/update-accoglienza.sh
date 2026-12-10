#!/usr/bin/env bash
# Aggiornamento Accoglienza in produzione (come prasco).
# Symlink tipico: ln -sf /var/www/html/Accoglienza/scripts/update-accoglienza.sh ~/bin/update-accoglienza.sh
set -euo pipefail
ROOT="/var/www/html/Accoglienza"
cd "$ROOT"
git fetch origin
git pull --ff-only origin main
echo "OK Accoglienza aggiornata."
git -C "$ROOT" log -1 --oneline
