<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('stripe_id')->nullable()->index()->after('slug');
            $table->string('pm_type')->nullable()->after('stripe_id');
            $table->string('pm_last_four', 4)->nullable()->after('pm_type');
            $table->timestamp('trial_ends_at')->nullable()->after('pm_last_four');
            $table->string('plan', 20)->default('free')->after('trial_ends_at');
            $table->timestamp('plan_expires_at')->nullable()->after('plan');
            $table->unsignedInteger('deployments_this_month')->default(0)->after('plan_expires_at');
            $table->date('deployments_month')->nullable()->after('deployments_this_month');
        });
    }

    public function down(): void
    {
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
};
