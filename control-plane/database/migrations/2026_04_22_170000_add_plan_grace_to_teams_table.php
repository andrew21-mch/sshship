<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            // When a paid plan expires, we keep data for a grace window before enforcing cleanup/restrictions.
            $table->timestamp('plan_grace_ends_at')->nullable()->after('plan_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('plan_grace_ends_at');
        });
    }
};

