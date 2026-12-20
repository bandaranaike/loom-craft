<?php

use App\Models\ExchangeRate;
use App\Services\ExchangeRates\CurrencyConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('stores the latest AUD based display currency snapshots', function () {
    Http::fake([
        'https://open.er-api.com/v6/latest/AUD' => Http::response([
            'result' => 'success',
            'time_last_update_unix' => now()->subHour()->timestamp,
            'rates' => [
                'NZD' => 1.1,
                'LKR' => 200,
                'EUR' => 0.6,
                'USD' => 0.7,
            ],
        ]),
        'https://open.er-api.com/v6/latest/USD' => Http::response([
            'result' => 'success',
            'time_last_update_unix' => now()->subHour()->timestamp,
            'rates' => ['AUD' => 1.5],
        ]),
    ]);

    $this->artisan('commerce:sync-exchange-rates')
        ->assertSuccessful();

    $rate = ExchangeRate::query()->where('from_currency', 'AUD')->where('to_currency', 'USD')->firstOrFail();

    expect(ExchangeRate::query()->count())->toBe(5)
        ->and($rate->from_currency)->toBe('AUD')
        ->and($rate->to_currency)->toBe('USD')
        ->and($rate->rate)->toBe('0.70000000')
        ->and($rate->source)->toBe('open_er_api');
});

it('stops exposing a cached display rate once its snapshot becomes stale', function () {
    ExchangeRate::factory()->create([
        'from_currency' => 'AUD',
        'to_currency' => 'NZD',
        'rate' => '1.10000000',
        'fetched_at' => now()->subHours(23)->subMinutes(30),
    ]);

    $conversionService = app(CurrencyConversionService::class);

    expect($conversionService->currentRates())->toHaveKey('NZD');

    $this->travel(40)->minutes();

    expect($conversionService->currentRates())->not->toHaveKey('NZD');
});
