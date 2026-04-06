<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('terms_accepted_at')->nullable()->after('email_verified_at');
            $table->timestamp('privacy_accepted_at')->nullable()->after('terms_accepted_at');
            $table->string('legal_accepted_ip', 64)->nullable()->after('privacy_accepted_at');
            $table->string('legal_accepted_user_agent', 255)->nullable()->after('legal_accepted_ip');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'terms_accepted_at',
                'privacy_accepted_at',
                'legal_accepted_ip',
                'legal_accepted_user_agent',
            ]);
        });
    }
};

