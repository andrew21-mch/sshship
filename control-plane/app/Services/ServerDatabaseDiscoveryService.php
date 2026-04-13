<?php

namespace App\Services;

use App\Models\Server;
use Illuminate\Support\Str;

class ServerDatabaseDiscoveryService
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /**
     * @return array{ok: bool, engine: string, databases?: string[], message?: string, output?: string}
     */
    public function listDatabases(Server $server, string $engine, int $timeoutSeconds = 25): array
    {
        $engine = strtolower(trim($engine));
        if (! in_array($engine, ['mysql', 'postgres', 'mongo'], true)) {
            return ['ok' => false, 'engine' => $engine, 'message' => 'Unsupported engine.'];
        }

        $script = match ($engine) {
            'mysql' => $this->mysqlListScript(),
            'postgres' => $this->postgresListScript(),
            'mongo' => $this->mongoListScript(),
        };

        $result = $this->servers->execScript($server, $script, $timeoutSeconds);
        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'engine' => $engine,
                'message' => $result['message'] ?? 'Discovery failed.',
                'output' => $result['output'] ?? null,
            ];
        }

        $out = (string) ($result['output'] ?? '');
        $lines = preg_split("/\r\n|\r|\n/", $out) ?: [];
        $dbs = [];
        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '' || Str::startsWith($t, '==>')) {
                continue;
            }
            $dbs[] = $t;
        }
        $dbs = array_values(array_unique($dbs));

        return ['ok' => true, 'engine' => $engine, 'databases' => $dbs, 'output' => $out];
    }

    private function mysqlListScript(): string
    {
        // Prefer socket auth; fall back to sudo/root when needed.
        // Filter common system DBs.
        return <<<'SH'
set -euo pipefail
has() { command -v "$1" >/dev/null 2>&1; }
SUDO=""
if [ "$(id -u)" -ne 0 ]; then
  if sudo -n true 2>/dev/null; then SUDO="sudo -n "; fi
fi

if ! has mysql; then
  echo "ERROR: mysql client not found"
  exit 1
fi

run() { sh -c "$1"; }

LIST_CMD='mysql -N -e "SHOW DATABASES;"'
if run "$LIST_CMD" >/dev/null 2>&1; then
  :
elif [ -n "$SUDO" ] && run "${SUDO}mysql -N -e \"SHOW DATABASES;\"" >/dev/null 2>&1; then
  LIST_CMD="${SUDO}mysql -N -e \"SHOW DATABASES;\""
else
  echo "ERROR: cannot run mysql (need socket auth or sudo)"
  exit 1
fi

eval "$LIST_CMD" | grep -v -E '^(information_schema|performance_schema|mysql|sys)$' || true
SH;
    }

    private function postgresListScript(): string
    {
        return <<<'SH'
set -euo pipefail
has() { command -v "$1" >/dev/null 2>&1; }
SUDO=""
if [ "$(id -u)" -ne 0 ]; then
  if sudo -n true 2>/dev/null; then SUDO="sudo -n "; fi
fi

if ! has psql; then
  echo "ERROR: psql not found"
  exit 1
fi

SQL="SELECT datname FROM pg_database WHERE datistemplate = false ORDER BY 1;"

if psql -Atqc "$SQL" postgres >/dev/null 2>&1; then
  psql -Atqc "$SQL" postgres
  exit 0
fi

if [ -n "$SUDO" ] && ${SUDO} -u postgres psql -Atqc "$SQL" postgres >/dev/null 2>&1; then
  ${SUDO} -u postgres psql -Atqc "$SQL" postgres
  exit 0
fi

echo "ERROR: cannot run psql (need access as postgres user)"
exit 1
SH;
    }

    private function mongoListScript(): string
    {
        return <<<'SH'
set -euo pipefail
has() { command -v "$1" >/dev/null 2>&1; }
SUDO=""
if [ "$(id -u)" -ne 0 ]; then
  if sudo -n true 2>/dev/null; then SUDO="sudo -n "; fi
fi

if has mongosh; then
  CMD='mongosh --quiet --eval "db.adminCommand({listDatabases:1}).databases.map(d=>d.name).join(\"\\n\")"'
  if sh -c "$CMD" >/dev/null 2>&1; then
    sh -c "$CMD"
    exit 0
  fi
  if [ -n "$SUDO" ] && sh -c "${SUDO}$CMD" >/dev/null 2>&1; then
    sh -c "${SUDO}$CMD"
    exit 0
  fi
fi

if has mongo; then
  CMD='mongo --quiet --eval "db.adminCommand({listDatabases:1}).databases.map(function(d){return d.name}).join(\"\\n\")"'
  if sh -c "$CMD" >/dev/null 2>&1; then
    sh -c "$CMD"
    exit 0
  fi
  if [ -n "$SUDO" ] && sh -c "${SUDO}$CMD" >/dev/null 2>&1; then
    sh -c "${SUDO}$CMD"
    exit 0
  fi
fi

echo "ERROR: mongosh/mongo not found or cannot list databases"
exit 1
SH;
    }
}

