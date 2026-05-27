<?php

namespace App\Support;

/**
 * Bash snippet + parsers shared by scheduled and on-demand server metric collection.
 */
final class ServerMetricsScript
{
    /**
     * Collect CPU (1s delta), RAM, swap, disk, load. Outputs KEY=value lines.
     */
    public const CORE = <<<'BASH'
set -euo pipefail

# CPU — delta between two /proc/stat samples 1 second apart
get_cpu_stat() { awk '/^cpu /{print $2" "$3" "$4" "$5" "$6" "$7" "$8" "$9; exit}' /proc/stat; }
S1=$(get_cpu_stat)
sleep 1
S2=$(get_cpu_stat)
CPU_OUT=$(awk -v s1="$S1" -v s2="$S2" 'BEGIN{
    n=split(s1,a," "); m=split(s2,b," ")
    dt=0; for(i=1;i<=n;i++) dt+=(b[i]-a[i])
    di=b[4]-a[4]
    dw=b[5]-a[5]
    ds=b[8]-a[8]
    if(dt<=0) { printf "0.0 0.0 0.0"; exit }
    cpu=(1-(di/dt))*100
    iw=(dw/dt)*100
    st=(ds/dt)*100
    printf "%.1f %.1f %.1f", cpu, iw, st
}')
CPU=$(echo "$CPU_OUT" | awk '{print $1}')
CPU_IOWAIT=$(echo "$CPU_OUT" | awk '{print $2}')
CPU_STEAL=$(echo "$CPU_OUT" | awk '{print $3}')

# RAM / swap from /proc/meminfo (avoids free(1) column layout differences)
read_kb() { awk -v k="$1" '$1==k {print $2; exit}' /proc/meminfo; }
RAM_TOTAL_KB=$(read_kb MemTotal:)
RAM_AVAIL_KB=$(read_kb MemAvailable:)
if [ -z "${RAM_AVAIL_KB:-}" ] || [ "$RAM_AVAIL_KB" = "" ]; then
  RAM_AVAIL_KB=$(($(read_kb MemFree:) + $(read_kb Buffers:) + $(read_kb Cached:)))
fi
RAM_TOTAL=$((RAM_TOTAL_KB / 1024))
RAM_USED=$(( (RAM_TOTAL_KB - RAM_AVAIL_KB) / 1024 ))
if [ "$RAM_USED" -lt 0 ]; then RAM_USED=0; fi

SWAP_TOTAL_KB=$(read_kb SwapTotal:)
SWAP_FREE_KB=$(read_kb SwapFree:)
SWAP_TOTAL=$((SWAP_TOTAL_KB / 1024))
SWAP_USED=$(( (SWAP_TOTAL_KB - SWAP_FREE_KB) / 1024 ))
if [ "$SWAP_USED" -lt 0 ]; then SWAP_USED=0; fi

# Disk / in GB
DISK_USED=$(df --output=used -BG / 2>/dev/null | tail -1 | tr -d 'G ' || df -BG / | awk 'NR==2{gsub("G",""); print $3}')
DISK_TOTAL=$(df --output=size -BG / 2>/dev/null | tail -1 | tr -d 'G ' || df -BG / | awk 'NR==2{gsub("G",""); print $2}')

INODE_USED_PCT=$(df -i / | awk 'NR==2{gsub("%","",$5); print $5}')

LOAD=$(awk '{print $1" "$2" "$3}' /proc/loadavg)

echo "CPU=$CPU"
echo "CPU_IOWAIT=$CPU_IOWAIT"
echo "CPU_STEAL=$CPU_STEAL"
echo "RAM_USED=$RAM_USED"
echo "RAM_TOTAL=$RAM_TOTAL"
echo "SWAP_USED=$SWAP_USED"
echo "SWAP_TOTAL=$SWAP_TOTAL"
echo "DISK_USED=$DISK_USED"
echo "DISK_TOTAL=$DISK_TOTAL"
echo "INODE_USED_PCT=$INODE_USED_PCT"
echo "LOAD=$LOAD"
BASH;

    /** @return array<string, string> */
    public static function parseOutput(string $output): array
    {
        $data = [];
        foreach (explode("\n", trim($output)) as $line) {
            if (! str_contains($line, '=')) {
                continue;
            }
            [$key, $val] = array_pad(explode('=', $line, 2), 2, '');
            $data[trim($key)] = trim($val);
        }

        return $data;
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    public static function metricAttributes(array $data): array
    {
        return [
            'cpu_percent'        => self::floatOrNull($data['CPU'] ?? null),
            'cpu_iowait_percent' => self::floatOrNull($data['CPU_IOWAIT'] ?? null),
            'cpu_steal_percent'  => self::floatOrNull($data['CPU_STEAL'] ?? null),
            'ram_used_mb'        => self::floatOrNull($data['RAM_USED'] ?? null),
            'ram_total_mb'       => self::floatOrNull($data['RAM_TOTAL'] ?? null),
            'swap_used_mb'       => self::floatOrNull($data['SWAP_USED'] ?? null),
            'swap_total_mb'      => self::floatOrNull($data['SWAP_TOTAL'] ?? null),
            'disk_used_gb'       => self::floatOrNull($data['DISK_USED'] ?? null),
            'disk_total_gb'      => self::floatOrNull($data['DISK_TOTAL'] ?? null),
            'inode_used_percent' => self::floatOrNull($data['INODE_USED_PCT'] ?? null),
            'load_avg'           => ($data['LOAD'] ?? '') !== '' ? $data['LOAD'] : null,
        ];
    }

    private static function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
