<?php

namespace App\Http\Controllers;

use App\Http\Requests\Order\RequestReturnAccessLinkRequest;
use App\Http\Requests\Order\StoreCustomerReturnRequest;
use App\Models\Order;
use App\Models\ReturnAccessToken;
use App\Notifications\ReturnAccessLinkNotification;
use App\Services\Fulfillment\CustomerReturnService;
use App\Support\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CustomerReturnController extends Controller
{
    public function requestForm(): Response
    {
        return Inertia::render('return-request', [
            'mode' => 'lookup',
            'action_url' => route('returns.access-link.store'),
        ]);
    }

    public function requestAccessLink(RequestReturnAccessLinkRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $email = strtolower($validated['email']);
        $order = Order::query()
            ->where('order_number', $validated['order_number'])
            ->where(function ($query) use ($email): void {
                $query->whereRaw('LOWER(guest_email) = ?', [$email])
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->whereRaw('LOWER(email) = ?', [$email]));
            })
            ->first();

        if ($order !== null) {
            $token = Str::random(64);
            ReturnAccessToken::query()
                ->where('order_id', $order->id)
                ->whereNull('used_at')
                ->delete();
            ReturnAccessToken::query()->create([
                'order_id' => $order->id,
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(24),
            ]);

            Notification::route('mail', $email)->notify(new ReturnAccessLinkNotification(
                orderNumber: $order->order_number ?? sprintf('Order #%d', $order->id),
                actionUrl: route('returns.guest.show', ['token' => $token]),
            ));
        }

        return back()->with('status', 'If the order number and email match, we have sent a return request link to that email address.');
    }

    public function create(Request $request, Order $order): Response
    {
        abort_unless($request->user()?->id === $order->user_id, 403);

        return Inertia::render('return-request', $this->pageData($order, route('orders.returns.store', ['order' => $order->public_id])));
    }

    public function store(StoreCustomerReturnRequest $request, Order $order, CustomerReturnService $service): RedirectResponse
    {
        abort_unless($request->user()?->id === $order->user_id, 403);
        $service->create(
            order: $order,
            items: $request->validated('items'),
            reason: $request->validated('reason'),
            resolution: $request->validated('resolution'),
            customerNote: $request->validated('customer_note'),
            customerEmail: (string) $request->user()->email,
            customerPhone: $request->validated('customer_phone'),
            preferredContact: $request->validated('preferred_contact'),
            user: $request->user(),
            evidence: $request->file('evidence', []),
            returnHandling: $request->validated('return_handling'),
        );

        return redirect()->route('orders.show', ['order' => $order->public_id])
            ->with('status', 'Your return request was submitted. We are sorry this order did not arrive as expected.');
    }

    public function cancel(Request $request, Order $order, CustomerReturnService $service): RedirectResponse
    {
        abort_unless($request->user()?->id === $order->user_id, 403);
        $orderReturn = $order->returns()->latest('id')->firstOrFail();
        $service->cancel($orderReturn, $request->user());

        return back()->with('status', 'Your return request was cancelled.');
    }

    public function guestShow(string $token): Response
    {
        $accessToken = $this->resolveToken($token);

        return Inertia::render('return-request', $this->pageData(
            $accessToken->order,
            route('returns.guest.store', ['token' => $token]),
            $accessToken->email,
        ));
    }

    public function guestStore(StoreCustomerReturnRequest $request, string $token, CustomerReturnService $service): RedirectResponse
    {
        $accessToken = $this->resolveToken($token);
        $order = $accessToken->order;
        $service->create(
            order: $order,
            items: $request->validated('items'),
            reason: $request->validated('reason'),
            resolution: $request->validated('resolution'),
            customerNote: $request->validated('customer_note'),
            customerEmail: $accessToken->email,
            customerPhone: $request->validated('customer_phone'),
            preferredContact: $request->validated('preferred_contact'),
            evidence: $request->file('evidence', []),
            returnHandling: $request->validated('return_handling'),
        );
        $accessToken->update(['used_at' => now()]);

        return redirect()->route('return-request')->with('status', 'Your return request was submitted. We are sorry this order did not arrive as expected.');
    }

    /** @return array<string, mixed> */
    private function pageData(Order $order, string $actionUrl, ?string $email = null): array
    {
        $order->load(['items.product', 'returns']);

        return [
            'mode' => 'form',
            'action_url' => $actionUrl,
            'policy_url' => route('return-policy'),
            'customer_email' => $email ?? $order->user?->email ?? $order->guest_email,
            'site_key' => Site::key(),
            'order' => [
                'public_id' => $order->public_id,
                'order_number' => $order->order_number,
                'items' => $order->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'name' => $item->product?->name ?? 'Product',
                    'quantity' => $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                ])->values()->all(),
            ],
        ];
    }

    private function resolveToken(string $token): ReturnAccessToken
    {
        $accessToken = ReturnAccessToken::query()
            ->with(['order.user'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($accessToken !== null, 404);

        return $accessToken;
    }
}
