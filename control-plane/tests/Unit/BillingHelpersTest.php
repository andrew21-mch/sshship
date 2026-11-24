<?php

namespace Tests\Unit;

use App\Services\Billing\Gateways\DLocalGateway;
use App\Services\Billing\Gateways\PawaPayGateway;
use App\Services\Billing\LocalPricing;
use App\Support\Markets;
use Tests\TestCase;

class BillingHelpersTest extends TestCase
{
    public function test_phone_normalisation(): void
    {
        $this->assertSame('237680000000', Markets::normalizePhone('680000000', 'CM'));
        $this->assertSame('237680000000', Markets::normalizePhone('+237 6 80 00 00 00', 'CM'));
        $this->assertSame('237680000000', Markets::normalizePhone('00237680000000', 'CM'));
        $this->assertSame('254712345678', Markets::normalizePhone('0712 345 678', 'KE'));
        $this->assertSame('2250701020304', Markets::normalizePhone('07 01 02 03 04', 'CI')); // CI keeps its leading 0
        $this->assertSame('2348031234567', Markets::normalizePhone('08031234567', 'NG'));
        $this->assertNull(Markets::normalizePhone('12345', 'CM'));
        $this->assertNull(Markets::normalizePhone('', 'CM'));
    }

    public function test_clean_rounding(): void
    {
        $this->assertSame(2900.0, LocalPricing::roundClean(2826.4, 'XAF'));
        $this->assertSame(650.0, LocalPricing::roundClean(647.5, 'KES'));
        $this->assertSame(7800.0, LocalPricing::roundClean(7712.0, 'NGN'));
        $this->assertSame(65.0, LocalPricing::roundClean(64.2, 'GHS'));
        $this->assertSame(4.5, LocalPricing::roundClean(4.5, 'EUR'));
    }

    public function test_pawapay_formatting(): void
    {
        $this->assertSame('3000', PawaPayGateway::formatAmount(3000.0, 'XAF'));
        $this->assertSame('64.5', PawaPayGateway::formatAmount(64.5, 'GHS'));
        $this->assertSame('65', PawaPayGateway::formatAmount(65.0, 'GHS'));
        $this->assertSame('sshship Starter', PawaPayGateway::customerMessage('sshship – Starter!'));
        $this->assertSame('sshship plan', PawaPayGateway::customerMessage('-'));
        $this->assertLessThanOrEqual(22, strlen(PawaPayGateway::customerMessage(str_repeat('abc ', 20))));
    }

    public function test_dlocal_notification_signature(): void
    {
        config([
            'stackpilot.billing.dlocal_login' => 'login',
            'stackpilot.billing.dlocal_trans_key' => 'trans',
            'stackpilot.billing.dlocal_secret_key' => 'secret',
        ]);
        $date = '2026-11-24T10:00:00.000Z';
        $body = '{"id":"D-1","status":"PAID"}';
        $sig = hash_hmac('sha256', 'login'.$date.$body, 'secret');

        $g = new DLocalGateway();
        $this->assertTrue($g->verifyNotification('V2-HMAC-SHA256, Signature: '.$sig, $date, $body));
        $this->assertFalse($g->verifyNotification('V2-HMAC-SHA256, Signature: '.$sig, $date, $body.' '));
        $this->assertFalse($g->verifyNotification('', $date, $body));
    }
}
