<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** certbot-managed certificates on a server (from `certbot certificates`), with whether NGINX uses them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('servers')->cascadeOnDelete();
            $table->string('name', 255);            // certbot --cert-name
            $table->json('domains')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('in_use')->default(false);
            $table->json('used_by')->nullable();     // NGINX files referencing /etc/letsencrypt/live/<name>/
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'name']);
        });

        Schema::table('servers', function (Blueprint $table) {
            // false when the last scan could not run `certbot certificates` (no root/sudo).
            $table->boolean('certificates_listed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn('certificates_listed');
        });
        Schema::dropIfExists('server_certificates');
    }
};
