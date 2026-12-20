<?php

use App\Models\Cart;
use App\Models\ExchangeRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\OrderCustomerNotification;
use App\Services\Payments\StripeCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Stripe\Checkout\Session;

uses(RefreshDatabase::class);

it('shows checkout for guests and preserves the guest token cookie', function () {
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->get(route('checkout.show'));

    $response
        ->assertOk()
        ->assertCookie('loomcraft_guest_token')
        ->assertInertia(fn (Assert $page) => $page
            ->component('checkout')
            ->where('default_payment_method', 'stripe')
            ->where('payment_methods.0', 'stripe')
            ->where('default_country_code', 'LK')
        );
});

it('requires a shipping phone number at checkout', function () {
    $this->from(route('checkout.show'))
        ->post(route('checkout.store'), [
            'guest_name' => 'Heritage Patron',
            'guest_email' => 'patron@example.com',
            'currency' => 'AUD',
            'shipping_responsibility' => 'platform',
            'payment_method' => 'cod',
            'return_policy_agreement' => true,
            'shipping_full_name' => 'Heritage Patron',
            'shipping_line1' => '1 Loom Street',
            'shipping_city' => 'Kandy',
            'shipping_country_code' => 'LK',
            'billing_full_name' => 'Heritage Patron',
            'billing_line1' => '1 Loom Street',
            'billing_city' => 'Kandy',
            'billing_country_code' => 'LK',
        ])
        ->assertSessionHasErrors(['shipping_phone']);
});

it('saves checkout shipping phone to an authenticated users empty profile phone', function () {
    $user = User::factory()->create(['phone' => null]);
    $vendor = Vendor::factory()->create(['status' => 'approved']);
    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);
    $cart = Cart::query()->create([
        'user_id' => $user->id,
        'currency' => 'AUD',
    ]);
    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $this->actingAs($user)
        ->post(route('checkout.store'), [
            'currency' => 'AUD',
            'shipping_responsibility' => 'platform',
            'payment_method' => 'bank_transfer',
            'return_policy_agreement' => true,
            'shipping_full_name' => 'Heritage Patron',
            'shipping_line1' => '1 Loom Street',
            'shipping_city' => 'Kandy',
            'shipping_country_code' => 'LK',
            'shipping_phone' => '0770000000',
            'billing_full_name' => 'Heritage Patron',
            'billing_line1' => '1 Loom Street',
            'billing_city' => 'Kandy',
            'billing_country_code' => 'LK',
        ])
        ->assertRedirect();

    expect($user->fresh()->phone)->toBe('0770000000');
    expect(Order::query()->firstOrFail()->addresses()->where('type', 'shipping')->value('phone'))
        ->toBe('0770000000');
});

it('uses the authenticated users latest order address country as the checkout default country', function () {
    $user = User::factory()->create();
    $vendor = Vendor::factory()->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'user_id' => $user->id,
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'fulfilled',
        'currency' => 'AUD',
        'subtotal' => '180.00',
        'commission_total' => '180.00',
        'total' => '180.00',
        'shipping_responsibility' => 'platform',
        'placed_at' => now(),
    ]);

    $order->addresses()->create([
        'type' => 'shipping',
        'full_name' => 'Heritage Patron',
        'line1' => '1 Loom Street',
        'line2' => null,
        'city' => 'Colombo',
        'region' => 'Western',
        'postal_code' => '00100',
        'country_code' => 'GB',
        'phone' => '0770000000',
    ]);

    $this->actingAs($user)
        ->get(route('checkout.show'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('checkout')
            ->where('default_country_code', 'GB')
        );
});

it('falls back to the first available checkout payment method when stripe is not configured', function () {
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $stripeCheckoutService = Mockery::mock(StripeCheckoutService::class);
    $stripeCheckoutService->shouldReceive('isConfigured')->once()->andReturn(false);
    app()->instance(StripeCheckoutService::class, $stripeCheckoutService);

    $this->withCookie('loomcraft_guest_token', 'guest-token')
        ->get(route('checkout.show'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('checkout')
            ->where('default_payment_method', 'paypal')
        );
});

it('only exposes enabled checkout payment methods', function () {
    $defaultPaymentMethods = config('commerce.payment_methods');

    config()->set('commerce.payment_methods', [
        'stripe' => false,
        'paypal' => true,
        'paypal_card' => false,
        'bank_transfer' => true,
        'cod' => false,
    ]);

    try {
        $vendorUser = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($vendorUser)->create([
            'status' => 'approved',
        ]);

        $product = Product::factory()->for($vendor)->create([
            'status' => 'active',
            'selling_price' => '180.00',
        ]);

        Cart::query()->create([
            'guest_token' => 'guest-token',
            'currency' => 'AUD',
        ])->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => '180.00',
        ]);

        $this->withCookie('loomcraft_guest_token', 'guest-token')
            ->get(route('checkout.show'))
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('checkout')
                ->where('payment_methods', ['paypal', 'bank_transfer'])
                ->where('default_payment_method', 'paypal')
            );
    } finally {
        config()->set('commerce.payment_methods', $defaultPaymentMethods);
    }
});

