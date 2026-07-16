<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Fulfillment\ShipmentLabelDataBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('renders an admin printable shipment label with live order data', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $shipment = $order->shipments()->firstOrFail();
    $response = $this->actingAs($admin)
        ->get(route('admin.orders.shipments.label.show', ['order' => $order->id, 'shipment' => $shipment->id]));

    $response->assertOk()
        ->assertSee('LoomCraft', false)
        ->assertSee(route('admin.orders.shipments.label.download', ['order' => $order->id, 'shipment' => $shipment->id]), false)
        ->assertSee($order->order_number, false)
        ->assertSee($order->invoice->invoice_number, false)
        ->assertSee($shipment->shipment_number, false)
        ->assertSee('7734567890', false)
        ->assertSee('DHL eCommerce', false)
        ->assertSee('GUEST BUYER', false)
        ->assertSee('Handwoven Cotton Area Rug', false)
        ->assertSee('Amount to pay', false)
        ->assertSee('amount-due', false)
        ->assertSee('LKR 0.00', false)
        ->assertSee($order->items->first()->product_variation_label, false)
        ->assertDontSee('<dt>Sizes</dt>', false)
        ->assertSee('01 Piece', false)
        ->assertDontSee('<dt>Items</dt>', false)
        ->assertDontSee('<dt>Style</dt>', false)
        ->assertSee(asset('brand/loomcraft-logo.png'), false)
        ->assertSee('data:image/svg+xml;base64', false)
        ->assertSee('Tracking QR code', false);
});

it('shows the outstanding order total for unpaid cash on delivery labels', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $order->payment->update([
        'method' => 'cod',
        'status' => 'collection_pending',
    ]);
    $shipment = $order->shipments()->firstOrFail();

    $label = app(ShipmentLabelDataBuilder::class)->build($order, $shipment);

    expect($label['amount_to_pay'])->toBe('LKR 180.00');

    $this->actingAs($admin)
        ->get(route('admin.orders.shipments.label.show', ['order' => $order->id, 'shipment' => $shipment->id]))
        ->assertSee('LKR 180.00', false);
});

it('downloads an admin pdf shipment label', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $shipment = $order->shipments()->firstOrFail();
    $response = $this->actingAs($admin)
        ->get(route('admin.orders.shipments.label.download', ['order' => $order->id, 'shipment' => $shipment->id]));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', sprintf('attachment; filename=%s-label.pdf', strtolower($shipment->shipment_number)));

    expect($response->getContent())->toStartWith('%PDF');
    expect(roundedPdfMediaBox($response->getContent()))->toBe([0, 0, 420, 595]);
});

it('allows admins to update parcel details used by the label', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $shipment = $order->shipments()->firstOrFail();
    $this->actingAs($admin)
        ->patch(route('admin.orders.shipments.parcel.update', ['order' => $order->id, 'shipment' => $shipment->id]), [
            'package_count' => 2,
            'parcel_item_count' => 3,
            'parcel_weight' => '4.50',
            'weight_unit' => 'kg',
            'parcel_length' => '45.00',
            'parcel_width' => '30.00',
            'parcel_height' => '20.00',
            'parcel_dimension_unit' => 'cm',
            'parcel_styles' => 'Area rug; Table runner',
            'parcel_materials' => 'Cotton; Linen',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('shipments', [
        'id' => $shipment->id,
        'package_count' => 2,
        'parcel_item_count' => 3,
        'parcel_styles' => 'Area rug; Table runner',
        'parcel_materials' => 'Cotton; Linen',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.orders.shipments.label.show', ['order' => $order->id, 'shipment' => $shipment->id]))
        ->assertSee('Area rug; Table runner', false)
        ->assertSee('Cotton; Linen', false)
        ->assertSee('03 Piece', false);
});

it('uses the active site branding and return address on shipment labels', function () {
    config(['sites.default' => 'naturesnature']);
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $shipment = $order->shipments()->firstOrFail();
    $label = app(ShipmentLabelDataBuilder::class)->build($order, $shipment);

    expect($label['brand_name'])->toBe("Nature's Nature")
        ->and($label['return_to']['name'])->toBe("Nature's Nature Fulfillment Center");

    $response = $this->actingAs($admin)
        ->get(route('admin.orders.shipments.label.show', ['order' => $order->id, 'shipment' => $shipment->id]));

    $response
        ->assertSee("Nature's Nature")
        ->assertSee(asset('brand/natures-nature-seal.png'), false)
        ->assertSee("Nature's Nature Fulfillment Center");
});

it('renders the mobile api label for authorized sticker tokens', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $shipment = $order->shipments()->firstOrFail();

    Sanctum::actingAs($admin, ['stickers:read']);

    $this->get("/api/v1/admin/orders/{$order->id}/shipments/{$shipment->id}/label")
        ->assertOk()
        ->assertSee($shipment->tracking_number, false)
        ->assertSee('Print', false);
});

it('downloads the mobile api pdf label for authorized sticker tokens', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $shipment = $order->shipments()->firstOrFail();

    Sanctum::actingAs($admin, ['stickers:read']);

    $response = $this->get("/api/v1/admin/orders/{$order->id}/shipments/{$shipment->id}/label.pdf");

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF');
    expect(roundedPdfMediaBox($response->getContent()))->toBe([0, 0, 420, 595]);
});

it('rejects mobile api label rendering without sticker scope', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = createShipmentLabelOrder();
    $shipment = $order->shipments()->firstOrFail();

    Sanctum::actingAs($admin, ['orders:read']);

    $this->get("/api/v1/admin/orders/{$order->id}/shipments/{$shipment->id}/label")
        ->assertForbidden();
});

