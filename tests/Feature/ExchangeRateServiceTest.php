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

/** @return array<string, float> */
function completeRates(): array
{
    return [
        'USD' => 1.0, 'EUR' => 0.9194, 'GBP' => 0.7674, 'INR' => 92.593, 'JPY' => 160.36,
        'CAD' => 1.4262, 'AUD' => 1.5087, 'CHF' => 0.8455, 'CNY' => 6.6774, 'SGD' => 1.2919, 'AED' => 3.6725,
    ];
}

it('uses the live feed and marks the payload as live', function (): void {
    fakeFeed(completeRates());

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeTrue()
        ->and($payload['rates']['USD'])->toBe(1.0)
        ->and($payload['rates']['INR'])->toBe(92.593)
        ->and($payload['updated'])->toStartWith('2026-12-02');
});

it('falls back to the bundled snapshot when the feed errors', function (): void {
    Http::fake([
        'open.er-api.com/*' => Http::response('upstream down', 503),
    ]);

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeFalse()
        ->and($payload['rates'])->toHaveKeys(ExchangeRateService::CURRENCIES)
        ->and($payload['rates']['USD'])->toBe(1.0);
});

it('falls back when the feed is missing a required currency', function (): void {
    $rates = completeRates();
    unset($rates['INR']);

    fakeFeed($rates);

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeFalse()
        ->and($payload['rates'])->toHaveKeys(ExchangeRateService::CURRENCIES);
});

it('falls back when the connection fails', function (): void {
    Http::fake([
        'open.er-api.com/*' => fn () => throw new ConnectionException('no route'),
    ]);

    $payload = (new ExchangeRateService)->payload();

    expect($payload['live'])->toBeFalse();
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
        ->and($html)->toContain('rates: {&quot;USD&quot;:1')
        ->and($html)->toContain('Indicative mid-market rate');
});
