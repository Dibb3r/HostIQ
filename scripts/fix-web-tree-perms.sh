#!/usr/bin/env bash
# Una tantum, come prasco: le cartelle diventano scrivibili dal gruppo www-data,
# i file restano 644 così Apache continua a servirli.
# Non usare chmod -R 2775: quel comando aveva reso il sito Forbidden.
#
#   cd /var/www/html/Accoglienza && bash scripts/fix-web-tree-perms.sh
#   git checkout -- .
#   git pull --ff-only origin main
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WEB_GROUP="${1:-www-data}"

sudo chgrp -R "$WEB_GROUP" "$ROOT"
sudo find "$ROOT" -path "$ROOT/.git" -prune -o -type d -exec chmod 2775 {} +
sudo find "$ROOT" -path "$ROOT/.git" -prune -o -type f ! -name 'config.local.php' -exec chmod 644 {} +
if [[ -f "$ROOT/config.local.php" ]]; then
  sudo chmod 640 "$ROOT/config.local.php"
fi
if [[ -d "$ROOT/uploads" ]]; then
  sudo find "$ROOT/uploads" -type d -exec chmod 2775 {} +
  sudo find "$ROOT/uploads" -type f -exec chmod 664 {} +
fi

# Git pull da Apache (www-data): stesso schema di setup-web-git-pull-all.sh
if [[ -d "$ROOT/.git" ]]; then
  sudo chgrp -R "$WEB_GROUP" "$ROOT/.git"
  sudo chmod -R g+rwX "$ROOT/.git"
  sudo find "$ROOT/.git" -type d -exec chmod g+s {} +
fi

echo "OK. Ora, sempre come prasco:"
echo "  cd ${ROOT}"
echo "  git checkout -- ."
echo "  git pull --ff-only origin main"
echo "Oppure da web: Impostazioni → Git pull (serve anche la chiave in /var/www/git-ssh/github)."
