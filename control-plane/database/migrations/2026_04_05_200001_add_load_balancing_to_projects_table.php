<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('load_balance_enabled')->default(false)->after('nginx_config');
            $table->foreignId('load_balance_entry_server_id')->nullable()->after('load_balance_enabled')->constrained('servers')->nullOnDelete();
            $table->unsignedSmallInteger('load_balance_backend_port')->default(80)->after('load_balance_entry_server_id');
            $table->boolean('load_balance_sticky')->default(false)->after('load_balance_backend_port');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('load_balance_entry_server_id');
            $table->dropColumn(['load_balance_enabled', 'load_balance_backend_port', 'load_balance_sticky']);
        });
    }
};
