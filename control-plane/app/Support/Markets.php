<?php

namespace App\Support;

/**
 * Countries we sell into, with local currency and phone dialling code.
 * Used for checkout country selection, phone normalisation and local pricing.
 */
final class Markets
{
    /** code => [name, currency, dial code, national number length] */
    public const COUNTRIES = [
        'CM' => ['Cameroon', 'XAF', '237', 9],
        'CI' => ["Côte d'Ivoire", 'XOF', '225', 10],
        'SN' => ['Senegal', 'XOF', '221', 9],
        'BJ' => ['Benin', 'XOF', '229', 10],
        'BF' => ['Burkina Faso', 'XOF', '226', 8],
        'ML' => ['Mali', 'XOF', '223', 8],
        'TG' => ['Togo', 'XOF', '228', 8],
        'NE' => ['Niger', 'XOF', '227', 8],
        'GA' => ['Gabon', 'XAF', '241', 8],
        'CG' => ['Congo-Brazzaville', 'XAF', '242', 9],
        'TD' => ['Chad', 'XAF', '235', 8],
        'CF' => ['Central African Republic', 'XAF', '236', 8],
        'CD' => ['DR Congo', 'CDF', '243', 9],
        'NG' => ['Nigeria', 'NGN', '234', 10],
        'GH' => ['Ghana', 'GHS', '233', 9],
        'SL' => ['Sierra Leone', 'SLE', '232', 8],
        'LR' => ['Liberia', 'LRD', '231', 9],
        'GM' => ['Gambia', 'GMD', '220', 7],
        'GN' => ['Guinea', 'GNF', '224', 9],
        'KE' => ['Kenya', 'KES', '254', 9],
        'UG' => ['Uganda', 'UGX', '256', 9],
        'TZ' => ['Tanzania', 'TZS', '255', 9],
        'RW' => ['Rwanda', 'RWF', '250', 9],
        'BI' => ['Burundi', 'BIF', '257', 8],
        'ET' => ['Ethiopia', 'ETB', '251', 9],
        'ZM' => ['Zambia', 'ZMW', '260', 9],
        'MW' => ['Malawi', 'MWK', '265', 9],
        'MZ' => ['Mozambique', 'MZN', '258', 9],
        'ZW' => ['Zimbabwe', 'USD', '263', 9],
        'ZA' => ['South Africa', 'ZAR', '27', 9],
        'BW' => ['Botswana', 'BWP', '267', 8],
        'NA' => ['Namibia', 'NAD', '264', 9],
        'EG' => ['Egypt', 'EGP', '20', 10],
        'MA' => ['Morocco', 'MAD', '212', 9],
        'TN' => ['Tunisia', 'TND', '216', 8],
    ];

    /** Currencies with no minor unit in everyday use (amounts are whole numbers). */
    private const ZERO_DECIMAL = ['XAF', 'XOF', 'UGX', 'RWF', 'BIF', 'GNF', 'CDF', 'TZS', 'MWK', 'SLE', 'KES', 'NGN'];

    private const ALPHA3 = [
        'CM' => 'CMR', 'CI' => 'CIV', 'SN' => 'SEN', 'BJ' => 'BEN', 'BF' => 'BFA', 'ML' => 'MLI', 'TG' => 'TGO',
        'NE' => 'NER', 'GA' => 'GAB', 'CG' => 'COG', 'TD' => 'TCD', 'CF' => 'CAF', 'CD' => 'COD', 'NG' => 'NGA',
        'GH' => 'GHA', 'SL' => 'SLE', 'LR' => 'LBR', 'GM' => 'GMB', 'GN' => 'GIN', 'KE' => 'KEN', 'UG' => 'UGA',
        'TZ' => 'TZA', 'RW' => 'RWA', 'BI' => 'BDI', 'ET' => 'ETH', 'ZM' => 'ZMB', 'MW' => 'MWI', 'MZ' => 'MOZ',
        'ZW' => 'ZWE', 'ZA' => 'ZAF', 'BW' => 'BWA', 'NA' => 'NAM', 'EG' => 'EGY', 'MA' => 'MAR', 'TN' => 'TUN',
    ];

    /** Francophone markets — hosted payment pages are opened in French there. */
    private const FRANCOPHONE = ['CM', 'CI', 'SN', 'BJ', 'BF', 'ML', 'TG', 'NE', 'GA', 'CG', 'TD', 'CF', 'CD', 'BI', 'GN'];

    public static function alpha3(string $country): ?string
    {
        return self::ALPHA3[strtoupper($country)] ?? null;
    }

    public static function isFrancophone(string $country): bool
    {
        return in_array(strtoupper($country), self::FRANCOPHONE, true);
    }

    public static function exists(?string $country): bool
    {
        return is_string($country) && isset(self::COUNTRIES[strtoupper($country)]);
    }

    public static function name(string $country): string
    {
        return __(self::COUNTRIES[strtoupper($country)][0] ?? strtoupper($country));
    }

    public static function currency(string $country): string
    {
        return self::COUNTRIES[strtoupper($country)][1] ?? 'USD';
    }

    public static function dialCode(string $country): ?string
    {
        return self::COUNTRIES[strtoupper($country)][2] ?? null;
    }

    public static function isZeroDecimal(string $currency): bool
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true);
    }

    /** @return list<string> every local currency we may quote in */
    public static function currencies(): array
    {
        return array_values(array_unique(array_merge(
            array_column(self::COUNTRIES, 1),
            ['USD', 'EUR', 'GBP'],
        )));
    }

    /**
     * Normalise a phone number to international digits without "+", e.g. "6 80 00 00 00" (CM) → "237680000000".
     * Returns null when the number cannot be a valid mobile number for that country.
     */
    public static function normalizePhone(string $raw, string $country): ?string
    {
        $country = strtoupper($country);
        $info = self::COUNTRIES[$country] ?? null;
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (! $info) {
            return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
        }

        [, , $dial, $len] = $info;
        if (str_starts_with($digits, $dial) && strlen($digits) === strlen($dial) + $len) {
            return $digits;
        }
        // National format, optionally with a trunk "0" prefix.
        $national = ltrim($digits, '0');
        if (strlen($digits) === $len) {
            $national = $digits;
        }
        if (strlen($national) === $len) {
            return $dial.$national;
        }

        return null;
    }

    /** Best-effort country from the edge (Cloudflare / similar proxies). */
    public static function guessCountry(\Illuminate\Http\Request $request): ?string
    {
        foreach (['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-Country-Code'] as $h) {
            $v = strtoupper(trim((string) $request->header($h, '')));
            if (self::exists($v)) {
                return $v;
            }
        }

        return null;
    }
}
