<?php

namespace App\Http\Requests;

use App\ValueObjects\Currency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCurrencyPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'currency' => [
                'required',
                'string',
                Rule::in(Currency::supported()),
                Rule::exists('currencies', 'code')->where('is_enabled', true),
            ],
        ];
    }
}
