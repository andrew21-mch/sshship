<?php

namespace Tests\Unit;

use App\Services\ServerRuntimeInspect;
use PHPUnit\Framework\TestCase;

class DockerSizeParseTest extends TestCase
{
    public function test_parses_rw_and_virtual(): void
    {
        $parsed = ServerRuntimeInspect::parseDockerSize('1.2GB (virtual 2.5GB)');
        $this->assertSame('1.2GB', $parsed['size_rw']);
        $this->assertSame('2.5GB', $parsed['size_virtual']);
        $this->assertSame((int) round(1.2 * 1024 ** 3), $parsed['size_rw_bytes']);
        $this->assertSame((int) round(2.5 * 1024 ** 3), $parsed['size_virtual_bytes']);
    }

    public function test_parses_zero_bytes(): void
    {
        $parsed = ServerRuntimeInspect::parseDockerSize('0B (virtual 132MB)');
        $this->assertSame('0B', $parsed['size_rw']);
        $this->assertSame('132MB', $parsed['size_virtual']);
        $this->assertSame(0, $parsed['size_rw_bytes']);
        $this->assertSame(132 * 1024 ** 2, $parsed['size_virtual_bytes']);
    }
}
