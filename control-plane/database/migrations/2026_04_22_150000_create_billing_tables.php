<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // free, starter, pro, business
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('interval'); // monthly, yearly
            // Store base price in USD cents (source of truth)
            $table->unsignedInteger('usd_cents');
            $table->unsignedInteger('usd_cents_before_discount')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['plan_id', 'interval']);
        });

        Schema::create('fx_rates', function (Blueprint $table) {
            $table->id();
            $table->string('base', 3);   // USD
            $table->string('quote', 3);  // XAF, EUR, GBP
            // decimal as string-safe numeric
            $table->decimal('rate', 18, 8);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['base', 'quote']);
        });

        Schema::create('billing_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->string('provider'); // tranzak
            $table->string('provider_resource_id')->nullable(); // e.g. request/invoice id
            $table->string('provider_reference')->nullable();   // mchTransactionRef / custom ref

            $table->string('status')->default('initiated'); // initiated, pending, paid, failed, expired
            $table->string('currency', 3)->default('XAF');   // charge currency
            $table->unsignedInteger('amount_cents')->default(0);

            $table->string('plan_code');  // starter/pro/business
            $table->string('interval');   // monthly/yearly

            $table->string('payer_phone')->nullable();
            $table->json('provider_payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status']);
            $table->index(['provider', 'provider_resource_id']);
            $table->index(['provider', 'provider_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payments');
        Schema::dropIfExists('fx_rates');
        Schema::dropIfExists('plan_prices');
        Schema::dropIfExists('plans');
    }
};

