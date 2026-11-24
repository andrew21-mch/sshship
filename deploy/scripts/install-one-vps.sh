#!/usr/bin/env bash
set -euo pipefail

# sshship.cloud one-VPS installer (Ubuntu/Debian)
# - nginx + php-fpm
# - postgres + redis (Docker)
# - control-plane (Laravel) + queue worker + scheduler
# - executor (Go) as systemd service
#
# Usage:
#   sudo bash install-one-vps.sh \
#     --domain sshship.cloud \
#     --app-dir /var/www/sshship \
#     --repo-dir /root/sshship-repo \
#     --db-password '...' \
#     [--with-observatory]

DOMAIN=""
APP_DIR="/var/www/sshship"
REPO_DIR=""
DB_PASSWORD=""
GO_VERSION=""
DB_PORT=""
REDIS_PORT=""
PERSIST_ENV_DIR="/etc/sshship"
DOCKER_ENV_FILE="/etc/sshship/docker/.env"
EXECUTOR_ENV_FILE="/etc/sshship/executor.env"
FORCE_DB_PASSWORD="false"
LETSENCRYPT_EMAIL=""
DEPLOY_CONF_FILE="/etc/sshship/deploy.conf"
WITH_OBSERVATORY=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --domain) DOMAIN="$2"; shift 2;;
    --app-dir) APP_DIR="$2"; shift 2;;
    --repo-dir) REPO_DIR="$2"; shift 2;;
    --db-password) DB_PASSWORD="$2"; shift 2;;
    --force-db-password) FORCE_DB_PASSWORD="true"; shift 1;;
    --letsencrypt-email) LETSENCRYPT_EMAIL="$2"; shift 2;;
    --db-port) DB_PORT="$2"; shift 2;;
    --redis-port) REDIS_PORT="$2"; shift 2;;
    --go-version) GO_VERSION="$2"; shift 2;;
    --with-observatory) WITH_OBSERVATORY="true"; shift 1;;
    --skip-observatory) WITH_OBSERVATORY="false"; shift 1;;
    *) echo "Unknown arg: $1" >&2; exit 2;;
  esac
done

install -d "$PERSIST_ENV_DIR"

# Defaults for re-deploys: assume you're running from the repo checkout.
if [[ -z "$REPO_DIR" ]]; then
  REPO_DIR="$(pwd)"
fi

# Load persisted deploy settings if present (for redeploys).
if [[ -f "$DEPLOY_CONF_FILE" ]]; then
  # shellcheck disable=SC1090
  source "$DEPLOY_CONF_FILE"
fi

# Persisted domain/email are used if args omitted.
if [[ -z "$DOMAIN" && -n "${SSHSHIP_DOMAIN:-}" ]]; then
  DOMAIN="$SSHSHIP_DOMAIN"
fi
if [[ -z "$LETSENCRYPT_EMAIL" && -n "${SSHSHIP_LETSENCRYPT_EMAIL:-}" ]]; then
  LETSENCRYPT_EMAIL="$SSHSHIP_LETSENCRYPT_EMAIL"
fi
if [[ -z "$DB_PORT" && -n "${SSHSHIP_DB_PORT:-}" ]]; then
  DB_PORT="$SSHSHIP_DB_PORT"
fi
if [[ -z "$REDIS_PORT" && -n "${SSHSHIP_REDIS_PORT:-}" ]]; then
  REDIS_PORT="$SSHSHIP_REDIS_PORT"
fi
if [[ -z "$WITH_OBSERVATORY" ]]; then
  WITH_OBSERVATORY="${SSHSHIP_WITH_OBSERVATORY:-false}"
fi

# Fallback for older installs: infer domain from existing app/nginx config.
if [[ -z "$DOMAIN" && -f "${APP_DIR}/control-plane/.env" ]]; then
  # Prefer APP_URL's host, e.g. APP_URL=https://sshship.cloud
  DOMAIN="$(grep -E '^APP_URL=' "${APP_DIR}/control-plane/.env" | head -n 1 | cut -d= -f2- | sed -E 's#^https?://##; s#/.*$##' | tr -d '\"' || true)"