it('does not expose shipping responsibility options on checkout', function () {
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $this->withCookie('loomcraft_guest_token', 'guest-token')
        ->get(route('checkout.show'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('checkout')
            ->missing('shipping_responsibilities')
        );
});

it('renders the csrf token meta tag on checkout', function () {
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->get(route('checkout.show'));

    $response
        ->assertOk()
        ->assertSee('meta name="csrf-token" content="', false);
});

it('shows stock delay warnings during checkout when quantity exceeds available pieces', function () {
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'pieces_count' => 1,
        'production_time_days' => 10,
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => '180.00',
    ]);

    $this->withCookie('loomcraft_guest_token', 'guest-token')
        ->get(route('checkout.show'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('checkout')
            ->where('cart.items.0.exceeds_available_stock', true)
            ->where('cart.items.0.available_quantity', 1)
            ->where('cart.items.0.production_time_days', 10)
            ->where('cart.items.0.shortage_quantity', 2)
            ->where('cart.items.0.preparation_time_days', 25)
            ->where('cart.preparation_estimate.total_days', 25)
            ->where('cart.preparation_estimate.has_production_delay', true)
            ->where(
                'cart.items.0.stock_delay_message',
                'This quantity is not currently in stock. 2 pieces will need production and the preparation time is expected to take about 25 days.',
            )
        );
});

it('hides actual long preparation days during checkout', function () {
    config()->set('commerce.production_time_setup_days', 2);
    config()->set('commerce.production_time_buffer_rate', 0.10);
    config()->set('commerce.production_time_max_display_days', 60);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'pieces_count' => 0,
        'production_time_days' => 20,
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 5,
        'unit_price' => '180.00',
    ]);

    $this->withCookie('loomcraft_guest_token', 'guest-token')
        ->get(route('checkout.show'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('checkout')
            ->where('cart.items.0.preparation_time_days', 60)
            ->where('cart.items.0.exceeds_maximum_preparation_days', true)
            ->where('cart.preparation_estimate.total_days', 60)
            ->where('cart.preparation_estimate.exceeds_maximum_preparation_days', true)
            ->where('cart.items.0.stock_delay_message', fn (string $message): bool => str_contains($message, '60+ days')
                && str_contains($message, 'must contact the vendor')
                && ! str_contains($message, '113 days'))
            ->where('cart.preparation_estimate.message', fn (string $message): bool => str_contains($message, '60+ days')
                && str_contains($message, 'must contact the vendor')
                && ! str_contains($message, '113 days'))
        );
});

