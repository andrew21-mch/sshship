<?php

namespace Tests\Feature\Auth;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TeamSsoConnection;
use App\Models\User;
use App\Services\Sso\TeamSsoService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TeamSsoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_sso_prompt_redirects_to_observatory_when_configured(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);

        $this->get(route('sso.prompt'))
            ->assertRedirect('https://observatory.example.test/login?sso=1');
    }

    public function test_business_owner_sso_settings_redirect_to_observatory(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);
        [$owner, $team] = $this->businessWorkspace();

        $this->actingAs($owner)
            ->get(route('teams.sso.edit', $team))
            ->assertRedirect('https://observatory.example.test/settings/sso?team='.$team->id);
    }

    public function test_business_owner_can_configure_sso_via_api(): void
    {
        [$owner, $team] = $this->businessWorkspace();
        $token = $owner->createToken('observatory', ['*'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/teams/'.$team->id.'/sso', [
                'name' => 'Acme Okta',
                'provider' => 'okta',
                'issuer' => 'https://idp.example.com',
                'client_id' => 'client-1',
                'client_secret' => 'super-secret-value',
                'allowed_email_domains' => 'acme.com',
                'default_role' => 'developer',
            ])
            ->assertCreated()
            ->assertJsonPath('connection.provider', 'okta');

        $this->assertDatabaseHas('team_sso_connections', [
            'team_id' => $team->id,
            'provider' => 'okta',
            'enabled' => 0,
        ]);
    }

    public function test_pro_plan_cannot_configure_sso_via_api(): void
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'plan' => 'pro',
        ]);
        $team = Team::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Pro Co',
            'slug' => 'pro-co',
            'plan' => 'pro',
        ]);
        $owner->update(['current_team_id' => $team->id]);
        $token = $owner->createToken('observatory', ['*'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/teams/'.$team->id.'/sso', [
                'name' => 'Nope',
                'provider' => 'oidc',
                'issuer' => 'https://idp.example.com',
                'client_id' => 'client-1',
                'client_secret' => 'secret',
                'allowed_email_domains' => 'acme.com',
                'default_role' => 'developer',
            ])
            ->assertStatus(422);
    }

    public function test_password_login_blocked_when_sso_enforced(): void
    {
        [$owner, $team] = $this->businessWorkspace('owner@acme.com');
        $this->enableSso($team, enforceSso: true);

        $this->post(route('login'), [
            'email' => 'owner@acme.com',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_password_login_allowed_for_non_allowlisted_email(): void
    {
        [$owner, $team] = $this->businessWorkspace('owner@acme.com');
        $contractor = User::factory()->create([
            'email' => 'contractor@gmail.com',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
        ]);
        TeamMember::query()->create([
            'team_id' => $team->id,
            'user_id' => $contractor->id,
            'role' => TeamMember::ROLE_DEVELOPER,
            'accepted_at' => now(),
        ]);
        $this->enableSso($team, enforceSso: true);

        $this->post(route('login'), [
            'email' => 'contractor@gmail.com',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($contractor);
    }

    public function test_complete_login_jit_provisions_and_links_identity(): void
    {
        [, $team] = $this->businessWorkspace();
        $connection = $this->enableSso($team, jit: true);

        $user = app(TeamSsoService::class)->completeLogin($connection, [
            'sub' => 'idp-sub-1',
            'email' => 'newhire@acme.com',
            'email_verified' => true,
            'name' => 'New Hire',
        ]);

        $this->assertSame('newhire@acme.com', $user->email);
        $this->assertSame($team->id, $user->current_team_id);
        $this->assertDatabaseHas('team_sso_identities', [
            'team_sso_connection_id' => $connection->id,
            'user_id' => $user->id,
            'subject' => 'idp-sub-1',
        ]);
        $this->assertDatabaseHas('team_members', [
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role' => 'developer',
        ]);
    }

    public function test_complete_login_rejects_disallowed_domain(): void
    {
        [, $team] = $this->businessWorkspace();
        $connection = $this->enableSso($team);

        $this->expectException(ValidationException::class);

        app(TeamSsoService::class)->completeLogin($connection, [
            'sub' => 'x',
            'email' => 'outsider@evil.com',
            'email_verified' => true,
        ]);
    }

    public function test_complete_login_requires_invite_when_jit_disabled(): void
    {
        [, $team] = $this->businessWorkspace();
        $connection = $this->enableSso($team, jit: false);

        try {
            app(TeamSsoService::class)->completeLogin($connection, [
                'sub' => 'x',
                'email' => 'needinvite@acme.com',
                'email_verified' => true,
            ]);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('invite', collect($e->errors())->flatten()->first() ?? '');
        }
    }

    public function test_ambiguous_email_domain_requires_workspace_slug(): void
    {
        config(['stackpilot.observatory_url' => '']);

        [, $teamA] = $this->businessWorkspace('a@shared.com', 'team-a', 'team-a');
        [, $teamB] = $this->businessWorkspace('b@shared.com', 'team-b', 'team-b');
        $this->enableSso($teamA, domains: ['shared.com']);
        $this->enableSso($teamB, domains: ['shared.com']);

        $this->postJson('/api/v1/sso/start', ['email' => 'anyone@shared.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        Http::fake([
            'https://idp.example.com/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://idp.example.com',
                'authorization_endpoint' => 'https://idp.example.com/authorize',
                'token_endpoint' => 'https://idp.example.com/token',
                'jwks_uri' => 'https://idp.example.com/jwks',
            ]),
        ]);

        $this->postJson('/api/v1/sso/start', ['workspace' => 'team-a'])
            ->assertOk()
            ->assertJsonStructure(['authorization_url']);
    }

    public function test_sso_callback_rejects_expired_state(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);

        $this->get(route('sso.callback', ['state' => 'missing', 'code' => 'abc']))
            ->assertRedirect();
        $this->assertStringContainsString(
            'observatory.example.test/login?sso=1',
            (string) $this->get(route('sso.callback', ['state' => 'missing', 'code' => 'abc']))->headers->get('Location')
        );
    }

    public function test_sso_callback_completes_login_with_oidc_http_fakes(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);
        [, $team] = $this->businessWorkspace();
        $connection = $this->enableSso($team);

        [$privatePem, $jwk] = $this->generateRsaJwk();
        $nonce = 'n1';
        $now = time();
        $idToken = $this->signRs256($privatePem, ['alg' => 'RS256', 'kid' => 'k1'], [
            'iss' => 'https://idp.example.com',
            'aud' => 'client-1',
            'sub' => 'sub-99',
            'nonce' => $nonce,
            'iat' => $now,
            'exp' => $now + 300,
            'email' => 'sso-user@acme.com',
            'email_verified' => true,
            'name' => 'SSO User',
        ]);

        Http::fake([
            'https://idp.example.com/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://idp.example.com',
                'authorization_endpoint' => 'https://idp.example.com/authorize',
                'token_endpoint' => 'https://idp.example.com/token',
                'jwks_uri' => 'https://idp.example.com/jwks',
            ]),
            'https://idp.example.com/token' => Http::response([
                'id_token' => $idToken,
                'access_token' => 'atok',
                'token_type' => 'Bearer',
            ]),
            'https://idp.example.com/jwks' => Http::response([
                'keys' => [$jwk],
            ]),
        ]);

        Cache::put('sso.oidc.test-state', [
            'connection_id' => $connection->id,
            'nonce' => $nonce,
            'code_verifier' => 'v1',
            'client' => 'observatory',
            'next' => '/',
        ], now()->addMinutes(5));

        $response = $this->get(route('sso.callback', ['state' => 'test-state', 'code' => 'auth-code']));
        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('observatory.example.test/auth/handoff?', $location);
        $this->assertStringContainsString('code=', $location);

        $user = User::query()->where('email', 'sso-user@acme.com')->first();
        $this->assertNotNull($user);
        $this->assertDatabaseHas('team_sso_identities', [
            'subject' => 'sub-99',
            'user_id' => $user->id,
        ]);
    }

    public function test_enforce_2fa_blocks_dashboard_until_setup(): void
    {
        [$owner, $team] = $this->businessWorkspace('owner@acme.com');
        $this->enableSso($team, enforce2fa: true);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertRedirect(route('two-factor.show'));
    }

    /**
     * @return array{0: User, 1: Team}
     */
    private function businessWorkspace(
        string $email = 'owner@acme.com',
        string $name = 'Acme',
        string $slug = 'acme',
    ): array {
        $owner = User::factory()->create([
            'email' => $email,
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'plan' => 'business',
        ]);
        $team = Team::query()->create([
            'owner_id' => $owner->id,
            'name' => $name,
            'slug' => $slug,
            'plan' => 'business',
        ]);
        $owner->update(['current_team_id' => $team->id]);

        return [$owner->fresh(), $team];
    }

    private function enableSso(
        Team $team,
        bool $enforceSso = false,
        bool $enforce2fa = false,
        bool $jit = true,
        array $domains = ['acme.com'],
    ): TeamSsoConnection {
        return TeamSsoConnection::query()->create([
            'team_id' => $team->id,
            'name' => 'Test IdP',
            'provider' => 'oidc',
            'issuer' => 'https://idp.example.com',
            'client_id' => 'client-1',
            'client_secret' => 'secret-value',
            'allowed_email_domains' => $domains,
            'enabled' => true,
            'enforce_sso' => $enforceSso,
            'enforce_2fa' => $enforce2fa,
            'jit_provisioning' => $jit,
            'default_role' => 'developer',
        ]);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function generateRsaJwk(): array
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $privatePem);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);

        return [$privatePem, [
            'kty' => 'RSA',
            'kid' => 'k1',
            'use' => 'sig',
            'alg' => 'RS256',
            'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
            'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
        ]];
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>  $payload
     */
    private function signRs256(string $privatePem, array $header, array $payload): string
    {
        $h = rtrim(strtr(base64_encode(json_encode($header, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $p = rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $signed = $h.'.'.$p;
        $signature = '';
        openssl_sign($signed, $signature, $privatePem, OPENSSL_ALGO_SHA256);

        return $signed.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }
}
