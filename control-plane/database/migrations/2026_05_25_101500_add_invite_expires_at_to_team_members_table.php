<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_members', function (Blueprint $table): void {
            $table->timestamp('invite_expires_at')->nullable()->after('invite_email');
        });

        DB::table('team_members')
            ->whereNotNull('invite_token')
            ->whereNull('accepted_at')
            ->update([
                'invite_expires_at' => now()->addDays(7),
            ]);
    }

    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $table): void {
            $table->dropColumn('invite_expires_at');
        });
    }
};