it('creates a pending order from checkout and clears the cart', function () {
    $commissionRate = (string) config('commerce.commission_rate');
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $payload = [
        'guest_name' => 'Heritage Patron',
        'guest_email' => 'patron@example.com',
        'currency' => 'AUD',
        'shipping_responsibility' => 'platform',
        'payment_method' => 'cod',
        'return_policy_agreement' => true,
        'shipping_full_name' => 'Heritage Patron',
        'shipping_line1' => '1 Loom Street',
        'shipping_line2' => 'Suite 2',
        'shipping_city' => 'Kandy',
        'shipping_region' => 'Central',
        'shipping_postal_code' => '20000',
        'shipping_country_code' => 'LK',
        'shipping_phone' => '0770000000',
        'billing_full_name' => 'Heritage Patron',
        'billing_line1' => '1 Loom Street',
        'billing_line2' => null,
        'billing_city' => 'Kandy',
        'billing_region' => 'Central',
        'billing_postal_code' => '20000',
        'billing_country_code' => 'LK',
        'billing_phone' => '0770000000',
    ];

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->post(route('checkout.store'), $payload);

    $order = Order::query()->firstOrFail();

    $response->assertRedirect(route('orders.confirmation', ['order' => $order->public_id]));

    $expectedCommissionAmount = number_format(180 * ((float) $commissionRate / 100), 2, '.', '');

    $this->assertDatabaseHas('orders', [
        'id' => $order->id,
        'status' => 'pending',
        'currency' => 'AUD',
        'subtotal' => '180.00',
        'commission_total' => $expectedCommissionAmount,
        'total' => '180.00',
        'shipping_responsibility' => 'platform',
        'guest_email' => 'patron@example.com',
    ]);

    $this->assertDatabaseHas('order_items', [
        'order_id' => $order->id,
        'product_id' => $product->id,
        'vendor_id' => $vendor->id,
        'quantity' => 1,
        'unit_price' => '180.00',
        'commission_rate' => $commissionRate,
        'commission_amount' => $expectedCommissionAmount,
        'line_total' => '180.00',
    ]);

    $this->assertDatabaseHas('order_addresses', [
        'order_id' => $order->id,
        'type' => 'shipping',
        'full_name' => 'Heritage Patron',
        'city' => 'Kandy',
    ]);

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => 'cod',
        'status' => 'collection_pending',
        'amount' => '180.00',
        'currency' => 'AUD',
        'original_amount' => '180.00',
        'original_currency' => 'AUD',
    ]);

    $this->assertDatabaseHas('invoices', [
        'order_id' => $order->id,
        'currency' => 'AUD',
        'subtotal' => '180.00',
        'total' => '180.00',
    ]);

    $this->assertDatabaseHas('shipments', [
        'order_id' => $order->id,
        'vendor_id' => $vendor->id,
        'responsibility' => 'platform',
        'status' => 'pending',
        'package_count' => 1,
    ]);

    $shipment = $order->shipments()->firstOrFail();
    $orderItem = $order->items()->firstOrFail();

    $this->assertDatabaseHas('shipment_items', [
        'shipment_id' => $shipment->id,
        'order_item_id' => $orderItem->id,
        'quantity' => 1,
    ]);

    $this->assertDatabaseMissing('cart_items', [
        'cart_id' => $cart->id,
    ]);
});

it('still places a pending order when requested quantity exceeds available pieces', function () {
    $commissionRate = (string) config('commerce.commission_rate');
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'pieces_count' => 1,
        'production_time_days' => 12,
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => '180.00',
    ]);

    $payload = [
        'guest_name' => 'Heritage Patron',
        'guest_email' => 'patron@example.com',
        'currency' => 'AUD',
        'shipping_responsibility' => 'platform',
        'payment_method' => 'bank_transfer',
        'return_policy_agreement' => true,
        'shipping_full_name' => 'Heritage Patron',
        'shipping_line1' => '1 Loom Street',
        'shipping_line2' => 'Suite 2',
        'shipping_city' => 'Kandy',
        'shipping_region' => 'Central',
        'shipping_postal_code' => '20000',
        'shipping_country_code' => 'LK',
        'shipping_phone' => '0770000000',
        'billing_full_name' => 'Heritage Patron',
        'billing_line1' => '1 Loom Street',
        'billing_line2' => null,
        'billing_city' => 'Kandy',
        'billing_region' => 'Central',
        'billing_postal_code' => '20000',
        'billing_country_code' => 'LK',
        'billing_phone' => '0770000000',
    ];

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->post(route('checkout.store'), $payload);

    $order = Order::query()->firstOrFail();
    $expectedCommissionAmount = number_format(540 * ((float) $commissionRate / 100), 2, '.', '');

    $response->assertRedirect(route('orders.confirmation', ['order' => $order->public_id]));

    $this->assertDatabaseHas('order_items', [
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => '180.00',
        'commission_rate' => $commissionRate,
        'commission_amount' => $expectedCommissionAmount,
        'line_total' => '540.00',
    ]);
});

it('does not place a stripe order through the generic checkout endpoint', function () {
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ])->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $response = $this
        ->from(route('checkout.show'))
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->post(route('checkout.store'), [
            'guest_name' => 'Heritage Patron',
            'guest_email' => 'patron@example.com',
            'currency' => 'AUD',
            'shipping_responsibility' => 'platform',
            'payment_method' => 'stripe',
            'return_policy_agreement' => true,
            'shipping_full_name' => 'Heritage Patron',
            'shipping_line1' => '1 Loom Street',
            'shipping_line2' => 'Suite 2',
            'shipping_city' => 'Kandy',
            'shipping_region' => 'Central',
            'shipping_postal_code' => '20000',
            'shipping_country_code' => 'LK',
            'shipping_phone' => '0770000000',
            'billing_full_name' => 'Heritage Patron',
            'billing_line1' => '1 Loom Street',
            'billing_line2' => null,
            'billing_city' => 'Kandy',
            'billing_region' => 'Central',
            'billing_postal_code' => '20000',
            'billing_country_code' => 'LK',
            'billing_phone' => '0770000000',
        ]);

    $response
        ->assertSessionHasErrors(['payment_method']);

    expect(Order::query()->count())->toBe(0);
});

