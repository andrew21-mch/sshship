<?php

namespace App\Services\Billing\Gateways;

use App\Services\Billing\GatewayStatus;

final class GatewayResult
{
    /**
     * @param  array<string,mixed>|null  $raw
     */
    public function __construct(
        public readonly ?string $redirectUrl = null,
        public readonly ?GatewayStatus $status = null,
        public readonly ?array $raw = null,
    ) {
    }

    public static function redirect(string $url, ?array $raw = null): self
    {
        return new self($url, null, $raw);
    }

    public static function pending(?array $raw = null): self
    {
        return new self(null, new GatewayStatus(GatewayStatus::PENDING, raw: $raw), $raw);
    }
}