fi
if [[ -z "$DOMAIN" && -f /etc/nginx/sites-available/sshship.conf ]]; then
  # server_name sshship.cloud;
  DOMAIN="$(grep -E '^\s*server_name\s+' /etc/nginx/sites-available/sshship.conf | head -n 1 | awk '{print $2}' | tr -d ';' || true)"
fi

if [[ -z "$DOMAIN" ]]; then echo "--domain required (or set SSHSHIP_DOMAIN in $DEPLOY_CONF_FILE)" >&2; exit 2; fi
if [[ -z "$REPO_DIR" ]]; then echo "--repo-dir required (path to this repo on server)" >&2; exit 2; fi

if [[ -z "$DB_PORT" ]]; then DB_PORT="5432"; fi
if [[ -z "$REDIS_PORT" ]]; then REDIS_PORT="6379"; fi

UBUNTU_CODENAME=""
PHP_SERIES=""
PHP_FPM_SERVICE=""
PHP_FPM_SOCK=""

if [[ -z "$GO_VERSION" ]]; then
  # executor/go.mod requires Go 1.22+
  GO_VERSION="1.22.0"
fi

if [[ -f /etc/os-release ]]; then
  # shellcheck disable=SC1091
  source /etc/os-release
  UBUNTU_CODENAME="${VERSION_CODENAME:-}"
fi

case "$UBUNTU_CODENAME" in
  jammy)
    PHP_SERIES="8.2"
    PHP_FPM_SERVICE="php8.2-fpm"
    PHP_FPM_SOCK="/run/php/php8.2-fpm.sock"
    ;;
  noble)
    PHP_SERIES="8.3"
    PHP_FPM_SERVICE="php8.3-fpm"
    PHP_FPM_SOCK="/run/php/php8.3-fpm.sock"
    ;;
  *)
    # Fallback: prefer distro default php-fpm if present
    PHP_SERIES="8.3"
    PHP_FPM_SERVICE="php-fpm"
    PHP_FPM_SOCK="/run/php/php-fpm.sock"
    ;;
esac

install_composer() {
  if command -v composer >/dev/null 2>&1; then
    return 0
  fi
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
}

install_go() {
  if command -v go >/dev/null 2>&1; then
    local have
    have="$(go version | awk '{print $3}' | sed 's/^go//')"
    if [[ "$have" == 1.22.* || "$have" == 1.23.* || "$have" == 1.24.* ]]; then
      return 0
    fi
  fi

  local arch
  arch="$(dpkg --print-architecture)"
  local go_arch
  case "$arch" in
    amd64) go_arch="amd64" ;;
    arm64) go_arch="arm64" ;;
    *) echo "Unsupported arch for Go: $arch" >&2; exit 2 ;;
  esac

  rm -rf /usr/local/go
  curl -fsSL "https://go.dev/dl/go${GO_VERSION}.linux-${go_arch}.tar.gz" -o /tmp/go.tgz
  tar -C /usr/local -xzf /tmp/go.tgz
  rm -f /tmp/go.tgz

  cat >/etc/profile.d/sshship-go.sh <<'EOF'
export PATH="/usr/local/go/bin:$PATH"
EOF
  # shellcheck disable=SC1091
  source /etc/profile.d/sshship-go.sh
}

install_docker() {
  if command -v docker >/dev/null 2>&1; then
    return 0
  fi

  apt-get update -y
  DEBIAN_FRONTEND=noninteractive apt-get install -y ca-certificates curl gnupg

  install -m 0755 -d /etc/apt/keyrings
  rm -f /etc/apt/keyrings/docker.gpg
  curl -fsSL https://download.docker.com/linux/ubuntu/gpg | gpg --dearmor -o /etc/apt/keyrings/docker.gpg
  chmod a+r /etc/apt/keyrings/docker.gpg

  local arch
  arch="$(dpkg --print-architecture)"
  echo \
    "deb [arch=${arch} signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu ${UBUNTU_CODENAME} stable" \
    > /etc/apt/sources.list.d/docker.list

  apt-get update -y
  DEBIAN_FRONTEND=noninteractive apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
  systemctl enable --now docker
}