it('rejects checkout payment methods disabled in commerce config', function () {
    $defaultPaymentMethods = config('commerce.payment_methods');

    config()->set('commerce.payment_methods.bank_transfer', false);

    try {
        $response = $this
            ->from(route('checkout.show'))
            ->post(route('checkout.store'), [
                'guest_name' => 'Heritage Patron',
                'guest_email' => 'patron@example.com',
                'currency' => 'AUD',
                'shipping_responsibility' => 'platform',
                'payment_method' => 'bank_transfer',
                'return_policy_agreement' => true,
                'shipping_full_name' => 'Heritage Patron',
                'shipping_line1' => '1 Loom Street',
                'shipping_line2' => 'Suite 2',
                'shipping_city' => 'Kandy',
                'shipping_region' => 'Central',
                'shipping_postal_code' => '20000',
                'shipping_country_code' => 'LK',
                'shipping_phone' => '0770000000',
                'billing_full_name' => 'Heritage Patron',
                'billing_line1' => '1 Loom Street',
                'billing_line2' => null,
                'billing_city' => 'Kandy',
                'billing_region' => 'Central',
                'billing_postal_code' => '20000',
                'billing_country_code' => 'LK',
                'billing_phone' => '0770000000',
            ]);

        $response->assertSessionHasErrors(['payment_method']);

        expect(Order::query()->count())->toBe(0);
    } finally {
        config()->set('commerce.payment_methods', $defaultPaymentMethods);
    }
});

it('returns a stripe checkout url and stores pending checkout data in session', function () {
    $service = Mockery::mock(StripeCheckoutService::class);
    $service->shouldReceive('isConfigured')->once()->andReturnTrue();
    $service->shouldReceive('createCheckoutSession')->once()->andReturn(
        Session::constructFrom([
            'id' => 'cs_test_123',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
        ]),
    );
    app()->instance(StripeCheckoutService::class, $service);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ])->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->postJson(route('checkout.stripe.create'), [
            'guest_name' => 'Heritage Patron',
            'guest_email' => 'patron@example.com',
            'currency' => 'AUD',
            'shipping_responsibility' => 'platform',
            'payment_method' => 'stripe',
            'return_policy_agreement' => true,
            'shipping_full_name' => 'Heritage Patron',
            'shipping_line1' => '1 Loom Street',
            'shipping_line2' => 'Suite 2',
            'shipping_city' => 'Kandy',
            'shipping_region' => 'Central',
            'shipping_postal_code' => '20000',
            'shipping_country_code' => 'LK',
            'shipping_phone' => '0770000000',
            'billing_full_name' => 'Heritage Patron',
            'billing_line1' => '1 Loom Street',
            'billing_line2' => null,
            'billing_city' => 'Kandy',
            'billing_region' => 'Central',
            'billing_postal_code' => '20000',
            'billing_country_code' => 'LK',
            'billing_phone' => '0770000000',
        ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_id', 'cs_test_123')
        ->assertJsonPath('checkout_url', 'https://checkout.stripe.com/c/pay/cs_test_123');

    $response->assertSessionHas('checkout.stripe.pending.cs_test_123.data.payment_method', 'stripe');
    $response->assertSessionHas('checkout.stripe.pending.cs_test_123.subtotal', '180.00');
    $response->assertSessionHas('checkout.stripe.pending.cs_test_123.currency', 'AUD');
});

it('fails gracefully when stripe is not configured', function () {
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ])->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->postJson(route('checkout.stripe.create'), [
            'guest_name' => 'Heritage Patron',
            'guest_email' => 'patron@example.com',
            'currency' => 'AUD',
            'shipping_responsibility' => 'platform',
            'payment_method' => 'stripe',
            'return_policy_agreement' => true,
            'shipping_full_name' => 'Heritage Patron',
            'shipping_line1' => '1 Loom Street',
            'shipping_line2' => 'Suite 2',
            'shipping_city' => 'Kandy',
            'shipping_region' => 'Central',
            'shipping_postal_code' => '20000',
            'shipping_country_code' => 'LK',
            'shipping_phone' => '0770000000',
            'billing_full_name' => 'Heritage Patron',
            'billing_line1' => '1 Loom Street',
            'billing_line2' => null,
            'billing_city' => 'Kandy',
            'billing_region' => 'Central',
            'billing_postal_code' => '20000',
            'billing_country_code' => 'LK',
            'billing_phone' => '0770000000',
        ]);

    $response
        ->assertStatus(503)
        ->assertJsonPath('message', 'Stripe is not configured yet.');
});

