import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useEffectEvent } from 'react';
import { index as adminOrdersIndex } from '@/actions/App/Http/Controllers/Admin/OrderController';
import {
    destroy as adminOrderDestroy,
    updateOffline as adminOrderUpdateOffline,
    updateShipmentDeliveryEvidence as adminOrderUpdateShipmentDeliveryEvidence,
    updateShipmentParcel as adminOrderUpdateShipmentParcel,
    updateShipmentStatus as adminOrderUpdateShipmentStatus,
    updateShipmentTracking as adminOrderUpdateShipmentTracking,
    updateStatus as adminOrderUpdateStatus,
} from '@/actions/App/Http/Controllers/Admin/OrderController';
import { createReplacement, storeRefund, storeVendorReimbursement, updateStatus as updateReturnStatus } from '@/actions/App/Http/Controllers/Admin/OrderReturnController';
import { download as downloadReturnLabel, default as returnLabel } from '@/actions/App/Http/Controllers/Admin/OrderReturnLabelController';
import adminOrderShipmentLabel from '@/actions/App/Http/Controllers/Admin/OrderShipmentLabelController';
import InputError from '@/components/input-error';
import OrderStatusBadge, { statusLabel } from '@/components/order-status-badge';
import AppLayout from '@/layouts/app-layout';
import { formatMoney } from '@/lib/currency';
import { formatLocalDateTime } from '@/lib/dates';
import { show as vendorShow } from '@/routes/vendors';
import { show as productShow } from '@/routes/products';
import type { BreadcrumbItem } from '@/types';

type OrderItem = {
    id: number;
    product_name: string;
    product_slug: string;
    vendor_name: string;
    vendor_slug: string | null;
    quantity: number;
    unit_price: string;
    line_total: string;
};

type OrderAddress = {
    type: 'shipping' | 'billing';
    full_name: string;
    line1: string;
    line2: string | null;
    city: string;
    region: string | null;
    postal_code: string | null;
    country_code: string;
    phone: string | null;
};

type OrderProof = {
    url: string;
    original_name: string;
    mime_type: string;
    uploaded_at: string | null;
};

type ShipmentSummary = {
    id: number;
    shipment_number: string | null;
    status: string;
    tracking_number: string | null;
    external_tracking_number: string | null;
    shipping_carrier_id: number | null;
    shipping_service_id: number | null;
    carrier: string | null;
    service_level: string | null;
    vendor_preparing_at: string | null;
    vendor_handed_to_admin_at: string | null;
    admin_received_at: string | null;
    quality_checked_at: string | null;
    packed_at: string | null;
    shipped_at: string | null;
    delivered_at: string | null;
    delivery_recipient_name: string | null;
    delivery_proof_reference: string | null;
    delivery_evidence_url: string | null;
    delivery_note: string | null;
    delivery_exception_reason: string | null;
    delivery_exception_note: string | null;
    failed_delivery_attempts: number;
    package_count: number;
    parcel_item_count: number | null;
    parcel_weight: string | null;
    weight_unit: string | null;
    parcel_length: string | null;
    parcel_width: string | null;
    parcel_height: string | null;
    parcel_dimension_unit: string | null;
    parcel_styles: string | null;
    parcel_materials: string | null;
};

type ShippingServiceOption = {
    id: number;
    name: string;
};

type ShippingCarrierOption = {
    id: number;
    name: string;
    services: ShippingServiceOption[];
};

type AdminOrderSummary = {
    id: number;
    public_id: string | null;
    order_number: string | null;
    status: string;
    currency: string;
    subtotal: string;
    commission_total: string;
    total: string;
    shipping_responsibility: string;
    placed_at: string | null;
    payment_method: string;
    payment_status: string;
    customer_name: string | null;
    customer_email: string | null;
    customer_phone: string | null;
    items: OrderItem[];
    addresses: OrderAddress[];
    shipment: ShipmentSummary | null;
    payment_proof: OrderProof | null;
    payment_status_options: string[];
    order_status_options: string[];
    shipment_status_options: string[];
    shipping_carriers: ShippingCarrierOption[];
    can_manage_offline: boolean;
    can_delete: boolean;
    returns: {
        id: number;
        return_number: string | null;
        status: string;
        reason: string;
        resolution: string | null;
        customer_note: string | null;
        customer_email: string | null;
        vendor_reimbursement_amount: string | null;
        vendor_reimbursement_currency: string | null;
        vendor_reimbursement_status: string | null;
        vendor_reimbursement_reference: string | null;
        replacement_product_id: number | null;
        replacement_order_id: number | null;
        replacement_shipment_id: number | null;
        requested_at: string | null;
        items: { id: number; name: string; quantity: number; resolution: string | null }[];
        evidence: { original_name: string; mime_type: string; size: number }[];
        refunds: { id: number; method: string; status: string; amount: string; currency: string; refund_reference: string | null; completed_at: string | null }[];
    }[];
    replacement_products: { id: number; name: string }[];
};

type AdminOrderShowProps = {
    order: AdminOrderSummary;
};

const shipmentTimeline = (shipment: ShipmentSummary): { label: string; timestamp: string | null }[] => [
    { label: 'Vendor preparing', timestamp: shipment.vendor_preparing_at },
    { label: 'Vendor handed to admin', timestamp: shipment.vendor_handed_to_admin_at },
    { label: 'Admin received', timestamp: shipment.admin_received_at },
    { label: 'Quality checked', timestamp: shipment.quality_checked_at },
    { label: 'Packed', timestamp: shipment.packed_at },
    { label: 'Dispatched', timestamp: shipment.shipped_at },
    { label: 'Delivered', timestamp: shipment.delivered_at },
];

