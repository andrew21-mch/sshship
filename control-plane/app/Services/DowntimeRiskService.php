<?php

namespace App\Services;

use App\Models\ServerMetric;

class DowntimeRiskService
{
    /**
     * @return array{score:int, level:'ok'|'warn'|'high', reasons:list<string>}
     */
    public function evaluate(?ServerMetric $m): array
    {
        if (! $m) {
            return ['score' => 0, 'level' => 'ok', 'reasons' => []];
        }

        $score = 0;
        $reasons = [];

        $disk = $m->diskPercent();
        if ($disk >= 95) {
            $score += 40;
            $reasons[] = "Disk is critically high ({$disk}%).";
        } elseif ($disk >= 90) {
            $score += 25;
            $reasons[] = "Disk is high ({$disk}%).";
        }

        $inode = (float) ($m->inode_used_percent ?? 0);
        if ($inode >= 95) {
            $score += 25;
            $reasons[] = "Inodes are critically high ({$inode}%).";
        } elseif ($inode >= 90) {
            $score += 15;
            $reasons[] = "Inodes are high ({$inode}%).";
        }

        $ram = $m->ramPercent();
        if ($ram >= 95) {
            $score += 30;
            $reasons[] = "RAM is critically high ({$ram}%).";
        } elseif ($ram >= 90) {
            $score += 18;
            $reasons[] = "RAM is high ({$ram}%).";
        }

        $swapUsed = (float) ($m->swap_used_mb ?? 0);
        if ($swapUsed > 0 && $ram >= 85) {
            $score += 10;
            $reasons[] = "Swap is in use ({$swapUsed}MB) with elevated RAM usage.";
        }

        $steal = (float) ($m->cpu_steal_percent ?? 0);
        if ($steal >= 10) {
            $score += 18;
            $reasons[] = "CPU steal is high ({$steal}%).";
        } elseif ($steal >= 5) {
            $score += 10;
            $reasons[] = "CPU steal is elevated ({$steal}%).";
        }

        $iowait = (float) ($m->cpu_iowait_percent ?? 0);
        if ($iowait >= 10) {
            $score += 15;
            $reasons[] = "CPU iowait is high ({$iowait}%).";
        } elseif ($iowait >= 5) {
            $score += 8;
            $reasons[] = "CPU iowait is elevated ({$iowait}%).";
        }

        $load1 = $this->load1($m->load_avg);
        if ($load1 !== null) {
            if ($load1 >= 10) {
                $score += 12;
                $reasons[] = "Load average is high (1m {$load1}).";
            } elseif ($load1 >= 5) {
                $score += 6;
                $reasons[] = "Load average is elevated (1m {$load1}).";
            }
        }

        $failed = is_array($m->failed_services) ? count($m->failed_services) : 0;
        if ($failed > 0) {
            $score += 35;
            $reasons[] = "There are {$failed} failed systemd unit(s).";
        }

        $score = max(0, min(100, $score));
        $level = $score >= 70 ? 'high' : ($score >= 35 ? 'warn' : 'ok');

        return [
            'score' => $score,
            'level' => $level,
            'reasons' => $reasons,
        ];
    }

    private function load1(?string $loadAvg): ?float
    {
        if (! is_string($loadAvg) || trim($loadAvg) === '') {
            return null;
        }
        $parts = preg_split('/\s+/', trim($loadAvg));
        if (! $parts || ! isset($parts[0]) || ! is_numeric($parts[0])) {
            return null;
        }
        return (float) $parts[0];
    }
}

