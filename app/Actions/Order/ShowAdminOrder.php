<?php

namespace App\Actions\Order;

use App\DTOs\Order\AdminOrderSummaryResult;
use App\DTOs\Order\OrderAddressSummary;
use App\DTOs\Order\OrderItemSummary;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ShippingCarrier;
use App\Models\ShippingService;
use App\Services\Fulfillment\FulfillmentStatusService;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ShowAdminOrder
{
    public function __construct(
        private readonly FulfillmentStatusService $fulfillmentStatusService,
    ) {}

    public function handle(int $orderId): AdminOrderSummaryResult
    {
        Gate::authorize('viewAny', Order::class);

        $order = Order::query()
            ->with(['items.product.vendor', 'addresses', 'payment', 'user', 'shipments.shippingCarrier', 'shipments.shippingService', 'shipments.items.orderItem.product', 'shipments.items.orderItem.vendor', 'returns.items.orderItem.product', 'returns.evidence', 'returns.refunds'])
            ->findOrFail($orderId);

        $payment = $order->payment;

        if (! $payment instanceof Payment) {
            throw new \RuntimeException('Order payment is missing.');
        }

        $items = $order->items->map(function (OrderItem $item): OrderItemSummary {
            $product = $item->product;
            $vendor = $product?->vendor;

            if ($product === null || $vendor === null) {
                throw new \RuntimeException('Order item references missing product or vendor.');
            }

            return new OrderItemSummary(
                $item->id,
                $product->name,
                $vendor->display_name,
                $vendor->slug,
                $item->quantity,
                Money::fromString((string) $item->unit_price)->amount,
                Money::fromString((string) $item->line_total)->amount,
                productSlug: $product->resolveSlug(),
            );
        })->all();

        $addresses = $order->addresses->map(fn (OrderAddress $address): OrderAddressSummary => new OrderAddressSummary(
            $address->type,
            $address->full_name,
            $address->line1,
            $address->line2,
            $address->city,
            $address->region,
            $address->postal_code,
            $address->country_code,
            $address->phone,
        ))->all();

        $shippingAddress = $order->addresses->firstWhere('type', 'shipping');

        $shipment = $order->shipments->first();

        return new AdminOrderSummaryResult(
            $order->id,
            $order->public_id,
            $order->order_number,
            $order->status,
            $order->currency,
            Money::fromString((string) $order->subtotal)->amount,
            Money::fromString((string) $order->commission_total)->amount,
            Money::fromString((string) $order->total)->amount,
            $order->shipping_responsibility,
            $order->placed_at?->toIso8601String(),
            $payment->method,
            $payment->status,
            $order->user?->name ?? $order->guest_name,
            $order->user?->email ?? $order->guest_email,
            $shippingAddress?->phone ?? $order->user?->phone,
            $items,
            $addresses,
            $shipment === null ? null : [
                'id' => $shipment->id,
                'shipment_number' => $shipment->shipment_number,
                'status' => $shipment->status,
                'tracking_number' => $shipment->tracking_number,
                'external_tracking_number' => $shipment->external_tracking_number,
                'shipping_carrier_id' => $shipment->shipping_carrier_id,
                'shipping_service_id' => $shipment->shipping_service_id,
                'carrier' => $shipment->shippingCarrier?->name ?? $shipment->carrier,
                'service_level' => $shipment->shippingService?->name ?? $shipment->service_level,
                'package_count' => $shipment->package_count,
                'parcel_item_count' => $shipment->parcel_item_count,
                'parcel_weight' => $shipment->parcel_weight,
                'weight_unit' => $shipment->weight_unit,
                'parcel_length' => $shipment->parcel_length,
                'parcel_width' => $shipment->parcel_width,
                'parcel_height' => $shipment->parcel_height,
                'parcel_dimension_unit' => $shipment->parcel_dimension_unit,
                'parcel_styles' => $shipment->parcel_styles,
                'parcel_materials' => $shipment->parcel_materials,
                'vendor_preparing_at' => $shipment->vendor_preparing_at?->toIso8601String(),
                'vendor_handed_to_admin_at' => $shipment->vendor_handed_to_admin_at?->toIso8601String(),
                'admin_received_at' => $shipment->admin_received_at?->toIso8601String(),
                'quality_checked_at' => $shipment->quality_checked_at?->toIso8601String(),
                'packed_at' => $shipment->packed_at?->toIso8601String(),
                'shipped_at' => $shipment->shipped_at?->toIso8601String(),
                'delivered_at' => $shipment->delivered_at?->toIso8601String(),
                'delivery_recipient_name' => $shipment->delivery_recipient_name,
                'delivery_proof_reference' => $shipment->delivery_proof_reference,
                'delivery_evidence_url' => is_string($shipment->delivery_evidence_path) ? Storage::disk('public')->url($shipment->delivery_evidence_path) : null,
                'delivery_note' => $shipment->delivery_note,
                'delivery_exception_reason' => $shipment->delivery_exception_reason,
                'delivery_exception_note' => $shipment->delivery_exception_note,
                'failed_delivery_attempts' => $shipment->failed_delivery_attempts,
            ],
            $this->paymentProof($payment),
            $this->fulfillmentStatusService->paymentStatusOptionsFor($payment),
            $this->fulfillmentStatusService->allowedNextOrderStatuses($order, auth()->user()),
            $shipment === null ? [] : $this->fulfillmentStatusService->allowedNextShipmentStatuses($order, $shipment, auth()->user()),
            $this->shippingCarriers(),
            Gate::allows('manageOffline', $order),
            Gate::allows('delete', $order),
            $order->returns->map(static fn ($return): array => [
                'id' => $return->id,
                'return_number' => $return->return_number,
                'status' => $return->status,
                'reason' => $return->reason,
                'resolution' => $return->resolution,
                'customer_note' => $return->customer_note,
                'customer_email' => $return->customer_email,
                'vendor_reimbursement_amount' => $return->vendor_reimbursement_amount,
                'vendor_reimbursement_currency' => $return->vendor_reimbursement_currency,
                'vendor_reimbursement_status' => $return->vendor_reimbursement_status,
                'vendor_reimbursement_reference' => $return->vendor_reimbursement_reference,
                'replacement_product_id' => $return->replacement_product_id,
                'replacement_order_id' => $return->replacement_order_id,
                'replacement_shipment_id' => $return->replacement_shipment_id,
                'requested_at' => $return->requested_at?->toIso8601String(),
                'items' => $return->items->map(static fn ($item): array => [
                    'id' => $item->order_item_id,
                    'name' => $item->orderItem?->product?->name ?? 'Product',
                    'quantity' => $item->quantity,
                    'resolution' => $item->resolution,
                ])->values()->all(),
                'evidence' => $return->evidence->map(static fn ($evidence): array => [
                    'original_name' => $evidence->original_name,
                    'mime_type' => $evidence->mime_type,
                    'size' => $evidence->size,
                ])->values()->all(),
                'refunds' => $return->refunds->map(static fn ($refund): array => [
                    'id' => $refund->id,
                    'method' => $refund->method,
                    'status' => $refund->status,
                    'amount' => (string) $refund->amount,
                    'currency' => $refund->currency,
                    'refund_reference' => $refund->refund_reference,
                    'completed_at' => $refund->completed_at?->toIso8601String(),
                ])->values()->all(),
            ])->values()->all(),
            Product::query()->where('status', 'active')->whereHas('vendor', fn ($query) => $query->where('status', 'approved'))->orderBy('name')->get(['id', 'name'])->map(fn (Product $product): array => ['id' => $product->id, 'name' => $product->name])->all(),
        );
    }

    /**
     * @return array{url: string, original_name: string, mime_type: string, uploaded_at: ?string}|null
     */
    private function paymentProof(Payment $payment): ?array
    {
        if (! is_string($payment->bank_transfer_slip_path) || $payment->bank_transfer_slip_path === '') {
            return null;
        }

        return [
            'url' => Storage::disk('public')->url($payment->bank_transfer_slip_path),
            'original_name' => $payment->bank_transfer_slip_original_name ?? 'bank-transfer-slip',
            'mime_type' => $payment->bank_transfer_slip_mime_type ?? 'application/octet-stream',
            'uploaded_at' => $payment->bank_transfer_slip_uploaded_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{id: int, name: string, services: list<array{id: int, name: string}>}>
     */
    private function shippingCarriers(): array
    {
        return ShippingCarrier::query()
            ->where('is_active', true)
            ->with(['services' => fn ($query) => $query
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(static fn (ShippingCarrier $carrier): array => [
                'id' => $carrier->id,
                'name' => $carrier->name,
                'services' => $carrier->services
                    ->map(static fn (ShippingService $service): array => [
                        'id' => $service->id,
                        'name' => $service->name,
                    ])
                    ->all(),
            ])
            ->all();
    }
}
