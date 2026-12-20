<?php

use App\Models\Currency;
use App\Models\ExchangeRate;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('seeds the supported currencies without duplicating records', function () {
    $seeder = app(CurrencySeeder::class);
    $seeder->run();
    $seeder->run();

    expect(Currency::query()->count())->toBe(5)
        ->and(Currency::query()->where('code', 'AUD')->value('symbol'))->toBe('A$');
});

it('persists a validated visitor currency preference in session and secure cookie', function () {
    app(CurrencySeeder::class)->run();
    $csrfToken = 'currency-preference-test-token';

    $response = $this->withSession(['_token' => $csrfToken])
        ->from('/')
        ->post('/currency', ['_token' => $csrfToken, 'currency' => 'NZD']);

    $response->assertRedirect('/')->assertCookie('display_currency', 'NZD');

    $cookie = $response->getCookie('display_currency');

    expect(session('display_currency'))->toBe('NZD')
        ->and($cookie?->isSecure())->toBeTrue()
        ->and($cookie?->isHttpOnly())->toBeTrue()
        ->and($cookie?->getSameSite())->toBe('lax');
});

it('rejects currencies outside the supported list', function () {
    $csrfToken = 'currency-preference-test-token';

    $this->withSession(['_token' => $csrfToken])
        ->from('/')
        ->post('/currency', ['_token' => $csrfToken, 'currency' => 'GBP'])
        ->assertSessionHasErrors('currency');

    expect(session()->has('display_currency'))->toBeFalse();
});

it('selects the visitor region currency when a current exchange rate exists', function () {
    app(CurrencySeeder::class)->run();
    ExchangeRate::factory()->create([
        'from_currency' => 'AUD',
        'to_currency' => 'NZD',
        'rate' => '1.10000000',
        'fetched_at' => now(),
    ]);

    $this->withHeader('Accept-Language', 'en-NZ,en;q=0.9')
        ->get('/')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('currency.selected', 'NZD'));
});

it('falls back to AUD for an unknown region or unavailable display rates', function () {
    app(CurrencySeeder::class)->run();

    $this->withHeader('Accept-Language', 'en-GB,en;q=0.9')
        ->get('/')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->where('currency.selected', 'AUD'));
});
