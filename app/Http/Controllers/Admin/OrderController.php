<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Order\ListAdminOrders;
use App\Actions\Order\ShowAdminOrder;
use App\DTOs\Order\OrderIndexData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOfflineOrderRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Http\Requests\Admin\UpdateShipmentDeliveryEvidenceRequest;
use App\Http\Requests\Admin\UpdateShipmentParcelRequest;
use App\Http\Requests\Admin\UpdateShipmentStatusRequest;
use App\Http\Requests\Admin\UpdateShipmentTrackingRequest;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Fulfillment\FulfillmentStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly FulfillmentStatusService $fulfillmentStatusService,
    ) {}

    public function index(Request $request, ListAdminOrders $action): Response
    {
        $result = $action->handle(OrderIndexData::fromRequest($request));

        return Inertia::render('admin/orders/index', [
            ...$result->toArray(),
        ]);
    }

    public function show(Order $order, ShowAdminOrder $action): Response
    {
        $result = $action->handle($order->id);

        return Inertia::render('admin/orders/show', [
            'order' => $result->toArray(),
        ]);
    }

    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Order $order,
    ): RedirectResponse {
        $this->fulfillmentStatusService->updateOrderStatus(
            $order,
            $request->validated('order_status'),
            $request->user(),
        );

        return back()->with('status', 'Order status updated.');
    }

    public function updateOffline(
        UpdateOfflineOrderRequest $request,
        Order $order,
    ): RedirectResponse {
        $payment = $order->payment;
        $validated = $request->validated();

        if ($payment === null) {
            abort(404);
        }

        $this->fulfillmentStatusService->updatePaymentStatus(
            $order,
            $payment,
            $validated['payment_status'],
            $request->user(),
            codSettlement: [
                'remitted_amount' => $validated['cod_remitted_amount'] ?? null,
                'reference' => $validated['cod_remittance_reference'] ?? null,
                'note' => $validated['cod_settlement_note'] ?? null,
            ],
        );

        return back()->with('status', 'Offline payment status updated.');
    }

    public function updateShipmentStatus(
        UpdateShipmentStatusRequest $request,
        Order $order,
        Shipment $shipment,
    ): RedirectResponse {
        $this->fulfillmentStatusService->updateShipmentStatus(
            $order,
            $shipment,
            $request->validated('shipment_status'),
            $request->user(),
            deliveryExceptionReason: $request->validated('delivery_exception_reason'),
            deliveryExceptionNote: $request->validated('delivery_exception_note'),
        );

        return back()->with('status', 'Shipment status updated.');
    }

    public function updateShipmentTracking(
        UpdateShipmentTrackingRequest $request,
        Order $order,
        Shipment $shipment,
    ): RedirectResponse {
        $this->fulfillmentStatusService->updateShipmentTracking(
            $order,
            $shipment,
            $request->user(),
            $request->integer('shipping_carrier_id'),
            $request->validated('tracking_number'),
            $request->integer('shipping_service_id') ?: null,
            $request->validated('external_tracking_number'),
        );

        return back()->with('status', 'Shipment tracking updated.');
    }

    public function updateShipmentParcel(
        UpdateShipmentParcelRequest $request,
        Order $order,
        Shipment $shipment,
    ): RedirectResponse {
        $this->fulfillmentStatusService->updateShipmentParcel(
            $order,
            $shipment,
            $request->user(),
            $request->validated(),
        );

        return back()->with('status', 'Shipment parcel details updated.');
    }

    public function updateShipmentDeliveryEvidence(
        UpdateShipmentDeliveryEvidenceRequest $request,
        Order $order,
        Shipment $shipment,
    ): RedirectResponse {
        $validated = $request->validated();
        $file = $request->file('evidence');
        $path = $file?->store('shipment-delivery-evidence', 'public');

        $this->fulfillmentStatusService->recordDeliveryEvidence($order, $shipment, $request->user(), [
            'recipient_name' => $validated['recipient_name'] ?? null,
            'proof_reference' => $validated['proof_reference'] ?? null,
            'evidence_path' => $path,
            'evidence_original_name' => $file?->getClientOriginalName(),
            'evidence_mime_type' => $file?->getClientMimeType(),
            'note' => $validated['note'] ?? null,
        ]);

        return back()->with('status', 'Delivery evidence updated.');
    }

    public function destroy(Order $order): RedirectResponse
    {
        Gate::authorize('delete', $order);

        $order->delete();

        return redirect()->route('admin.orders.index')
            ->with('status', 'Order deleted.');
    }
}
