<?php

namespace App\Services\Fulfillment;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Support\Site;

class ReturnLabelDataBuilder
{
    public function __construct(private readonly ShipmentLabelCodeGenerator $codeGenerator) {}

    /** @return array<string, mixed> */
    public function build(Order $order, OrderReturn $orderReturn): array
    {
        if ($orderReturn->order_id !== $order->id) {
            abort(404);
        }

        $order->loadMissing(['addresses', 'user']);
        $orderReturn->loadMissing(['items.orderItem.product', 'items.orderItem.vendor']);
        $shippingAddress = $order->addresses->firstWhere('type', 'shipping');
        $site = Site::current();
        $returnNumber = $orderReturn->return_number ?? sprintf('Return #%d', $orderReturn->id);
        $orderNumber = $order->order_number ?? $order->public_id ?? sprintf('Order #%d', $order->id);
        $items = $orderReturn->items->map(static fn ($returnItem): array => [
            'name' => $returnItem->orderItem?->product?->name ?? 'Returned product',
            'code' => $returnItem->orderItem?->product?->product_code,
            'quantity' => (int) $returnItem->quantity,
            'vendor' => $returnItem->orderItem?->vendor?->display_name ?? $returnItem->orderItem?->product?->vendor?->display_name,
        ])->values()->all();
        $firstItem = $items[0] ?? ['name' => 'Returned product', 'code' => null, 'quantity' => 0, 'vendor' => null];

        return [
            'document_title' => sprintf('Return Label %s', $returnNumber), 'brand_name' => (string) ($site['display_name'] ?? $site['name'] ?? 'Marketplace'),
            'order_number' => $orderNumber, 'public_id' => $order->public_id, 'invoice_number' => $returnNumber, 'shipment_number' => $returnNumber,
            'tracking_number' => $orderReturn->tracking_number ?? 'Pending', 'carrier' => $orderReturn->carrier ?? 'Pending', 'service_level' => $orderReturn->service_level ?? 'Standard',
            'order_date' => $orderReturn->requested_at?->format('d M Y') ?? now()->format('d M Y'), 'amount_to_pay' => 'NO PAYMENT REQUIRED',
            'ship_to' => ['name' => $shippingAddress?->full_name ?? $order->user?->name ?? $order->guest_name ?? 'Customer', 'lines' => array_values(array_filter([$shippingAddress?->line1, $shippingAddress?->line2, $shippingAddress?->city, $shippingAddress?->region, $shippingAddress?->postal_code, $shippingAddress?->country_code])), 'phone' => $shippingAddress?->phone],
            'return_to' => $this->returnAddress($site),
            'parcel' => ['package_count' => (string) ($orderReturn->package_count ?? 1), 'item_count' => array_sum(array_column($items, 'quantity')), 'styles' => 'Customer return', 'materials' => 'See returned items', 'sizes' => 'See returned items', 'weight' => $orderReturn->parcel_weight === null ? 'Pending' : sprintf('%s %s', $orderReturn->parcel_weight, $orderReturn->weight_unit ?? 'kg'), 'dimensions' => 'Pending'],
            'product' => ['name' => $firstItem['name'], 'code' => $firstItem['code'], 'quantity' => $firstItem['quantity'], 'item_count' => count($items), 'dimensions' => null, 'vendor' => $firstItem['vendor']], 'products' => $items,
            'codes' => ['tracking_payload' => $returnNumber, 'tracking_barcode' => $this->codeGenerator->barcodeDataUri($returnNumber, 2.2, 58), 'order_barcode' => $this->codeGenerator->barcodeDataUri($orderNumber, 1.2, 36), 'invoice_barcode' => $this->codeGenerator->barcodeDataUri($returnNumber, 1.2, 36), 'tracking_qr' => $this->codeGenerator->qrDataUri($returnNumber)],
            'assets' => ['logo' => null, 'fragile' => null, 'hand_made' => null, 'handle_with_care' => null, 'keep_dry' => null, 'recycle' => null, 'made_in_sri_lanka' => null], 'print_generated_at' => now()->format('d M Y H:i'),
        ];
    }

    /** @return array{name: string, lines: list<string>, phone: ?string} */
    private function returnAddress(array $site): array
    {
        $address = $site['fulfillment_return_address'] ?? [];

        return ['name' => (string) ($address['name'] ?? 'Marketplace Returns'), 'lines' => array_values(array_map('strval', $address['lines'] ?? ['Contact marketplace support'])), 'phone' => isset($address['phone']) ? (string) $address['phone'] : null];
    }
}
