<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_sso_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            /** @see App\Models\TeamSsoConnection::PROVIDERS */
            $table->string('provider', 32)->default('oidc');
            $table->string('issuer', 500);
            $table->string('client_id', 255);
            $table->text('client_secret'); // encrypted cast
            $table->json('allowed_email_domains'); // e.g. ["acme.com"]
            $table->boolean('enabled')->default(false);
            $table->boolean('enforce_sso')->default(false); // block password/social for members
            $table->boolean('enforce_2fa')->default(false); // still require app 2FA after SSO
            $table->boolean('jit_provisioning')->default(true);
            $table->string('default_role', 32)->default('developer');
            $table->json('scopes')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamps();

            $table->unique(['team_id']); // one IdP per workspace (v1)
            $table->index(['enabled']);
        });

        Schema::create('team_sso_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_sso_connection_id')->constrained('team_sso_connections')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 255); // OIDC `sub`
            $table->string('email', 255)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->unique(['team_sso_connection_id', 'subject'], 'sso_identity_sub_unique');
            $table->unique(['team_sso_connection_id', 'user_id'], 'sso_identity_user_unique');
            $table->index(['email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_sso_identities');
        Schema::dropIfExists('team_sso_connections');
    }
};