it('completes a stripe checkout and creates the final order', function () {
    Notification::fake();

    $service = Mockery::mock(StripeCheckoutService::class);
    $service->shouldReceive('retrieveCheckoutSession')->once()->andReturn(
        Session::constructFrom([
            'id' => 'cs_test_123',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_123',
            'amount_total' => 18000,
            'currency' => 'aud',
        ]),
    );
    $service->shouldReceive('normalizeAmountTotal')->once()->with(18000)->andReturn('180.00');
    app()->instance(StripeCheckoutService::class, $service);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $payload = [
        'guest_name' => 'Heritage Patron',
        'guest_email' => 'patron@example.com',
        'currency' => 'AUD',
        'shipping_responsibility' => 'platform',
        'payment_method' => 'stripe',
        'return_policy_agreement' => true,
        'shipping_full_name' => 'Heritage Patron',
        'shipping_line1' => '1 Loom Street',
        'shipping_line2' => 'Suite 2',
        'shipping_city' => 'Kandy',
        'shipping_region' => 'Central',
        'shipping_postal_code' => '20000',
        'shipping_country_code' => 'LK',
        'shipping_phone' => '0770000000',
        'billing_full_name' => 'Heritage Patron',
        'billing_line1' => '1 Loom Street',
        'billing_line2' => null,
        'billing_city' => 'Kandy',
        'billing_region' => 'Central',
        'billing_postal_code' => '20000',
        'billing_country_code' => 'LK',
        'billing_phone' => '0770000000',
    ];

    $response = $this
        ->withSession([
            'checkout.stripe.pending' => [
                'cs_test_123' => [
                    'data' => $payload,
                    'subtotal' => '180.00',
                    'currency' => 'AUD',
                    'guest_token' => 'guest-token',
                    'created_at' => now()->timestamp,
                ],
            ],
        ])
        ->get(route('checkout.stripe.approved', ['session_id' => 'cs_test_123']));

    $order = Order::query()->firstOrFail();

    $response->assertRedirect(route('orders.confirmation', ['order' => $order->public_id]));

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => 'stripe',
        'status' => 'paid',
        'amount' => '180.00',
        'currency' => 'AUD',
        'original_amount' => '180.00',
        'original_currency' => 'AUD',
        'provider_reference' => 'pi_test_123',
    ]);

    $this->assertDatabaseMissing('cart_items', [
        'cart_id' => $cart->id,
    ]);

    Notification::assertSentOnDemand(OrderCustomerNotification::class);
});

it('returns to checkout when a stripe checkout session cannot be matched', function () {
    $response = $this->get(route('checkout.stripe.approved', ['session_id' => 'cs_missing']));

    $response
        ->assertRedirect(route('checkout.show'))
        ->assertSessionHas('status', 'Unable to match this Stripe checkout session. Please try again.');
});

it('returns to checkout when stripe checkout is cancelled', function () {
    $response = $this->get(route('checkout.stripe.cancelled'));

    $response
        ->assertRedirect(route('checkout.show'))
        ->assertSessionHas('status', 'Stripe checkout was cancelled.');
});

