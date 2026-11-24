#!/usr/bin/env bash
set -euo pipefail

# Production update for the two-directory layout (routine deploys):
#
#   REPO_DIR  = git checkout (source) — pulled once, then rsynced
#   APP_DIR   = live app dir (/var/www/sshship) (destination) — NOT a git checkout;
#               never git-pulled; updated only via rsync from REPO_DIR
#
# Syncs code with rsync (preserves .env + storage), builds Laravel + executor,
# optionally builds Observatory, migrates, and restarts services.
# Does NOT ask for domain. Does NOT rotate secrets. Does NOT wipe DB.
#
# Usage (run from the git checkout, or pass paths explicitly):
#   sudo bash deploy/update-production.sh
#   sudo bash deploy/update-production.sh --repo-dir /root/sshship-repo --app-dir /var/www/sshship
#   sudo bash deploy/update-production.sh --no-pull   # if you already pulled REPO_DIR
#   sudo bash deploy/update-production.sh --branch main
#
# Observatory (opt-in; also honored from /etc/sshship/deploy.conf):
#   sudo bash deploy/update-production.sh --with-observatory
#   sudo bash deploy/update-production.sh --skip-observatory
#
# Hosted defaults: sshship.cloud / observatory.sshship.cloud
# Self-hosted: DOMAIN comes from APP_URL or SSHSHIP_DOMAIN in deploy.conf.

REPO_DIR=""
APP_DIR_CLI=""
APP_DIR="/var/www/sshship"
BRANCH="main"
DO_PULL="true"
PHP_FPM_SERVICE=""
DEPLOY_CONF_FILE="/etc/sshship/deploy.conf"
WITH_OBSERVATORY=""
OBSERVATORY_FROM_CLI="false"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --repo-dir) REPO_DIR="$2"; shift 2;;
    --app-dir) APP_DIR_CLI="$2"; shift 2;;
    --branch) BRANCH="$2"; shift 2;;
    --no-pull) DO_PULL="false"; shift 1;;
    --php-fpm) PHP_FPM_SERVICE="$2"; shift 2;;
    --with-observatory) WITH_OBSERVATORY="true"; OBSERVATORY_FROM_CLI="true"; shift 1;;
    --skip-observatory) WITH_OBSERVATORY="false"; OBSERVATORY_FROM_CLI="true"; shift 1;;
    -h|--help)
      sed -n '2,25p' "$0"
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

# Load persisted settings (domain, observatory flag, app dir).
if [[ -f "$DEPLOY_CONF_FILE" ]]; then
  # shellcheck disable=SC1090
  source "$DEPLOY_CONF_FILE" || true
fi

# CLI --app-dir wins over deploy.conf; else conf; else default.
if [[ -n "$APP_DIR_CLI" ]]; then
  APP_DIR="$APP_DIR_CLI"
elif [[ -n "${SSHSHIP_APP_DIR:-}" ]]; then
  APP_DIR="$SSHSHIP_APP_DIR"
fi

# Opt-in Observatory: CLI flag wins; otherwise honor persisted deploy.conf.
if [[ -z "$WITH_OBSERVATORY" ]]; then
  WITH_OBSERVATORY="${SSHSHIP_WITH_OBSERVATORY:-false}"
fi

if [[ ! -d "$REPO_DIR/control-plane" || ! -d "$REPO_DIR/executor" ]]; then
  echo "Repo checkout looks wrong: $REPO_DIR (expected control-plane/ + executor/)" >&2
  exit 1
fi

CP_DIR="$APP_DIR/control-plane"
EX_DIR="$APP_DIR/executor"

persist_observatory_flag() {
  local value="$1"
  install -d "$(dirname "$DEPLOY_CONF_FILE")" 2>/dev/null || true
  if [[ -f "$DEPLOY_CONF_FILE" ]]; then
    if grep -qE '^SSHSHIP_WITH_OBSERVATORY=' "$DEPLOY_CONF_FILE" 2>/dev/null; then
      sed -i "s/^SSHSHIP_WITH_OBSERVATORY=.*/SSHSHIP_WITH_OBSERVATORY=${value}/" "$DEPLOY_CONF_FILE"
    else
      echo "SSHSHIP_WITH_OBSERVATORY=${value}" >> "$DEPLOY_CONF_FILE"
    fi
  else
    cat > "$DEPLOY_CONF_FILE" <<EOF
SSHSHIP_WITH_OBSERVATORY=${value}
SSHSHIP_APP_DIR=${APP_DIR}
EOF
    chmod 600 "$DEPLOY_CONF_FILE" 2>/dev/null || true
  fi
  if ! grep -qE '^SSHSHIP_APP_DIR=' "$DEPLOY_CONF_FILE" 2>/dev/null; then
    echo "SSHSHIP_APP_DIR=${APP_DIR}" >> "$DEPLOY_CONF_FILE"
  fi
}

