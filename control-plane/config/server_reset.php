<?php

return [

    'actions' => [
        'uptime_check' => [
            'label'                   => 'Server status',
            'description'             => 'Read-only: uptime, root disk, and memory summary.',
            'requires_confirmation'   => false,
            'timeout'                 => 45,
            'script'                  => <<<'BASH'
set -euo pipefail
echo "=== uptime ==="
uptime
echo "=== disk (/) ==="
df -h / 2>&1 | tail -1
echo "=== memory ==="
free -h 2>&1 | head -2
BASH,
        ],
        'docker_prune' => [
            'label'                   => 'Docker: prune unused data',
            'description'             => 'Runs docker system prune -f (stopped containers, unused networks, dangling images). Does not remove volumes.',
            'requires_confirmation'   => true,
            'timeout'                 => 180,
            'script'                  => <<<'BASH'
set -euo pipefail
command -v docker >/dev/null 2>&1 || { echo "docker: command not found"; exit 1; }
docker system prune -f 2>&1
BASH,
        ],
        'reboot' => [
            'label'                   => 'Reboot VPS',
            'description'             => 'Restarts the entire machine. SSH will disconnect; wait before redeploying.',
            'requires_confirmation'     => true,
            'timeout'                   => 90,
            'script'                    => <<<'BASH'
set +e
echo "Scheduling reboot as $(whoami)..."
if command -v systemctl >/dev/null 2>&1; then
  out=$(systemctl reboot 2>&1)
  ec=$?
  echo "$out"
  [ "$ec" -eq 0 ] && exit 0
fi
if sudo -n reboot 2>&1; then exit 0; fi
if sudo -n shutdown -r now 2>&1; then exit 0; fi
if sudo -n systemctl reboot 2>&1; then exit 0; fi
reboot 2>&1
ec=$?
if [ "$ec" -ne 0 ]; then
  echo ""
  echo "Reboot failed (exit $ec). This user may need passwordless sudo, or use root / your provider power panel."
fi
exit "$ec"
BASH,
        ],
    ],

];