it('shows a public PayPal success page for account auto return', function () {
    $this->get(route('checkout.paypal.success'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('checkout/paypal-success')
            ->where('headline', 'Thank you for your payment.')
            ->where('receiptMessage', 'Your transaction has been completed, and a receipt for your purchase has been emailed to you. Log into your PayPal account to view transaction details.')
            ->where('detailsMessage', 'Payment transaction details will be emailed to the buyer.')
        );
});

it('creates a PayPal order and stores pending checkout data in session', function () {
    config()->set('services.paypal.client_id', 'paypal-client');
    config()->set('services.paypal.client_secret', 'paypal-secret');
    config()->set('services.paypal.base_url', 'https://api-m.sandbox.paypal.com');

    ExchangeRate::factory()->create([
        'rate' => '0.00333333',
        'fetched_at' => now()->subHour(),
    ]);

    Http::fake([
        'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
            'access_token' => 'paypal-access-token',
        ]),
        'https://api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
            'id' => 'PAYPAL-ORDER-1',
            'links' => [
                [
                    'rel' => 'approve',
                    'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL-ORDER-1',
                ],
            ],
        ]),
    ]);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ])->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $payload = [
        'guest_name' => 'Heritage Patron',
        'guest_email' => 'patron@example.com',
        'currency' => 'AUD',
        'shipping_responsibility' => 'platform',
        'payment_method' => 'paypal',
        'return_policy_agreement' => true,
        'paypal_conversion_confirmed' => true,
        'shipping_full_name' => 'Heritage Patron',
        'shipping_line1' => '1 Loom Street',
        'shipping_line2' => 'Suite 2',
        'shipping_city' => 'Kandy',
        'shipping_region' => 'Central',
        'shipping_postal_code' => '20000',
        'shipping_country_code' => 'LK',
        'shipping_phone' => '0770000000',
        'billing_full_name' => 'Heritage Patron',
        'billing_line1' => '1 Loom Street',
        'billing_line2' => null,
        'billing_city' => 'Kandy',
        'billing_region' => 'Central',
        'billing_postal_code' => '20000',
        'billing_country_code' => 'LK',
        'billing_phone' => '0770000000',
    ];

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->postJson(route('checkout.paypal.create'), $payload);

    $response
        ->assertOk()
        ->assertJsonPath('order_id', 'PAYPAL-ORDER-1')
        ->assertJsonPath('approve_url', 'https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL-ORDER-1');

    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-ORDER-1.data.payment_method', 'paypal');
    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-ORDER-1.quote.original_amount', '180.00');
    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-ORDER-1.quote.converted_amount', '0.60');
    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-ORDER-1.quote.converted_currency', 'USD');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api-m.sandbox.paypal.com/v2/checkout/orders'
            && $request['purchase_units'][0]['amount']['currency_code'] === 'USD'
            && $request['purchase_units'][0]['amount']['value'] === '0.60';
    });
});

it('creates a PayPal card order and stores pending checkout data in session', function () {
    config()->set('services.paypal.client_id', 'paypal-client');
    config()->set('services.paypal.client_secret', 'paypal-secret');
    config()->set('services.paypal.base_url', 'https://api-m.sandbox.paypal.com');

    ExchangeRate::factory()->create([
        'rate' => '0.00333333',
        'fetched_at' => now()->subHour(),
    ]);

    Http::fake([
        'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
            'access_token' => 'paypal-access-token',
        ]),
        'https://api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
            'id' => 'PAYPAL-CARD-ORDER-1',
        ]),
    ]);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ])->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $payload = [
        'guest_name' => 'Heritage Patron',
        'guest_email' => 'patron@example.com',
        'currency' => 'AUD',
        'shipping_responsibility' => 'platform',
        'payment_method' => 'paypal_card',
        'return_policy_agreement' => true,
        'paypal_conversion_confirmed' => true,
        'shipping_full_name' => 'Heritage Patron',
        'shipping_line1' => '1 Loom Street',
        'shipping_line2' => 'Suite 2',
        'shipping_city' => 'Kandy',
        'shipping_region' => 'Central',
        'shipping_postal_code' => '20000',
        'shipping_country_code' => 'LK',
        'shipping_phone' => '0770000000',
        'billing_full_name' => 'Heritage Patron',
        'billing_line1' => '1 Loom Street',
        'billing_line2' => null,
        'billing_city' => 'Kandy',
        'billing_region' => 'Central',
        'billing_postal_code' => '20000',
        'billing_country_code' => 'LK',
        'billing_phone' => '0770000000',
    ];

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->postJson(route('checkout.paypal.card.create'), $payload);

    $response
        ->assertOk()
        ->assertJsonPath('order_id', 'PAYPAL-CARD-ORDER-1');

    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-CARD-ORDER-1.data.payment_method', 'paypal_card');
    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-CARD-ORDER-1.quote.original_amount', '180.00');
    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-CARD-ORDER-1.quote.converted_amount', '0.60');
    $response->assertSessionHas('checkout.paypal.pending.PAYPAL-CARD-ORDER-1.quote.converted_currency', 'USD');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api-m.sandbox.paypal.com/v2/checkout/orders'
            && $request['purchase_units'][0]['amount']['currency_code'] === 'USD'
            && $request['purchase_units'][0]['amount']['value'] === '0.60';
    });
});

