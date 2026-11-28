<?php

namespace App\Services\WebPush;

use App\Models\WebPushSubscription;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends one encrypted Web Push message (RFC 8030 + RFC 8291 aes128gcm + RFC 8292 VAPID).
 */
final class WebPushSender
{
    public const RESULT_SENT = 'sent';

    public const RESULT_GONE = 'gone';

    public const RESULT_FAILED = 'failed';

    public function __construct(private readonly VapidKeys $vapid) {}

    /**
     * @param  array<string, mixed>  $payload  JSON body handed to the service worker
     * @return self::RESULT_*
     */
    public function send(WebPushSubscription $sub, array $payload, string $urgency = 'normal', ?string $topic = null): string
    {
        $endpoint = (string) $sub->endpoint;
        if (! str_starts_with($endpoint, 'https://')) {
            return self::RESULT_GONE;
        }

        try {
            $body = self::encrypt(
                json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                Base64Url::decode((string) $sub->public_key),
                Base64Url::decode((string) $sub->auth_token),
            );

            $headers = [
                'TTL' => (string) max(0, (int) config('webpush.ttl', 21600)),
                'Urgency' => \in_array($urgency, ['very-low', 'low', 'normal', 'high'], true) ? $urgency : 'normal',
                'Content-Encoding' => 'aes128gcm',
                'Content-Type' => 'application/octet-stream',
                'Authorization' => 'vapid t='.$this->vapidJwt($endpoint).', k='.$this->vapid->publicKey(),
            ];
            if ($topic !== null && $topic !== '') {
                // Same topic replaces an undelivered earlier message (max 32 base64url chars).
                $headers['Topic'] = substr(Base64Url::encode(hash('sha256', $topic, true)), 0, 32);
            }

            $resp = Http::timeout(8)->withHeaders($headers)->withBody($body, 'application/octet-stream')->post($endpoint);
        } catch (\Throwable $e) {
            Log::warning('Web push send exception', ['error' => $e->getMessage(), 'host' => parse_url($endpoint, PHP_URL_HOST)]);

            return self::RESULT_FAILED;
        }

        if ($resp->successful()) {
            return self::RESULT_SENT;
        }

        if (\in_array($resp->status(), [404, 410], true)) {
            return self::RESULT_GONE;
        }

        Log::warning('Web push send failed', [
            'status' => $resp->status(),
            'host' => parse_url($endpoint, PHP_URL_HOST),
            'body' => Str::limit($resp->body(), 300),
        ]);

        return self::RESULT_FAILED;
    }

    /**
     * RFC 8291 message encryption, single record.
     *
     * @param  string  $uaPublic  65-byte p256dh from the browser
     * @param  string  $authSecret  16-byte auth secret from the browser
     * @param  array{public: string, key: \OpenSSLAsymmetricKey}|null  $ephemeral  test hook
     */
    public static function encrypt(string $plaintext, string $uaPublic, string $authSecret, ?array $ephemeral = null, ?string $salt = null): string
    {
        if (\strlen($authSecret) < 16) {
            throw new \InvalidArgumentException('Invalid push subscription auth secret.');
        }

        $as = $ephemeral ?? Ec::generate();
        $salt ??= random_bytes(16);

        $ecdh = Ec::sharedSecret($as['key'], Ec::publicKeyFromRaw($uaPublic));

        $prkKey = hash_hmac('sha256', $ecdh, $authSecret, true);
        $keyInfo = "WebPush: info\0".$uaPublic.$as['public'];
        $ikm = hash_hmac('sha256', $keyInfo."\x01", $prkKey, true);

        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        $tag = '';
        $cipher = openssl_encrypt($plaintext."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Push payload encryption failed.');
        }

        $recordSize = 4096;

        return $salt.pack('N', $recordSize).\chr(65).$as['public'].$cipher.$tag;
    }

    private function vapidJwt(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        return JWT::encode([
            'aud' => $audience,
            'exp' => time() + 12 * 3600,
            'sub' => $this->vapid->subject(),
        ], $this->vapid->privateKeyPem(), 'ES256');
    }
}
