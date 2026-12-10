<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class OAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_oauth_links_existing_user_by_email(): void
    {
        $u = User::factory()->create([
            'email' => 'linkme@example.com',
            'email_verified_at' => now(),
        ]);

        $socialUser = (new SocialiteUser)
            ->setRaw(['email_verified' => true])
            ->map([
                'id' => 'google-123',
                'email' => 'linkme@example.com',
                'name' => 'Link Me',
                'avatar' => 'https://example.com/a.png',
            ]);

        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $res = $this->get('/auth/google/callback');

        $res->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $u->id,
            'provider' => 'google',
            'provider_user_id' => 'google-123',
            'email' => 'linkme@example.com',
        ]);
    }

    public function test_github_oauth_links_existing_user_by_email(): void
    {
        $u = User::factory()->create([
            'email' => 'octo@example.com',
            'email_verified_at' => now(),
        ]);

        // Real GitHub /user payload shape: no verified flag. Socialite sets the email
        // from /user/emails only when it is the primary verified address.
        $socialUser = (new SocialiteUser)
            ->setRaw(['id' => 4242, 'login' => 'octo', 'email' => 'octo@example.com'])
            ->map([
                'id' => '4242',
                'nickname' => 'octo',
                'email' => 'octo@example.com',
                'name' => 'Octo Cat',
            ]);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with('github')->andReturn($provider);

        $this->get('/auth/github/callback')->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($u);
        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $u->id,
            'provider' => 'github',
            'provider_user_id' => '4242',
        ]);
    }

    public function test_github_oauth_without_verified_email_does_not_link_existing_user(): void
    {
        User::factory()->create(['email' => 'octo@example.com']);

        // No primary verified email on GitHub: Socialite returns a null email.
        $socialUser = (new SocialiteUser)
            ->setRaw(['id' => 4243, 'login' => 'octo2', 'email' => null])
            ->map(['id' => '4243', 'nickname' => 'octo2', 'email' => null]);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with('github')->andReturn($provider);

        $this->get('/auth/github/callback')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseMissing('oauth_accounts', ['provider_user_id' => '4243']);
    }

    public function test_oauth_creates_new_user_when_no_match(): void
    {
        $socialUser = (new SocialiteUser)
            ->setRaw(['email_verified' => true])
            ->map([
                'id' => 'google-999',
                'email' => 'newuser@example.com',
                'name' => 'New User',
            ]);

        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $res = $this->get('/auth/google/callback');

        $res->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'newuser@example.com')->first();
        $this->assertNotNull($user);

        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-999',
            'email' => 'newuser@example.com',
        ]);
    }

    public function test_oauth_does_not_provision_a_new_user_with_unverified_provider_email(): void
    {
        Notification::fake();

        $socialUser = (new SocialiteUser)
            ->setRaw(['email_verified' => false])
            ->map([
                'id' => 'google-unverified',
                'email' => 'unverified@example.com',
                'name' => 'Unverified User',
            ]);

        $provider = Mockery::mock();
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('users', ['email' => 'unverified@example.com']);
        Notification::assertNothingSent();
    }
}
