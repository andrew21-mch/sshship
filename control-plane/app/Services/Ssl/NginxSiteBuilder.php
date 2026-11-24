<?php

namespace App\Services\Ssl;

/**
 * Creates a minimal NGINX site for a hostname (reverse proxy to a local port, or a static folder)
 * so certbot has a server block to attach HTTPS to. Never touches an existing site for the host.
 */
class NginxSiteBuilder
{
    /**
     * @param  array{type: 'proxy'|'static', port?: int, root?: string}  $target
     * @param  list<string>  $names  validated hostnames
     */
    public function config(array $names, array $target): string
    {
        $serverName = implode(' ', $names);

        if ($target['type'] === 'static') {
            $root = (string) $target['root'];

            return <<<NGINX
# Managed by sshship (Domains & HTTPS). certbot adds the HTTPS block.
server {
    listen 80;
    listen [::]:80;
    server_name {$serverName};
    root {$root};
    index index.html index.htm index.php;

    location / {
        try_files \$uri \$uri/ =404;
    }
}
NGINX;
        }

        $port = (int) $target['port'];

        return <<<NGINX
# Managed by sshship (Domains & HTTPS). certbot adds the HTTPS block.
server {
    listen 80;
    listen [::]:80;
    server_name {$serverName};
    client_max_body_size 50m;

    location / {
        proxy_pass http://127.0.0.1:{$port};
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_read_timeout 120s;
    }
}
NGINX;
    }

    /**
     * Bash that installs nginx if missing and writes the site only when no existing server block
     * already serves the hostname. Config travels base64-encoded; the host is shell-quoted.
     *
     * @param  list<string>  $names
     * @param  array{type: 'proxy'|'static', port?: int, root?: string}  $target
     */
    public function script(array $names, array $target): string
    {
        $primary = $names[0];
        $hostArg = escapeshellarg($primary);
        $fileArg = escapeshellarg('sshship-'.$primary.'.conf');
        $b64 = base64_encode($this->config($names, $target));
        $grep = preg_quote($primary, '/');
        $mkRoot = $target['type'] === 'static' ? '$SUDO mkdir -p '.escapeshellarg((string) $target['root']) : 'true';

        return <<<BASH
set -uo pipefail
SUDO=""
if [ "\$(id -u)" != "0" ]; then
  if sudo -n true 2>/dev/null; then SUDO="sudo -n"; else echo "SSHSHIP_ERROR=needs_root"; exit 1; fi
fi

if ! command -v nginx >/dev/null 2>&1; then
  echo "==> Installing nginx"
  if command -v apt-get >/dev/null 2>&1; then
    \$SUDO env DEBIAN_FRONTEND=noninteractive apt-get update -qq && \$SUDO env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq nginx
  elif command -v dnf >/dev/null 2>&1; then \$SUDO dnf install -y -q nginx
  elif command -v yum >/dev/null 2>&1; then \$SUDO yum install -y -q nginx
  fi
  command -v nginx >/dev/null 2>&1 || { echo "SSHSHIP_ERROR=no_nginx"; exit 1; }
  \$SUDO systemctl enable --now nginx >/dev/null 2>&1 || true
fi

if \$SUDO nginx -T 2>/dev/null | grep -Eq "server_name[^;]*[[:space:]]{$grep}([[:space:];]|\$)"; then
  echo "==> An NGINX site for "{$hostArg}" already exists — using it"
  echo "SSHSHIP_SITE=exists"
  exit 0
fi

if [ -d /etc/nginx/sites-available ] && [ -d /etc/nginx/sites-enabled ]; then
  FILE="/etc/nginx/sites-available/"{$fileArg}
  LINK="/etc/nginx/sites-enabled/"{$fileArg}
else
  FILE="/etc/nginx/conf.d/"{$fileArg}
  LINK=""
fi

{$mkRoot}
echo "==> Creating NGINX site \$FILE"
echo '{$b64}' | base64 -d | \$SUDO tee "\$FILE" >/dev/null
[ -n "\$LINK" ] && \$SUDO ln -sf "\$FILE" "\$LINK"

if ! \$SUDO nginx -t 2>&1; then
  echo "==> NGINX rejected the new site; removing it"
  [ -n "\$LINK" ] && \$SUDO rm -f "\$LINK"
  \$SUDO rm -f "\$FILE"
  echo "SSHSHIP_ERROR=nginx_invalid"
  exit 1
fi
\$SUDO systemctl reload nginx 2>/dev/null || \$SUDO nginx -s reload
echo "SSHSHIP_SITE=created file=\$FILE"
BASH;
    }
}
