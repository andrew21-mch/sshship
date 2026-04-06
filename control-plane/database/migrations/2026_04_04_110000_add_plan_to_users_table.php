<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('plan', 20)->default('free')->after('email');
            $table->timestamp('plan_expires_at')->nullable()->after('plan');
            // track monthly deployment usage (reset 1st of every month)
            $table->unsignedInteger('deployments_this_month')->default(0)->after('plan_expires_at');
            $table->date('deployments_month')->nullable()->after('deployments_this_month');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['plan', 'plan_expires_at', 'deployments_this_month', 'deployments_month']);
        });
    }
};
