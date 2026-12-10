<?php

namespace App\Services\WebPush;

use App\Services\Settings\SettingsStore;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * VAPID key pair for Web Push. Pinned via config/env, otherwise generated once and kept
 * in app_settings (private key encrypted with APP_KEY).
 */
final class VapidKeys
{
    private const SETTING_PUBLIC = 'webpush.vapid_public';

    private const SETTING_PRIVATE = 'webpush.vapid_private';

    /** @var array{public: string, private_pem: string}|null */
    private ?array $resolved = null;

    public function __construct(private readonly SettingsStore $settings) {}

    public function available(): bool
    {
        return (bool) config('webpush.enabled', true)
            && \function_exists('openssl_pkey_new')
            && \defined('OPENSSL_KEYTYPE_EC');
    }

    /** Uncompressed P-256 public key, base64url — the browser's applicationServerKey. */
    public function publicKey(): string
    {
        return Base64Url::encode($this->resolve()['public']);
    }

    public function privateKeyPem(): string
    {
        return $this->resolve()['private_pem'];
    }

    /** Raw 65-byte uncompressed public point. */
    public function publicKeyRaw(): string
    {
        return $this->resolve()['public'];
    }

    public function subject(): string
    {
        $subject = trim((string) config('webpush.subject', ''));
        if ($subject !== '') {
            return $subject;
        }

        $from = trim((string) config('mail.from.address', ''));
        if ($from !== '' && str_contains($from, '@') && ! str_ends_with($from, '@example.com')) {
            return 'mailto:'.$from;
        }

        $url = rtrim((string) config('app.url', ''), '/');

        return str_starts_with($url, 'https://') ? $url : 'mailto:alerts@'.config('stackpilot.brand_host', 'localhost');
    }

    /**
     * @return array{public: string, private_pem: string}
     */
    private function resolve(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $envPublic = trim((string) config('webpush.public_key', ''));
        $envPrivate = trim((string) config('webpush.private_key', ''));
        if ($envPublic !== '' && $envPrivate !== '') {
            $public = Base64Url::decode($envPublic);
            $d = Base64Url::decode($envPrivate);
            if (\strlen($public) !== 65 || \strlen($d) !== 32) {
                throw new RuntimeException('WEBPUSH_VAPID_PUBLIC_KEY / WEBPUSH_VAPID_PRIVATE_KEY are not valid P-256 keys.');
            }

            return $this->resolved = ['public' => $public, 'private_pem' => Ec::privateKeyPem($d, $public)];
        }

        $storedPublic = $this->settings->getString(self::SETTING_PUBLIC);
        $storedPrivate = $this->settings->getString(self::SETTING_PRIVATE);
        if (filled($storedPublic) && filled($storedPrivate)) {
            try {
                return $this->resolved = [
                    'public' => Base64Url::decode((string) $storedPublic),
                    'private_pem' => Crypt::decryptString((string) $storedPrivate),
                ];
            } catch (\Throwable) {
                // APP_KEY rotated — fall through and mint a new pair (old subscriptions will re-register).
            }
        }

        $pair = Ec::generate();
        $this->settings->setMany([
            self::SETTING_PUBLIC => Base64Url::encode($pair['public']),
            self::SETTING_PRIVATE => Crypt::encryptString($pair['private_pem']),
        ]);

        return $this->resolved = ['public' => $pair['public'], 'private_pem' => $pair['private_pem']];
    }
}
