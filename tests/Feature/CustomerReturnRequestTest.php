<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnAccessToken;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\ReturnAccessLinkNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

it('emails a secure guest return link without exposing order existence', function () {
    $order = Order::factory()->create([
        'order_number' => 'ORD-RETURN-001',
        'guest_email' => 'guest@example.com',
    ]);
    Notification::fake();

    $this->post(route('returns.access-link.store'), [
        'order_number' => $order->order_number,
        'email' => $order->guest_email,
    ])
        ->assertRedirect()
        ->assertSessionHas('status', 'If the order number and email match, we have sent a return request link to that email address.');

    $token = ReturnAccessToken::query()->firstOrFail();

    expect($token->token_hash)->not->toBe($order->order_number)
        ->and($token->used_at)->toBeNull()
        ->and($token->expires_at)->not->toBeNull();

    Notification::assertSentOnDemand(ReturnAccessLinkNotification::class);
});

it('allows an authenticated customer to submit one eligible return request with evidence', function () {
    Storage::fake('local');
    $customer = User::factory()->create(['role' => 'customer']);
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create(['status' => 'approved']);
    $product = Product::factory()->for($vendor)->create(['status' => 'active', 'selling_price' => '180.00']);
    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'guest_name' => null,
        'guest_email' => null,
        'status' => 'fulfilled',
    ]);
    $orderItem = $order->items()->create([
        'product_id' => $product->id,
        'vendor_id' => $vendor->id,
        'quantity' => 2,
        'unit_price' => '90.00',
        'commission_rate' => '100.00',
        'commission_amount' => '180.00',
        'line_total' => '180.00',
    ]);
    Shipment::factory()->create([
        'order_id' => $order->id,
        'status' => 'delivered',
        'delivered_at' => now()->subDay(),
    ]);

    $this->actingAs($customer)
        ->post(route('orders.returns.store', ['order' => $order->public_id]), [
            'items' => [['order_item_id' => $orderItem->id, 'quantity' => 1]],
            'reason' => 'defective',
            'resolution' => 'refund',
            'customer_note' => 'The item arrived with a visible defect.',
            'customer_phone' => '+94771234567',
            'preferred_contact' => 'email',
            'return_policy_agreement' => '1',
            'evidence' => [UploadedFile::fake()->image('issue.jpg')],
        ])
        ->assertRedirect(route('orders.show', ['order' => $order->public_id]))
        ->assertSessionHas('status', 'Your return request was submitted. We are sorry this order did not arrive as expected.');

    $this->assertDatabaseHas('order_returns', [
        'order_id' => $order->id,
        'status' => 'requested',
        'resolution' => 'refund',
        'customer_email' => $customer->email,
        'site_key' => 'loomcraft',
    ]);
    $this->assertDatabaseHas('order_return_items', [
        'order_item_id' => $orderItem->id,
        'quantity' => 1,
    ]);
    $this->assertDatabaseHas('order_return_evidence', [
        'original_name' => 'issue.jpg',
    ]);
});

it('prevents a second customer return request for the same order', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => 'fulfilled',
    ]);
    $order->returns()->create([
        'status' => 'requested',
        'reason' => 'defective',
        'requested_at' => now(),
    ]);
    Shipment::factory()->create([
        'order_id' => $order->id,
        'status' => 'delivered',
        'delivered_at' => now()->subDay(),
    ]);

    $this->actingAs($customer)
        ->post(route('orders.returns.store', ['order' => $order->public_id]), [
            'items' => [['order_item_id' => 999999, 'quantity' => 1]],
            'reason' => 'defective',
            'resolution' => 'refund',
            'customer_note' => 'Another issue.',
            'customer_phone' => '+94771234567',
            'preferred_contact' => 'email',
            'return_policy_agreement' => '1',
        ])
        ->assertSessionHasErrors('return');
});
