import { Link, useForm, usePage } from '@inertiajs/react';
import { store as storeBankTransferSlip } from '@/actions/App/Http/Controllers/OrderBankTransferSlipController';
import { cancel as cancelOrder } from '@/actions/App/Http/Controllers/OrderController';
import OrderAddressCard from '@/components/order-address-card';
import OrderBankTransferSlipPanel from '@/components/order-bank-transfer-slip-panel';
import OrderProgress from '@/components/order-progress';
import OrderSummaryCard from '@/components/order-summary-card';
import { statusLabel } from '@/components/order-status-badge';
import SeoHead from '@/components/seo-head';
import { usePublicOrderReference } from '@/hooks/use-public-order-reference';
import PublicSiteLayout from '@/layouts/public-site-layout';
import { formatMoney } from '@/lib/currency';
import { formatLocalDateTime } from '@/lib/dates';
import { index as ordersIndex } from '@/routes/orders';
import { show as vendorShow } from '@/routes/vendors';
import type { SharedData } from '@/types';

type OrderItem = {
    id: number;
    product_name: string;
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

type OrderSummary = {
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
    payment_amount: string | null;
    payment_currency: string | null;
    payment_original_amount: string | null;
    payment_original_currency: string | null;
    payment_proof: {
        url: string;
        original_name: string;
        mime_type: string;
        uploaded_at: string | null;
    } | null;
    progress: {
        is_cancelled: boolean;
        summary: {
            title: string;
            description: string;
        } | null;
        steps: {
            key: string;
            label: string;
            state: 'complete' | 'current' | 'upcoming';
        }[];
    } | null;
    can_upload_payment_proof: boolean;
    can_cancel: boolean;
    cancellation_message: string | null;
    can_request_return: boolean;
    return_url: string | null;
    return_request: {
        return_number: string | null;
        status: string;
        can_cancel: boolean;
        cancel_url: string;
    } | null;
    items: OrderItem[];
    addresses: OrderAddress[];
};

type OrderShowProps = {
    order: OrderSummary;
};

export default function OrderShow() {
    const { order, auth } = usePage<OrderShowProps & SharedData>().props;
    const slipForm = useForm<{ slip: File | null }>({
        slip: null,
    });
    const cancellationForm = useForm({});

    const shipping = order.addresses.find((address) => address.type === 'shipping');
    const billing = order.addresses.find((address) => address.type === 'billing');
    const proofIsImage = order.payment_proof?.mime_type.startsWith('image/') ?? false;
    const { copied, copyPublicOrderReference, publicOrderReference, truncatedPublicOrderReference } = usePublicOrderReference({
        id: order.id,
        publicId: order.public_id,
        orderNumber: order.order_number,
    });
    const paymentRecordedInDifferentCurrency =
        order.payment_currency !== null && order.payment_amount !== null && (order.payment_currency !== order.currency || order.payment_amount !== order.total);

    return (
        <>
            <SeoHead title={`${order.order_number ?? `Order ${order.id}`} — LoomCraft`} noIndex />
            <PublicSiteLayout canRegister={!auth.user}>
                <section className="relative z-10 mx-auto grid w-full max-w-6xl gap-8 px-4 pt-4 pb-16 sm:px-6 lg:grid-cols-[1.1fr_0.9fr]">
                    <div className="min-w-0 space-y-6">
                        <div className="rounded-[28px] border border-(--welcome-border) bg-(--welcome-surface-1) p-7 shadow-[0_20px_50px_-36px_var(--welcome-shadow-strong)]">
                            <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                                <div className="min-w-0 space-y-2">
                                    <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Order number</p>
                                    <h1 className="font-['Playfair_Display',serif] text-xl text-(--welcome-strong) md:text-2xl">
                                        <button
                                            type="button"
                                            onClick={() => void copyPublicOrderReference()}
                                            className="max-w-full cursor-pointer truncate text-left underline decoration-(--welcome-border) underline-offset-4"
                                            title={`Copy ${publicOrderReference}`}
                                        >
                                            {truncatedPublicOrderReference}
                                        </button>
                                    </h1>
                                    <p className="text-sm text-(--welcome-body-text)">
                                        {formatLocalDateTime(order.placed_at, 'Pending placement')} • {order.payment_method} • payment{' '}
                                        {statusLabel(order.payment_status, 'payment')}
                                    </p>
                                    <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">{copied ? 'Reference copied' : 'Tap the reference to copy'}</p>
                                </div>
                                <div className="min-w-0 space-y-3 text-left md:text-right">
                                    <p className="font-['Playfair_Display',serif] text-3xl text-(--welcome-strong)">{formatMoney(order.total, order.currency)}</p>
                                    {auth.user && (
                                        <Link href={ordersIndex()} className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase underline">
                                            Back to orders
                                        </Link>
                                    )}
                                </div>
                            </div>
                        </div>

                        <OrderProgress progress={order.progress} />

                        {(order.can_cancel || order.cancellation_message) && (
                            <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                <div className="space-y-2">
                                    <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Order cancellation</p>
                                    <p className="text-sm leading-6 text-(--welcome-body-text)">
                                        {order.cancellation_message ?? 'You can cancel this order before it is dispatched.'}
                                    </p>
                                </div>
                                {order.can_cancel && (
                                    <button
                                        type="button"
                                        disabled={cancellationForm.processing}
                                        onClick={() => {
                                            if (! window.confirm('Cancel this order? Any eligible refund will be processed within two working days.')) {
                                                return;
                                            }

                                            cancellationForm.post(cancelOrder(order.public_id ?? `${order.id}`).url, {
                                                preserveScroll: true,
                                            });
                                        }}
                                        className="mt-4 inline-flex rounded-full border border-red-700 px-4 py-2 text-xs font-semibold tracking-[0.2em] text-red-700 uppercase transition hover:bg-red-700 hover:text-white disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        {cancellationForm.processing ? 'Cancelling…' : 'Cancel order'}
                                    </button>
                                )}
                            </div>
                        )}

                        {order.can_request_return && order.return_url && (
                            <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Need help with an item?</p>
                                <p className="mt-2 text-sm leading-6 text-(--welcome-body-text)">We are sorry if something arrived damaged or incorrect. Submit a return request within seven days of delivery.</p>
                                <Link href={order.return_url} className="mt-4 inline-flex rounded-full border border-(--welcome-strong) px-4 py-2 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase transition hover:bg-(--welcome-strong) hover:text-(--welcome-on-strong)">
                                    Request a return
                                </Link>
                            </div>
                        )}

                        {order.return_request && (
                            <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Return request {order.return_request.return_number}</p>
                                <p className="mt-2 text-sm text-(--welcome-body-text)">Current status: {order.return_request.status.replaceAll('_', ' ')}</p>
                                {order.return_request.can_cancel && (
                                    <button type="button" onClick={() => cancellationForm.post(order.return_request?.cancel_url ?? '', { preserveScroll: true })} disabled={cancellationForm.processing} className="mt-4 rounded-full border border-red-700 px-4 py-2 text-xs font-semibold tracking-[0.2em] text-red-700 uppercase disabled:opacity-60">
                                        Cancel return request
                                    </button>
                                )}
                            </div>
                        )}

                        <div className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                            <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Items</p>
                            <div className="mt-4 space-y-3">
                                {order.items.map((item) => (
                                    <div key={item.id} className="rounded-[22px] border border-(--welcome-border) bg-(--welcome-surface-1) p-4 text-sm">
                                        <div className="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                                            <div className="min-w-0">
                                                <p className="font-semibold text-(--welcome-strong)">{item.product_name}</p>
                                                <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">
                                                    {item.vendor_slug ? <Link href={vendorShow(item.vendor_slug)}>{item.vendor_name}</Link> : item.vendor_name}
                                                </p>
                                            </div>
                                            <div className="text-sm text-(--welcome-body-text)">
                                                {item.quantity} × {formatMoney(item.unit_price, order.currency)}
                                            </div>
                                            <div className="text-base font-semibold text-(--welcome-strong)">{formatMoney(item.line_total, order.currency)}</div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            {shipping && <OrderAddressCard address={shipping} />}
                            {billing && <OrderAddressCard address={billing} />}
                        </div>

                        {order.payment_method === 'bank_transfer' && (
                            <OrderBankTransferSlipPanel
                                canUploadPaymentProof={order.can_upload_payment_proof}
                                orderId={order.id}
                                orderNumber={order.order_number}
                                orderPublicId={order.public_id}
                                paymentProof={order.payment_proof}
                                proofIsImage={proofIsImage}
                                processing={slipForm.processing}
                                slipError={slipForm.errors.slip}
                                onFileChange={(file) => slipForm.setData('slip', file)}
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    slipForm.post(storeBankTransferSlip(order.public_id ?? `${order.id}`).url, {
                                        forceFormData: true,
                                        preserveScroll: true,
                                    });
                                }}
                            />
                        )}
                    </div>

                    <OrderSummaryCard
                        copiedReference={publicOrderReference}
                        onCopyReference={() => void copyPublicOrderReference()}
                        orderCurrency={order.currency}
                        orderStatus={order.status}
                        orderSubtotal={order.subtotal}
                        orderTotal={order.total}
                        paymentAmount={order.payment_amount}
                        paymentCurrency={order.payment_currency}
                        paymentMethod={order.payment_method}
                        paymentOriginalAmount={order.payment_original_amount}
                        paymentOriginalCurrency={order.payment_original_currency}
                        paymentRecordedInDifferentCurrency={paymentRecordedInDifferentCurrency}
                        paymentStatus={order.payment_status}
                        shippingResponsibility={order.shipping_responsibility}
                        truncatedReference={truncatedPublicOrderReference}
                        className="min-w-0 rounded-4xl border border-(--welcome-border) bg-(--welcome-surface-1) p-6 text-sm shadow-[0_30px_80px_-45px_var(--welcome-shadow)]"
                        showOrderStatus
                        valueClassName="text-(--welcome-strong)"
                        referenceButtonClassName="max-w-48 cursor-pointer truncate text-right text-(--welcome-strong) underline decoration-(--welcome-border) underline-offset-4"
                    />
                </section>
            </PublicSiteLayout>
        </>
    );
}
