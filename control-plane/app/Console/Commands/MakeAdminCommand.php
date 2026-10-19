<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class MakeAdminCommand extends Command
{
    protected $signature = 'sshship:admin
                            {email : The user\'s email address}
                            {--revoke : Remove admin access instead of granting it}
                            {--password= : Password when creating a new user (min 8 characters); omit to be prompted interactively}
                            {--name= : Display name when creating a new user (default: derived from email)}';

    protected $aliases = ['stackpilot:admin'];

    protected $description = 'Grant or revoke admin panel access. Creates the user as admin + verified email if they do not exist.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        /** @var User|null $user */
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user === null) {
            if ($this->option('revoke')) {
                $this->components->error("No user found with email: {$email}");

                return self::FAILURE;
            }

            return $this->createAdminUser($email);
        }

        if ($this->option('revoke')) {
            $user->update(['is_admin' => false]);
            $this->components->info("Admin access revoked for {$user->email} ({$user->name}).");

            return self::SUCCESS;
        }

        $user->update(['is_admin' => true]);
        $this->components->info("Admin access granted for {$user->email} ({$user->name}).");
        $this->line('Open: ' . url('/admin'));

        return self::SUCCESS;
    }

    private function createAdminUser(string $email): int
    {
        $rawName = $this->option('name');
        $name    = $rawName !== null && $rawName !== ''
            ? trim((string) $rawName)
            : Str::title(str_replace(['.', '_', '-'], ' ', Str::before($email, '@')));

        $password = $this->option('password');
        if ($password === null || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->components->error('User does not exist. Create one with --password="your-secure-password" (and optional --name="Your Name").');

                return self::FAILURE;
            }

            $password = (string) $this->secret('Password for new admin (min 8 characters)');
            $confirm  = (string) $this->secret('Confirm password');

            if ($password === '' || $password !== $confirm) {
                $this->components->error($password === '' ? 'Password is required.' : 'Passwords do not match.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email'    => ['required', 'email', 'max:255'],
                'name'     => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:8'],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        User::create([
            'name'              => $name,
            'email'             => $email,
            'password'          => $password,
            'is_admin'          => true,
            'email_verified_at' => now(),
        ]);

        $this->components->info("Created admin user {$email} ({$name}) with verified email.");
        $this->line('Open: ' . url('/admin'));

        return self::SUCCESS;
    }
}
