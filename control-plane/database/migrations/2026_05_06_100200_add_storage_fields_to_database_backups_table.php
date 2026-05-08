<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_backups', function (Blueprint $table) {
            // Custom S3-compatible endpoint (for MinIO storage services)
            $table->string('s3_endpoint')->nullable()->after('s3_secret');
            // Link to a StackPilot-managed storage service
            $table->foreignId('storage_service_id')->nullable()->after('s3_endpoint')
                ->constrained('storage_services')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table) {
            $table->dropForeign(['storage_service_id']);
            $table->dropColumn(['s3_endpoint', 'storage_service_id']);
        });
    }
};
