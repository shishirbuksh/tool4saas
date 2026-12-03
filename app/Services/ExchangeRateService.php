<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Daily USD reference rates for the currency converter.
 *
 * The converter used to ship a hardcoded eleven-currency table that drifted for
 * years (INR was ~10% off, CNY ~8%, JPY ~7%) while the page claimed "real
 * mid-market" rates and "150+ currencies". Rates now come from the upstream
 * feed, are validated, and are cached for six hours. The browser still receives
 * a fully server-rendered page and never talks to a third party, so the
 * local-first promise holds.
 *
 * Fallback order: live feed -> cached payload -> bundled snapshot -> USD only.
 * Whenever the live feed is not the source the page says so.
 */
final class ExchangeRateService
{
    /**
     * Currencies pinned to the top of the picker, most traded first. Every other
     * currency returned by the feed follows alphabetically.
     *
     * @var list<string>
     */
    public const array PRIMARY_CURRENCIES = [
        'USD', 'EUR', 'GBP', 'JPY', 'INR', 'CAD', 'AUD', 'CHF', 'CNY', 'HKD',
        'SGD', 'NZD', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'BRL', 'MXN', 'ZAR',
        'AED', 'SAR', 'TRY', 'KRW', 'THB', 'IDR', 'MYR', 'PHP', 'VND', 'NGN',
        'EGP', 'KES', 'PKR', 'BDT', 'LKR', 'NPR', 'ARS', 'CLP', 'COP', 'PEN',
    ];

    /**
     * A feed (or snapshot) with fewer currencies than this is treated as broken
     * and replaced instead of silently shrinking the picker.
     */
    public const int MIN_CURRENCIES = 100;

    private const string CACHE_KEY = 'fx:usd:v2';

    private const int CACHE_TTL_SECONDS = 21600;

    private const string ENDPOINT = 'https://open.er-api.com/v6/latest/USD';

    /** Regenerate with `node deploy/build-fx-snapshot.mjs`. */
    private const string SNAPSHOT_PATH = 'data/fx-fallback.json';

    /**
     * @return array{rates: array<string, float>, updated: string, live: bool}
     */
    public function payload(): array
    {
        $cached = $this->readCache();

        if ($cached !== null) {
            return $cached;
        }

        $payload = $this->fetch();
        $this->writeCache($payload);

        return $payload;
    }

    /**
     * @return array{rates: array<string, float>, updated: string, live: bool}
     */
    private function fetch(): array
    {
        try {
            $response = Http::connectTimeout(2)
                ->timeout(3)
                ->acceptJson()
                ->get(self::ENDPOINT);

            if ($response->successful()) {
                $data = $response->json();

                if (is_array($data)) {
                    $rates = $data['rates'] ?? null;

                    if (is_array($rates)) {
                        $picked = self::normalise($rates);

                        if ($picked !== null) {
                            return [
                                'rates' => $picked,
                                'updated' => self::normaliseDate($data['time_last_update_utc'] ?? null),
                                'live' => true,
                            ];
                        }
                    }
                }
            }
        } catch (Throwable) {
            // Fall through to the bundled snapshot.
        }

        return $this->snapshot();
    }

    /**
     * @return array{rates: array<string, float>, updated: string, live: bool}
     */
    private function snapshot(): array
    {
        $raw = false;

        try {
            $path = resource_path(self::SNAPSHOT_PATH);

            if (is_file($path)) {
                $raw = file_get_contents($path);
            }
        } catch (Throwable) {
            $raw = false;
        }

        if (is_string($raw)) {
            $data = json_decode($raw, true);

            if (is_array($data)) {
                $rates = $data['rates'] ?? null;

                if (is_array($rates)) {
                    $picked = self::normalise($rates);

                    if ($picked !== null) {
                        return [
                            'rates' => $picked,
                            'updated' => self::normaliseDate($data['updated'] ?? null),
                            'live' => false,
                        ];
                    }
                }
            }
        }

        return [
            'rates' => ['USD' => 1.0],
            'updated' => date(DATE_ATOM),
            'live' => false,
        ];
    }

    /**
     * Keep only plausible ISO 4217 codes with a positive numeric rate. Returning
     * null for a truncated payload stops a half-broken feed from replacing a
     * complete one.
     *
     * @param  array<mixed>  $rates
     * @return array<string, float>|null
     */
    private static function normalise(array $rates): ?array
    {
        $picked = [];

        foreach ($rates as $code => $value) {
            if (! is_string($code) || preg_match('/^[A-Z]{3}$/', $code) !== 1) {
                continue;
            }

            if (! is_numeric($value) || (float) $value <= 0) {
                continue;
            }

            $picked[$code] = (float) $value;
        }

        if (count($picked) < self::MIN_CURRENCIES) {
            return null;
        }

        ksort($picked);

        return $picked;
    }

    /**
     * @return array{rates: array<string, float>, updated: string, live: bool}|null
     */
    private function readCache(): ?array
    {
        try {
            $value = Cache::get(self::CACHE_KEY);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($value)) {
            return null;
        }

        $rates = $value['rates'] ?? null;
        $updated = $value['updated'] ?? null;

        if (! is_array($rates) || ! is_string($updated)) {
            return null;
        }

        $picked = self::normalise($rates);

        if ($picked === null) {
            return null;
        }

        return [
            'rates' => $picked,
            'updated' => $updated,
            'live' => ($value['live'] ?? false) === true,
        ];
    }

    /**
     * @param  array{rates: array<string, float>, updated: string, live: bool}  $payload
     */
    private function writeCache(array $payload): void
    {
        try {
            Cache::put(self::CACHE_KEY, $payload, self::CACHE_TTL_SECONDS);
        } catch (Throwable) {
            // A read-only cache directory must not break the page.
        }
    }

    private static function normaliseDate(mixed $value): string
    {
        if (is_string($value)) {
            $timestamp = strtotime($value);

            if ($timestamp !== false) {
                return date(DATE_ATOM, $timestamp);
            }
        }

        return date(DATE_ATOM);
    }
}
