<?php

namespace App\Services\ExchangeRates;

use App\Models\ExchangeRate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ExchangeRateSyncService
{
    public function __construct(private ExchangeRateApiClient $client) {}

    public function syncPayPalRate(): ExchangeRate
    {
        $baseCurrency = strtoupper((string) config('commerce.paypal_currency', 'USD'));
        $sourceCurrency = strtoupper((string) config('commerce.base_currency', 'AUD'));
        $payload = $this->client->latest($baseCurrency);
        $quotedSourceRate = $payload['rates'][$sourceCurrency] ?? null;

        if (! is_float($quotedSourceRate) || $quotedSourceRate <= 0) {
            throw new RuntimeException("Exchange-rate provider did not return a valid {$sourceCurrency} rate.");
        }

        return ExchangeRate::query()->create([
            'from_currency' => $sourceCurrency,
            'to_currency' => $baseCurrency,
            'rate' => number_format(1 / $quotedSourceRate, 8, '.', ''),
            'source' => $payload['source'],
            'fetched_at' => $payload['fetched_at'],
        ]);
    }

    /** @return array<string, ExchangeRate> */
    public function syncDisplayRates(): array
    {
        $baseCurrency = 'AUD';
        $payload = $this->client->latest($baseCurrency);
        $rates = [];

        foreach (['NZD', 'LKR', 'EUR', 'USD'] as $targetCurrency) {
            $rate = $payload['rates'][$targetCurrency] ?? null;

            if (! is_float($rate) || $rate <= 0) {
                throw new RuntimeException("Exchange-rate provider did not return a valid {$baseCurrency} to {$targetCurrency} rate.");
            }

            $rates[$targetCurrency] = number_format($rate, 8, '.', '');
        }

        $snapshots = DB::transaction(function () use ($baseCurrency, $payload, $rates): array {
            $snapshots = [];

            foreach ($rates as $targetCurrency => $rate) {
                $snapshots[$targetCurrency] = ExchangeRate::query()->create([
                    'from_currency' => $baseCurrency,
                    'to_currency' => $targetCurrency,
                    'rate' => $rate,
                    'source' => $payload['source'],
                    'fetched_at' => $payload['fetched_at'],
                ]);
            }

            return $snapshots;
        });

        Cache::forget('commerce.currency_rates.AUD');

        return $snapshots;
    }
}
