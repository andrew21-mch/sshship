<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Cashier\Billable;

class Team extends Model
{
    use Billable;

    protected $fillable = [
        'owner_id',
        'name',
        'slug',
        'stripe_id',
        'pm_type',
        'pm_last_four',
        'trial_ends_at',
        'plan',
        'plan_expires_at',
        'plan_grace_ends_at',
        'deployments_this_month',
        'deployments_month',
        'renewal_reminders_enabled',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at'           => 'datetime',
            'plan_expires_at'         => 'datetime',
            'plan_grace_ends_at'      => 'datetime',
            'deployments_month'       => 'date',
            'renewal_reminders_enabled' => 'boolean',
            'renewal_reminder_for_expiry' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function ssoConnection(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TeamSsoConnection::class);
    }

    public function onCallSetting(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TeamOnCallSetting::class);
    }

    /** Stripe customer email (team bills under the owner’s email). */
    public function stripeEmail(): ?string
    {
        return $this->owner?->email;
    }

    public function stripeName(): ?string
    {
        return $this->name;
    }

    public function stripeMetadata(): ?array
    {
        return [
            'team_id'   => (string) $this->id,
            'owner_id'  => (string) $this->owner_id,
        ];
    }
}