install_certbot() {
  if command -v certbot >/dev/null 2>&1; then
    return 0
  fi
  apt-get update -y
  DEBIAN_FRONTEND=noninteractive apt-get install -y certbot python3-certbot-nginx
}

echo "==> Installing OS packages"
apt-get update -y
DEBIAN_FRONTEND=noninteractive apt-get install -y \
  nginx \
  git unzip curl ca-certificates rsync \
  software-properties-common \
  nodejs \
  supervisor

if [[ "$UBUNTU_CODENAME" == "jammy" ]]; then
  echo "==> Enabling PHP PPA for Ubuntu 22.04 (jammy)"
  add-apt-repository -y ppa:ondrej/php >/dev/null 2>&1 || true
  apt-get update -y
fi

echo "==> Installing PHP ${PHP_SERIES} packages"
DEBIAN_FRONTEND=noninteractive apt-get install -y \
  "php${PHP_SERIES}-fpm" "php${PHP_SERIES}-cli" "php${PHP_SERIES}-mbstring" "php${PHP_SERIES}-xml" "php${PHP_SERIES}-curl" "php${PHP_SERIES}-zip" "php${PHP_SERIES}-pgsql" "php${PHP_SERIES}-bcmath" "php${PHP_SERIES}-intl" "php${PHP_SERIES}-redis"

echo "==> Installing Composer + Go toolchain"
install_composer
install_go
install_docker

echo "==> Creating directories"
mkdir -p "$APP_DIR"
# Do not delete runtime state on deploy (especially storage/ and .env)
rsync -a --delete \
  --exclude '.git/***' \
  --exclude 'control-plane/.env' \
  --exclude 'control-plane/vendor/***' \
  --exclude 'control-plane/storage/***' \
  --exclude 'control-plane/bootstrap/cache/***' \
  --exclude 'observatory/node_modules/***' \
  --exclude 'observatory/dist/***' \
  --exclude 'observatory/.env' \
  --exclude 'observatory/.env.production' \
  "$REPO_DIR/" "$APP_DIR/"
chown -R www-data:www-data "$APP_DIR"

echo "==> Preparing Laravel writable directories"
install -d -o www-data -g www-data "$APP_DIR/control-plane/bootstrap/cache"
install -d -o www-data -g www-data "$APP_DIR/control-plane/storage"
install -d -o www-data -g www-data "$APP_DIR/control-plane/storage/app"
install -d -o www-data -g www-data "$APP_DIR/control-plane/storage/framework"
install -d -o www-data -g www-data "$APP_DIR/control-plane/storage/framework/cache"
install -d -o www-data -g www-data "$APP_DIR/control-plane/storage/framework/sessions"
install -d -o www-data -g www-data "$APP_DIR/control-plane/storage/framework/views"
install -d -o www-data -g www-data "$APP_DIR/control-plane/storage/logs"
chmod -R ug+rwX "$APP_DIR/control-plane/bootstrap/cache" "$APP_DIR/control-plane/storage"

echo "==> Starting Postgres + Redis (Docker)"
install -d "${PERSIST_ENV_DIR}/docker"

# If this file already exists, keep it so we don't accidentally rotate DB creds
# and lose access to an existing database volume.
if [[ ! -f "$DOCKER_ENV_FILE" ]]; then
  if [[ -z "$DB_PASSWORD" ]]; then
    echo "--db-password required on first deploy (no existing $DOCKER_ENV_FILE)" >&2
    exit 2
  fi
  cat > "$DOCKER_ENV_FILE" <<EOF
POSTGRES_PASSWORD=${DB_PASSWORD}
POSTGRES_PORT=${DB_PORT}
REDIS_PORT=${REDIS_PORT}
EOF
  chmod 600 "$DOCKER_ENV_FILE"
elif [[ "$FORCE_DB_PASSWORD" == "true" ]]; then
  # Update persisted env; if DB already exists we will also update the DB user's password.
  # Avoid sed delimiter issues by rewriting whole file.
  cat > "$DOCKER_ENV_FILE" <<EOF
POSTGRES_PASSWORD=${DB_PASSWORD}
POSTGRES_PORT=${DB_PORT}
REDIS_PORT=${REDIS_PORT}
EOF
  chmod 600 "$DOCKER_ENV_FILE"
