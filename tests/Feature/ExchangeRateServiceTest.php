<?php

declare(strict_types=1);

use App\Services\ExchangeRateService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
});

/**
 * @param  array<string, float|string>  $rates
 */
function fakeFeed(array $rates, string $updated = 'Wed, 02 Dec 2026 00:02:32 +0000'): void
{
    Http::fake([
        'open.er-api.com/*' => Http::response([
            'result' => 'success',
            'time_last_update_utc' => $updated,
            'rates' => $rates,
        ], 200),
    ]);
}

/**
 * A feed shaped like the real one: every currency the bundled snapshot knows
 * about, with a couple of pinned values so assertions stay meaningful.
 *
 * @return array<string, float>
 */
function completeRates(): array
{
    /** @var array{rates: array<string, float>} $snapshot */
    $snapshot = json_decode((string) file_get_contents(resource_path('data/fx-fallback.json')), true);

    $rates = [];

    foreach (array_keys($snapshot['rates']) as $code) {
        $rates[$code] = 2.0;
    }

    $rates['USD'] = 1.0;
    $rates['INR'] = 92.593;

    return $rates;
}

it('uses the live feed and marks the payload as live', function (): void {
    fakeFeed(completeRates());

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeTrue()
        ->and($payload['rates']['USD'])->toBe(1.0)
        ->and($payload['rates']['INR'])->toBe(92.593)
        ->and($payload['rates'])->toHaveKeys(['BRL', 'KRW', 'NGN', 'ZAR'])
        ->and(count($payload['rates']))->toBeGreaterThanOrEqual(ExchangeRateService::MIN_CURRENCIES)
        ->and($payload['updated'])->toStartWith('2026-12-02');
});

it('drops junk codes and non-positive rates from the feed', function (): void {
    $rates = completeRates();
    $rates['XX'] = 5.0;      // not an ISO 4217 code
    $rates['BAD'] = 0;       // zero rate
    $rates['NEG'] = -1;      // negative rate
    $rates['TXT'] = 'n/a';   // not numeric

    fakeFeed($rates);

    $payload = (new ExchangeRateService)->payload();

    expect($payload['rates'])->not->toHaveKeys(['XX', 'BAD', 'NEG', 'TXT'])
        ->and($payload['rates'])->toHaveKey('USD');
});

it('falls back to the bundled snapshot when the feed errors', function (): void {
    Http::fake([
        'open.er-api.com/*' => Http::response('upstream down', 503),
    ]);

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeFalse()
        ->and($payload['rates'])->toHaveKeys(['USD', 'EUR', 'GBP', 'INR', 'JPY', 'BRL'])
        ->and(count($payload['rates']))->toBeGreaterThanOrEqual(ExchangeRateService::MIN_CURRENCIES)
        ->and($payload['rates']['USD'])->toBe(1.0);
});

it('rejects a truncated feed instead of shrinking the picker', function (): void {
    fakeFeed(['USD' => 1.0, 'EUR' => 0.92, 'INR' => 92.6]);

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeFalse()
        ->and(count($payload['rates']))->toBeGreaterThanOrEqual(ExchangeRateService::MIN_CURRENCIES);
});

it('falls back when the connection fails', function (): void {
    Http::fake([
        'open.er-api.com/*' => fn () => throw new ConnectionException('no route'),
    ]);

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeFalse()
        ->and($payload['rates'])->toHaveKey('EUR');
});

it('serves the cached payload instead of refetching', function (): void {
    fakeFeed(completeRates());

    $service = new ExchangeRateService;
    $first = $service->payload();

    Http::assertSentCount(1);

    Http::fake([
        'open.er-api.com/*' => Http::response('should not be called', 500),
    ]);

    $second = $service->payload();

    expect($first['live'])->toBeTrue()
        ->and($second['live'])->toBeTrue()
        ->and($second['rates']['INR'])->toBe(92.593);
});

it('renders the converter with escaped rates and no unparsed blade directive', function (): void {
    fakeFeed(completeRates());

    $html = (string) $this->get('/currency-converter')->assertOk()->getContent();

    expect($html)->not->toContain('@js(')
        ->and($html)->toContain('&quot;USD&quot;:1')
        ->and($html)->toContain('Indicative mid-market rate')
        ->and($html)->toContain('primary: [&quot;USD&quot;');
});
