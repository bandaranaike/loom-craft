<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Services\Fulfillment\ReturnLabelDataBuilder;
use App\Services\Fulfillment\ShipmentLabelPdfGenerator;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrderReturnLabelController extends Controller
{
    public function __construct(private readonly ReturnLabelDataBuilder $labelDataBuilder, private readonly ShipmentLabelPdfGenerator $labelPdfGenerator) {}

    public function __invoke(Order $order, OrderReturn $orderReturn): Response
    {
        Gate::authorize('viewAny', Order::class);
        $label = $this->labelDataBuilder->build($order, $orderReturn);

        return response()->view('fulfillment.return-label', ['label' => $label, 'printMode' => 'web', 'downloadUrl' => route('admin.orders.returns.label.download', compact('order', 'orderReturn'))])->header('Content-Disposition', sprintf('inline; filename="%s.html"', $label['shipment_number']))->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function download(Order $order, OrderReturn $orderReturn): Response
    {
        Gate::authorize('viewAny', Order::class);
        $label = $this->labelDataBuilder->build($order, $orderReturn);
        $pdf = $this->labelPdfGenerator->generate($label, 'fulfillment.return-label');

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => sprintf('attachment; filename=%s-return-label.pdf', Str::slug($label['shipment_number']) ?: 'return')]);
    }
}