function createShipmentLabelOrder(): Order
{
    $vendorUser = User::factory()->create(['role' => 'vendor']);
    $vendor = Vendor::factory()->for($vendorUser)->create([
        'display_name' => 'Kandy Loom Studio',
        'status' => 'approved',
    ]);

    $product = Product::factory()->for($vendor)->create([
        'name' => 'Handwoven Cotton Area Rug',
        'product_code' => 'PRD-LABEL-001',
        'materials' => 'Cotton',
        'status' => 'active',
        'selling_price' => '180.00',
        'dimension_unit' => 'cm',
    ]);
    $variation = $product->variations()->firstOrFail();
    $variation->forceFill([
        'dimension_length' => '160.00',
        'dimension_width' => '230.00',
        'dimension_height' => '2.00',
    ])->save();

    $order = Order::query()->create([
        'status' => 'confirmed',
        'currency' => 'LKR',
        'subtotal' => '180.00',
        'commission_total' => '180.00',
        'total' => '180.00',
        'shipping_responsibility' => 'platform',
        'placed_at' => now(),
        'guest_name' => 'Guest Buyer',
        'guest_email' => 'guest@example.com',
    ]);

    $order->items()->create([
        'product_id' => $product->id,
        'product_variation_id' => $variation->id,
        'product_variation_label' => $variation->label,
        'vendor_id' => $vendor->id,
        'quantity' => 1,
        'unit_price' => '180.00',
        'commission_rate' => '100.00',
        'commission_amount' => '180.00',
        'line_total' => '180.00',
    ]);

    $order->addresses()->create([
        'type' => 'shipping',
        'full_name' => 'Guest Buyer',
        'line1' => '1 Loom Street',
        'line2' => 'Peradeniya',
        'city' => 'Kandy',
        'region' => 'Central',
        'postal_code' => '20000',
        'country_code' => 'LK',
        'phone' => '0770000000',
    ]);

    $order->shipments()->create([
        'vendor_id' => $vendor->id,
        'responsibility' => 'platform',
        'status' => 'ready_for_dispatch',
        'carrier' => 'DHL eCommerce',
        'service_level' => 'Standard',
        'tracking_number' => '7734567890',
        'package_count' => 1,
        'parcel_weight' => '3.20',
        'weight_unit' => 'kg',
        'parcel_length' => '40.00',
        'parcel_width' => '28.00',
        'parcel_height' => '18.00',
        'parcel_dimension_unit' => 'cm',
    ]);

    $order->payment()->create([
        'method' => 'bank_transfer',
        'status' => 'paid',
        'amount' => '180.00',
        'currency' => 'LKR',
        'original_amount' => '180.00',
        'original_currency' => 'LKR',
    ]);

    return $order->fresh(['invoice', 'items.product', 'items.vendor', 'addresses', 'shipments', 'payment']);
}

/**
 * @return list<int>
 */
function roundedPdfMediaBox(string $pdf): array
{
    preg_match('/\/MediaBox\s*\[\s*([\d.]+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $matches);

    return array_map(static fn (string $value): int => (int) round((float) $value), array_slice($matches, 1));
}
