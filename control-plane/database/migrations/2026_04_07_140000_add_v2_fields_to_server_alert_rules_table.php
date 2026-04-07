<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_alert_rules', function (Blueprint $table): void {
            $table->string('kind')->default('threshold'); // threshold | rate_of_change
            $table->unsignedSmallInteger('window_minutes')->default(1); // evaluation window (1-min samples)
            $table->unsignedSmallInteger('breach_count')->default(1); // how many samples in window must breach

            // rate-of-change settings (percent points over roc_minutes window)
            $table->unsignedSmallInteger('roc_minutes')->nullable();
            $table->float('roc_threshold')->nullable();

            // muting / lifecycle
            $table->timestamp('snoozed_until')->nullable();
            $table->boolean('notify_recovery')->default(false);
            $table->string('last_state')->nullable(); // ok | alerting
            $table->float('last_value')->nullable();
            $table->timestamp('last_evaluated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('server_alert_rules', function (Blueprint $table): void {
            $table->dropColumn([
                'kind',
                'window_minutes',
                'breach_count',
                'roc_minutes',
                'roc_threshold',
                'snoozed_until',
                'notify_recovery',
                'last_state',
                'last_value',
                'last_evaluated_at',
            ]);
        });
    }
};