const deliveryExceptionOptions = [
    ['damaged_parcel', 'Damaged parcel'],
    ['lost_parcel', 'Lost parcel'],
    ['customer_unreachable', 'Customer unreachable'],
    ['address_issue', 'Address issue'],
    ['customer_refused', 'Customer refused'],
    ['other', 'Other'],
] as const;

const paymentProofHeading = (paymentMethod: string): string => {
    if (paymentMethod === 'bank_transfer') {
        return 'Final bank transfer slip';
    }

    if (paymentMethod === 'cod') {
        return 'Uploaded proof of payment';
    }

    return 'Payment proof';
};

const paymentProofEmptyState = (paymentMethod: string): string => {
    if (paymentMethod === 'bank_transfer') {
        return 'No bank transfer slip uploaded yet.';
    }

    if (paymentMethod === 'cod') {
        return 'No proof of payment uploaded yet.';
    }

    return 'No payment proof uploaded yet.';
};

export default function AdminOrderShow() {
    const { order } = usePage<AdminOrderShowProps>().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Orders', href: adminOrdersIndex().url },
        { title: `Order #${order.id}`, href: '#' },
    ];

    const form = useForm({
        payment_status: order.payment_status,
        cod_remitted_amount: order.payment_method === 'cod' ? order.total : '',
        cod_remittance_reference: '',
        cod_settlement_note: '',
    });
    const statusForm = useForm({
        order_status: order.order_status_options[0] ?? order.status,
    });
    const shipmentForm = useForm({
        shipment_status: order.shipment_status_options[0] ?? order.shipment?.status ?? 'pending',
        delivery_exception_reason: '',
        delivery_exception_note: '',
    });
    const trackingForm = useForm({
        shipping_carrier_id: order.shipment?.shipping_carrier_id?.toString() ?? '',
        shipping_service_id: order.shipment?.shipping_service_id?.toString() ?? '',
        tracking_number: order.shipment?.tracking_number ?? '',
        external_tracking_number: order.shipment?.external_tracking_number ?? '',
    });
    // Extract the parcel form data initialization into a helper function
    const getParcelFormData = (shipment: ShipmentSummary | null) => ({
        package_count: shipment?.package_count?.toString() ?? '1',
        parcel_item_count: shipment?.parcel_item_count?.toString() ?? '0',
        parcel_weight: shipment?.parcel_weight ?? '',
        weight_unit: shipment?.weight_unit ?? 'kg',
        parcel_length: shipment?.parcel_length ?? '',
        parcel_width: shipment?.parcel_width ?? '',
        parcel_height: shipment?.parcel_height ?? '',
        parcel_dimension_unit: shipment?.parcel_dimension_unit ?? 'cm',
        parcel_styles: shipment?.parcel_styles ?? '',
        parcel_materials: shipment?.parcel_materials ?? '',
    });

    // Then use it in the component:
    const parcelForm = useForm(getParcelFormData(order.shipment));
    const deleteForm = useForm({});
    const returnStatusForm = useForm({ return_status: 'approved', reason: '', note: '', resolution: 'refund' });
    const refundForm = useForm({ refund_method: order.payment_method === 'stripe' ? 'stripe' : order.payment_method === 'paypal' || order.payment_method === 'paypal_card' ? 'paypal' : 'bank_transfer', refund_status: 'completed', amount: order.total, refund_reference: '', provider_reference: '', note: '' });
    const reimbursementForm = useForm({ amount: '', status: 'paid', reference: '', note: '' });
    const replacementForm = useForm({ replacement_product_id: '', replacement_quantity: '' });
    const deliveryEvidenceForm = useForm<{
        recipient_name: string;
        proof_reference: string;
        evidence: File | null;
        note: string;
    }>({
        recipient_name: order.shipment?.delivery_recipient_name ?? '',
        proof_reference: order.shipment?.delivery_proof_reference ?? '',
        evidence: null,
        note: order.shipment?.delivery_note ?? '',
    });

    const shipping = order.addresses.find((address) => address.type === 'shipping');
    const billing = order.addresses.find((address) => address.type === 'billing');
    const proofIsImage = order.payment_proof?.mime_type.startsWith('image/') ?? false;
    const shouldShowCodSettlement = order.payment_method === 'cod' && form.data.payment_status === 'paid';
    const selectedCarrier = order.shipping_carriers.find((carrier) => carrier.id.toString() === trackingForm.data.shipping_carrier_id);
    const selectedCarrierServices = selectedCarrier?.services ?? [];

    const resetFormsFromOrder = useEffectEvent(() => {
        statusForm.setData('order_status', order.order_status_options[0] ?? order.status);
        shipmentForm.setData('shipment_status', order.shipment_status_options[0] ?? order.shipment?.status ?? 'pending');
        shipmentForm.setData('delivery_exception_reason', '');
        shipmentForm.setData('delivery_exception_note', '');
        form.setData({
            payment_status: order.payment_status,
            cod_remitted_amount: order.payment_method === 'cod' ? order.total : '',
            cod_remittance_reference: '',
            cod_settlement_note: '',
        });
        trackingForm.setData({
            shipping_carrier_id: order.shipment?.shipping_carrier_id?.toString() ?? '',
            shipping_service_id: order.shipment?.shipping_service_id?.toString() ?? '',
            tracking_number: order.shipment?.tracking_number ?? '',
            external_tracking_number: order.shipment?.external_tracking_number ?? '',
        });
        parcelForm.setData({
            package_count: order.shipment?.package_count?.toString() ?? '1',
            parcel_item_count: order.shipment?.parcel_item_count?.toString() ?? '0',
            parcel_weight: order.shipment?.parcel_weight ?? '',
            weight_unit: order.shipment?.weight_unit ?? 'kg',
            parcel_length: order.shipment?.parcel_length ?? '',
            parcel_width: order.shipment?.parcel_width ?? '',
            parcel_height: order.shipment?.parcel_height ?? '',
            parcel_dimension_unit: order.shipment?.parcel_dimension_unit ?? 'cm',
            parcel_styles: order.shipment?.parcel_styles ?? '',
            parcel_materials: order.shipment?.parcel_materials ?? '',
        });
        statusForm.clearErrors();
        shipmentForm.clearErrors();
        form.clearErrors();
        trackingForm.clearErrors();
        parcelForm.clearErrors();
        deliveryEvidenceForm.setData({
            recipient_name: order.shipment?.delivery_recipient_name ?? '',
            proof_reference: order.shipment?.delivery_proof_reference ?? '',
            evidence: null,
            note: order.shipment?.delivery_note ?? '',
        });
        deliveryEvidenceForm.clearErrors();
    });

    useEffect(() => {
        resetFormsFromOrder();
    }, [
        order.order_status_options,
        order.payment_method,
        order.payment_status,
        order.shipment?.shipping_carrier_id,
        order.shipment?.shipping_service_id,
        order.shipment?.status,
        order.shipment?.tracking_number,
        order.shipment?.external_tracking_number,
        order.shipment?.package_count,
        order.shipment?.parcel_item_count,
        order.shipment?.parcel_weight,
        order.shipment?.parcel_styles,
        order.shipment?.parcel_materials,
        order.shipment?.delivery_note,
        order.shipment?.delivery_proof_reference,
        order.shipment?.delivery_recipient_name,
        order.shipment_status_options,
        order.status,
    ]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Admin Order ${order.order_number ?? `#${order.id}`}`} />
            <div className="flex h-full min-w-0 flex-1 flex-col gap-6 overflow-x-hidden rounded-3xl bg-(--welcome-on-strong) p-5 text-(--welcome-strong)">
                <div className="rounded-[28px] border border-(--welcome-border) bg-(--welcome-surface-1) p-7 shadow-[0_20px_50px_-36px_var(--welcome-shadow-strong)]">
                    <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <div className="min-w-0 space-y-2">
                            <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Admin review</p>
                            <h2 className="font-['Playfair_Display',serif] text-3xl text-(--welcome-strong)">{order.order_number ?? `Order #${order.id}`}</h2>
                            <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Order number</p>
                            <p className="text-sm text-(--welcome-body-text)">
                                {order.customer_name ?? 'Guest customer'} • {order.customer_email ?? 'No email'}
                                {order.customer_phone ? ` • ${order.customer_phone}` : ''}
                            </p>
                        </div>
                        <div className="min-w-0 md:text-right">
                            <p className="font-['Playfair_Display',serif] text-2xl text-(--welcome-strong)">{formatMoney(order.total, order.currency)}</p>
                            <div className="mt-2 flex flex-wrap justify-start gap-2 md:justify-end">
                                <OrderStatusBadge status={order.payment_status} domain="payment" />
                                <OrderStatusBadge status={order.status} domain="order" />
                            </div>
                        </div>
                    </div>
                </div>

                <div className="grid min-w-0 gap-6 xl:grid-cols-[1.15fr_0.85fr]">
                    <div className="min-w-0 space-y-6">
                        <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                            <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Items</p>
                            <div className="mt-4 space-y-4">
                                {order.items.map((item) => (
                                    <div key={item.id} className="rounded-[20px] border border-(--welcome-border) bg-(--welcome-surface-1) p-4">
                                        <div className="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                                            <div className="min-w-0">
                                                <a href={productShow(item.product_slug).url} target="_blank" rel="noreferrer" className="font-semibold underline-offset-4 hover:underline">
                                                    {item.product_name}
                                                </a>
                                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">
                                                    {item.vendor_slug ? <Link href={vendorShow(item.vendor_slug)}>{item.vendor_name}</Link> : item.vendor_name}
                                                </p>
                                            </div>
                                            <div className="text-sm text-(--welcome-body-text)">
                                                {item.quantity} × {formatMoney(item.unit_price, order.currency)}
                                            </div>
                                            <div className="font-semibold">{formatMoney(item.line_total, order.currency)}</div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            {shipping && (
                                <div className="rounded-3xl border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-5">
                                    <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Shipping address</p>
                                    <p className="mt-3 text-sm font-semibold">{shipping.full_name}</p>
                                    <p className="text-sm text-(--welcome-body-text)">
                                        {shipping.line1}
                                        {shipping.line2 ? `, ${shipping.line2}` : ''}
                                    </p>
                                    <p className="text-sm text-(--welcome-body-text)">
                                        {shipping.city}
                                        {shipping.region ? `, ${shipping.region}` : ''} {shipping.postal_code ?? ''}
                                    </p>
                                    <p className="text-sm text-(--welcome-body-text)">{shipping.country_code}</p>
                                </div>
                            )}
                            {billing && (
                                <div className="rounded-3xl border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-5">
                                    <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Billing address</p>
                                    <p className="mt-3 text-sm font-semibold">{billing.full_name}</p>
                                    <p className="text-sm text-(--welcome-body-text)">
                                        {billing.line1}
                                        {billing.line2 ? `, ${billing.line2}` : ''}
                                    </p>
                                    <p className="text-sm text-(--welcome-body-text)">
                                        {billing.city}
                                        {billing.region ? `, ${billing.region}` : ''} {billing.postal_code ?? ''}
                                    </p>
                                    <p className="text-sm text-(--welcome-body-text)">{billing.country_code}</p>
                                </div>
                            )}
                        </div>
                        <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                            <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Order summary</p>
                            <div className="mt-4 space-y-3 text-sm">
                                {order.shipment && (
                                    <>
                                        <div className="flex items-center justify-between">
                                            <span className="text-(--welcome-body-text)">Shipment</span>
                                            <span>{order.shipment.shipment_number ?? `#${order.shipment.id}`}</span>
                                        </div>
                                        <div className="flex items-center justify-between">
                                            <span className="text-(--welcome-body-text)">Shipment status</span>
                                            <OrderStatusBadge status={order.shipment.status} domain="shipment" />
                                        </div>
                                        <div className="flex items-center justify-between gap-4">
                                            <span className="text-(--welcome-body-text)">Carrier</span>
                                            <span className="text-right">{order.shipment.carrier ?? 'Not assigned'}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-4">
                                            <span className="text-(--welcome-body-text)">Tracking</span>
                                            <span className="text-right">{order.shipment.tracking_number ?? 'Not assigned'}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-4">
                                            <span className="text-(--welcome-body-text)">External tracking</span>
                                            <span className="text-right">{order.shipment.external_tracking_number ?? 'Not assigned'}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-4">
                                            <span className="text-(--welcome-body-text)">Failed attempts</span>
                                            <span className="text-right">{order.shipment.failed_delivery_attempts}</span>
                                        </div>
                                        {order.shipment.delivery_exception_reason && (
                                            <div className="rounded-[18px] border border-(--welcome-border) bg-(--welcome-surface-1) p-3">
                                                <p className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Latest exception</p>
                                                <p className="mt-2 text-sm font-semibold">{statusLabel(order.shipment.delivery_exception_reason, 'shipment')}</p>
                                                {order.shipment.delivery_exception_note && (
                                                    <p className="mt-1 text-sm text-(--welcome-body-text)">{order.shipment.delivery_exception_note}</p>
                                                )}
                                            </div>
                                        )}
                                        {(order.shipment.delivery_recipient_name || order.shipment.delivery_proof_reference || order.shipment.delivery_evidence_url) && (
                                            <div className="rounded-[18px] border border-(--welcome-border) bg-(--welcome-surface-1) p-3">
                                                <p className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Delivery proof</p>
                                                {order.shipment.delivery_recipient_name && <p className="mt-2 text-sm">Recipient: {order.shipment.delivery_recipient_name}</p>}
                                                {order.shipment.delivery_proof_reference && <p className="text-sm">Reference: {order.shipment.delivery_proof_reference}</p>}
                                                {order.shipment.delivery_evidence_url && (
                                                    <a
                                                        href={order.shipment.delivery_evidence_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="mt-2 inline-flex text-sm font-semibold underline"
                                                    >
                                                        View evidence
                                                    </a>
                                                )}
                                            </div>
                                        )}
                                        <div className="border-t border-(--welcome-border-soft) pt-3">
                                            <p className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Fulfillment timeline</p>
                                            <div className="mt-3 space-y-2">
                                                {shipmentTimeline(order.shipment).map(({ label, timestamp }) => (
                                                    <div key={label} className="flex items-start justify-between gap-4">
                                                        <span className="text-(--welcome-body-text)">{label}</span>
                                                        <span className="text-right text-xs">{formatLocalDateTime(timestamp)}</span>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    </>
                                )}
                                <div className="flex items-center justify-between">
                                    <span className="text-(--welcome-body-text)">Subtotal</span>
                                    <span>{formatMoney(order.subtotal, order.currency)}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-(--welcome-body-text)">Shipping</span>
                                    <span>{order.shipping_responsibility}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-(--welcome-body-text)">Placed</span>
                                    <span>{formatLocalDateTime(order.placed_at)}</span>
                                </div>
                                <div className="flex items-center justify-between font-semibold">
                                    <span>Total</span>
                                    <span>{formatMoney(order.total, order.currency)}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="min-w-0 space-y-6">
                        {order.order_status_options.length > 0 && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    statusForm.patch(adminOrderUpdateStatus(order.id).url, {
                                        preserveScroll: true,
                                    });
                                }}
                                className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6"
                            >
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Order status</p>
                                <div className="mt-4 space-y-4">
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Next order status</label>
                                        <select
                                            value={statusForm.data.order_status}
                                            onChange={(event) => statusForm.setData('order_status', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        >
                                            {order.order_status_options.map((status) => (
                                                <option key={status} value={status}>
                                                    {statusLabel(status, 'order')}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={statusForm.errors.order_status} />
                                    </div>
                                    <button
                                        type="submit"
                                        disabled={statusForm.processing}
                                        className="inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong) disabled:opacity-70"
                                    >
                                        {statusForm.processing ? 'Saving...' : 'Save order status'}
                                    </button>
                                </div>
                            </form>
                        )}

                        {order.shipment && order.shipment_status_options.length > 0 && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    shipmentForm.patch(
                                        adminOrderUpdateShipmentStatus({
                                            order: order.id,
                                            shipment: order.shipment!.id,
                                        }).url,
                                        { preserveScroll: true },
                                    );
                                }}
                                className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6"
                            >
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Shipment workflow</p>
                                <div className="mt-4 space-y-2 text-sm text-(--welcome-body-text)">
                                    <p>Shipment {order.shipment.shipment_number ?? `#${order.shipment.id}`}</p>
                                    <OrderStatusBadge status={order.shipment.status} domain="shipment" />
                                </div>
                                <div className="mt-4 space-y-4">
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Next shipment status</label>
                                        <select
                                            value={shipmentForm.data.shipment_status}
                                            onChange={(event) => shipmentForm.setData('shipment_status', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        >
                                            {order.shipment_status_options.map((status) => (
                                                <option key={status} value={status}>
                                                    {statusLabel(status, 'shipment')}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={shipmentForm.errors.shipment_status} />
                                    </div>
                                    {['delivery_failed', 'return_to_sender'].includes(shipmentForm.data.shipment_status) && (
                                        <div className="space-y-4 rounded-[20px] border border-(--welcome-border) bg-(--welcome-surface-1) p-4">
                                            <div className="space-y-2">
                                                <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Exception reason</label>
                                                <select
                                                    value={shipmentForm.data.delivery_exception_reason}
                                                    onChange={(event) => shipmentForm.setData('delivery_exception_reason', event.target.value)}
                                                    className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-3) px-4 py-3 text-sm"
                                                >
                                                    <option value="">Select reason</option>
                                                    {deliveryExceptionOptions.map(([value, label]) => (
                                                        <option key={value} value={value}>
                                                            {label}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError message={shipmentForm.errors.delivery_exception_reason} />
                                            </div>
                                            <div className="space-y-2">
                                                <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Exception note</label>
                                                <textarea
                                                    value={shipmentForm.data.delivery_exception_note}
                                                    onChange={(event) => shipmentForm.setData('delivery_exception_note', event.target.value)}
                                                    className="min-h-24 w-full rounded-[18px] border border-(--welcome-border) bg-(--welcome-surface-3) px-4 py-3 text-sm"
                                                />
                                                <InputError message={shipmentForm.errors.delivery_exception_note} />
                                            </div>
                                        </div>
                                    )}
                                    <button
                                        type="submit"
                                        disabled={shipmentForm.processing}
                                        className="inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong) disabled:opacity-70"
                                    >
                                        {shipmentForm.processing ? 'Saving...' : 'Save shipment status'}
                                    </button>
                                </div>
                            </form>
                        )}

                        {order.shipment && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    deliveryEvidenceForm.patch(
                                        adminOrderUpdateShipmentDeliveryEvidence({
                                            order: order.id,
                                            shipment: order.shipment!.id,
                                        }).url,
                                        {
                                            forceFormData: true,
                                            preserveScroll: true,
                                        },
                                    );
                                }}
                                className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6"
                            >
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Delivery confirmation</p>
                                <p className="mt-3 text-sm text-(--welcome-body-text)">Record proof of delivery after the courier confirms the handoff.</p>
                                <div className="mt-4 space-y-4">
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Recipient name</label>
                                        <input
                                            value={deliveryEvidenceForm.data.recipient_name}
                                            onChange={(event) => deliveryEvidenceForm.setData('recipient_name', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        />
                                        <InputError message={deliveryEvidenceForm.errors.recipient_name} />
                                    </div>
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Courier proof reference</label>
                                        <input
                                            value={deliveryEvidenceForm.data.proof_reference}
                                            onChange={(event) => deliveryEvidenceForm.setData('proof_reference', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        />
                                        <InputError message={deliveryEvidenceForm.errors.proof_reference} />
                                    </div>
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Evidence file</label>
                                        <input
                                            type="file"
                                            accept=".jpg,.jpeg,.png,.pdf"
                                            onChange={(event) => deliveryEvidenceForm.setData('evidence', event.target.files?.[0] ?? null)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        />
                                        <InputError message={deliveryEvidenceForm.errors.evidence} />
                                    </div>
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Delivery note</label>
                                        <textarea
                                            value={deliveryEvidenceForm.data.note}
                                            onChange={(event) => deliveryEvidenceForm.setData('note', event.target.value)}
                                            className="min-h-24 w-full rounded-[18px] border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        />
                                        <InputError message={deliveryEvidenceForm.errors.note} />
                                    </div>
                                    {deliveryEvidenceForm.progress && (
                                        <progress className="h-2 w-full" value={deliveryEvidenceForm.progress.percentage} max="100">
                                            {deliveryEvidenceForm.progress.percentage}%
                                        </progress>
                                    )}
                                    <button
                                        type="submit"
                                        disabled={deliveryEvidenceForm.processing}
                                        className="inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong) disabled:opacity-70"
                                    >
                                        {deliveryEvidenceForm.processing ? 'Saving...' : 'Save delivery proof'}
                                    </button>
                                </div>
                            </form>
                        )}

                        {order.shipment && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    trackingForm.patch(
                                        adminOrderUpdateShipmentTracking({
                                            order: order.id,
                                            shipment: order.shipment!.id,
                                        }).url,
                                        { preserveScroll: true },
                                    );
                                }}
                                className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6"
                            >
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Courier tracking</p>
                                <p className="mt-3 text-sm text-(--welcome-body-text)">Assign the Sri Lanka Post Courier AWB before dispatching the parcel.</p>
                                <div className="mt-4 space-y-4">
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Carrier</label>
                                        <select
                                            value={trackingForm.data.shipping_carrier_id}
                                            onChange={(event) =>
                                                trackingForm.setData({
                                                    ...trackingForm.data,
                                                    shipping_carrier_id: event.target.value,
                                                    shipping_service_id: '',
                                                })
                                            }
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        >
                                            <option value="">Select carrier</option>
                                            {order.shipping_carriers.map((carrier) => (
                                                <option key={carrier.id} value={carrier.id}>
                                                    {carrier.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={trackingForm.errors.shipping_carrier_id} />
                                    </div>
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Service level</label>
                                        <select
                                            value={trackingForm.data.shipping_service_id}
                                            onChange={(event) => trackingForm.setData('shipping_service_id', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        >
                                            <option value="">Select service level</option>
                                            {selectedCarrierServices.map((service) => (
                                                <option key={service.id} value={service.id}>
                                                    {service.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={trackingForm.errors.shipping_service_id} />
                                    </div>
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Tracking number / AWB</label>
                                        <input
                                            value={trackingForm.data.tracking_number}
                                            onChange={(event) => trackingForm.setData('tracking_number', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                            placeholder="Sri Lanka Post AWB"
                                        />
                                        <InputError message={trackingForm.errors.tracking_number} />
                                    </div>
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">External tracking number</label>
                                        <input
                                            value={trackingForm.data.external_tracking_number}
                                            onChange={(event) => trackingForm.setData('external_tracking_number', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                            placeholder="Optional marketplace or carrier reference"
                                        />
                                        <InputError message={trackingForm.errors.external_tracking_number} />
                                    </div>
                                    <button
                                        type="submit"
                                        disabled={trackingForm.processing}
                                        className="inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong) disabled:opacity-70"
                                    >
                                        {trackingForm.processing ? 'Saving...' : 'Save tracking'}
                                    </button>
                                </div>
                            </form>
                        )}

                        {order.shipment && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    parcelForm.patch(
                                        adminOrderUpdateShipmentParcel({
                                            order: order.id,
                                            shipment: order.shipment!.id,
                                        }).url,
                                        { preserveScroll: true },
                                    );
                                }}
                                className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6"
                            >
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Parcel details</p>
                                <p className="mt-3 text-sm text-(--welcome-body-text)">Update the physical parcel information used on the shipping label.</p>
                                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                    {(
                                        [
                                            ['package_count', 'Packages'],
                                            ['parcel_item_count', 'Items'],
                                            ['parcel_weight', 'Weight'],
                                            ['weight_unit', 'Weight unit'],
                                            ['parcel_length', 'Length'],
                                            ['parcel_width', 'Width'],
                                            ['parcel_height', 'Height'],
                                            ['parcel_dimension_unit', 'Dimension unit'],
                                        ] as const
                                    ).map(([field, label]) => (
                                        <div key={field} className="space-y-2">
                                            <label className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">{label}</label>
                                            <input
                                                type={
                                                    field.includes('count') ||
                                                    field.includes('length') ||
                                                    field.includes('width') ||
                                                    field.includes('height') ||
                                                    field === 'parcel_weight'
                                                        ? 'number'
                                                        : 'text'
                                                }
                                                step={
                                                    field === 'parcel_weight' || field.includes('length') || field.includes('width') || field.includes('height')
                                                        ? '0.01'
                                                        : undefined
                                                }
                                                min={
                                                    field.includes('count') ||
                                                    field.includes('length') ||
                                                    field.includes('width') ||
                                                    field.includes('height') ||
                                                    field === 'parcel_weight'
                                                        ? '0'
                                                        : undefined
                                                }
                                                value={parcelForm.data[field]}
                                                onChange={(event) => parcelForm.setData(field, event.target.value)}
                                                className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                            />
                                            <InputError message={parcelForm.errors[field]} />
                                        </div>
                                    ))}
                                    <div className="space-y-2 sm:col-span-2">
                                        <label className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Styles</label>
                                        <textarea
                                            value={parcelForm.data.parcel_styles}
                                            onChange={(event) => parcelForm.setData('parcel_styles', event.target.value)}
                                            placeholder="Leave blank to derive from parcel items"
                                            className="min-h-20 w-full rounded-[18px] border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        />
                                        <InputError message={parcelForm.errors.parcel_styles} />
                                    </div>
                                    <div className="space-y-2 sm:col-span-2">
                                        <label className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Materials</label>
                                        <textarea
                                            value={parcelForm.data.parcel_materials}
                                            onChange={(event) => parcelForm.setData('parcel_materials', event.target.value)}
                                            placeholder="Leave blank to derive from parcel items"
                                            className="min-h-20 w-full rounded-[18px] border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        />
                                        <InputError message={parcelForm.errors.parcel_materials} />
                                    </div>
                                </div>
                                <button
                                    type="submit"
                                    disabled={parcelForm.processing}
                                    className="mt-4 inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong) disabled:opacity-70"
                                >
                                    {parcelForm.processing ? 'Saving...' : 'Save parcel details'}
                                </button>
                            </form>
                        )}

                        {order.shipment && (
                            <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Print label</p>
                                <p className="mt-3 text-sm text-(--welcome-body-text)">Open the server-rendered shipping label or download the matching PDF for phone printing.</p>
                                <div className="mt-4 grid gap-3">
                                    <a
                                        href={
                                            adminOrderShipmentLabel({
                                                order: order.id,
                                                shipment: order.shipment.id,
                                            }).url
                                        }
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong)"
                                    >
                                        Open printable label
                                    </a>
                                    <a
                                        href={
                                            adminOrderShipmentLabel.download({
                                                order: order.id,
                                                shipment: order.shipment.id,
                                            }).url
                                        }
                                        className="inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) bg-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-on-strong) uppercase transition hover:bg-(--welcome-strong-hover)"
                                    >
                                        Download PDF label
                                    </a>
                                </div>
                            </div>
                        )}

                        {order.returns.map((orderReturn) => (
                            <div key={orderReturn.id} className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Return {orderReturn.return_number ?? `#${orderReturn.id}`}</p>
                                <div className="mt-3 flex flex-wrap items-center gap-2">
                                    <OrderStatusBadge status={orderReturn.status} domain="return" />
                                    <span className="text-xs text-(--welcome-body-text)">{orderReturn.reason.replaceAll('_', ' ')}</span>
                                </div>
                                <p className="mt-3 text-sm text-(--welcome-body-text)">{orderReturn.customer_note ?? 'No customer note provided.'}</p>
                                <div className="mt-4 space-y-2 text-sm text-(--welcome-body-text)">
                                    {orderReturn.items.map((item) => <div key={item.id} className="flex justify-between gap-4"><span>{item.name}</span><span>Qty {item.quantity}</span></div>)}
                                </div>
                                {orderReturn.evidence.length > 0 && <p className="mt-4 text-xs text-(--welcome-body-text)">Evidence: {orderReturn.evidence.map((evidence) => evidence.original_name).join(', ')}</p>}
                                <div className="mt-4 flex flex-wrap gap-3">
                                    <a href={returnLabel({ order: order.id, orderReturn: orderReturn.id }).url} target="_blank" rel="noreferrer" className="rounded-full border border-(--welcome-border) px-4 py-2 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase">Open return label</a>
                                    <a href={downloadReturnLabel({ order: order.id, orderReturn: orderReturn.id }).url} className="rounded-full border border-(--welcome-strong) bg-(--welcome-strong) px-4 py-2 text-xs font-semibold tracking-[0.2em] text-(--welcome-on-strong) uppercase">Download return label</a>
                                </div>
                                {!['closed', 'cancelled', 'resolved'].includes(orderReturn.status) && (
                                    <form onSubmit={(event) => { event.preventDefault(); returnStatusForm.patch(updateReturnStatus({ order: order.id, orderReturn: orderReturn.id }).url, { preserveScroll: true }); }} className="mt-5 space-y-3 border-t border-(--welcome-border-soft) pt-5">
                                        <p className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Update return</p>
                                        <div className="grid gap-3 md:grid-cols-3">
                                            <select value={returnStatusForm.data.return_status} onChange={(event) => returnStatusForm.setData('return_status', event.target.value)} className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm"><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="in_transit">In transit</option><option value="received_by_admin">Received by admin</option><option value="inspected">Inspected</option><option value="vendor_review">Vendor review</option><option value="resolved">Resolved</option><option value="closed">Closed</option></select>
                                            <select value={returnStatusForm.data.resolution} onChange={(event) => returnStatusForm.setData('resolution', event.target.value)} className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm"><option value="refund">Refund</option><option value="replacement">Replacement</option><option value="alternative">Alternative product</option><option value="wait_stock">Wait for stock</option></select>
                                            <input value={returnStatusForm.data.note} onChange={(event) => returnStatusForm.setData('note', event.target.value)} placeholder="Admin note" className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm" />
                                        </div>
                                        <InputError message={returnStatusForm.errors.return_status} />
                                        <button type="submit" disabled={returnStatusForm.processing} className="rounded-full border border-(--welcome-strong) px-4 py-2 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase disabled:opacity-60">Save return status</button>
                                    </form>
                                )}
                                {(orderReturn.resolution === 'refund' || orderReturn.status === 'inspected' || orderReturn.status === 'resolved') && (
                                    <form onSubmit={(event) => { event.preventDefault(); refundForm.post(storeRefund({ order: order.id, orderReturn: orderReturn.id }).url, { preserveScroll: true }); }} className="mt-5 space-y-3 border-t border-(--welcome-border-soft) pt-5">
                                        <p className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Record refund</p>
                                        <div className="grid gap-3 md:grid-cols-3">
                                            <select value={refundForm.data.refund_method} onChange={(event) => refundForm.setData('refund_method', event.target.value)} className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm"><option value="stripe">Stripe</option><option value="paypal">PayPal</option><option value="bank_transfer">Bank transfer</option></select>
                                            <input type="number" step="0.01" min="0.01" value={refundForm.data.amount} onChange={(event) => refundForm.setData('amount', event.target.value)} className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm" />
                                            <input value={refundForm.data.refund_reference} onChange={(event) => refundForm.setData('refund_reference', event.target.value)} placeholder="Refund reference" className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm" />
                                        </div>
                                        <InputError message={refundForm.errors.amount} />
                                        <button type="submit" disabled={refundForm.processing} className="rounded-full border border-(--welcome-strong) px-4 py-2 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase disabled:opacity-60">Save refund record</button>
                                    </form>
                                )}
                                {orderReturn.refunds.length > 0 && <div className="mt-4 space-y-2 text-xs text-(--welcome-body-text)">{orderReturn.refunds.map((refund) => <p key={refund.id}>{refund.method} · {refund.status} · {formatMoney(refund.amount, refund.currency)} · {refund.refund_reference ?? 'No reference'}</p>)}</div>}
                                <form onSubmit={(event) => { event.preventDefault(); reimbursementForm.post(storeVendorReimbursement({ order: order.id, orderReturn: orderReturn.id }).url, { preserveScroll: true }); }} className="mt-5 space-y-3 border-t border-(--welcome-border-soft) pt-5">
                                    <p className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Vendor reimbursement</p>
                                    <p className="text-xs text-(--welcome-body-text)">Record the amount the vendor must repay after the returned product is received.</p>
                                    <div className="grid gap-3 md:grid-cols-3">
                                        <input type="number" step="0.01" min="0.01" value={reimbursementForm.data.amount} onChange={(event) => reimbursementForm.setData('amount', event.target.value)} placeholder="Amount" className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm" />
                                        <select value={reimbursementForm.data.status} onChange={(event) => reimbursementForm.setData('status', event.target.value)} className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm"><option value="pending">Pending</option><option value="paid">Paid</option><option value="failed">Failed</option></select>
                                        <input value={reimbursementForm.data.reference} onChange={(event) => reimbursementForm.setData('reference', event.target.value)} placeholder="Reference" className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm" />
                                    </div>
                                    <InputError message={reimbursementForm.errors.amount} />
                                    <button type="submit" disabled={reimbursementForm.processing} className="rounded-full border border-(--welcome-strong) px-4 py-2 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase disabled:opacity-60">Save reimbursement</button>
                                </form>
                                {orderReturn.vendor_reimbursement_status && <p className="mt-3 text-xs text-(--welcome-body-text)">Vendor reimbursement: {orderReturn.vendor_reimbursement_status} · {orderReturn.vendor_reimbursement_amount} {orderReturn.vendor_reimbursement_currency ?? order.currency} · {orderReturn.vendor_reimbursement_reference ?? 'No reference'}</p>}
                                {orderReturn.resolution === 'replacement' && !orderReturn.replacement_order_id && <form onSubmit={(event) => { event.preventDefault(); replacementForm.post(createReplacement({ order: order.id, orderReturn: orderReturn.id }).url, { preserveScroll: true }); }} className="mt-5 space-y-3 border-t border-(--welcome-border-soft) pt-5">
                                    <p className="text-xs tracking-[0.2em] text-(--welcome-muted-text) uppercase">Create replacement</p>
                                    <div className="grid gap-3 md:grid-cols-2">
                                        <select value={replacementForm.data.replacement_product_id} onChange={(event) => replacementForm.setData('replacement_product_id', event.target.value)} className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm"><option value="">Select replacement product</option>{order.replacement_products.map((product) => <option key={product.id} value={product.id}>{product.name}</option>)}</select>
                                        <input type="number" min="1" value={replacementForm.data.replacement_quantity} onChange={(event) => replacementForm.setData('replacement_quantity', event.target.value)} placeholder="Returned quantity" className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2 text-sm" />
                                    </div>
                                    <InputError message={replacementForm.errors.replacement_product_id ?? replacementForm.errors.replacement_quantity} />
                                    <button type="submit" disabled={replacementForm.processing} className="rounded-full border border-(--welcome-strong) px-4 py-2 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase disabled:opacity-60">Create free replacement order</button>
                                </form>}
                            </div>
                        ))}

                        {order.can_manage_offline && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    form.patch(adminOrderUpdateOffline(order.id).url, {
                                        preserveScroll: true,
                                    });
                                }}
                                className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6"
                            >
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Offline review</p>
                                <div className="mt-4 space-y-4">
                                    <div className="space-y-2">
                                        <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Payment status</label>
                                        <select
                                            value={form.data.payment_status}
                                            onChange={(event) => form.setData('payment_status', event.target.value)}
                                            className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3 text-sm"
                                        >
                                            {order.payment_status_options.map((status) => (
                                                <option key={status} value={status}>
                                                    {statusLabel(status, 'payment')}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.payment_status} />
                                    </div>
                                    {shouldShowCodSettlement && (
                                        <div className="space-y-4 rounded-[20px] border border-(--welcome-border) bg-(--welcome-surface-1) p-4">
                                            <div className="space-y-2">
                                                <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">COD remitted amount</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    value={form.data.cod_remitted_amount}
                                                    onChange={(event) => form.setData('cod_remitted_amount', event.target.value)}
                                                    className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-3) px-4 py-3 text-sm"
                                                />
                                                <InputError message={form.errors.cod_remitted_amount} />
                                            </div>
                                            <div className="space-y-2">
                                                <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Remittance reference</label>
                                                <input
                                                    type="text"
                                                    value={form.data.cod_remittance_reference}
                                                    onChange={(event) => form.setData('cod_remittance_reference', event.target.value)}
                                                    className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-3) px-4 py-3 text-sm"
                                                />
                                                <InputError message={form.errors.cod_remittance_reference} />
                                            </div>
                                            <div className="space-y-2">
                                                <label className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Settlement note</label>
                                                <textarea
                                                    value={form.data.cod_settlement_note}
                                                    onChange={(event) => form.setData('cod_settlement_note', event.target.value)}
                                                    className="min-h-24 w-full rounded-[18px] border border-(--welcome-border) bg-(--welcome-surface-3) px-4 py-3 text-sm"
                                                />
                                                <InputError message={form.errors.cod_settlement_note} />
                                            </div>
                                        </div>
                                    )}
                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="inline-flex w-full items-center justify-center rounded-full border border-(--welcome-strong) px-4 py-3 text-xs font-semibold tracking-[0.3em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong) disabled:opacity-70"
                                    >
                                        {form.processing ? 'Saving...' : 'Save payment review'}
                                    </button>
                                </div>
                            </form>
                        )}

                        {order.can_delete && (
                            <div className="rounded-[28px] border border-rose-200 bg-rose-50 p-6">
                                <p className="text-xs tracking-[0.3em] text-rose-700 uppercase">Soft delete</p>
                                <p className="mt-3 text-sm text-rose-900">
                                    This removes the order from standard admin, vendor, and customer views without permanently erasing the row.
                                </p>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (!window.confirm('Soft delete this order?')) {
                                            return;
                                        }

                                        deleteForm.delete(adminOrderDestroy(order.id).url, {
                                            preserveScroll: true,
                                        });
                                    }}
                                    disabled={deleteForm.processing}
                                    className="mt-4 inline-flex w-full items-center justify-center rounded-full border border-rose-700 px-4 py-3 text-xs font-semibold tracking-[0.3em] text-rose-700 uppercase transition hover:bg-rose-700 hover:text-rose-50 disabled:opacity-70"
                                >
                                    {deleteForm.processing ? 'Deleting...' : 'Soft delete order'}
                                </button>
                            </div>
                        )}

                        {order.can_manage_offline && (
                            <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">{paymentProofHeading(order.payment_method)}</p>
                                {order.payment_proof ? (
                                    <div className="mt-4 space-y-3">
                                        <a href={order.payment_proof.url} target="_blank" rel="noreferrer" className="inline-flex text-sm text-(--welcome-strong) underline">
                                            {order.payment_proof.original_name}
                                        </a>
                                        <p className="text-xs text-(--welcome-body-text)">Uploaded {formatLocalDateTime(order.payment_proof.uploaded_at, 'recently')}</p>
                                        {proofIsImage && (
                                            <img
                                                src={order.payment_proof.url}
                                                alt={order.payment_proof.original_name}
                                                className="rounded-[18px] border border-(--welcome-border) object-cover"
                                            />
                                        )}
                                    </div>
                                ) : (
                                    <p className="mt-4 text-sm text-(--welcome-body-text)">{paymentProofEmptyState(order.payment_method)}</p>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
