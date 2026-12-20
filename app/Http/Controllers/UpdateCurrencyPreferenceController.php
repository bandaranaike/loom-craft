<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCurrencyPreferenceRequest;
use Illuminate\Http\RedirectResponse;

class UpdateCurrencyPreferenceController extends Controller
{
    public function __invoke(UpdateCurrencyPreferenceRequest $request): RedirectResponse
    {
        $currency = strtoupper($request->validated('currency'));
        $request->session()->put('display_currency', $currency);

        return back()->withCookie(cookie(
            'display_currency',
            $currency,
            60 * 24 * 365,
            '/',
            null,
            true,
            true,
            false,
            'lax',
        ));
    }
}
