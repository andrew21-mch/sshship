<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployments', function (Blueprint $table): void {
            $table->string('deployed_sha', 40)->nullable()->after('log');
            $table->boolean('is_rollback')->default(false)->after('deployed_sha');
            $table->foreignId('rolled_back_to_id')->nullable()->constrained('deployments')->nullOnDelete()->after('is_rollback');
        });
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('rolled_back_to_id');
            $table->dropColumn(['deployed_sha', 'is_rollback']);
        });
    }
};
