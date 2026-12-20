<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['AUD', 'Australian Dollar', 'A$', 2],
            ['NZD', 'New Zealand Dollar', 'NZ$', 2],
            ['LKR', 'Sri Lankan Rupee', 'Rs.', 2],
            ['EUR', 'Euro', '€', 2],
            ['USD', 'US Dollar', 'US$', 2],
        ] as [$code, $name, $symbol, $decimalPlaces]) {
            Currency::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'symbol' => $symbol, 'decimal_places' => $decimalPlaces],
            );
        }
    }
}
