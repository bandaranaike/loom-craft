<?php

namespace App\Actions\Cart;

use App\DTOs\Cart\CartItemSummary;
use App\DTOs\Cart\CartSessionData;
use App\DTOs\Cart\CartShowResult;
use App\DTOs\Cart\CartSummaryResult;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\ProductPreparationEstimator;
use App\Services\ProductPricingService;
use App\Services\ProductStockAvailabilityService;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ShowCart
{
    public function __construct(
        private ProductPricingService $productPricingService,
        private ProductStockAvailabilityService $productStockAvailabilityService,
        private ProductPreparationEstimator $productPreparationEstimator,
    ) {}

    public function handle(CartSessionData $data): CartShowResult
    {
        Gate::authorize('access', Cart::class);

        [$cart, $guestToken] = $this->resolveCart($data);

        $cart->load([
            'items.product.vendor',
            'items.product.categories',
            'items.productVariation',
            'items.product.media' => fn ($query) => $query->orderBy('sort_order'),
        ]);

        $requestedQuantityByProductId = $cart->items
            ->groupBy('product_id')
            ->map(static fn ($items): int => (int) $items->sum('quantity'));
        $preparationEstimateByProductId = collect();

        $items = $cart->items->map(function (CartItem $item) use ($requestedQuantityByProductId, $preparationEstimateByProductId): CartItemSummary {
            $product = $item->product;

            if (! $product instanceof Product) {
                throw new \RuntimeException('Cart item product is missing.');
            }

            $vendor = $product->vendor;

            if ($vendor === null) {
                throw new \RuntimeException('Cart item vendor is missing.');
            }

            $image = $product->media->firstWhere('type', 'image');
            $variation = $item->productVariation ?? $product->variations()->first();
            $pricing = $variation === null
                ? $this->productPricingService->forProduct($product)
                : $this->productPricingService->forVariation($product, $variation);
            $requestedQuantity = $requestedQuantityByProductId->get($product->id, $item->quantity);
            $stockAvailability = $this->productStockAvailabilityService->forProduct($product, $requestedQuantity);
            $preparationEstimateByProductId->put(
                $product->id,
                $this->productPreparationEstimator->forProduct($product, $requestedQuantity),
            );
            $unitPrice = Money::fromString($pricing->discountedPrice);

            if ((string) $item->unit_price !== $unitPrice->amount) {
                $item->update(['unit_price' => $unitPrice->amount]);
            }

            $lineTotal = $unitPrice->multiply($item->quantity);
            $originalLineTotal = Money::fromString($pricing->originalPrice)
                ->multiply($item->quantity);

            return new CartItemSummary(
                $item->id,
                $product->id,
                $variation?->id,
                $variation?->label ?? $item->product_variation_label,
                $product->name,
                $vendor->display_name,
                $vendor->slug,
                $image ? Storage::disk('public')->url($image->path) : null,
                $item->quantity,
                $pricing->originalPrice,
                $unitPrice->amount,
                $originalLineTotal->amount,
                $lineTotal->amount,
                $pricing->effectiveDiscountPercentage,
                $pricing->hasDiscount,
                $stockAvailability->availableQuantity,
                $stockAvailability->productionTimeDays,
                $stockAvailability->shortageQuantity,
                $stockAvailability->preparationSetupDays,
                $stockAvailability->preparationWeavingDays,
                $stockAvailability->preparationBufferDays,
                $stockAvailability->preparationTimeDays,
                $stockAvailability->exceedsAvailableStock,
                $stockAvailability->exceedsMaximumPreparationDays,
                $stockAvailability->maximumPreparationDays,
                $stockAvailability->stockDelayMessage,
            );
        })->all();

        $subtotalValue = array_reduce(
            $items,
            static fn (float $carry, CartItemSummary $item): float => $carry + (float) $item->lineTotal,
            0.0,
        );

        $summary = new CartSummaryResult(
            $cart->id,
            $cart->currency,
            $items,
            count($items),
            Money::fromString((string) $subtotalValue)->amount,
            $this->productPreparationEstimator->forCart($preparationEstimateByProductId->values()),
        );

        return new CartShowResult($summary, $guestToken);
    }

    /**
     * @return array{0: Cart, 1: string|null}
     */
    private function resolveCart(CartSessionData $data): array
    {
        if ($data->user !== null) {
            return [$this->resolveUserCart($data), null];
        }

        $cart = null;

        if ($data->guestToken !== null) {
            $cart = Cart::query()->where('guest_token', $data->guestToken)->first();
        }

        if ($cart === null) {
            $token = (string) Str::uuid();
            $cart = Cart::query()->create([
                'guest_token' => $token,
                'currency' => $data->currency->code,
            ]);

            return [$cart, $token];
        }

        return [$this->normalizeCurrency($cart, $data->currency->code), $cart->guest_token];
    }

    private function resolveUserCart(CartSessionData $data): Cart
    {
        $user = $data->user;

        if ($user === null) {
            throw new \RuntimeException('User is required to resolve a user cart.');
        }

        return DB::transaction(function () use ($data, $user): Cart {
            $cart = Cart::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['currency' => $data->currency->code],
            );

            $cart = $this->normalizeCurrency($cart, $data->currency->code);

            if ($data->guestToken === null) {
                return $cart;
            }

            $guestCart = Cart::query()->where('guest_token', $data->guestToken)->first();

            if ($guestCart === null || $guestCart->id === $cart->id) {
                return $cart;
            }

            $guestCart = $this->normalizeCurrency($guestCart, $data->currency->code);

            if ($guestCart->currency !== $cart->currency) {
                return $cart;
            }

            $guestCart->load('items.product.categories', 'items.productVariation');

            foreach ($guestCart->items as $item) {
                $product = $item->product;

                if (! $product instanceof Product) {
                    continue;
                }

                $variation = $item->productVariation ?? $product->variations()->first();

                if ($variation === null) {
                    continue;
                }

                $unitPrice = $this->productPricingService->forVariation($product, $variation)->discountedPrice;
                $existing = $cart->items()
                    ->where('product_id', $product->id)
                    ->where('product_variation_id', $variation->id)
                    ->first();

                if ($existing) {
                    $existing->update([
                        'quantity' => $existing->quantity + $item->quantity,
                        'unit_price' => $unitPrice,
                        'product_variation_label' => $variation->label,
                    ]);

                    continue;
                }

                $cart->items()->create([
                    'product_id' => $product->id,
                    'product_variation_id' => $variation->id,
                    'product_variation_label' => $variation->label,
                    'quantity' => $item->quantity,
                    'unit_price' => $unitPrice,
                ]);
            }

            $guestCart->items()->delete();
            $guestCart->delete();

            return $cart;
        });
    }

    private function normalizeCurrency(Cart $cart, string $currency): Cart
    {
        if ($cart->currency !== $currency) {
            $cart->update(['currency' => $currency]);
        }

        return $cart->refresh();
    }
}
