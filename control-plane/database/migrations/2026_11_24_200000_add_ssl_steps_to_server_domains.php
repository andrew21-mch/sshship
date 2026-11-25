<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_domains', function (Blueprint $table) {
            // Live progress of the last "Issue SSL" run: [{key, status, output, error, started_at, finished_at}]
            $table->json('ssl_steps')->nullable()->after('ssl_log');
        });
    }

    public function down(): void
    {
        Schema::table('server_domains', function (Blueprint $table) {
            $table->dropColumn('ssl_steps');
        });
    }
};
