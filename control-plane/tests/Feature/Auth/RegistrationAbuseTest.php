<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationAbuseTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_registration_creates_an_unverified_user_and_sends_verification(): void
    {
        Notification::fake();

        $this->post('/register', $this->registrationData('Élodie O’Connor', 'elodie@example.com') + [
            'accept_terms' => '1',
        ])->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'elodie@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_api_registration_requires_verification_before_issuing_api_access(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/register', $this->registrationData('Мария Иванова', 'maria@example.com'));

        $response->assertStatus(202)
            ->assertJsonMissingPath('token')
            ->assertJsonPath('message', 'Account created. Verify your email before signing in to the API.');

        $user = User::query()->where('email', 'maria@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        Notification::assertSentTo($user, VerifyEmailNotification::class);

        $this->postJson('/api/v1/login', [
            'email' => 'maria@example.com',
            'password' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    }

    public function test_unverified_users_cannot_access_protected_api_resources(): void
    {
        $user = User::factory()->unverified()->create();
        $token = $user->createToken('test', ['*'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_url_and_domain_names_are_rejected_on_both_registration_endpoints(): void
    {
        Notification::fake();

        $this->post('/register', $this->registrationData('Spam https://example.com now', 'web-spam@example.com') + [
            'accept_terms' => '1',
        ])->assertSessionHasErrors('name');

        $this->postJson('/api/v1/register', $this->registrationData('Спам-сообщение goo.su', 'api-spam@example.com'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_legitimate_unicode_names_are_accepted_by_both_registration_endpoints(): void
    {
        Notification::fake();

        $this->post('/register', $this->registrationData('李 小龍', 'lee@example.com') + [
            'accept_terms' => '1',
        ])->assertRedirect(route('verification.notice'));

        $this->postJson('/api/v1/register', $this->registrationData('Ольга Д’Артаньян', 'olga@example.com'))
            ->assertStatus(202);

        $this->assertDatabaseHas('users', ['name' => '李 小龍']);
        $this->assertDatabaseHas('users', ['name' => 'Ольга Д’Артаньян']);
    }

    public function test_web_registration_honeypot_rejects_filled_field_without_sending_mail(): void
    {
        Notification::fake();

        $this->post('/register', $this->registrationData('Jane Doe', 'bot@example.com') + [
            'accept_terms' => '1',
            'website' => 'https://spam.example',
        ])->assertSessionHasErrors('website');

        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public function test_verification_email_does_not_include_the_user_controlled_display_name(): void
    {
        $user = User::factory()->create(['name' => 'Spam message goo.su']);
        $mail = (new VerifyEmailNotification)->toMail($user);

        $this->assertIsArray($mail->view);
        $html = view($mail->view['html'], $mail->viewData)->render();
        $text = view($mail->view['text'], $mail->viewData)->render();

        $this->assertStringNotContainsString($user->name, $html);
        $this->assertStringNotContainsString($user->name, $text);
    }

    public function test_registration_is_limited_to_five_attempts_per_ip_on_the_api(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/register', $this->registrationData('https://invalid.example', "api-{$attempt}@example.com"))
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/register', $this->registrationData('https://invalid.example', 'api-sixth@example.com'))
            ->assertTooManyRequests();
    }

    public function test_registration_is_limited_to_five_attempts_per_ip_on_the_website(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/register', $this->registrationData('https://invalid.example', "web-{$attempt}@example.com") + [
                'accept_terms' => '1',
            ])->assertSessionHasErrors('name');
        }

        $this->post('/register', $this->registrationData('https://invalid.example', 'web-sixth@example.com') + [
            'accept_terms' => '1',
        ])->assertStatus(429);
    }

    public function test_registration_global_limit_applies_across_distinct_ips(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$attempt])
                ->postJson('/api/v1/register', $this->registrationData('https://invalid.example', "global-{$attempt}@example.com"))
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.21'])
            ->postJson('/api/v1/register', $this->registrationData('https://invalid.example', 'global-21@example.com'))
            ->assertTooManyRequests();
    }

    public function test_registration_email_limit_applies_across_distinct_ips(): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.$attempt])
                ->postJson('/api/v1/register', $this->registrationData('https://invalid.example', 'same@example.com'))
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
            ->postJson('/api/v1/register', $this->registrationData('https://invalid.example', 'same@example.com'))
            ->assertTooManyRequests();
    }

    public function test_verification_resends_have_a_separate_per_user_limit(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user);
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->post(route('verification.send'))->assertRedirect();
        }

        $this->post(route('verification.send'))->assertStatus(429);
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 3);
    }

    public function test_verification_resends_have_a_separate_per_ip_limit(): void
    {
        Notification::fake();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->actingAs(User::factory()->unverified()->create())
                ->post(route('verification.send'))
                ->assertRedirect();
        }

        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('verification.send'))
            ->assertStatus(429);
    }

    public function test_verification_resends_have_a_separate_global_limit(): void
    {
        Notification::fake();

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->actingAs(User::factory()->unverified()->create())
                ->post(route('verification.send'))
                ->assertRedirect();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.31'])
            ->actingAs(User::factory()->unverified()->create())
            ->post(route('verification.send'))
            ->assertStatus(429);
    }

    public function test_registration_abuse_report_is_dry_run_and_uses_multiple_signals(): void
    {
        $candidate = User::factory()->unverified()->create([
            'name' => 'Spam message goo.su',
            'created_at' => '2026-10-24 12:00:00',
        ]);
        User::factory()->unverified()->create([
            'name' => 'Legitimate User',
            'created_at' => '2026-10-24 12:00:00',
        ]);
        User::factory()->create([
            'name' => 'Verified https://example.test',
            'created_at' => '2026-10-24 12:00:00',
        ]);

        $this->artisan('users:registration-abuse-report', [
            '--from' => '2026-10-23 00:00:00',
            '--to' => '2026-10-27 00:00:00',
        ])
            ->expectsOutputToContain($candidate->email)
            ->expectsOutputToContain('No accounts or related records were changed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $candidate->id]);
    }

    /**
     * @return array{name: string, email: string, password: string, password_confirmation: string}
     */
    private function registrationData(string $name, string $email): array
    {
        return [
            'name' => $name,
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }
}
