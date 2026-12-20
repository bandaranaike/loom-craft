<?php

namespace App\Services\ExchangeRates;

use App\Models\ExchangeRate;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class CurrencyConversionService
{
    /** @return array<string, string> AUD-based rates keyed by target currency */
    public function currentRates(): array
    {
        $snapshots = Cache::remember('commerce.currency_rates.AUD', now()->addMinutes(55), function (): array {
            $currencies = ['AUD', 'NZD', 'LKR', 'EUR', 'USD'];
            $snapshots = [];

            foreach (array_diff($currencies, ['AUD']) as $currency) {
                $rate = ExchangeRate::query()
                    ->where('from_currency', 'AUD')
                    ->where('to_currency', $currency)
                    ->latest('fetched_at')
                    ->latest('id')
                    ->first();

                if ($rate !== null) {
                    $snapshots[$currency] = [
                        'rate' => (string) $rate->rate,
                        'fetched_at' => $rate->fetched_at->toIso8601String(),
                    ];
                }
            }

            return $snapshots;
        });

        $staleThreshold = now()->subHours((int) config('commerce.exchange_rate_stale_hours', 24));
        $rates = ['AUD' => '1.00000000'];

        foreach ($snapshots as $currency => $snapshot) {
            if (CarbonImmutable::parse($snapshot['fetched_at'])->greaterThanOrEqualTo($staleThreshold)) {
                $rates[$currency] = $snapshot['rate'];
            }
        }

        return $rates;
    }

    public function convert(string $amount, string $currency): string
    {
        $currency = strtoupper($currency);

        if ($currency === 'AUD') {
            return Money::fromString($amount)->amount;
        }

        $rate = $this->currentRates()[$currency] ?? null;

        if (! is_string($rate)) {
            throw new RuntimeException("A current AUD to {$currency} exchange rate is unavailable.");
        }

        return number_format((float) $amount * (float) $rate, 2, '.', '');
    }
}
