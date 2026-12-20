<?php

namespace App\Actions\Order;

use App\DTOs\Order\CheckoutStoreData;
use App\DTOs\Order\OrderPlacementResult;
use App\DTOs\Payment\PayPalPaymentQuote;
use App\Enums\PaymentStatus;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Services\OrderCustomerNotifier;
use App\ValueObjects\Currency;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PlaceOrder
{
    public function __construct(
        private readonly OrderCustomerNotifier $orderCustomerNotifier,
    ) {}

    public function handle(
        CheckoutStoreData $data,
        ?string $paymentProviderReference = null,
        ?PayPalPaymentQuote $payPalPaymentQuote = null,
        ?string $expectedCanonicalAmount = null,
    ): OrderPlacementResult {
        Gate::authorize('create', Order::class);
        $commissionRate = (string) config('commerce.commission_rate');

        $cart = $this->normalizeCurrency($this->resolveCart($data));

        Gate::authorize('manage', [$cart, $data->guestToken]);

        if ($cart->currency !== $data->currency->code) {
            throw ValidationException::withMessages([
                'currency' => 'Cart currency must match checkout currency.',
            ]);
        }

        $cart->load('items.product.vendor', 'items.product.categories', 'items.productVariation');

        if ($cart->items->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        $result = DB::transaction(function () use ($cart, $data, $paymentProviderReference, $payPalPaymentQuote, $commissionRate, $expectedCanonicalAmount): OrderPlacementResult {
            if ($data->user !== null && blank($data->user->phone) && filled($data->shippingAddress->phone)) {
                $data->user->update([
                    'phone' => $data->shippingAddress->phone,
                ]);
            }

            $lineItems = [];
            $subtotal = 0.0;
            $commissionTotal = 0.0;

            foreach ($cart->items as $item) {
                $product = $item->product;

                if (! $product instanceof Product) {
                    throw new \RuntimeException('Cart item product is missing.');
                }

                if ($product->status !== 'active' || $product->vendor?->status !== 'approved') {
                    throw ValidationException::withMessages([
                        'cart' => 'One or more items are no longer available.',
                    ]);
                }

                $variation = $this->resolveVariationForCheckout($item->productVariation, $product, $item->product_variation_label);
                $unitPrice = Money::fromString((string) $item->unit_price);
                $lineTotal = $unitPrice->multiply($item->quantity);
                $commissionAmount = $lineTotal->percentageOf($commissionRate);

                $lineItems[] = [
                    'product_id' => $product->id,
                    'product_variation_id' => $variation->id,
                    'product_variation_label' => $variation->label,
                    'vendor_id' => $product->vendor_id,
                    'quantity' => $item->quantity,
                    'unit_price' => $unitPrice->amount,
                    'commission_rate' => $commissionRate,
                    'commission_amount' => $commissionAmount->amount,
                    'line_total' => $lineTotal->amount,
                ];

                $subtotal += (float) $lineTotal->amount;
                $commissionTotal += (float) $commissionAmount->amount;
            }

            $isInstantPaid = in_array($data->paymentMethod, ['stripe', 'paypal', 'paypal_card'], true);
            $paymentStatus = $isInstantPaid
                ? PaymentStatus::Paid->value
                : ($data->paymentMethod === 'cod'
                    ? PaymentStatus::CollectionPending->value
                    : PaymentStatus::Pending->value);
            $orderStatus = $isInstantPaid ? 'paid' : 'pending';
            $orderSubtotal = Money::fromString((string) $subtotal)->amount;
            $orderCurrency = $data->currency->code;

            if ($expectedCanonicalAmount !== null && $orderSubtotal !== Money::fromString($expectedCanonicalAmount)->amount) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart changed during payment. Please review the latest prices and try again.',
                ]);
            }

            $paymentAmount = $orderSubtotal;
            $paymentCurrency = $orderCurrency;
            $originalAmount = $orderSubtotal;
            $originalCurrency = $orderCurrency;
            $exchangeRate = null;
            $exchangeRateSource = null;
            $exchangeRateFetchedAt = null;

            if (in_array($data->paymentMethod, ['paypal', 'paypal_card'], true)) {
                if ($payPalPaymentQuote === null) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'PayPal conversion details are missing. Please start checkout again.',
                    ]);
                }

                if ($payPalPaymentQuote->originalAmount !== $orderSubtotal || $payPalPaymentQuote->originalCurrency !== $orderCurrency) {
                    throw ValidationException::withMessages([
                        'cart' => 'Your cart changed during PayPal checkout. Please review the latest prices and try again.',
                    ]);
                }

                $paymentAmount = $payPalPaymentQuote->convertedAmount;
                $paymentCurrency = $payPalPaymentQuote->convertedCurrency;
                $originalAmount = $payPalPaymentQuote->originalAmount;
                $originalCurrency = $payPalPaymentQuote->originalCurrency;
                $exchangeRate = $payPalPaymentQuote->exchangeRate;
                $exchangeRateSource = $payPalPaymentQuote->source;
                $exchangeRateFetchedAt = $payPalPaymentQuote->fetchedAt;
            }

            $order = Order::query()->create([
                'user_id' => $data->user?->id,
                'guest_name' => $data->user ? null : $data->guestName,
                'guest_email' => $data->user ? null : $data->guestEmail,
                'status' => $orderStatus,
                'currency' => $orderCurrency,
                'subtotal' => $orderSubtotal,
                'commission_total' => Money::fromString((string) $commissionTotal)->amount,
                'total' => $orderSubtotal,
                'shipping_responsibility' => $data->shippingResponsibility,
                'placed_at' => now(),
            ]);

            $createdOrderItems = $order->items()->createMany($lineItems);
            $order->addresses()->createMany([
                $data->shippingAddress->toArray('shipping'),
                $data->billingAddress->toArray('billing'),
            ]);

            $shipment = $order->shipments()->create([
                'vendor_id' => $this->resolveInitialShipmentVendorId($lineItems),
                'responsibility' => $data->shippingResponsibility,
                'status' => 'pending',
                'carrier' => null,
                'service_level' => null,
                'tracking_number' => null,
                'package_count' => 1,
                'parcel_weight' => null,
                'weight_unit' => null,
                'parcel_length' => null,
                'parcel_width' => null,
                'parcel_height' => null,
                'parcel_dimension_unit' => null,
                'shipped_at' => null,
                'delivered_at' => null,
            ]);

            $shipment->items()->createMany(
                $createdOrderItems
                    ->map(fn ($item): array => [
                        'order_item_id' => $item->id,
                        'quantity' => $item->quantity,
                    ])
                    ->all()
            );

            $order->payment()->create([
                'method' => $data->paymentMethod,
                'status' => $paymentStatus,
                'amount' => $paymentAmount,
                'currency' => $paymentCurrency,
                'original_amount' => $originalAmount,
                'original_currency' => $originalCurrency,
                'exchange_rate' => $exchangeRate,
                'exchange_rate_source' => $exchangeRateSource,
                'exchange_rate_fetched_at' => $exchangeRateFetchedAt,
                'provider_reference' => $paymentProviderReference,
            ]);

            $cart->items()->delete();

            return new OrderPlacementResult(
                $order->id,
                $order->public_id,
                $cart->guest_token,
            );
        });

        $order = Order::query()->findOrFail($result->orderId);
        $this->orderCustomerNotifier->orderPlaced($order);

        return $result;
    }

    private function resolveCart(CheckoutStoreData $data): Cart
    {
        if ($data->user !== null) {
            $cart = Cart::query()->where('user_id', $data->user->id)->first();

            if ($cart === null) {
                throw ValidationException::withMessages([
                    'cart' => 'Unable to locate your cart.',
                ]);
            }

            return $cart;
        }

        if ($data->guestToken === null) {
            throw ValidationException::withMessages([
                'cart' => 'Unable to locate your cart.',
            ]);
        }

        $cart = Cart::query()->where('guest_token', $data->guestToken)->first();

        if ($cart === null) {
            throw ValidationException::withMessages([
                'cart' => 'Unable to locate your cart.',
            ]);
        }

        return $cart;
    }

    private function normalizeCurrency(Cart $cart): Cart
    {
        $currency = Currency::default()->code;

        if ($cart->currency !== $currency) {
            $cart->update(['currency' => $currency]);
        }

        return $cart->refresh();
    }

    /**
     * @param  list<array{vendor_id: int, product_id: int, product_variation_id: int, product_variation_label: string, quantity: int, unit_price: string, commission_rate: string, commission_amount: string, line_total: string}>  $lineItems
     */
    private function resolveInitialShipmentVendorId(array $lineItems): ?int
    {
        $vendorIds = collect($lineItems)
            ->pluck('vendor_id')
            ->unique()
            ->values();

        if ($vendorIds->count() !== 1) {
            return null;
        }

        $vendorId = $vendorIds->first();

        return is_int($vendorId) ? $vendorId : null;
    }

    private function resolveVariationForCheckout(?ProductVariation $cartVariation, Product $product, ?string $cartVariationLabel): ProductVariation
    {
        if ($cartVariation instanceof ProductVariation && $cartVariation->product_id === $product->id) {
            return $cartVariation;
        }

        if ($cartVariationLabel !== null) {
            throw ValidationException::withMessages([
                'cart' => 'One or more selected sizes are no longer available.',
            ]);
        }

        $fallbackVariation = $product->variations()->first();

        if (! $fallbackVariation instanceof ProductVariation) {
            throw ValidationException::withMessages([
                'cart' => 'One or more selected sizes are no longer available.',
            ]);
        }

        return $fallbackVariation;
    }
}
