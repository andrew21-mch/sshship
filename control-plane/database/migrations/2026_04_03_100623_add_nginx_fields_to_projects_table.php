<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->boolean('nginx_enabled')->default(false)->after('build_commands');
            $table->string('nginx_domain')->nullable()->after('nginx_enabled');
            $table->text('nginx_config')->nullable()->after('nginx_domain');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['nginx_enabled', 'nginx_domain', 'nginx_config']);
        });
    }
};
