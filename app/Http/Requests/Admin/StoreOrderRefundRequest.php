<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use App\Models\OrderReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');
        $orderReturn = $this->route('orderReturn');

        return $this->user()?->role === 'admin'
            && $order instanceof Order
            && $orderReturn instanceof OrderReturn
            && $orderReturn->order_id === $order->id;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'refund_method' => ['required', Rule::in(['stripe', 'paypal', 'bank_transfer'])],
            'refund_status' => ['required', Rule::in(['pending', 'completed', 'failed'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'refund_reference' => ['nullable', 'string', 'max:255'],
            'provider_reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
