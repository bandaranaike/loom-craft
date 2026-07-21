<?php

namespace App\Services\Fulfillment;

use App\Enums\FulfillmentStatusDomain;
use App\Enums\OrderReturnStatus;
use App\Models\FulfillmentStatusHistory;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\User;
use App\Notifications\ReturnCustomerNotification;
use App\Support\Site;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class CustomerReturnService
{
    /**
     * @param  list<array{order_item_id: int, quantity: int}>  $items
     * @param  list<UploadedFile>  $evidence
     */
    public function create(
        Order $order,
        array $items,
        string $reason,
        string $resolution,
        string $customerNote,
        string $customerEmail,
        string $customerPhone,
        string $preferredContact,
        ?User $user = null,
        array $evidence = [],
        ?string $returnHandling = null,
    ): OrderReturn {
        $this->validateEligibility($order, $items);

        return DB::transaction(function () use ($order, $items, $reason, $resolution, $customerNote, $customerEmail, $customerPhone, $preferredContact, $user, $evidence, $returnHandling): OrderReturn {
            $orderReturn = $order->returns()->create([
                'site_key' => Site::key(),
                'requested_by' => $user?->id,
                'status' => OrderReturnStatus::Requested->value,
                'reason' => $reason,
                'resolution' => $resolution,
                'return_handling' => $returnHandling ?? (Site::is('naturesnature') && in_array($reason, ['spoiled', 'unsafe'], true) ? 'evidence_only' : 'physical'),
                'customer_note' => $customerNote,
                'customer_email' => $customerEmail,
                'customer_phone' => $customerPhone,
                'preferred_contact' => $preferredContact,
                'policy_agreed_at' => now(),
                'policy_version' => '2026-07-17',
                'requested_at' => now(),
            ]);

            foreach ($items as $item) {
                $orderReturn->items()->create([
                    'order_item_id' => $item['order_item_id'],
                    'quantity' => $item['quantity'],
                    'resolution' => $resolution,
                ]);
            }

            foreach ($evidence as $file) {
                $orderReturn->evidence()->create([
                    'path' => $file->store('return-evidence'),
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => (string) $file->getClientMimeType(),
                    'size' => $file->getSize() ?: 0,
                ]);
            }

            FulfillmentStatusHistory::query()->create([
                'order_id' => $order->id,
                'order_return_id' => $orderReturn->id,
                'domain' => FulfillmentStatusDomain::Return->value,
                'to_status' => OrderReturnStatus::Requested->value,
                'actor_id' => $user?->id,
                'actor_role' => $user?->role ?? 'customer',
                'reason' => 'return_requested',
                'note' => $customerNote,
            ]);

            $this->notify($order, $orderReturn, 'submitted');

            return $orderReturn;
        });
    }

    private function notify(Order $order, OrderReturn $orderReturn, string $event): void
    {
        if (blank($orderReturn->customer_email)) {
            return;
        }

        Notification::route('mail', $orderReturn->customer_email)
            ->notify(new ReturnCustomerNotification($order, $orderReturn, $event));
    }

    public function cancel(OrderReturn $orderReturn, User $customer): void
    {
        abort_unless($orderReturn->order?->user_id === $customer->id, 403);

        if ($orderReturn->status !== OrderReturnStatus::Requested->value) {
            throw ValidationException::withMessages(['return' => 'A return can only be cancelled before admin approval.']);
        }

        DB::transaction(function () use ($orderReturn, $customer): void {
            $orderReturn->update([
                'status' => OrderReturnStatus::Cancelled->value,
                'cancelled_at' => now(),
                'customer_cancelled_at' => now(),
            ]);

            FulfillmentStatusHistory::query()->create([
                'order_id' => $orderReturn->order_id,
                'order_return_id' => $orderReturn->id,
                'domain' => FulfillmentStatusDomain::Return->value,
                'from_status' => OrderReturnStatus::Requested->value,
                'to_status' => OrderReturnStatus::Cancelled->value,
                'actor_id' => $customer->id,
                'actor_role' => $customer->role,
                'reason' => 'customer_request',
                'note' => 'Customer cancelled the return request before approval.',
            ]);

            $this->notify($orderReturn->order, $orderReturn->fresh(), 'cancelled');
        });
    }

    /** @param list<array{order_item_id: int, quantity: int}> $items */
    private function validateEligibility(Order $order, array $items): void
    {
        if ($order->returns()->exists()) {
            throw ValidationException::withMessages(['return' => 'A return request already exists for this order.']);
        }

        $shipments = $order->shipments()->get();
        $deliveredAt = $shipments->max('delivered_at');

        if ($shipments->isEmpty() || $shipments->contains(fn ($shipment): bool => $shipment->delivered_at === null) || $order->status === 'cancelled') {
            throw ValidationException::withMessages(['return' => 'A return can be requested only after the complete order has been delivered.']);
        }

        if ($deliveredAt === null || now()->greaterThan($deliveredAt->copy()->addDays(7))) {
            throw ValidationException::withMessages(['return' => 'The seven-day return period for this order has expired.']);
        }

        $orderItems = $order->items()->whereIn('id', collect($items)->pluck('order_item_id'))->get()->keyBy('id');

        if ($orderItems->count() !== count($items)) {
            throw ValidationException::withMessages(['items' => 'Select only items from this order.']);
        }

        foreach ($items as $item) {
            if ($item['quantity'] > $orderItems[$item['order_item_id']]->quantity) {
                throw ValidationException::withMessages(['items' => 'Return quantity cannot exceed the ordered quantity.']);
            }
        }
    }
}