fi

# Persist the non-secret deployment settings for future redeploys.
cat > "$DEPLOY_CONF_FILE" <<EOF
SSHSHIP_DOMAIN=${DOMAIN}
SSHSHIP_DB_PORT=${DB_PORT}
SSHSHIP_REDIS_PORT=${REDIS_PORT}
SSHSHIP_LETSENCRYPT_EMAIL=${LETSENCRYPT_EMAIL}
SSHSHIP_WITH_OBSERVATORY=${WITH_OBSERVATORY}
SSHSHIP_APP_DIR=${APP_DIR}
EOF
chmod 600 "$DEPLOY_CONF_FILE"

docker compose -f "$APP_DIR/deploy/docker/compose.db-redis.yml" --env-file "$DOCKER_ENV_FILE" up -d

echo "==> Waiting for Postgres to become ready"
for i in {1..60}; do
  if docker exec sshship-postgres pg_isready -U sshship -d sshship >/dev/null 2>&1; then
    break
  fi
  sleep 2
done
docker exec sshship-postgres pg_isready -U sshship -d sshship >/dev/null 2>&1 || {
  echo "Postgres did not become ready in time" >&2
  docker logs --tail=200 sshship-postgres || true
  exit 1
}

if [[ "$FORCE_DB_PASSWORD" == "true" ]]; then
  echo "==> Forcing DB password in Postgres"
  # If the DB volume already existed, the POSTGRES_PASSWORD env won't retroactively change it.
  # Ensure the app user password matches what we're writing into Laravel .env.
  # This cluster is initialized with POSTGRES_USER=sshship (see compose file),
  # so the default "postgres" role may not exist.
  ESCAPED_DB_PASSWORD="${DB_PASSWORD//\'/\'\'}"
  docker exec sshship-postgres psql -U sshship -d postgres -c "ALTER USER sshship WITH PASSWORD '${ESCAPED_DB_PASSWORD}';" >/dev/null
fi

echo "==> Setting up Laravel .env"
cd "$APP_DIR/control-plane"
if [[ ! -f .env ]]; then
  cp .env.example .env
fi

# Read persisted docker env values (authoritative for DB/Redis connectivity)
POSTGRES_PASSWORD_EFFECTIVE="$(grep -E '^POSTGRES_PASSWORD=' "$DOCKER_ENV_FILE" | head -n 1 | cut -d= -f2- || true)"
POSTGRES_PORT_EFFECTIVE="$(grep -E '^POSTGRES_PORT=' "$DOCKER_ENV_FILE" | head -n 1 | cut -d= -f2- || true)"
REDIS_PORT_EFFECTIVE="$(grep -E '^REDIS_PORT=' "$DOCKER_ENV_FILE" | head -n 1 | cut -d= -f2- || true)"
if [[ -z "$POSTGRES_PASSWORD_EFFECTIVE" ]]; then POSTGRES_PASSWORD_EFFECTIVE="$DB_PASSWORD"; fi
if [[ -z "$POSTGRES_PORT_EFFECTIVE" ]]; then POSTGRES_PORT_EFFECTIVE="$DB_PORT"; fi
if [[ -z "$REDIS_PORT_EFFECTIVE" ]]; then REDIS_PORT_EFFECTIVE="$REDIS_PORT"; fi
EXECUTOR_SECRET_EFFECTIVE="$(grep -E '^EXECUTOR_SHARED_SECRET=' "$EXECUTOR_ENV_FILE" | head -n 1 | cut -d= -f2- || true)"
if [[ -z "$EXECUTOR_SECRET_EFFECTIVE" || "$EXECUTOR_SECRET_EFFECTIVE" == "change-me" ]]; then
  EXECUTOR_SECRET_EFFECTIVE="$(openssl rand -hex 32)"
fi

cat >/tmp/sshship-write-env.php <<'PHP'
<?php
declare(strict_types=1);

$path = getcwd() . '/.env';
$env = file_exists($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];

