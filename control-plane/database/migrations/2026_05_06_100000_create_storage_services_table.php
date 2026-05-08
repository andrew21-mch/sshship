<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status')->default('pending'); // pending | provisioning | active | error
            $table->unsignedSmallInteger('port')->default(9000);
            $table->unsignedSmallInteger('console_port')->default(9001);
            $table->string('data_path')->default('/var/lib/minio');
            $table->text('access_key');
            $table->text('secret_key');
            $table->string('endpoint_url')->nullable();
            $table->text('provision_output')->nullable();
            $table->timestamp('provisioned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_services');
    }
};
