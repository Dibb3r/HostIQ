#!/usr/bin/env bash
# Aggiornamento HostIQ in produzione (come prasco).
# Symlink tipico: ln -sf /var/www/html/HostIQ/scripts/update-HostIQ.sh ~/bin/update-HostIQ.sh
set -euo pipefail
ROOT="/var/www/html/HostIQ"
cd "$ROOT"
git fetch origin
git pull --ff-only origin main
echo "OK HostIQ aggiornata."
git -C "$ROOT" log -1 --oneline
