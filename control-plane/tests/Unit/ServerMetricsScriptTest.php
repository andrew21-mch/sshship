<?php

namespace Tests\Unit;

use App\Support\ServerMetricsScript;
use PHPUnit\Framework\TestCase;

class ServerMetricsScriptTest extends TestCase
{
    public function test_parse_output_and_metric_attributes(): void
    {
        $output = <<<'OUT'
CPU=42.5
CPU_IOWAIT=3.1
CPU_STEAL=0.0
RAM_USED=2048
RAM_TOTAL=8192
SWAP_USED=512
SWAP_TOTAL=4096
DISK_USED=50
DISK_TOTAL=100
INODE_USED_PCT=12
LOAD=1.20 0.80 0.50
OUT;

        $data = ServerMetricsScript::parseOutput($output);
        $attrs = ServerMetricsScript::metricAttributes($data);

        $this->assertSame('42.5', $data['CPU']);
        $this->assertSame(42.5, $attrs['cpu_percent']);
        $this->assertSame(2048.0, $attrs['ram_used_mb']);
        $this->assertSame(8192.0, $attrs['ram_total_mb']);
        $this->assertSame(512.0, $attrs['swap_used_mb']);
        $this->assertSame(4096.0, $attrs['swap_total_mb']);
        $this->assertSame('1.20 0.80 0.50', $attrs['load_avg']);
    }

    public function test_metric_attributes_handle_missing_swap(): void
    {
        $data = ServerMetricsScript::parseOutput("RAM_USED=100\nRAM_TOTAL=1000\nSWAP_USED=0\nSWAP_TOTAL=0\n");
        $attrs = ServerMetricsScript::metricAttributes($data);

        $this->assertSame(0.0, $attrs['swap_used_mb']);
        $this->assertSame(0.0, $attrs['swap_total_mb']);
    }
}
