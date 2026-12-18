<?php

namespace Tests\Feature\Auth;

use App\Mail\SimpleAlertMail;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TwoFactorResetTest extends TestCase
{
    use RefreshDatabase;

    private function userWith2fa(array $attrs = []): User
    {
        $user = User::factory()->create(array_merge([
            'email_verified_at' => now(),
            'password'          => 'secret-password',
        ], $attrs));

        $user->forceFill([
            'two_factor_secret'         => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['AAAA-BBBB'])),
            'two_factor_confirmed_at'   => now(),
        ])->save();

        return $user;
    }

    private function admin(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'password'          => 'admin-password',
            'is_admin'          => true,
        ]);
    }

    public function test_admin_can_reset_another_users_2fa(): void
    {
        Mail::fake();
        $admin  = $this->admin();
        $target = $this->userWith2fa();

        $this->actingAs($admin)
            ->post(route('admin.users.two-factor-reset', $target), [
                'admin_password' => 'admin-password',
                'reason'         => 'Lost phone, verified via support ticket',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $target->refresh();
        $this->assertFalse($target->hasTwoFactorEnabled());
        $this->assertNull($target->two_factor_recovery_codes);

        $this->assertTrue(AuditLog::where('event', 'auth.two_factor_reset')->exists());
        Mail::assertSent(SimpleAlertMail::class, fn ($m) => $m->hasTo($target->email));
    }

    public function test_admin_user_page_shows_reset_form(): void
    {
        $target = $this->userWith2fa();

        $this->actingAs($this->admin())
            ->get(route('admin.users.show', $target))
            ->assertOk()
            ->assertSee('Reset 2FA');
    }

    public function test_reset_requires_admin_password(): void
    {
        $admin  = $this->admin();
        $target = $this->userWith2fa();

        $this->actingAs($admin)
            ->post(route('admin.users.two-factor-reset', $target), [
                'admin_password' => 'wrong',
                'reason'         => 'Lost phone',
            ])
            ->assertSessionHasErrors('admin_password');

        $this->assertTrue($target->refresh()->hasTwoFactorEnabled());
    }

    public function test_admin_cannot_reset_own_2fa_from_panel(): void
    {
        $admin = $this->userWith2fa(['is_admin' => true, 'password' => 'admin-password']);

        $this->actingAs($admin)
            ->post(route('admin.users.two-factor-reset', $admin), [
                'admin_password' => 'admin-password',
                'reason'         => 'Lost phone',
            ])
            ->assertSessionHas('error');

        $this->assertTrue($admin->refresh()->hasTwoFactorEnabled());
    }

    public function test_non_admin_cannot_reset(): void
    {
        $user   = User::factory()->create(['email_verified_at' => now(), 'password' => 'pw-12345678']);
        $target = $this->userWith2fa();

        $this->actingAs($user)
            ->post(route('admin.users.two-factor-reset', $target), [
                'admin_password' => 'pw-12345678',
                'reason'         => 'Lost phone',
            ])
            ->assertStatus(403);

        $this->assertTrue($target->refresh()->hasTwoFactorEnabled());
    }

    public function test_cli_break_glass_reset(): void
    {
        Mail::fake();
        $admin = $this->userWith2fa(['is_admin' => true]);

        $this->artisan('sshship:2fa-reset', [
            'email'    => strtoupper($admin->email),
            '--reason' => 'Sole admin lost phone',
            '--force'  => true,
        ])->assertSuccessful();

        $this->assertFalse($admin->refresh()->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::where('event', 'auth.two_factor_reset')->exists());
    }

    public function test_cli_requires_reason_when_non_interactive(): void
    {
        $user = $this->userWith2fa();

        $this->artisan('sshship:2fa-reset', ['email' => $user->email, '--force' => true, '--no-interaction' => true])
            ->assertFailed();

        $this->assertTrue($user->refresh()->hasTwoFactorEnabled());
    }
}
