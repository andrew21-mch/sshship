<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Allowlisted one-shot SSH commands (server page "Quick commands")
    |--------------------------------------------------------------------------
    |
    | Only keys listed here can be run. Scripts execute as the server's SSH user;
    | reload may require passwordless sudo or root — see output if it fails.
    |
    | "description" + "runs" are combined for the button hover tooltip.
    |
    */
    'actions' => [
        'nginx_test' => [
            'label'       => 'Test NGINX config',
            'description' => 'Validates NGINX configuration files without reloading or restarting the server.',
            'runs'        => 'sudo -n nginx -t (fallback: nginx -t)',
            'timeout'     => 60,
            'script'      => <<<'BASH'
set -euo pipefail
if [ "$(id -u)" -eq 0 ]; then
  nginx -t 2>&1
  exit $?
fi

if command -v sudo >/dev/null 2>&1; then
  # -n: non-interactive (fails fast if sudo requires a password)
  if sudo -n nginx -t >/dev/null 2>&1; then
    sudo -n nginx -t 2>&1
    exit $?
  fi
fi

echo "nginx -t requires root to read certs under /etc/letsencrypt."
echo "Fix: allow passwordless sudo for nginx test/reload for this SSH user, e.g.:"
echo "  echo '$(whoami) ALL=(root) NOPASSWD: /usr/sbin/nginx -t, /bin/systemctl reload nginx, /bin/systemctl restart nginx' | sudo tee /etc/sudoers.d/sshship-nginx"
echo "  sudo chmod 440 /etc/sudoers.d/sshship-nginx"
echo ""
echo "Then re-run this action."
echo ""
nginx -t 2>&1
BASH,
        ],
        'nginx_reload' => [
            'label'       => 'Reload NGINX',
            'description' => 'Applies a new config after you changed site files. Tries common reload methods until one works.',
            'runs'        => 'sudo -n systemctl reload nginx (fallbacks: systemctl/service/nginx -s reload)',
            'timeout'     => 60,
            'script'      => <<<'BASH'
set +e
if [ "$(id -u)" -ne 0 ] && command -v sudo >/dev/null 2>&1; then
  out=$(sudo -n systemctl reload nginx 2>&1)
  ec=$?
  echo "$out"
  [ "$ec" -eq 0 ] && exit 0
fi
if command -v systemctl >/dev/null 2>&1; then
  out=$(systemctl reload nginx 2>&1)
  ec=$?
  echo "$out"
  [ "$ec" -eq 0 ] && exit 0
fi
if command -v service >/dev/null 2>&1; then
  out=$(service nginx reload 2>&1)
  ec=$?
  echo "$out"
  [ "$ec" -eq 0 ] && exit 0
fi
nginx -s reload 2>&1
exit $?
BASH,
        ],
        'docker_ps' => [
            'label'       => 'Docker ps',
            'description' => 'Shows running containers on this host (names, images, ports, status).',
            'runs'        => 'docker ps',
            'timeout'     => 60,
            'script'      => <<<'BASH'
set -euo pipefail
command -v docker >/dev/null 2>&1 || { echo "docker: command not found"; exit 1; }
docker ps 2>&1
BASH,
        ],
        'docker_compose_ls' => [
            'label'       => 'Docker Compose projects',
            'description' => 'Lists Docker Compose applications registered on this host (Compose v2 / docker compose plugin).',
            'runs'        => 'docker compose ls',
            'timeout'     => 60,
            'script'      => <<<'BASH'
set -euo pipefail
command -v docker >/dev/null 2>&1 || { echo "docker: command not found"; exit 1; }
docker compose ls 2>&1
BASH,
        ],
    ],

];
