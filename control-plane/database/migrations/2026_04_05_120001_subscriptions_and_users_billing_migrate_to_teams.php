<?php

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('team_id')->nullable()->after('id');
        });

        foreach (User::query()->orderBy('id')->get() as $user) {
            $this->ensureOwnedTeam($user);
        }

        foreach (DB::table('subscriptions')->orderBy('id')->get() as $sub) {
            $teamId = Team::where('owner_id', $sub->user_id)->orderBy('id')->value('id');
            if ($teamId) {
                DB::table('subscriptions')->where('id', $sub->id)->update(['team_id' => $teamId]);
            }
        }

        foreach (User::query()->orderBy('id')->get() as $user) {
            $team = Team::where('owner_id', $user->id)->orderBy('id')->first();
            if (! $team) {
                continue;
            }

            $hasStripeOrPlan = $user->stripe_id
                || ($user->plan ?? 'free') !== 'free'
                || $user->plan_expires_at;

            if ($hasStripeOrPlan) {
                $team->update([
                    'stripe_id'               => $user->stripe_id,
                    'pm_type'                 => $user->pm_type,
                    'pm_last_four'            => $user->pm_last_four,
                    'trial_ends_at'           => $user->trial_ends_at,
                    'plan'                    => $user->plan ?? 'free',
                    'plan_expires_at'         => $user->plan_expires_at,
                    'deployments_this_month'  => $user->deployments_this_month ?? 0,
                    'deployments_month'       => $user->deployments_month,
                ]);
            }

            if (! $user->current_team_id) {
                $user->update(['current_team_id' => $team->id]);
            }
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'stripe_status']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('user_id');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
            $table->index(['team_id', 'stripe_status']);
        });

        foreach (DB::table('servers')->whereNull('team_id')->orderBy('id')->get() as $row) {
            $tid = User::where('id', $row->user_id)->value('current_team_id')
                ?? Team::where('owner_id', $row->user_id)->orderBy('id')->value('id');
            if ($tid) {
                DB::table('servers')->where('id', $row->id)->update(['team_id' => $tid]);
            }
        }

        foreach (DB::table('projects')->whereNull('team_id')->orderBy('id')->get() as $row) {
            $tid = User::where('id', $row->user_id)->value('current_team_id')
                ?? Team::where('owner_id', $row->user_id)->orderBy('id')->value('id');
            if ($tid) {
                DB::table('projects')->where('id', $row->id)->update(['team_id' => $tid]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['stripe_id']);
            $table->dropColumn([
                'stripe_id',
                'pm_type',
                'pm_last_four',
                'trial_ends_at',
            ]);
        });

        foreach (User::query()->get() as $user) {
            $user->update([
                'plan'                   => 'free',
                'plan_expires_at'        => null,
                'deployments_this_month' => 0,
                'deployments_month'      => null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('stripe_id')->nullable()->index();
            $table->string('pm_type')->nullable();
            $table->string('pm_last_four', 4)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'stripe_status']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->after('id');
        });

        foreach (DB::table('subscriptions')->orderBy('id')->get() as $sub) {
            $ownerId = Team::where('id', $sub->team_id)->value('owner_id');
            if ($ownerId) {
                DB::table('subscriptions')->where('id', $sub->id)->update(['user_id' => $ownerId]);
            }
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('team_id');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['user_id', 'stripe_status']);
        });

        foreach (Team::query()->orderBy('id')->get() as $team) {
            $owner = User::find($team->owner_id);
            if ($owner && $team->stripe_id) {
                $owner->update([
                    'stripe_id'               => $team->stripe_id,
                    'pm_type'                 => $team->pm_type,
                    'pm_last_four'            => $team->pm_last_four,
                    'trial_ends_at'           => $team->trial_ends_at,
                    'plan'                    => $team->plan,
                    'plan_expires_at'         => $team->plan_expires_at,
                    'deployments_this_month'  => $team->deployments_this_month,
                    'deployments_month'       => $team->deployments_month,
                ]);
            }
        }

        Schema::table('teams', function (Blueprint $table) {
            $table->dropIndex(['stripe_id']);
            $table->dropColumn([
                'stripe_id',
                'pm_type',
                'pm_last_four',
                'trial_ends_at',
                'plan',
                'plan_expires_at',
                'deployments_this_month',
                'deployments_month',
            ]);
        });
    }

    private function ensureOwnedTeam(User $user): void
    {
        if (Team::where('owner_id', $user->id)->exists()) {
            return;
        }

        $team = Team::create([
            'owner_id' => $user->id,
            'name'     => $user->name . "'s workspace",
            'slug'     => Str::slug('workspace-' . $user->id . '-' . Str::lower(Str::random(8))),
        ]);

        TeamMember::create([
            'team_id'     => $team->id,
            'user_id'     => $user->id,
            'role'        => TeamMember::ROLE_OWNER,
            'accepted_at' => now(),
        ]);
    }
};