it('requires paypal conversion confirmation before creating a paypal order', function () {
    config()->set('services.paypal.client_id', 'paypal-client');
    config()->set('services.paypal.client_secret', 'paypal-secret');

    ExchangeRate::factory()->create([
        'fetched_at' => now()->subHour(),
    ]);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ])->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->postJson(route('checkout.paypal.create'), [
            'guest_name' => 'Heritage Patron',
            'guest_email' => 'patron@example.com',
            'currency' => 'AUD',
            'shipping_responsibility' => 'platform',
            'payment_method' => 'paypal',
            'return_policy_agreement' => true,
            'shipping_full_name' => 'Heritage Patron',
            'shipping_line1' => '1 Loom Street',
            'shipping_line2' => 'Suite 2',
            'shipping_city' => 'Kandy',
            'shipping_region' => 'Central',
            'shipping_postal_code' => '20000',
            'shipping_country_code' => 'LK',
            'shipping_phone' => '0770000000',
            'billing_full_name' => 'Heritage Patron',
            'billing_line1' => '1 Loom Street',
            'billing_line2' => null,
            'billing_city' => 'Kandy',
            'billing_region' => 'Central',
            'billing_postal_code' => '20000',
            'billing_country_code' => 'LK',
            'billing_phone' => '0770000000',
        ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['paypal_conversion_confirmed']);

    Http::assertNothingSent();
});

it('blocks paypal checkout when the latest exchange rate is stale', function () {
    config()->set('services.paypal.client_id', 'paypal-client');
    config()->set('services.paypal.client_secret', 'paypal-secret');

    ExchangeRate::factory()->create([
        'fetched_at' => now()->subDays(2),
    ]);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ])->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $response = $this
        ->withCookie('loomcraft_guest_token', 'guest-token')
        ->postJson(route('checkout.paypal.create'), [
            'guest_name' => 'Heritage Patron',
            'guest_email' => 'patron@example.com',
            'currency' => 'AUD',
            'shipping_responsibility' => 'platform',
            'payment_method' => 'paypal',
            'return_policy_agreement' => true,
            'paypal_conversion_confirmed' => true,
            'shipping_full_name' => 'Heritage Patron',
            'shipping_line1' => '1 Loom Street',
            'shipping_line2' => 'Suite 2',
            'shipping_city' => 'Kandy',
            'shipping_region' => 'Central',
            'shipping_postal_code' => '20000',
            'shipping_country_code' => 'LK',
            'shipping_phone' => '0770000000',
            'billing_full_name' => 'Heritage Patron',
            'billing_line1' => '1 Loom Street',
            'billing_line2' => null,
            'billing_city' => 'Kandy',
            'billing_region' => 'Central',
            'billing_postal_code' => '20000',
            'billing_country_code' => 'LK',
            'billing_phone' => '0770000000',
        ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payment_method']);

    Http::assertNothingSent();
});

