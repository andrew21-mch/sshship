<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_browser_language_french_renders_french_pages(): void
    {
        $this->get('/login', ['Accept-Language' => 'fr-FR,fr;q=0.9,en;q=0.5'])
            ->assertOk()
            ->assertSee('Mot de passe oublié ?')
            ->assertSee('lang="fr"', false);

        $this->get('/pricing', ['Accept-Language' => 'fr'])
            ->assertOk()
            ->assertSee('Questions fréquentes')
            ->assertSee('Puis-je payer dans ma devise locale ?');
    }

    public function test_default_is_english_and_francophone_country_header_picks_french(): void
    {
        $this->get('/login', ['Accept-Language' => 'en-US'])->assertSee('Forgot password?');
        $this->get('/login', ['Accept-Language' => '', 'CF-IPCountry' => 'SN'])->assertSee('Mot de passe oublié ?');
    }

    public function test_switch_saves_cookie_and_user_preference(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get('/locale/fr')->assertRedirect()->assertCookie('locale', 'fr', false);
        $this->assertSame('fr', $user->fresh()->locale);

        $this->get('/locale/xx')->assertNotFound();
    }

    public function test_renewal_reminder_is_written_in_owner_language(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['email_verified_at' => now(), 'locale' => 'fr']);
        Team::query()->create([
            'owner_id' => $owner->id, 'name' => 'Acme', 'slug' => 'acme-'.Str::random(5),
            'plan' => 'starter', 'plan_expires_at' => now()->addHours(20),
        ]);

        $this->artisan('billing:renewal-reminders')->assertSuccessful();

        Mail::assertSent(SimpleAlertMail::class, fn (SimpleAlertMail $m) => str_contains($m->subjectLine, 'expire demain')
            && $m->locale === 'fr');
        $this->assertSame('en', app()->getLocale()); // restored after the run
    }
}
