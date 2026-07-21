import { Link, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import SeoHead from '@/components/seo-head';
import PublicSiteLayout from '@/layouts/public-site-layout';
import { returnPolicy } from '@/routes';
import type { SharedData } from '@/types';

type ReturnItem = {
    id: number;
    name: string;
    quantity: number;
    unit_price: string;
};

type ReturnPageProps = {
    mode: 'lookup' | 'form';
    action_url: string;
    policy_url?: string;
    customer_email?: string | null;
    site_key?: string;
    order?: {
        public_id: string | null;
        order_number: string | null;
        items: ReturnItem[];
    };
};

type ReturnFormData = {
    order_number: string;
    email: string;
    items: { order_item_id: number; quantity: number }[];
    reason: string;
    resolution: 'refund' | 'replacement';
    return_handling: 'physical' | 'evidence_only';
    customer_note: string;
    customer_phone: string;
    preferred_contact: 'email' | 'phone';
    return_policy_agreement: boolean;
    evidence: File[];
};

const reasons = [
    ['defective', 'Defective product'],
    ['wrong_item', 'Wrong product'],
    ['damaged', 'Damaged product'],
    ['missing', 'Missing product or quantity'],
    ['expired', 'Expired product'],
    ['spoiled', 'Spoiled or unsafe food'],
    ['unsafe', 'Unsafe food concern'],
    ['other', 'Other eligible issue'],
];

export default function ReturnRequestPage() {
    const { site, status } = usePage<SharedData & ReturnPageProps>().props;
    const props = usePage<ReturnPageProps>().props;
    const [selectedItems, setSelectedItems] = useState<Record<number, number>>({});
    const form = useForm<ReturnFormData>({
        order_number: '',
        email: '',
        items: [],
        reason: '',
        resolution: 'refund',
        return_handling: 'physical',
        customer_note: '',
        customer_phone: '',
        preferred_contact: 'email',
        return_policy_agreement: false,
        evidence: [],
    });

    const isFoodSite = (props.site_key ?? site.key) === 'naturesnature';
    const statusMessage = typeof status === 'string' ? status : null;

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (props.mode === 'lookup') {
            form.post(props.action_url, { preserveScroll: true });

            return;
        }

        form.transform((data) => ({
            ...data,
            items: Object.entries(selectedItems)
                .filter(([, quantity]) => quantity > 0)
                .map(([id, quantity]) => ({ order_item_id: Number(id), quantity })),
        }));
        form.post(props.action_url, { forceFormData: true, preserveScroll: true });
    };

    return (
        <>
            <SeoHead title={`Return request — ${site.displayName}`} noIndex />
            <PublicSiteLayout>
                <main className="relative z-10 mx-auto w-full max-w-4xl space-y-8 px-6 pt-6 pb-16">
                    <header className="space-y-3">
                        <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Customer care</p>
                        <h1 className="font-['Playfair_Display',serif] text-4xl leading-tight md:text-5xl">Return request</h1>
                        <p className="text-sm leading-7 text-(--welcome-body-text)">
                            {props.mode === 'lookup'
                                ? 'Enter the order number and email address used at checkout. We will email a secure return-request link if they match.'
                                : `Tell us what went wrong with your ${isFoodSite ? 'food product' : 'woven product'}. We are sorry you had this experience.`}
                        </p>
                    </header>

                    {statusMessage && <div className="rounded-2xl border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-4 text-sm text-(--welcome-body-text)">{statusMessage}</div>}

                    <form onSubmit={submit} className="space-y-6">
                        {props.mode === 'lookup' ? (
                            <section className="space-y-4 rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                <label className="block space-y-2 text-sm text-(--welcome-strong)">
                                    <span>Order number</span>
                                    <input name="order_number" value={form.data.order_number} onChange={(event) => form.setData('order_number', event.target.value)} className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3" />
                                    <InputError message={form.errors.order_number} />
                                </label>
                                <label className="block space-y-2 text-sm text-(--welcome-strong)">
                                    <span>Email address</span>
                                    <input type="email" name="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3" />
                                    <InputError message={form.errors.email} />
                                </label>
                                <button type="submit" disabled={form.processing} className="rounded-full border border-(--welcome-strong) px-5 py-3 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase disabled:opacity-60">{form.processing ? 'Sending…' : 'Email my return link'}</button>
                            </section>
                        ) : (
                            <>
                                <section className="space-y-4 rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                    <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Order {props.order?.order_number}</p>
                                    <div className="space-y-3">
                                        {props.order?.items.map((item) => (
                                            <label key={item.id} className="flex items-center justify-between gap-4 rounded-2xl border border-(--welcome-border-soft) bg-(--welcome-surface-1) p-4 text-sm">
                                                <span className="flex items-center gap-3 text-(--welcome-strong)">
                                                    <input type="checkbox" checked={(selectedItems[item.id] ?? 0) > 0} onChange={(event) => setSelectedItems((current) => ({ ...current, [item.id]: event.target.checked ? 1 : 0 }))} className="h-4 w-4 rounded" />
                                                    {item.name}
                                                </span>
                                                <select value={selectedItems[item.id] ?? 0} onChange={(event) => setSelectedItems((current) => ({ ...current, [item.id]: Number(event.target.value) }))} className="rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-3 py-2">
                                                    <option value={0}>None</option>
                                                    {Array.from({ length: item.quantity }, (_, index) => index + 1).map((quantity) => <option key={quantity} value={quantity}>{quantity}</option>)}
                                                </select>
                                            </label>
                                        ))}
                                    </div>
                                    <InputError message={form.errors.items} />
                                </section>

                                <section className="grid gap-4 rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6 md:grid-cols-2">
                                    <label className="space-y-2 text-sm text-(--welcome-strong)"><span>Reason</span><select value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3"><option value="">Select a reason</option>{reasons.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select><InputError message={form.errors.reason} /></label>
                                    <label className="space-y-2 text-sm text-(--welcome-strong)"><span>Preferred resolution</span><select value={form.data.resolution} onChange={(event) => form.setData('resolution', event.target.value as ReturnFormData['resolution'])} className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3"><option value="refund">Refund</option><option value="replacement">Replacement</option></select><InputError message={form.errors.resolution} /></label>
                                    {isFoodSite && <label className="space-y-2 text-sm text-(--welcome-strong)"><span>Return handling</span><select value={form.data.return_handling} onChange={(event) => form.setData('return_handling', event.target.value as ReturnFormData['return_handling'])} className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3"><option value="physical">Physical return if requested</option><option value="evidence_only">Evidence only (spoiled or unsafe food)</option></select><InputError message={form.errors.return_handling} /></label>}
                                    <label className="space-y-2 text-sm text-(--welcome-strong) md:col-span-2"><span>What happened?</span><textarea value={form.data.customer_note} onChange={(event) => form.setData('customer_note', event.target.value)} rows={5} className="w-full rounded-3xl border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3" /><InputError message={form.errors.customer_note} /></label>
                                    <label className="space-y-2 text-sm text-(--welcome-strong)"><span>Phone number</span><input value={form.data.customer_phone} onChange={(event) => form.setData('customer_phone', event.target.value)} className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3" /><InputError message={form.errors.customer_phone} /></label>
                                    <label className="space-y-2 text-sm text-(--welcome-strong)"><span>Preferred contact</span><select value={form.data.preferred_contact} onChange={(event) => form.setData('preferred_contact', event.target.value as ReturnFormData['preferred_contact'])} className="w-full rounded-full border border-(--welcome-border) bg-(--welcome-surface-1) px-4 py-3"><option value="email">Email</option><option value="phone">Phone</option></select></label>
                                    <label className="space-y-2 text-sm text-(--welcome-strong) md:col-span-2"><span>Photos or video evidence</span><input type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" onChange={(event) => form.setData('evidence', Array.from(event.target.files ?? []))} className="block w-full text-sm" /><span className="block text-xs text-(--welcome-muted-text)">{isFoodSite ? 'For unsafe or spoiled food, photos or video may be enough; follow admin instructions.' : 'Add clear photos showing the issue. Up to five files, 10 MB each.'}</span><InputError message={form.errors.evidence} /></label>
                                </section>

                                <section className="rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6">
                                    <label className="flex items-start gap-3 text-sm leading-6 text-(--welcome-strong)"><input type="checkbox" checked={form.data.return_policy_agreement} onChange={(event) => form.setData('return_policy_agreement', event.target.checked)} className="mt-1 h-4 w-4 rounded" /><span>I confirm the information is accurate and agree to the <Link href={props.policy_url ?? returnPolicy()} className="underline">return policy</Link>.</span></label>
                                    <InputError message={form.errors.return_policy_agreement} />
                                    <button type="submit" disabled={form.processing} className="mt-5 rounded-full border border-(--welcome-strong) px-5 py-3 text-xs font-semibold tracking-[0.2em] text-(--welcome-strong) uppercase disabled:opacity-60">{form.processing ? 'Submitting…' : 'Submit return request'}</button>
                                </section>
                            </>
                        )}
                    </form>
                </main>
            </PublicSiteLayout>
        </>
    );
}
