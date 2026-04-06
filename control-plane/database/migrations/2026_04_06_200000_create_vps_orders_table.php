<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vps_orders', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();

            $table->string('provider', 32); // contabo (v1)
            $table->string('plan_code', 64);
            $table->string('region', 64);
            $table->string('term', 16)->default('monthly');

            $table->text('ssh_public_key');
            $table->string('hostname', 64)->nullable();

            $table->string('status', 32)->default('pending_payment');

            $table->string('provider_instance_id', 128)->nullable();
            $table->string('ipv4', 64)->nullable();
            $table->string('ipv6', 128)->nullable();

            $table->string('stripe_checkout_session_id', 255)->nullable()->index();
            $table->string('stripe_customer_id', 255)->nullable();
            $table->string('stripe_subscription_id', 255)->nullable();
            $table->string('stripe_payment_intent_id', 255)->nullable();

            $table->text('error_message')->nullable();

            $table->timestamps();

            $table->index(['provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vps_orders');
    }
};

