<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->index(['user_id', 'team_id']);
        });

        Schema::table('servers', function (Blueprint $table) {
            $table->foreignId('server_group_id')
                ->nullable()
                ->after('team_id')
                ->constrained('server_groups')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('server_group_id');
        });
        Schema::dropIfExists('server_groups');
    }
};
