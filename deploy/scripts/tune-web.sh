#!/usr/bin/env bash
# Performance tuning for the control-plane host. Safe to run on every deploy (idempotent).
#   - PHP OPcache on and sized for Laravel (without it every request recompiles the framework)
#   - realpath cache
#   - gzip for CSS/JS/JSON/SVG in nginx (big win on mobile networks)
# Usage: tune-web.sh <php-fpm-service-name>   e.g. tune-web.sh php8.3-fpm
set -euo pipefail

PHP_FPM_SERVICE="${1:-}"
PHP_VER="$(echo "$PHP_FPM_SERVICE" | grep -Eo '[0-9]+\.[0-9]+' || true)"
if [[ -z "$PHP_VER" ]]; then
  PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
fi

# ── OPcache ──────────────────────────────────────────────────────────────────
if [[ -n "$PHP_VER" ]]; then
  if ! php -m 2>/dev/null | grep -qi '^zend opcache$' && command -v apt-get >/dev/null 2>&1; then
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "php${PHP_VER}-opcache" >/dev/null 2>&1 || true
  fi
  INI_DIR="/etc/php/${PHP_VER}/fpm/conf.d"
  if [[ -d "$INI_DIR" ]]; then
    cat > "${INI_DIR}/99-sshship-performance.ini" <<'INI'
; Managed by sshship deploy/scripts/tune-web.sh
opcache.enable=1
opcache.memory_consumption=192
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
; Check for changed files every 10s (deploys also reload php-fpm).
opcache.validate_timestamps=1
opcache.revalidate_freq=10
opcache.save_comments=1
realpath_cache_size=4096K
realpath_cache_ttl=600
INI
    echo "==> OPcache tuned for PHP ${PHP_VER}"
  fi
fi

# ── nginx gzip ───────────────────────────────────────────────────────────────
if command -v nginx >/dev/null 2>&1 && [[ -d /etc/nginx/conf.d ]]; then
  CONF=/etc/nginx/conf.d/sshship-gzip.conf
  if [[ ! -f "$CONF" ]] && ! nginx -T 2>/dev/null | grep -Eq '^\s*gzip_types'; then
    {
      echo "# Managed by sshship deploy/scripts/tune-web.sh"
      nginx -T 2>/dev/null | grep -Eq '^\s*gzip\s+on' || echo "gzip on;"
      echo "gzip_vary on;"
      echo "gzip_proxied any;"
      echo "gzip_comp_level 5;"
      echo "gzip_min_length 1024;"
      echo "gzip_types text/css application/javascript text/javascript application/json image/svg+xml text/plain text/xml application/xml;"
    } > "$CONF"
    if nginx -t >/dev/null 2>&1; then
      systemctl reload nginx 2>/dev/null || true
      echo "==> nginx gzip enabled"
    else
      rm -f "$CONF"
      echo "WARN: nginx rejected gzip config; left unchanged" >&2
    fi
  fi
fi
