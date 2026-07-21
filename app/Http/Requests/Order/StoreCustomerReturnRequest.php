<?php

namespace App\Http\Requests\Order;

use App\Support\Site;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCustomerReturnRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:64'],
            'resolution' => ['required', 'in:refund,replacement'],
            'return_handling' => ['nullable', 'in:physical,evidence_only'],
            'customer_note' => ['required', 'string', 'max:5000'],
            'customer_phone' => ['required', 'string', 'max:40'],
            'preferred_contact' => ['required', 'in:email,phone'],
            'return_policy_agreement' => ['accepted'],
            'evidence' => ['nullable', 'array', 'max:5'],
            'evidence.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/quicktime', 'max:10240'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (Site::is('naturesnature') && in_array($this->input('reason'), ['spoiled', 'unsafe'], true)) {
            $this->merge(['return_handling' => 'evidence_only']);
        }
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (Site::is('naturesnature') && in_array($this->input('reason'), ['spoiled', 'unsafe'], true) && count($this->file('evidence', [])) === 0) {
                $validator->errors()->add('evidence', 'Photo or video evidence is required for spoiled or unsafe food.');
            }
        }];
    }
}