$set = function (string $k, string $v) use (&$env): void {
    $found = false;
    for ($i = 0; $i < count($env); $i++) {
        if (str_starts_with($env[$i], $k . '=')) {
            $env[$i] = $k . '=' . $v;
            $found = true;
        }
    }
    if (!$found) {
        $env[] = $k . '=' . $v;
    }
};

$get = function (string $k) use (&$env): string {
    foreach ($env as $line) {
        if (str_starts_with($line, $k . '=')) {
            return substr($line, strlen($k) + 1);
        }
    }

    return '';
};

$quote = function (string $raw): string {
    $raw = str_replace("\\", "\\\\", $raw);
    $raw = str_replace('"', '\\"', $raw);
    return '"' . $raw . '"';
};

$settings = [
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'APP_URL' => getenv('SSHSHIP_APP_URL') ?: '',
    'EXECUTOR_URL' => getenv('SSHSHIP_EXECUTOR_URL') ?: '',
    'EXECUTOR_WS_URL' => getenv('SSHSHIP_EXECUTOR_WS_URL') ?: '',
    'EXECUTOR_SHARED_SECRET' => getenv('SSHSHIP_EXECUTOR_SHARED_SECRET') ?: '',
    'DB_CONNECTION' => 'pgsql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => getenv('SSHSHIP_DB_PORT') ?: '5432',
    'DB_DATABASE' => 'sshship',
    'DB_USERNAME' => 'sshship',
    'DB_PASSWORD' => $quote(getenv('SSHSHIP_DB_PASSWORD') ?: ''),
    'QUEUE_CONNECTION' => 'redis',
    'CACHE_STORE' => 'redis',
    'SESSION_DRIVER' => 'redis',
    'SESSION_SECURE_COOKIE' => 'true',
    'LOG_LEVEL' => 'info',
    'REDIS_HOST' => '127.0.0.1',
    'REDIS_PORT' => getenv('SSHSHIP_REDIS_PORT') ?: '6379',
];

$currentMailMailer = strtolower(trim($get('MAIL_MAILER')));
if ($currentMailMailer === '' || $currentMailMailer === 'log') {
    $settings['MAIL_MAILER'] = 'smtp';
}

$currentMailFrom = trim($get('MAIL_FROM_ADDRESS'));
if ($currentMailFrom === '' || str_contains($currentMailFrom, 'yourdomain.com')) {
    $settings['MAIL_FROM_ADDRESS'] = $quote(getenv('SSHSHIP_MAIL_FROM_ADDRESS') ?: '');
}

$currentLogLevel = strtolower(trim($get('LOG_LEVEL')));
if ($currentLogLevel !== '' && !in_array($currentLogLevel, ['debug', 'trace'], true)) {
    unset($settings['LOG_LEVEL']);
}

foreach ($settings as $k => $v) {
    if ($v === '') continue;
    $set($k, $v);
}

file_put_contents($path, implode("\n", $env) . "\n");
PHP

SSHSHIP_APP_URL="https://${DOMAIN}" \
SSHSHIP_EXECUTOR_URL="http://127.0.0.1:9090" \
SSHSHIP_EXECUTOR_WS_URL="wss://${DOMAIN}" \
SSHSHIP_EXECUTOR_SHARED_SECRET="${EXECUTOR_SECRET_EFFECTIVE}" \
SSHSHIP_DB_PASSWORD="${POSTGRES_PASSWORD_EFFECTIVE}" \
SSHSHIP_DB_PORT="${POSTGRES_PORT_EFFECTIVE}" \
SSHSHIP_REDIS_PORT="${REDIS_PORT_EFFECTIVE}" \
SSHSHIP_MAIL_FROM_ADDRESS="noreply@${DOMAIN}" \
php /tmp/sshship-write-env.php
rm -f /tmp/sshship-write-env.php
chown www-data:www-data .env
chmod 600 .env

echo "==> Installing PHP dependencies + building assets"
composer install --no-dev -o
chown -R www-data:www-data "$APP_DIR/control-plane/vendor" || true
command -v npm >/dev/null 2>&1 || { echo "npm not found after installing nodejs" >&2; exit 1; }
npm ci
npm run build

