<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Order\CreateReplacementOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateReplacementOrderRequest;
use App\Http\Requests\Admin\StoreOrderRefundRequest;
use App\Http\Requests\Admin\StoreOrderReturnRequest;
use App\Http\Requests\Admin\StoreVendorReimbursementRequest;
use App\Http\Requests\Admin\UpdateOrderReturnStatusRequest;
use App\Http\Requests\Admin\UpdateOrderReturnTrackingRequest;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Shipment;
use App\Notifications\ReturnCustomerNotification;
use App\Services\Fulfillment\FulfillmentStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

class OrderReturnController extends Controller
{
    public function __construct(
        private readonly FulfillmentStatusService $fulfillmentStatusService,
    ) {}

    public function store(StoreOrderReturnRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('updateStatus', $order);

        $validated = $request->validated();
        $shipment = isset($validated['shipment_id'])
            ? Shipment::query()
                ->where('order_id', $order->id)
                ->findOrFail($validated['shipment_id'])
            : null;

        $this->fulfillmentStatusService->createReturnRequest(
            order: $order,
            actor: $request->user(),
            reason: $validated['reason'],
            items: $validated['items'],
            shipment: $shipment,
            customerNote: $validated['customer_note'] ?? null,
            adminNote: $validated['admin_note'] ?? null,
        );

        return back()->with('status', 'Return request recorded.');
    }

    public function updateStatus(
        UpdateOrderReturnStatusRequest $request,
        Order $order,
        OrderReturn $orderReturn,
    ): RedirectResponse {
        Gate::authorize('updateStatus', $order);

        if ($orderReturn->order_id !== $order->id) {
            abort(404);
        }

        $validated = $request->validated();

        $this->fulfillmentStatusService->updateReturnStatus(
            order: $order,
            orderReturn: $orderReturn,
            nextStatus: $validated['return_status'],
            actor: $request->user(),
            reason: $validated['reason'] ?? null,
            note: $validated['note'] ?? null,
            resolution: $validated['resolution'] ?? null,
        );

        return back()->with('status', 'Return status updated.');
    }

    public function updateTracking(
        UpdateOrderReturnTrackingRequest $request,
        Order $order,
        OrderReturn $orderReturn,
    ): RedirectResponse {
        Gate::authorize('updateStatus', $order);

        if ($orderReturn->order_id !== $order->id) {
            abort(404);
        }

        $this->fulfillmentStatusService->updateReturnTracking(
            order: $order,
            orderReturn: $orderReturn,
            actor: $request->user(),
            shippingCarrierId: $request->integer('shipping_carrier_id'),
            trackingNumber: $request->validated('tracking_number'),
            shippingServiceId: $request->integer('shipping_service_id') ?: null,
            parcelMetrics: $request->safe()->only([
                'package_count',
                'parcel_weight',
                'weight_unit',
                'parcel_length',
                'parcel_width',
                'parcel_height',
                'parcel_dimension_unit',
            ]),
        );

        return back()->with('status', 'Return tracking updated.');
    }

    public function storeRefund(
        StoreOrderRefundRequest $request,
        Order $order,
        OrderReturn $orderReturn,
    ): RedirectResponse {
        if ($orderReturn->order_id !== $order->id) {
            abort(404);
        }

        $validated = $request->validated();
        $this->fulfillmentStatusService->recordRefund(
            order: $order,
            orderReturn: $orderReturn,
            actor: $request->user(),
            method: $validated['refund_method'],
            status: $validated['refund_status'],
            amount: $validated['amount'] ?? null,
            refundReference: $validated['refund_reference'] ?? null,
            providerReference: $validated['provider_reference'] ?? null,
            note: $validated['note'] ?? null,
        );

        return back()->with('status', 'Refund record saved.');
    }

    public function storeVendorReimbursement(StoreVendorReimbursementRequest $request, Order $order, OrderReturn $orderReturn): RedirectResponse
    {
        if ($orderReturn->order_id !== $order->id) {
            abort(404);
        }

        $validated = $request->validated();
        $this->fulfillmentStatusService->recordVendorReimbursement($order, $orderReturn, $request->user(), $validated['amount'], $validated['status'], $validated['reference'] ?? null, $validated['note'] ?? null);

        return back()->with('status', 'Vendor reimbursement recorded.');
    }

    public function createReplacement(CreateReplacementOrderRequest $request, Order $order, OrderReturn $orderReturn, CreateReplacementOrder $action): RedirectResponse
    {
        if ($orderReturn->order_id !== $order->id) {
            abort(404);
        }

        $validated = $request->validated();
        $product = Product::query()->where('status', 'active')->whereHas('vendor', fn ($query) => $query->where('status', 'approved'))->findOrFail($validated['replacement_product_id']);
        $replacement = $action->handle($order, $orderReturn->load('items'), $product, $validated['replacement_quantity']);

        if (filled($orderReturn->customer_email)) {
            Notification::route('mail', $orderReturn->customer_email)
                ->notify(new ReturnCustomerNotification($order, $orderReturn->fresh(), 'replacement_completed'));
        }

        return back()->with('status', "Replacement order {$replacement->order_number} created without additional customer payment.");
    }
}
