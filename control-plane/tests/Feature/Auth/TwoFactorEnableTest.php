<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorEnableTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_enable_two_factor_and_it_persists(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user);

        // Visit setup page to generate + store secret in session.
        $this->get('/two-factor')->assertOk();

        /** @var string $secret */
        $secret = session('2fa_setup_secret');
        $this->assertIsString($secret);
        $this->assertNotSame('', $secret);

        $g2fa = new Google2FA();
        $code = $g2fa->getCurrentOtp($secret);

        $res = $this->post('/two-factor/enable', ['code' => $code]);
        $res->assertRedirect('/two-factor');

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNotNull($user->two_factor_confirmed_at);
    }
}

