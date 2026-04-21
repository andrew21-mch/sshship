#!/usr/bin/env bash
set -euo pipefail

# sshship.cloud one-VPS installer (Ubuntu/Debian, Postgres + Redis)
#
# Usage (run as root):
#   curl -fsSL https://your-repo/install-one-vps.sh | bash
#
# Assumptions:
# - You have a domain pointed at this VPS (recommended) or will use the IP.
# - You want Nginx + PHP-FPM + Postgres + Redis on the same host.
# - Executor listens on 127.0.0.1:9090 and is only reachable locally.

if [[ "${EUID}" -ne 0 ]]; then
  echo "Please run as root."
  exit 1
fi

need_cmd() { command -v "$1" >/dev/null 2>&1 || { echo "Missing required command: $1"; exit 1; }; }

need_cmd apt-get
need_cmd systemctl
need_cmd curl
need_cmd git
need_cmd openssl

APP_NAME="sshship"
BASE_DIR="/var/www/${APP_NAME}"
CP_DIR="${BASE_DIR}/control-plane"
EX_DIR="${BASE_DIR}/executor"
ETC_DIR="/etc/${APP_NAME}"

read -r -p "Domain (e.g. sshship.cloud) [leave blank to use server IP]: " DOMAIN || true
if [[ -z "${DOMAIN}" ]]; then
  DOMAIN="$(curl -fsSL https://api.ipify.org || true)"
fi
APP_URL="https://${DOMAIN}"

read -r -p "Email for Let's Encrypt (recommended): " LE_EMAIL || true
read -r -p "Git repo URL to clone (leave blank if already cloned to ${BASE_DIR}): " REPO_URL || true

echo "Installing system packages..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y \
  ca-certificates curl git unzip jq \
  nginx \
  redis-server \
  postgresql postgresql-contrib \
  php-fpm php-cli php-common \
  php-curl php-mbstring php-xml php-zip php-gd php-bcmath php-intl \
  php-pgsql php-redis php-sodium \
  golang-go \
  composer \
  certbot python3-certbot-nginx

echo "Installing Node.js (LTS)..."
if ! command -v node >/dev/null 2>&1; then
  curl -fsSL https://deb.nodesource.com/setup_lts.x | bash -
  apt-get install -y nodejs
fi

echo "Creating directories..."
mkdir -p "${BASE_DIR}" "${ETC_DIR}"
chown -R www-data:www-data "${BASE_DIR}"
chmod 755 "${BASE_DIR}"

if [[ ! -d "${BASE_DIR}/.git" ]]; then
  if [[ -z "${REPO_URL}" ]]; then
    echo "ERROR: Repo not found at ${BASE_DIR} and REPO_URL not provided."
    exit 1
  fi
  echo "Cloning repo into ${BASE_DIR}..."
  git clone "${REPO_URL}" "${BASE_DIR}"
  chown -R www-data:www-data "${BASE_DIR}"
fi

echo "Setting up Postgres..."
DB_NAME="${APP_NAME}"
DB_USER="${APP_NAME}"
DB_PASS="$(openssl rand -base64 32 | tr -d '\n' | cut -c1-32)"

sudo -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname='${DB_USER}'" | grep -q 1 || sudo -u postgres psql -c "CREATE USER ${DB_USER} WITH PASSWORD '${DB_PASS}';"
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='${DB_NAME}'" | grep -q 1 || sudo -u postgres psql -c "CREATE DATABASE ${DB_NAME} OWNER ${DB_USER};"

echo "Configuring Laravel..."
cd "${CP_DIR}"
if [[ ! -f .env ]]; then
  cp .env.example .env
fi

php artisan key:generate --force

php -r '
$p = ".env";
$env = file_get_contents($p);
if ($env === false) { fwrite(STDERR, "Failed reading .env\n"); exit(1); }
function setEnv($env, $k, $v) {
  $line = $k."=".$v;
  if (preg_match("/^".$k."=.*/m", $env)) return preg_replace("/^".$k."=.*/m", $line, $env);
  return rtrim($env)."\n".$line."\n";
}
$pairs = json_decode(getenv("SSHSHIP_ENV_JSON"), true);
foreach ($pairs as $k => $v) $env = setEnv($env, $k, $v);
file_put_contents($p, $env);
' SSHSHIP_ENV_JSON="$(jq -nc \
  --arg app_url "${APP_URL}" \
  --arg db_name "${DB_NAME}" \
  --arg db_user "${DB_USER}" \
  --arg db_pass "${DB_PASS}" \
  '{
    APP_ENV:"production",
    APP_DEBUG:"false",
    APP_URL:$app_url,
    DB_CONNECTION:"pgsql",
    DB_HOST:"127.0.0.1",
    DB_PORT:"5432",
    DB_DATABASE:$db_name,
    DB_USERNAME:$db_user,
    DB_PASSWORD:$db_pass,
    QUEUE_CONNECTION:"redis",
    CACHE_STORE:"redis",
    SESSION_DRIVER:"database",
    REDIS_HOST:"127.0.0.1",
    REDIS_PORT:"6379",
    EXECUTOR_URL:"http://127.0.0.1:9090",
    EXECUTOR_TIMEOUT:"3600"
  }' \
)"

