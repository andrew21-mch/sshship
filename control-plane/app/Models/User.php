<?php

namespace App\Models;

use App\Services\PlanLimits;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail, HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'alert_email',
        'password',
        'current_team_id',
        'is_admin',
        'infra_email_enabled',
        'infra_email_digest_minutes',
        'unreachable_alert_cooldown_minutes',
        'alert_channel_email',
        'locale',
        'alert_channel_telegram',
        'alert_channel_whatsapp',
        'alert_channel_slack',
        'alert_channel_discord',
        'alert_slack_webhook',
        'alert_discord_webhook',
        'alert_channel_pagerduty',
        'alert_pagerduty_routing_key',
        'alert_channel_opsgenie',
        'alert_opsgenie_api_key',
        'alert_opsgenie_responders',
        'alert_channel_webhook',
        'alert_outbound_webhook',
        'alert_channel_sms',
        'alert_channel_push',
        'alert_sms_phone',
        'alert_critical_min_severity',
        'alert_push_min_severity',
        'alert_push_recoveries',
        'alert_mute_until',
        'weekly_report_email_enabled',
        'login_alert_email_enabled',
        'ui_theme',
        'plan',
        'plan_expires_at',
        'deployments_this_month',
        'deployments_month',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'alert_pagerduty_routing_key',
        'alert_opsgenie_api_key',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'        => 'datetime',
            'two_factor_confirmed_at'  => 'datetime',
            'plan_expires_at'          => 'datetime',
            'deployments_month'        => 'date',
            'password'                 => 'hashed',
            'is_admin'                 => 'boolean',
            'infra_email_enabled'           => 'boolean',
            'infra_email_digest_minutes'    => 'integer',
            'unreachable_alert_cooldown_minutes' => 'integer',
            'alert_channel_email'           => 'boolean',
            'alert_channel_slack'           => 'boolean',
            'alert_channel_discord'         => 'boolean',
            'alert_channel_pagerduty'       => 'boolean',
            'alert_channel_opsgenie'        => 'boolean',
            'alert_channel_webhook'         => 'boolean',
            'alert_channel_sms'             => 'boolean',
            'alert_channel_push'            => 'boolean',
            'alert_push_recoveries'         => 'boolean',
            'alert_channel_telegram'        => 'boolean',
            'alert_channel_whatsapp'        => 'boolean',
            'alert_mute_until'              => 'datetime',
            'weekly_report_email_enabled'   => 'boolean',
            'login_alert_email_enabled'     => 'boolean',
        ];
    }

    /** Mail and notifications sent to this user use their language (Laravel HasLocalePreference). */
    public function preferredLocale(): string
    {
        $l = (string) ($this->locale ?? '');

        return in_array($l, (array) config('stackpilot.locales', ['en']), true) ? $l : (string) config('app.locale', 'en');
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    /**
     * Email used for monitoring / ops alerts. Falls back to the account email.
     */
    public function alertEmail(): ?string
    {
        $custom = is_string($this->alert_email) ? trim($this->alert_email) : '';
        if ($custom !== '') {
            return $custom;
        }

        $account = is_string($this->email) ? trim($this->email) : '';

        return $account !== '' ? $account : null;
    }

    /** @return 'light'|'dark'|'system' */
    public function uiTheme(): string
    {
        $theme = strtolower(trim((string) ($this->ui_theme ?? 'system')));

        return in_array($theme, ['light', 'dark', 'system'], true) ? $theme : 'system';
    }

    public function planLimits(): PlanLimits
    {
        return PlanLimits::for($this);
    }

    public function planLabel(): string
    {
        return PlanLimits::for($this)->planLabel();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return ! is_null($this->two_factor_confirmed_at) && ! is_null($this->two_factor_secret);
    }

    public function twoFactorRecoveryCodes(): array
    {
        if (! $this->two_factor_recovery_codes) {
            return [];
        }
        return json_decode(decrypt($this->two_factor_recovery_codes), true) ?? [];
    }

    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function teamMemberships(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function ownedTeams(): HasMany
    {
        return $this->hasMany(Team::class, 'owner_id');
    }

    public function currentTeam(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Team::class, 'current_team_id');
    }

    /** All teams this user belongs to (owner or member) */
    public function teams()
    {
        return Team::whereHas('members', fn ($q) => $q->where('user_id', $this->id)->whereNotNull('accepted_at'))
            ->orWhere('owner_id', $this->id)
            ->get();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function roleInTeam(Team $team): ?string
    {
        if ($team->owner_id === $this->id) {
            return TeamMember::ROLE_OWNER;
        }
        return TeamMember::query()
            ->where('team_id', $team->id)
            ->where('user_id', $this->id)
            ->whereNotNull('accepted_at')
            ->value('role');
    }
}
