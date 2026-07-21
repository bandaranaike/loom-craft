<?php

namespace App\Actions\Order;

use App\Enums\FulfillmentStatusDomain;
use App\Enums\OrderStatus;
use App\Models\FulfillmentStatusHistory;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderCustomerNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelOrder
{
    public function __construct(private readonly OrderCustomerNotifier $orderCustomerNotifier) {}

    public function handle(Order $order, User $customer): void
    {
        abort_unless($order->user_id === $customer->id, 403);

        if ($order->status === OrderStatus::Cancelled->value) {
            throw ValidationException::withMessages(['order' => 'This order has already been cancelled.']);
        }

        if ($order->status === OrderStatus::Closed->value || $order->shipments()->whereNotNull('shipped_at')->exists()) {
            throw ValidationException::withMessages(['order' => 'This order has already been shipped and cannot be cancelled.']);
        }

        DB::transaction(function () use ($order, $customer): void {
            $fromStatus = $order->status;
            $order->update([
                'status' => OrderStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancellation_reason' => 'customer_request',
                'cancelled_by' => $customer->id,
            ]);

            FulfillmentStatusHistory::query()->create([
                'order_id' => $order->id,
                'domain' => FulfillmentStatusDomain::Order->value,
                'from_status' => $fromStatus,
                'to_status' => OrderStatus::Cancelled->value,
                'actor_id' => $customer->id,
                'actor_role' => $customer->role,
                'reason' => 'customer_request',
                'note' => 'Customer requested cancellation before shipment.',
            ]);
        });

        $this->orderCustomerNotifier->orderStatusChanged($order->fresh(), OrderStatus::Cancelled->value);
    }
}
