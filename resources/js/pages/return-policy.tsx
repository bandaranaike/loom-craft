import SeoHead from '@/components/seo-head';
import PublicSiteLayout from '@/layouts/public-site-layout';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export default function ReturnPolicy() {
    const { site } = usePage<SharedData>().props;
    const isFoodSite = site.key === 'naturesnature';

    return (
        <>
            <SeoHead title={`${site.displayName} Return Policy`} description={`Read the ${site.displayName} return policy.`} />
            <PublicSiteLayout>
                <main className="relative z-10 mx-auto w-full max-w-4xl space-y-8 px-6 pt-6 pb-16">
                    <header className="space-y-3">
                        <p className="text-xs tracking-[0.3em] text-(--welcome-muted-text) uppercase">Customer care</p>
                        <h1 className="font-['Playfair_Display',serif] text-4xl leading-tight md:text-5xl">Return policy</h1>
                        <p className="text-sm leading-7 text-(--welcome-body-text)">
                            This policy applies to purchases made through {site.displayName} in Sri Lanka. We are sorry when an order does not arrive as expected, and our team will help resolve eligible issues fairly.
                        </p>
                    </header>

                    <section className="space-y-4 rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6 text-sm leading-7 text-(--welcome-body-text)">
                        <h2 className="font-['Playfair_Display',serif] text-2xl text-(--welcome-strong)">When you can request a return</h2>
                        <p>Return requests must be submitted within seven days after delivery. All items in the order must be delivered first. We accept eligible defective, damaged, wrong, missing, expired, spoiled, unsafe, leaking, or incorrect-quantity product issues. Change-of-mind returns are not accepted.</p>
                        {isFoodSite ? (
                            <p>For food products, our team may request a physical return or accept photo/video evidence instead. Do not return or consume food that appears spoiled or unsafe; follow the instructions provided by our support team.</p>
                        ) : (
                            <p>Woven products must be returned in the condition in which they were delivered. Personalized or custom woven products, used, washed, damaged, altered, sale, clearance, and hygiene-sensitive products are generally non-returnable unless the issue is a confirmed defect or we sent the wrong item.</p>
                        )}
                    </section>

                    <section className="space-y-4 rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6 text-sm leading-7 text-(--welcome-body-text)">
                        <h2 className="font-['Playfair_Display',serif] text-2xl text-(--welcome-strong)">How the process works</h2>
                        <ol className="list-decimal space-y-2 pl-5">
                            <li>Open the return link from your delivered order, or request a secure link using your order number and email address.</li>
                            <li>Select the affected item and quantity, explain the issue, choose a refund or replacement, and provide evidence.</li>
                            <li>Wait for admin approval. Do not ship a product before approval.</li>
                            <li>After approval, we send a return label and address as a PDF. LoomCraft/NaturesNature pays the return shipping cost.</li>
                            <li>We inspect the return and contact you if the requested replacement is unavailable. Admin may agree a different replacement, refund, or delayed replacement with you.</li>
                        </ol>
                    </section>

                    <section className="space-y-4 rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6 text-sm leading-7 text-(--welcome-body-text)">
                        <h2 className="font-['Playfair_Display',serif] text-2xl text-(--welcome-strong)">Refunds and replacements</h2>
                        <p>Refunds cover the amount actually paid for the returned item after discounts. For partial returns, the original shipping fee is refunded proportionally. Admin records the refund method, reference, amount, and completion date. Eligible refunds are targeted within three working days after inspection; cancellation refunds are targeted within two working days.</p>
                        <p>Stripe and PayPal refunds are attempted through the original provider first. Bank transfer is used for bank-transfer and cash-on-delivery orders, and may be used as a fallback where the original provider cannot process the refund.</p>
                    </section>

                    <section className="space-y-4 rounded-[28px] border border-(--welcome-border-soft) bg-(--welcome-surface-3) p-6 text-sm leading-7 text-(--welcome-body-text)">
                        <h2 className="font-['Playfair_Display',serif] text-2xl text-(--welcome-strong)">Guest access and evidence</h2>
                        <p>Guest return links are unique, single-use links sent to the email address on the order and expire after 24 hours. We may request clear photos or video evidence. Evidence limits and accepted file formats are shown on the return form.</p>
                    </section>
                </main>
            </PublicSiteLayout>
        </>
    );
}
