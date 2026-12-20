<?php

namespace App\Http\Middleware;

use App\Models\Currency;
use App\Services\ExchangeRates\CurrencyConversionService;
use App\Support\Site;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $availableCurrencies = Currency::query()
            ->where('is_enabled', true)
            ->orderBy('code')
            ->get(['code', 'name', 'symbol', 'decimal_places']);
        $rates = app(CurrencyConversionService::class)->currentRates();
        $displayCurrency = $this->resolveDisplayCurrency($request, $availableCurrencies->pluck('code')->all());

        if (! array_key_exists($displayCurrency, $rates)) {
            $displayCurrency = 'AUD';
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'site' => Site::inertiaPayload(),
            'currency' => [
                'base' => 'AUD',
                'selected' => $displayCurrency,
                'available' => $availableCurrencies,
                'rates' => $rates,
            ],
            'auth' => [
                'user' => $user,
                'vendor' => $user?->vendor
                    ? [
                        'id' => $user->vendor->id,
                        'slug' => $user->vendor->slug,
                        'status' => $user->vendor->status,
                    ]
                    : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @param list<string> $availableCurrencyCodes */
    private function resolveDisplayCurrency(Request $request, array $availableCurrencyCodes): string
    {
        $savedCurrency = $request->session()->get('display_currency', $request->cookie('display_currency'));

        if (is_string($savedCurrency) && in_array(strtoupper($savedCurrency), $availableCurrencyCodes, true)) {
            return strtoupper($savedCurrency);
        }

        $language = (string) $request->header('Accept-Language');
        preg_match('/[-_]([A-Z]{2})(?:[,;]|$)/i', $language, $matches);
        $country = strtoupper($matches[1] ?? '');

        $regionalCurrency = match ($country) {
            'AU' => 'AUD',
            'NZ' => 'NZD',
            'LK' => 'LKR',
            'US' => 'USD',
            'AT', 'BE', 'CY', 'DE', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PT', 'SI', 'SK' => 'EUR',
            default => 'AUD',
        };

        return in_array($regionalCurrency, $availableCurrencyCodes, true) ? $regionalCurrency : 'AUD';
    }
}
