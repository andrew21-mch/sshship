<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateStackPilotSecretsKeyCommand extends Command
{
    protected $signature = 'sshship:generate-secrets-key';

    protected $aliases = ['stackpilot:generate-secrets-key'];

    protected $description = 'Print a new base64 STACKPILOT_SECRETS_KEY (32 bytes) for libsodium secret encryption';

    public function handle(): int
    {
        if (! function_exists('sodium_crypto_secretbox')) {
            $this->components->error('PHP sodium extension is required.');

            return self::FAILURE;
        }

        $key = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $this->line($key);
        $this->newLine();
        $this->components->info('Add to .env (production: use a secret manager, not the repo):');
        $this->line('STACKPILOT_SECRETS_KEY='.$key);
        $this->newLine();
        $this->components->warn('Production: prefer STACKPILOT_SECRETS_KMS_KEY_ID (envelope encryption).');
        $this->components->warn('After adding a local key on a live DB with existing data, run: php artisan sshship:reencrypt-secrets');

        return self::SUCCESS;
    }
}