resolve_domain() {
  local domain="${SSHSHIP_DOMAIN:-}"
  if [[ -z "$domain" && -f "$CP_DIR/.env" ]]; then
    domain="$(grep -E '^APP_URL=' "$CP_DIR/.env" | head -n 1 | cut -d= -f2- | tr -d '\"' | sed -E 's#^https?://##; s#/.*$##' || true)"
  fi
  if [[ -z "$domain" ]]; then
    domain="sshship.cloud"
  fi
  printf '%s' "$domain"
}

echo "==> Update (production)"
echo "    repo (pull/source): $REPO_DIR"
echo "    app  (live/dest):   $APP_DIR"
echo "    observatory:        $WITH_OBSERVATORY"

# Single pull of REPO_DIR only. APP_DIR is updated by rsync below (not git).
# Use --no-pull if you already pulled this checkout yourself.
if [[ "$DO_PULL" == "true" ]]; then
  if [[ -d "$REPO_DIR/.git" ]]; then
    echo "==> git pull in $REPO_DIR (origin/$BRANCH)"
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
  --exclude 'observatory/node_modules/***' \
  --exclude 'observatory/dist/***' \
  --exclude 'observatory/.env' \
  --exclude 'observatory/.env.production' \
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
# Rebuild config/route/view/event caches (clearing alone left production uncached on every request).
php artisan optimize || { echo "WARN: cache build failed; running uncached" >&2; php artisan optimize:clear || true; }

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

echo "==> Publish ship CLI"
if [[ -f "$APP_DIR/cli/release.sh" ]]; then
  PATH="$(dirname "$GO_BIN"):$PATH" SHIP_DIST="$CP_DIR/public/cli" sh "$APP_DIR/cli/release.sh"
  chown -R www-data:www-data "$CP_DIR/public/cli" 2>/dev/null || true
fi

DOMAIN="$(resolve_domain)"
API_BASE_URL="https://${DOMAIN}"

BUILD_OBS="${APP_DIR}/deploy/scripts/build-observatory.sh"
if [[ ! -f "$BUILD_OBS" ]]; then
  BUILD_OBS="${REPO_DIR}/deploy/scripts/build-observatory.sh"
fi

if [[ "$WITH_OBSERVATORY" == "true" ]]; then
  if [[ ! -f "$BUILD_OBS" ]]; then
    echo "Observatory enabled but missing $BUILD_OBS" >&2
    exit 1
  fi
  echo "==> Observatory: building (domain=${DOMAIN}, API=${API_BASE_URL})"
  bash "$BUILD_OBS" \
    --app-dir "$APP_DIR" \
    --api-base-url "$API_BASE_URL" \
    --dashboard-url "$API_BASE_URL" \
    --domain "$DOMAIN" \
    --write-cors \
    --strict
  persist_observatory_flag "true"
  # Reload Laravel config after CORS / OBSERVATORY_URL upserts.
  cd "$CP_DIR"
  php artisan config:clear || true
else
  echo "==> Observatory: skipped (pass --with-observatory, or set SSHSHIP_WITH_OBSERVATORY=true in ${DEPLOY_CONF_FILE})"
  if [[ "$OBSERVATORY_FROM_CLI" == "true" ]]; then
    persist_observatory_flag "false"
  fi
fi

echo "==> Restart services"
systemctl restart sshship-queue sshship-scheduler sshship-executor 2>/dev/null \
  || systemctl restart stackpilot-queue stackpilot-scheduler stackpilot-executor 2>/dev/null \
  || true
bash "$REPO_DIR/deploy/scripts/tune-web.sh" "$PHP_FPM_SERVICE" || echo "WARN: performance tuning skipped" >&2
systemctl reload "$PHP_FPM_SERVICE" 2>/dev/null || systemctl restart "$PHP_FPM_SERVICE" 2>/dev/null || true

echo
echo "Done."
echo "- Pulled/synced from: $REPO_DIR"
echo "- Live app:           $APP_DIR"
echo "- Domain (derived):   $DOMAIN"
echo "- .env / DB / storage were preserved."
if [[ "$WITH_OBSERVATORY" == "true" ]]; then
  echo "- Observatory dist:   $APP_DIR/observatory/dist"
  echo "- Observatory URL:    https://observatory.${DOMAIN}"
  echo "- Tip: enable nginx — copy deploy/nginx/observatory.conf.example"
  echo "       → /etc/nginx/sites-available/observatory.conf (server_name observatory.${DOMAIN})"
  echo "       then: certbot --nginx -d observatory.${DOMAIN} && nginx -t && systemctl reload nginx"
else
  echo "- Observatory:        off (opt-in: --with-observatory)"
fi
echo "- Health: curl -s http://127.0.0.1:9090/health"
