<?php

use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('allows an owning customer to cancel an order before shipment', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'guest_name' => null,
        'guest_email' => null,
        'status' => 'paid',
    ]);
    Payment::query()->create([
        'order_id' => $order->id,
        'method' => 'bank_transfer',
        'status' => 'paid',
        'amount' => '180.00',
        'currency' => 'LKR',
    ]);
    Shipment::factory()->create([
        'order_id' => $order->id,
        'shipped_at' => null,
    ]);
    Notification::fake();

    $this->actingAs($customer)
        ->post(route('orders.cancel', ['order' => $order->public_id]))
        ->assertRedirect()
        ->assertSessionHas('status', 'Your order was cancelled. Any eligible refund will be processed within two working days.');

    $this->assertDatabaseHas('orders', [
        'id' => $order->id,
        'status' => 'cancelled',
        'cancellation_reason' => 'customer_request',
        'cancelled_by' => $customer->id,
    ]);

    $this->assertDatabaseHas('fulfillment_status_histories', [
        'order_id' => $order->id,
        'domain' => 'order',
        'from_status' => 'paid',
        'to_status' => 'cancelled',
        'actor_id' => $customer->id,
    ]);
});

it('prevents customers from cancelling an order after shipment', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'guest_name' => null,
        'guest_email' => null,
        'status' => 'confirmed',
    ]);
    Payment::query()->create([
        'order_id' => $order->id,
        'method' => 'stripe',
        'status' => 'paid',
        'amount' => '180.00',
        'currency' => 'LKR',
    ]);
    Shipment::factory()->create([
        'order_id' => $order->id,
        'shipped_at' => now()->subHour(),
        'status' => 'dispatched',
    ]);

    $this->actingAs($customer)
        ->from(route('orders.show', ['order' => $order->public_id]))
        ->post(route('orders.cancel', ['order' => $order->public_id]))
        ->assertRedirect(route('orders.show', ['order' => $order->public_id]))
        ->assertSessionHasErrors('order');

    expect($order->fresh()->status)->toBe('confirmed');
});

it('does not expose cancellation to a guest order viewer', function () {
    $order = Order::factory()->create(['status' => 'paid']);
    Payment::query()->create([
        'order_id' => $order->id,
        'method' => 'cod',
        'status' => 'collection_pending',
        'amount' => '180.00',
        'currency' => 'LKR',
    ]);
    Shipment::factory()->create(['order_id' => $order->id]);

    $this->withSession(['guest_order_id' => $order->id])
        ->get(route('orders.show', ['order' => $order->public_id]))
        ->assertInertia(fn ($page) => $page
            ->where('order.can_cancel', false)
            ->where('order.cancellation_message', null));
});
