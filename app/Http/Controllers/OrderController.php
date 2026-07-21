<?php

namespace App\Http\Controllers;

use App\Actions\Order\CancelOrder;
use App\Actions\Order\ListOrders;
use App\Actions\Order\ShowOrder;
use App\DTOs\Order\OrderIndexData;
use App\DTOs\Order\OrderShowData;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request, ListOrders $action): Response|RedirectResponse
    {
        if ($request->user()?->role === 'admin') {
            return redirect()->route('admin.orders.index');
        }

        $result = $action->handle(OrderIndexData::fromRequest($request));

        return Inertia::render('orders/index', [
            ...$result->toArray(),
        ]);
    }

    public function show(Request $request, Order $order, ShowOrder $action): Response|RedirectResponse
    {
        if ($request->user() === null && $order->user_id !== null) {
            return redirect()->guest(route('login'));
        }

        $result = $action->handle(OrderShowData::fromRequest($request, $order));

        return Inertia::render('orders/show', [
            'order' => $result->toArray(),
        ]);
    }

    public function cancel(CancelOrderRequest $request, Order $order, CancelOrder $action): RedirectResponse
    {
        $action->handle($order, $request->user());

        return back()->with('status', 'Your order was cancelled. Any eligible refund will be processed within two working days.');
    }
}
