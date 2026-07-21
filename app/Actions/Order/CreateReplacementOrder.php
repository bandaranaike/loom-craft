<?php

namespace App\Actions\Order;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateReplacementOrder
{
    public function handle(Order $order, OrderReturn $orderReturn, Product $product, int $quantity): Order
    {
        if ($orderReturn->order_id !== $order->id || $quantity < 1 || $product->status !== 'active' || $product->vendor?->status !== 'approved') {
            throw ValidationException::withMessages(['replacement_product_id' => 'Select a valid replacement product.']);
        }

        $requestedQuantity = (int) $orderReturn->items->sum('quantity');

        if ($quantity !== $requestedQuantity) {
            throw ValidationException::withMessages(['replacement_quantity' => 'Replacement quantity must match the approved returned quantity.']);
        }

        return DB::transaction(function () use ($order, $orderReturn, $product, $quantity): Order {
            $replacement = Order::query()->create([
                'user_id' => $order->user_id,
                'guest_name' => $order->guest_name,
                'guest_email' => $order->guest_email,
                'status' => 'confirmed',
                'currency' => $order->currency,
                'subtotal' => '0.00',
                'commission_total' => '0.00',
                'total' => '0.00',
                'shipping_responsibility' => $order->shipping_responsibility,
                'placed_at' => now(),
            ]);

            $item = $replacement->items()->create([
                'product_id' => $product->id,
                'vendor_id' => $product->vendor_id,
                'quantity' => $quantity,
                'unit_price' => '0.00',
                'commission_rate' => '0.00',
                'commission_amount' => '0.00',
                'line_total' => '0.00',
            ]);

            $order->loadMissing('addresses');
            $replacement->addresses()->createMany($order->addresses->map(fn ($address): array => [
                'type' => $address->type,
                'full_name' => $address->full_name,
                'line1' => $address->line1,
                'line2' => $address->line2,
                'city' => $address->city,
                'region' => $address->region,
                'postal_code' => $address->postal_code,
                'country_code' => $address->country_code,
                'phone' => $address->phone,
            ])->all());

            $replacement->payment()->create([
                'method' => 'replacement',
                'status' => 'paid',
                'amount' => '0.00',
                'currency' => $order->currency,
                'original_amount' => '0.00',
                'original_currency' => $order->currency,
            ]);

            $shipment = $replacement->shipments()->create([
                'vendor_id' => $product->vendor_id,
                'responsibility' => $order->shipping_responsibility,
                'status' => 'pending',
                'package_count' => 1,
            ]);
            $shipment->items()->create(['order_item_id' => $item->id, 'quantity' => $quantity]);

            $orderReturn->update([
                'replacement_product_id' => $product->id,
                'replacement_order_id' => $replacement->id,
                'replacement_shipment_id' => $shipment->id,
                'resolution' => 'replacement',
            ]);

            return $replacement;
        });
    }
}