if [[ "$WITH_OBSERVATORY" == "true" ]]; then
  bash "$REPO_DIR/deploy/scripts/build-observatory.sh" \
    --app-dir "$APP_DIR" \
    --api-base-url "https://${DOMAIN}" \
    --dashboard-url "https://${DOMAIN}" \
    --domain "$DOMAIN" \
    --write-cors \
    --strict
  echo "    Tip: serve Observatory at https://observatory.${DOMAIN} (see deploy/nginx/observatory.conf.example)"
else
  echo "==> Observatory: skipped (pass --with-observatory to build the SPA)"
fi

echo "==> Ensuring APP_KEY is set"
if grep -qE '^APP_KEY=$' .env || ! grep -qE '^APP_KEY=base64:' .env; then
  # Only generate if missing/empty. Never rotate keys on redeploy: it breaks encrypted secrets.
  php artisan key:generate --force
else
  echo "    APP_KEY already set; skipping"
fi

echo "==> Running migrations"
php artisan config:clear
php artisan route:clear || true
php artisan migrate --force

echo "==> Clearing and rebuilding application caches"
php artisan optimize:clear || true
php artisan optimize || { echo "WARN: cache build failed; running uncached" >&2; php artisan optimize:clear || true; }

echo "==> Performance tuning (OPcache, gzip)"
bash "$APP_DIR/deploy/scripts/tune-web.sh" "$PHP_FPM_SERVICE" || echo "WARN: performance tuning skipped" >&2
systemctl reload "$PHP_FPM_SERVICE" 2>/dev/null || true

echo "==> Building Go executor"
cd "$APP_DIR/executor"
/usr/local/go/bin/go build -buildvcs=false -o "$APP_DIR/executor/sshship-executor" ./cmd/executor
chown www-data:www-data "$APP_DIR/executor/sshship-executor"

echo "==> Installing systemd services"
install -d "$PERSIST_ENV_DIR"
if [[ ! -f "$EXECUTOR_ENV_FILE" ]]; then
  cat > "$EXECUTOR_ENV_FILE" <<EOF
EXECUTOR_ADDR=127.0.0.1:9090
EXECUTOR_SHARED_SECRET=${EXECUTOR_SECRET_EFFECTIVE}
EXECUTOR_EXEC_ENABLED=true
EXECUTOR_CONTROL_PLANE_URL=https://${DOMAIN}
EOF
else
  # Ensure terminal credential exchange works in production (nginx/php-fpm install, no artisan serve).
  # Always keep it aligned with the current DOMAIN to avoid 401s on /ws/terminal.
  if grep -qE '^EXECUTOR_CONTROL_PLANE_URL=' "$EXECUTOR_ENV_FILE"; then
    sed -i "s#^EXECUTOR_CONTROL_PLANE_URL=.*#EXECUTOR_CONTROL_PLANE_URL=https://${DOMAIN}#" "$EXECUTOR_ENV_FILE"
  else
    echo "EXECUTOR_CONTROL_PLANE_URL=https://${DOMAIN}" >> "$EXECUTOR_ENV_FILE"
  fi

  if grep -qE '^EXECUTOR_SHARED_SECRET=change-me$' "$EXECUTOR_ENV_FILE"; then
    sed -i "s#^EXECUTOR_SHARED_SECRET=change-me#EXECUTOR_SHARED_SECRET=${EXECUTOR_SECRET_EFFECTIVE}#" "$EXECUTOR_ENV_FILE"
  fi
fi
chmod 600 "$EXECUTOR_ENV_FILE"

install -m 0644 "$APP_DIR/deploy/systemd/stackpilot-queue.service" /etc/systemd/system/sshship-queue.service
install -m 0644 "$APP_DIR/deploy/systemd/stackpilot-scheduler.service" /etc/systemd/system/sshship-scheduler.service
install -m 0644 "$APP_DIR/deploy/systemd/stackpilot-executor.service" /etc/systemd/system/sshship-executor.service

sed -i "s#/var/www/sshship#$APP_DIR#g" /etc/systemd/system/sshship-queue.service /etc/systemd/system/sshship-scheduler.service /etc/systemd/system/sshship-executor.service

