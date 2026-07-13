#!/usr/bin/env bash
set -euo pipefail

# Lightweight production update for the two-directory layout:
#
#   REPO_DIR  = git checkout you pull into  (source)
#   APP_DIR   = live app dir (/var/www/sshship)  (destination)
#
# Syncs code with rsync (preserves .env + storage), then builds and restarts.
# Does NOT ask for domain. Does NOT rotate secrets. Does NOT wipe DB.
#
# Usage (run from the git checkout, or pass paths explicitly):
#   sudo bash deploy/update-production.sh
#   sudo bash deploy/update-production.sh --repo-dir /root/sshship-repo --app-dir /var/www/sshship
#   sudo bash deploy/update-production.sh --no-pull
#   sudo bash deploy/update-production.sh --branch main

REPO_DIR=""
APP_DIR="/var/www/sshship"
BRANCH="main"
DO_PULL="true"
PHP_FPM_SERVICE=""
DEPLOY_CONF_FILE="/etc/sshship/deploy.conf"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --repo-dir) REPO_DIR="$2"; shift 2;;
    --app-dir) APP_DIR="$2"; shift 2;;
    --branch) BRANCH="$2"; shift 2;;
    --no-pull) DO_PULL="false"; shift 1;;
    --php-fpm) PHP_FPM_SERVICE="$2"; shift 2;;
    -h|--help)
      sed -n '2,20p' "$0"
      exit 0
      ;;
    *) echo "Unknown arg: $1" >&2; exit 2;;
  esac
done

# Defaults: this script lives in <repo>/deploy/ → repo root is the pull dir.
if [[ -z "$REPO_DIR" ]]; then
  SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
  REPO_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
fi

# Optional: allow /etc/sshship/deploy.conf to override app-dir if set later.
# (We do not require domain here — that's only for the full installer.)
if [[ -f "$DEPLOY_CONF_FILE" ]]; then
  # shellcheck disable=SC1090
  source "$DEPLOY_CONF_FILE" || true
  if [[ -n "${SSHSHIP_APP_DIR:-}" ]]; then
    APP_DIR="$SSHSHIP_APP_DIR"
  fi
fi

if [[ ! -d "$REPO_DIR/control-plane" || ! -d "$REPO_DIR/executor" ]]; then
  echo "Repo checkout looks wrong: $REPO_DIR (expected control-plane/ + executor/)" >&2
  exit 1
fi

CP_DIR="$APP_DIR/control-plane"
EX_DIR="$APP_DIR/executor"

echo "==> Update"
echo "    repo (pull/source): $REPO_DIR"
echo "    app  (live/dest):   $APP_DIR"

if [[ "$DO_PULL" == "true" ]]; then
  if [[ -d "$REPO_DIR/.git" ]]; then
    echo "==> git pull in $REPO_DIR (origin/$BRANCH)"
    git -C "$REPO_DIR" fetch origin
    git -C "$REPO_DIR" pull --ff-only origin "$BRANCH"
  else
    echo "==> No .git in $REPO_DIR — skipping pull"
  fi
fi

echo "==> rsync $REPO_DIR/ → $APP_DIR/ (keeping .env + storage)"
mkdir -p "$APP_DIR"
rsync -a --delete \
  --exclude '.git/***' \
  --exclude 'control-plane/.env' \
  --exclude 'control-plane/vendor/***' \
  --exclude 'control-plane/node_modules/***' \
  --exclude 'control-plane/storage/***' \
  --exclude 'control-plane/bootstrap/cache/***' \
  --exclude 'executor/sshship-executor' \
  --exclude 'executor/stackpilot-executor' \
  --exclude 'executor/executor' \
  --exclude 'private/***' \
  "$REPO_DIR/" "$APP_DIR/"

if [[ ! -f "$CP_DIR/.env" ]]; then
  echo "Missing $CP_DIR/.env after sync — refusing to continue." >&2
  exit 1
fi

install -d -o www-data -g www-data \
  "$CP_DIR/bootstrap/cache" \
  "$CP_DIR/storage" \
  "$CP_DIR/storage/app" \
  "$CP_DIR/storage/framework" \
  "$CP_DIR/storage/framework/cache" \
  "$CP_DIR/storage/framework/sessions" \
  "$CP_DIR/storage/framework/views" \
  "$CP_DIR/storage/logs" 2>/dev/null || install -d \
  "$CP_DIR/bootstrap/cache" \
  "$CP_DIR/storage" \
  "$CP_DIR/storage/app" \
  "$CP_DIR/storage/framework" \
  "$CP_DIR/storage/framework/cache" \
  "$CP_DIR/storage/framework/sessions" \
  "$CP_DIR/storage/framework/views" \
  "$CP_DIR/storage/logs"

chown -R www-data:www-data "$APP_DIR" 2>/dev/null || true

if [[ -z "$PHP_FPM_SERVICE" ]]; then
  if systemctl list-unit-files 'php*-fpm.service' >/dev/null 2>&1; then
    PHP_FPM_SERVICE="$(systemctl list-unit-files 'php*-fpm.service' --no-legend 2>/dev/null | awk '{print $1}' | grep -E '^php[0-9]+\.[0-9]+-fpm\.service$' | head -n1 || true)"
  fi
  if [[ -z "$PHP_FPM_SERVICE" ]]; then
    PHP_FPM_SERVICE="php-fpm"
  fi
fi

echo "==> Composer + frontend (in $CP_DIR)"
cd "$CP_DIR"
composer install --no-dev -o
if [[ -f package-lock.json ]]; then
  npm ci
else
  npm install
fi
npm run build

echo "==> Migrate + clear caches"
php artisan migrate --force
php artisan optimize:clear || true

echo "==> Build executor"
cd "$EX_DIR"
if [[ -x /usr/local/go/bin/go ]]; then
  GO_BIN=/usr/local/go/bin/go
elif command -v go >/dev/null 2>&1; then
  GO_BIN="$(command -v go)"
else
  echo "Go toolchain not found" >&2
  exit 1
fi
"$GO_BIN" build -buildvcs=false -o "$EX_DIR/sshship-executor" ./cmd/executor
chown www-data:www-data "$EX_DIR/sshship-executor" 2>/dev/null || true

echo "==> Restart services"
systemctl restart sshship-queue sshship-scheduler sshship-executor 2>/dev/null \
  || systemctl restart stackpilot-queue stackpilot-scheduler stackpilot-executor 2>/dev/null \
  || true
systemctl reload "$PHP_FPM_SERVICE" 2>/dev/null || systemctl restart "$PHP_FPM_SERVICE" 2>/dev/null || true

echo
echo "Done."
echo "- Pulled/synced from: $REPO_DIR"
echo "- Live app:           $APP_DIR"
echo "- .env / DB / storage were preserved."
echo "- Health: curl -s http://127.0.0.1:9090/health"
