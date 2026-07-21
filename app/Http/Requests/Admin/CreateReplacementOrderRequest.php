<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use App\Models\OrderReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CreateReplacementOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');
        $orderReturn = $this->route('orderReturn');

        return $order instanceof Order && $orderReturn instanceof OrderReturn && $orderReturn->order_id === $order->id && $this->user()?->role === 'admin' && Gate::allows('updateStatus', $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'replacement_product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'replacement_quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
