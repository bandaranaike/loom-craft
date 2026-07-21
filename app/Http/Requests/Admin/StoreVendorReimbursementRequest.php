<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use App\Models\OrderReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreVendorReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');
        $orderReturn = $this->route('orderReturn');

        return $order instanceof Order && $orderReturn instanceof OrderReturn
            && $orderReturn->order_id === $order->id
            && $this->user()?->role === 'admin' && Gate::allows('updateStatus', $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'status' => ['required', 'string', Rule::in(['pending', 'paid', 'failed'])],
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
