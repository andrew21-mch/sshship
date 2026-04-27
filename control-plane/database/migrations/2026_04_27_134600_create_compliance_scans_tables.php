<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_scans', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('team_id')->nullable();

            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('server_id')->nullable();

            $table->string('status', 24)->default('queued'); // queued|running|succeeded|failed
            $table->string('message', 500)->nullable();

            $table->unsignedInteger('packages_total')->default(0);
            $table->unsignedInteger('packages_unknown_license')->default(0);
            $table->unsignedInteger('packages_flagged')->default(0);

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
            $table->index(['team_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('compliance_scan_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('scan_id');

            $table->string('ecosystem', 24); // composer|npm|pnpm|yarn|pip|go|os
            $table->string('name', 255);
            $table->string('version', 128)->nullable();
            $table->string('license', 255)->nullable();
            $table->string('license_source', 24)->nullable(); // metadata|tool|lockfile|unknown

            $table->string('homepage', 500)->nullable();
            $table->string('repository', 500)->nullable();
            $table->string('path', 500)->nullable(); // optional: where it was found

            $table->boolean('is_flagged')->default(false);
            $table->string('flag_reason', 500)->nullable();

            $table->timestamps();

            $table->index(['scan_id', 'ecosystem']);
            $table->index(['scan_id', 'is_flagged']);
        });

        Schema::create('compliance_scan_policy_violations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('scan_id');
            $table->unsignedBigInteger('item_id')->nullable();

            $table->string('rule', 64);      // denylist|unknown_license|custom
            $table->string('severity', 16);  // info|warn|high
            $table->string('message', 500);

            $table->timestamps();

            $table->index(['scan_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_scan_policy_violations');
        Schema::dropIfExists('compliance_scan_items');
        Schema::dropIfExists('compliance_scans');
    }
};