echo "Installing PHP deps + building frontend..."
composer install --no-dev --optimize-autoloader
npm ci
npm run build

echo "Migrating database..."
php artisan migrate --force

echo "Publishing/config caching..."
php artisan config:cache || true
php artisan route:cache || true
php artisan view:cache || true

echo "Building executor..."
cd "${EX_DIR}"
sudo -u www-data bash -lc "cd '${EX_DIR}' && go build -o ${APP_NAME}-executor ./cmd/executor"

echo "Writing executor env..."
EXEC_SECRET="$(openssl rand -base64 48 | tr -d '\n')"
install -m 0700 -o root -g root -d "${ETC_DIR}"
cat > "${ETC_DIR}/executor.env" <<EOF
EXECUTOR_SHARED_SECRET=${EXEC_SECRET}
EXECUTOR_ADDR=127.0.0.1:9090
EXECUTOR_EXEC_ENABLED=true
EXECUTOR_ALLOWED_SOURCE_CIDRS=127.0.0.1/32
EXECUTOR_MAX_CONCURRENT=4
EXECUTOR_SSH_RETRIES=3
EXECUTOR_DEPLOY_TIMEOUT_SEC=3600
EOF
chmod 600 "${ETC_DIR}/executor.env"

echo "Syncing executor secret into Laravel (.env)..."
cd "${CP_DIR}"
php -r '
$p = ".env";
$env = file_get_contents($p);
if ($env === false) exit(1);
$k="EXECUTOR_SHARED_SECRET";
$v=getenv("EXEC_SECRET");
$line=$k."=".$v;
if (preg_match("/^".$k."=.*/m", $env)) $env = preg_replace("/^".$k."=.*/m", $line, $env);
else $env = rtrim($env)."\n".$line."\n";
file_put_contents($p, $env);
' EXEC_SECRET="${EXEC_SECRET}"

php artisan config:clear || true
php artisan config:cache || true

echo "Installing systemd units..."
install -m 0644 -o root -g root "${BASE_DIR}/deploy/systemd/sshship-executor.service" /etc/systemd/system/${APP_NAME}-executor.service
install -m 0644 -o root -g root "${BASE_DIR}/deploy/systemd/sshship-queue.service" /etc/systemd/system/${APP_NAME}-queue.service
install -m 0644 -o root -g root "${BASE_DIR}/deploy/systemd/sshship-scheduler.service" /etc/systemd/system/${APP_NAME}-scheduler.service

sed -i "s#/var/www/sshship#${BASE_DIR}#g" /etc/systemd/system/${APP_NAME}-executor.service /etc/systemd/system/${APP_NAME}-queue.service /etc/systemd/system/${APP_NAME}-scheduler.service
sed -i "s#EnvironmentFile=/etc/sshship/executor.env#EnvironmentFile=${ETC_DIR}/executor.env#g" /etc/systemd/system/${APP_NAME}-executor.service

systemctl daemon-reload
systemctl enable --now ${APP_NAME}-executor.service
systemctl enable --now ${APP_NAME}-queue.service
systemctl enable --now ${APP_NAME}-scheduler.service

echo "Configuring Nginx..."
PHP_FPM_SOCK="$(php -r 'echo "/run/php/php".PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION."-fpm.sock";')"
if [[ ! -S "${PHP_FPM_SOCK}" ]]; then
  PHP_FPM_SOCK="/run/php/php-fpm.sock"
fi
cat > /etc/nginx/sites-available/${APP_NAME}.conf <<EOF
server {
  listen 80;
  server_name ${DOMAIN};

  root ${CP_DIR}/public;
  index index.php;

  client_max_body_size 64m;

  location / {
    try_files \$uri \$uri/ /index.php?\$query_string;
  }

  location ~ \.php\$ {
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

ln -sf /etc/nginx/sites-available/${APP_NAME}.conf /etc/nginx/sites-enabled/${APP_NAME}.conf
rm -f /etc/nginx/sites-enabled/default || true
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

if [[ -n "${LE_EMAIL}" ]]; then
  echo "Requesting TLS certificate via certbot..."
  certbot --nginx -d "${DOMAIN}" --non-interactive --agree-tos -m "${LE_EMAIL}" || true
fi

echo
echo "Done."
echo "- App URL: ${APP_URL}"
echo "- Executor health (local): curl -s http://127.0.0.1:9090/health"
echo "- Laravel health: visit ${APP_URL}/admin/system (after you create an admin)"
echo
echo "Next:"
echo "1) Set up OAuth env vars in ${CP_DIR}/.env if you want Google/GitHub login."
echo "2) Create an admin user:"
echo "   cd ${CP_DIR} && php artisan stackpilot:admin you@example.com --password='your-password' --name='Your Name'"