systemctl daemon-reload
systemctl enable --now "$PHP_FPM_SERVICE" nginx
systemctl enable --now sshship-executor sshship-queue sshship-scheduler
systemctl restart "$PHP_FPM_SERVICE"
systemctl restart sshship-executor

echo "==> Ensuring nginx site is configured"
NGINX_SITE_DST="/etc/nginx/sites-available/sshship.conf"
NGINX_SITE_TMP="/tmp/sshship.nginx.conf"
SSL_CERT="/etc/letsencrypt/live/${DOMAIN}/fullchain.pem"
SSL_KEY="/etc/letsencrypt/live/${DOMAIN}/privkey.pem"

HAS_SSL="false"
if [[ -f "$SSL_CERT" && -f "$SSL_KEY" ]]; then
  HAS_SSL="true"
fi

cat >"$NGINX_SITE_TMP" <<EOF
server {
  listen 80;
  server_name ${DOMAIN};

  root ${APP_DIR}/control-plane/public;
  index index.php;

  client_max_body_size 64m;
  server_tokens off;

  location ^~ /.well-known/acme-challenge/ {
    root ${APP_DIR}/control-plane/public;
    allow all;
  }

  location ^~ /ws/ {
    proxy_pass http://127.0.0.1:9090;
    proxy_http_version 1.1;
    proxy_set_header Upgrade \$http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host \$host;
    proxy_set_header X-Real-IP \$remote_addr;
    proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto \$scheme;
  }

  location / {
    try_files \$uri \$uri/ /index.php?\$query_string;
  }

  location ~ \.php$ {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:${PHP_FPM_SOCK};
  }

  location ~* \.(?:css|js|map|png|jpg|jpeg|gif|svg|ico|woff2?)$ {
    expires 30d;
    access_log off;
    add_header Cache-Control "public, max-age=2592000";
  }
}
EOF

if [[ "$HAS_SSL" == "true" ]]; then
  cat >>"$NGINX_SITE_TMP" <<EOF

server {
  listen 443 ssl http2;
  server_name ${DOMAIN};

  ssl_certificate ${SSL_CERT};
  ssl_certificate_key ${SSL_KEY};
  include /etc/letsencrypt/options-ssl-nginx.conf;
  ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;

  root ${APP_DIR}/control-plane/public;
  index index.php;

  client_max_body_size 64m;
  server_tokens off;

  location ^~ /ws/ {
    proxy_pass http://127.0.0.1:9090;
    proxy_http_version 1.1;
    proxy_set_header Upgrade \$http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host \$host;
    proxy_set_header X-Real-IP \$remote_addr;
    proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto \$scheme;
  }

  location / {
    try_files \$uri \$uri/ /index.php?\$query_string;
  }

  location ~ \.php$ {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:${PHP_FPM_SOCK};
  }

  location ~* \.(?:css|js|map|png|jpg|jpeg|gif|svg|ico|woff2?)$ {
    expires 30d;
    access_log off;
    add_header Cache-Control "public, max-age=2592000";
  }
}
EOF
fi

NEED_NGINX_RELOAD="false"
if [[ ! -f "$NGINX_SITE_DST" ]]; then
  NEED_NGINX_RELOAD="true"
elif ! cmp -s "$NGINX_SITE_TMP" "$NGINX_SITE_DST"; then
  NEED_NGINX_RELOAD="true"
fi

if [[ "$NEED_NGINX_RELOAD" == "true" ]]; then
  install -m 0644 "$NGINX_SITE_TMP" "$NGINX_SITE_DST"
  ln -sf "$NGINX_SITE_DST" /etc/nginx/sites-enabled/sshship.conf
  if [[ "$(id -u)" -eq 0 ]]; then
    nginx -t
    systemctl reload nginx
  else
    if command -v sudo >/dev/null 2>&1; then
      sudo -n nginx -t 2>/dev/null && sudo -n nginx -t || nginx -t
      sudo -n systemctl reload nginx 2>/dev/null || systemctl reload nginx
    else
      nginx -t
      systemctl reload nginx
    fi
  fi
else
  echo "    nginx config unchanged; skipping reload"
fi
rm -f "$NGINX_SITE_TMP"

