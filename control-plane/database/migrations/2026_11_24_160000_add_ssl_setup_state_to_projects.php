<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // idle | issuing | active | failed — drives the SSL setup panel.
            $table->string('ssl_setup_status', 16)->nullable();
            $table->string('ssl_setup_error', 500)->nullable();
            $table->text('ssl_setup_log')->nullable();
            $table->timestamp('ssl_setup_started_at')->nullable();
            $table->boolean('ssl_include_www')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['ssl_setup_status', 'ssl_setup_error', 'ssl_setup_log', 'ssl_setup_started_at', 'ssl_include_www']);
        });
    }
};
