<?php

namespace App\Services\Billing\Gateways;

/**
 * All payment gateways, in checkout display order. Local methods come first.
 */
class GatewayRegistry
{
    /** @var array<string, PaymentGateway> */
    private array $gateways = [];

    public function __construct(
        TranzakGateway $tranzak,
        PawaPayGateway $pawapay,
        DLocalGateway $dlocal,
        StripeCardGateway $stripe,
    ) {
        foreach ([$tranzak, $pawapay, $dlocal, $stripe] as $g) {
            $this->gateways[$g->code()] = $g;
        }
    }

    public function get(string $code): ?PaymentGateway
    {
        return $this->gateways[$code] ?? null;
    }

    /** @return array<string, PaymentGateway> */
    public function all(): array
    {
        return $this->gateways;
    }

    /**
     * Configured gateways that can charge in this country. When two Mobile Money gateways serve
     * the same country (Tranzak + pawaPay in Cameroon), the first configured one wins.
     *
     * @return array<string, PaymentGateway>
     */
    public function availableFor(string $country): array
    {
        $country = strtoupper($country);
        $out = [];
        $hasMomo = false;
        foreach ($this->gateways as $code => $g) {
            if (! $g->isConfigured()) {
                continue;
            }
            $countries = $g->countries();
            if (! in_array('*', $countries, true) && ! in_array($country, $countries, true)) {
                continue;
            }
            $isMomo = $g->label() === 'Mobile Money';
            if ($isMomo && $hasMomo) {
                continue;
            }
            $hasMomo = $hasMomo || $isMomo;
            $out[$code] = $g;
        }

        return $out;
    }

    /** @return list<string> */
    public function supportedCountries(): array
    {
        $set = [];
        foreach ($this->gateways as $g) {
            if (! $g->isConfigured()) {
                continue;
            }
            foreach ($g->countries() as $c) {
                $set[$c] = true;
            }
        }

        return array_keys($set);
    }
}