it('captures a PayPal order and creates the final order', function () {
    Notification::fake();

    config()->set('services.paypal.client_id', 'paypal-client');
    config()->set('services.paypal.client_secret', 'paypal-secret');
    config()->set('services.paypal.base_url', 'https://api-m.sandbox.paypal.com');

    Http::fake([
        'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
            'access_token' => 'paypal-access-token',
        ]),
        'https://api-m.sandbox.paypal.com/v2/checkout/orders/PAYPAL-ORDER-1/capture' => Http::response([
            'status' => 'COMPLETED',
            'purchase_units' => [
                [
                    'payments' => [
                        'captures' => [
                            [
                                'id' => 'PAYPAL-CAPTURE-1',
                                'amount' => [
                                    'currency_code' => 'USD',
                                    'value' => '0.60',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $payload = [
        'guest_name' => 'Heritage Patron',
        'guest_email' => 'patron@example.com',
        'currency' => 'AUD',
        'shipping_responsibility' => 'platform',
        'payment_method' => 'paypal',
        'return_policy_agreement' => true,
        'paypal_conversion_confirmed' => true,
        'shipping_full_name' => 'Heritage Patron',
        'shipping_line1' => '1 Loom Street',
        'shipping_line2' => 'Suite 2',
        'shipping_city' => 'Kandy',
        'shipping_region' => 'Central',
        'shipping_postal_code' => '20000',
        'shipping_country_code' => 'LK',
        'shipping_phone' => '0770000000',
        'billing_full_name' => 'Heritage Patron',
        'billing_line1' => '1 Loom Street',
        'billing_line2' => null,
        'billing_city' => 'Kandy',
        'billing_region' => 'Central',
        'billing_postal_code' => '20000',
        'billing_country_code' => 'LK',
        'billing_phone' => '0770000000',
    ];

    $response = $this
        ->withSession([
            'checkout.paypal.pending' => [
                'PAYPAL-ORDER-1' => [
                    'data' => $payload,
                    'quote' => [
                        'original_amount' => '180.00',
                        'original_currency' => 'AUD',
                        'converted_amount' => '0.60',
                        'converted_currency' => 'USD',
                        'exchange_rate' => '0.00333333',
                        'source' => 'open_er_api',
                        'fetched_at' => now()->subHour()->toIso8601String(),
                    ],
                    'guest_token' => 'guest-token',
                    'created_at' => now()->timestamp,
                ],
            ],
        ])
        ->get(route('checkout.paypal.approved', ['token' => 'PAYPAL-ORDER-1']));

    $order = Order::query()->firstOrFail();

    $response->assertRedirect(route('orders.confirmation', ['order' => $order->public_id]));

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => 'paypal',
        'status' => 'paid',
        'amount' => '0.60',
        'currency' => 'USD',
        'original_amount' => '180.00',
        'original_currency' => 'AUD',
        'exchange_rate' => '0.00333333',
        'exchange_rate_source' => 'open_er_api',
        'provider_reference' => 'PAYPAL-CAPTURE-1',
    ]);

    $this->assertDatabaseMissing('cart_items', [
        'cart_id' => $cart->id,
    ]);

    Notification::assertSentOnDemand(OrderCustomerNotification::class);
});

it('captures a PayPal card order and creates the final order', function () {
    Notification::fake();

    config()->set('services.paypal.client_id', 'paypal-client');
    config()->set('services.paypal.client_secret', 'paypal-secret');
    config()->set('services.paypal.base_url', 'https://api-m.sandbox.paypal.com');

    Http::fake([
        'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
            'access_token' => 'paypal-access-token',
        ]),
        'https://api-m.sandbox.paypal.com/v2/checkout/orders/PAYPAL-CARD-ORDER-1/capture' => Http::response([
            'status' => 'COMPLETED',
            'purchase_units' => [
                [
                    'payments' => [
                        'captures' => [
                            [
                                'id' => 'PAYPAL-CARD-CAPTURE-1',
                                'amount' => [
                                    'currency_code' => 'USD',
                                    'value' => '0.60',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'status' => 'active',
        'selling_price' => '180.00',
    ]);

    $cart = Cart::query()->create([
        'guest_token' => 'guest-token',
        'currency' => 'AUD',
    ]);

    $cart->items()->create([
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => '180.00',
    ]);

    $payload = [
        'guest_name' => 'Heritage Patron',
        'guest_email' => 'patron@example.com',
        'currency' => 'AUD',
        'shipping_responsibility' => 'platform',
        'payment_method' => 'paypal_card',
        'return_policy_agreement' => true,
        'paypal_conversion_confirmed' => true,
        'shipping_full_name' => 'Heritage Patron',
        'shipping_line1' => '1 Loom Street',
        'shipping_line2' => 'Suite 2',
        'shipping_city' => 'Kandy',
        'shipping_region' => 'Central',
        'shipping_postal_code' => '20000',
        'shipping_country_code' => 'LK',
        'shipping_phone' => '0770000000',
        'billing_full_name' => 'Heritage Patron',
        'billing_line1' => '1 Loom Street',
        'billing_line2' => null,
        'billing_city' => 'Kandy',
        'billing_region' => 'Central',
        'billing_postal_code' => '20000',
        'billing_country_code' => 'LK',
        'billing_phone' => '0770000000',
    ];

    $csrfToken = 'paypal-card-capture-test-token';
    $response = $this
        ->withSession([
            '_token' => $csrfToken,
            'checkout.paypal.pending' => [
                'PAYPAL-CARD-ORDER-1' => [
                    'data' => $payload,
                    'quote' => [
                        'original_amount' => '180.00',
                        'original_currency' => 'AUD',
                        'converted_amount' => '0.60',
                        'converted_currency' => 'USD',
                        'exchange_rate' => '0.00333333',
                        'source' => 'open_er_api',
                        'fetched_at' => now()->subHour()->toIso8601String(),
                    ],
                    'guest_token' => 'guest-token',
                    'created_at' => now()->timestamp,
                ],
            ],
        ])
        ->postJson(route('checkout.paypal.card.capture'), [
            '_token' => $csrfToken,
            'order_id' => 'PAYPAL-CARD-ORDER-1',
        ]);

    $order = Order::query()->firstOrFail();

    $response
        ->assertOk()
        ->assertJsonPath('redirect_url', route('orders.confirmation', ['order' => $order->public_id]));

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => 'paypal_card',
        'status' => 'paid',
        'amount' => '0.60',
        'currency' => 'USD',
        'original_amount' => '180.00',
        'original_currency' => 'AUD',
        'exchange_rate' => '0.00333333',
        'exchange_rate_source' => 'open_er_api',
        'provider_reference' => 'PAYPAL-CARD-CAPTURE-1',
    ]);

    $this->assertDatabaseMissing('cart_items', [
        'cart_id' => $cart->id,
    ]);

    Notification::assertSentOnDemand(OrderCustomerNotification::class);
});
