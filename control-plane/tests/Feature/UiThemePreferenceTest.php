<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiThemePreferenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_can_update_theme_via_profile_endpoint(): void
    {
        $user = User::factory()->create(['ui_theme' => 'system']);

        $this->actingAs($user)
            ->putJson(route('profile.theme'), ['ui_theme' => 'light'])
            ->assertOk()
            ->assertJsonPath('ui_theme', 'light');

        $this->assertSame('light', $user->fresh()->ui_theme);
        $this->assertSame('light', $user->fresh()->uiTheme());
    }

    public function test_rejects_invalid_theme(): void
    {
        $user = User::factory()->create(['ui_theme' => 'dark']);

        $this->actingAs($user)
            ->putJson(route('profile.theme'), ['ui_theme' => 'neon'])
            ->assertJsonFragment(['message' => 'The selected ui theme is invalid.']);

        $this->assertSame('dark', $user->fresh()->ui_theme);
    }
}
