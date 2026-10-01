<?php

namespace Tests\Unit;

use App\Services\ServerProviderDetector;
use PHPUnit\Framework\TestCase;

class ServerProviderDetectorTest extends TestCase
{
    public function test_detects_common_hostnames(): void
    {
        $d = new ServerProviderDetector;

        $this->assertSame('digitalocean', $d->detect('ubuntu@123.nip.io.digitalocean.com', tryReverseDns: false)['provider'] ?? null);
        $this->assertSame('contabo', $d->detect('vmi123456.contaboserver.net', tryReverseDns: false)['provider'] ?? null);
        $this->assertSame('hetzner', $d->detect('static.1.2.3.4.clients.your-server.de', tryReverseDns: false)['provider'] ?? null);
        $this->assertSame('aws', $d->detect('ec2-1-2-3-4.compute-1.amazonaws.com', tryReverseDns: false)['provider'] ?? null);
        $this->assertNull($d->detect('app.mycompany.com', tryReverseDns: false));
        $this->assertNull($d->detect('203.0.113.10', tryReverseDns: false));
    }
}