if [[ -n "$LETSENCRYPT_EMAIL" ]]; then
  if [[ -f "/etc/letsencrypt/live/${DOMAIN}/fullchain.pem" && -f "/etc/letsencrypt/live/${DOMAIN}/privkey.pem" ]]; then
    echo "==> SSL already configured; skipping certbot"
  else
    echo "==> Issuing SSL certificate (Let's Encrypt)"
    install_certbot
    certbot certonly --webroot -w "${APP_DIR}/control-plane/public" -d "$DOMAIN" --non-interactive --agree-tos -m "$LETSENCRYPT_EMAIL"
    systemctl enable --now certbot.timer >/dev/null 2>&1 || true
    # Re-render nginx config to include 443 once cert exists.
    HAS_SSL="true"
    # Re-run this script section by simply reloading nginx with updated rendered config.
    SSL_CERT="/etc/letsencrypt/live/${DOMAIN}/fullchain.pem"
    SSL_KEY="/etc/letsencrypt/live/${DOMAIN}/privkey.pem"
    if [[ -f "$SSL_CERT" && -f "$SSL_KEY" ]]; then
      echo "==> Enabling HTTPS in nginx"
      # Re-run the nginx render by calling this script again is overkill; just force re-render once.
      # (The next redeploy will see config unchanged and skip reload.)
      # Shellcheck note: we intentionally reuse the logic above by regenerating the file quickly.
      cat >"$NGINX_SITE_TMP" <<EOF
server {
  listen 80;
  server_name ${DOMAIN};

  return 301 https://\$host\$request_uri;
}

server {
  listen 443 ssl http2;
  server_name ${DOMAIN};

  ssl_certificate ${SSL_CERT};
  ssl_certificate_key ${SSL_KEY};
  include /etc/letsencrypt/options-ssl-nginx.conf;
  ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;

  root ${APP_DIR}/control-plane/public;
  index index.php;

  client_max_body_size 64m;
  server_tokens off;

  location ^~ /ws/ {
    proxy_pass http://127.0.0.1:9090;
    proxy_http_version 1.1;
    proxy_set_header Upgrade \$http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host \$host;
    proxy_set_header X-Real-IP \$remote_addr;
    proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto \$scheme;
  }

  location / {
    try_files \$uri \$uri/ /index.php?\$query_string;
  }

  location ~ \.php$ {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:${PHP_FPM_SOCK};
  }

  location ~* \.(?:css|js|map|png|jpg|jpeg|gif|svg|ico|woff2?)$ {
    expires 30d;
    access_log off;
    add_header Cache-Control "public, max-age=2592000";
  }
}
EOF
      install -m 0644 "$NGINX_SITE_TMP" "$NGINX_SITE_DST"
      ln -sf "$NGINX_SITE_DST" /etc/nginx/sites-enabled/sshship.conf
      if [[ "$(id -u)" -eq 0 ]]; then
        nginx -t
        systemctl reload nginx
      else
        if command -v sudo >/dev/null 2>&1; then
          sudo -n nginx -t 2>/dev/null && sudo -n nginx -t || nginx -t
          sudo -n systemctl reload nginx 2>/dev/null || systemctl reload nginx
        else
          nginx -t
          systemctl reload nginx
        fi
      fi
      rm -f "$NGINX_SITE_TMP"
    fi
  fi
else
  echo "==> Skipping SSL (no --letsencrypt-email provided)"
  echo "    To enable HTTPS later: apt-get install certbot python3-certbot-nginx && certbot --nginx -d $DOMAIN"
fi

echo
echo "Done."
echo "- Web: https://${DOMAIN} (if SSL enabled) / http://${DOMAIN}"
echo "- Executor health (local): curl http://127.0.0.1:9090/health"
echo "- Services: systemctl status sshship-queue sshship-scheduler sshship-executor"
if [[ "$WITH_OBSERVATORY" == "true" ]]; then
  echo "- Observatory: $APP_DIR/observatory/dist — enable nginx via deploy/nginx/observatory.conf.example"
  echo "  CORS_ALLOWED_ORIGINS / OBSERVATORY_URL should include https://observatory.${DOMAIN}"
fi

