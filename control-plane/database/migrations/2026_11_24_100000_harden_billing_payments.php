<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_payments', function (Blueprint $table) {
            // Set exactly once, inside a row lock, when the plan is extended. Idempotency marker.
            $table->timestamp('plan_applied_at')->nullable()->after('paid_at');
            // ISO-3166 alpha-2 country the payer chose at checkout (drives gateway + currency).
            $table->string('country', 2)->nullable()->after('payer_phone');
            $table->string('failure_reason')->nullable()->after('status');
            // Our own reference is generated per payment; it must never repeat for a provider.
            $table->unique(['provider', 'provider_reference'], 'billing_payments_provider_reference_unique');
        });

        // Payments already marked paid have had their plan applied; never apply them again.
        DB::table('billing_payments')
            ->where('status', 'paid')
            ->whereNull('plan_applied_at')
            ->update(['plan_applied_at' => DB::raw('COALESCE(paid_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('billing_payments', function (Blueprint $table) {
            $table->dropUnique('billing_payments_provider_reference_unique');
            $table->dropColumn(['plan_applied_at', 'country', 'failure_reason']);
        });
    }
};
