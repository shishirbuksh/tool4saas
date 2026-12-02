<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Daily USD reference rates for the currency converter.
 *
 * The converter used to ship a hardcoded table that drifted for years (INR was
 * ~10% off, CNY ~8%, JPY ~7% at the time this was written), while the page
 * claimed "real mid-market" rates. Rates are now refreshed server-side and
 * cached for six hours, so the browser still receives a fully server-rendered
 * page and never talks to a third party — the local-first promise holds.
 *
 * If the upstream feed is unreachable the last cached payload is served, then a
 * bundled snapshot, and the page says the rate is a reference value.
 */
final class ExchangeRateService
{
    /** Currencies rendered by the converter, in display order. */
    public const array CURRENCIES = [
        'USD', 'EUR', 'GBP', 'INR', 'JPY', 'CAD', 'AUD', 'CHF', 'CNY', 'SGD', 'AED',
    ];

    private const string CACHE_KEY = 'fx:usd:v1';

    private const int CACHE_TTL_SECONDS = 21600;

    private const string ENDPOINT = 'https://open.er-api.com/v6/latest/USD';

    /**
     * Snapshot used only when both the live feed and the cache are unavailable.
     * Keep in sync with the published feed when touching this list.
     *
     * @var array<string, float>
     */
    private const array FALLBACK_RATES = [
        'USD' => 1.0,
        'EUR' => 0.9194,
        'GBP' => 0.7674,
        'INR' => 92.593,
        'JPY' => 160.36,
        'CAD' => 1.4262,
        'AUD' => 1.5087,
        'CHF' => 0.8455,
        'CNY' => 6.6774,
        'SGD' => 1.2919,
        'AED' => 3.6725,
    ];

    private const string FALLBACK_UPDATED = '2026-12-02T00:02:32+00:00';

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
                    $updated = $data['time_last_update_utc'] ?? null;

                    if (is_array($rates)) {
                        $picked = $this->pick($rates);

                        if ($picked !== null) {
                            return [
                                'rates' => $picked,
                                'updated' => $this->normaliseDate($updated),
                                'live' => true,
                            ];
                        }
                    }
                }
            }
        } catch (Throwable) {
            // Fall through to the bundled snapshot.
        }

        return [
            'rates' => self::FALLBACK_RATES,
            'updated' => self::FALLBACK_UPDATED,
            'live' => false,
        ];
    }

    /**
     * @param  array<mixed>  $rates
     * @return array<string, float>|null
     */
    private function pick(array $rates): ?array
    {
        $picked = [];

        foreach (self::CURRENCIES as $code) {
            $value = $rates[$code] ?? null;

            if (! is_numeric($value) || (float) $value <= 0) {
                return null;
            }

            $picked[$code] = (float) $value;
        }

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

        $picked = $this->pick($rates);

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

    private function normaliseDate(mixed $value): string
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
