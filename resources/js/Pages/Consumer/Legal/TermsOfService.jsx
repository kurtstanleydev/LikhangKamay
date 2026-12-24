import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { FileText, CheckCircle2, UserCheck, Lock, Store, CreditCard, Truck, RefreshCw, AlertOctagon, Scale, Edit3, ShieldAlert, ArrowLeft, Layers } from 'lucide-react';
export default function TermsOfService({ policy = null }) {
    const defaultSections = [
        {
            title: "Acceptance of Terms",
            icon: CheckCircle2,
            content: "By creating an account, browsing products, or making purchases on LikhangKamay, you acknowledge that you have read, understood, and agree to be bound by these Terms of Service and our Privacy Policy. If you do not agree to these terms, please discontinue use of our services immediately."
        },
        {
            title: "Eligibility",
            icon: UserCheck,
            content: "You must be at least 18 years of age to create an account and use our services. By using LikhangKamay, you represent and warrant that you meet this age requirement and have the legal capacity to enter into binding agreements."
        },
        {
            title: "User Accounts",
            icon: Lock,
            content: "You are responsible for maintaining the confidentiality of your account credentials and for all activities that occur under your account. You agree to provide accurate, current, and complete information during registration. LikhangKamay reserves the right to suspend or terminate accounts that contain false or misleading information."
        },
        {
            title: "Platform Services",
            icon: Store,
            content: "LikhangKamay is an online marketplace that connects buyers with local Filipino artisans specializing in handcrafted pottery, ceramics, and clay products, alongside a dedicated B2B Supply Hub connecting craft studios with raw material and equipment suppliers. We facilitate transactions but are not a party to the sale agreement between buyers and sellers. The Platform provides product and supply listings, secure payment processing, messaging services, integrated logistics, and order tracking."
        },
        {
            title: "B2B Sourcing & Commercial Transactions",
            icon: Layers,
            content: "Transactions conducted within the B2B Supply Hub are intended for artisan workshop production, studio operations, and wholesale procurement. Supply buyers must verify wholesale order quantities, delivery specifications, and material suitability upon delivery. Return or replacement requests for wholesale supplies must be submitted within 24 hours of delivery with photographic evidence of defects or contamination."
        },
        {
            title: "Purchases and Payments",
            icon: CreditCard,
            content: "All prices are displayed in Philippine Peso (₱) and are inclusive of applicable taxes unless otherwise stated. We accept secure payment methods including Cash on Delivery (COD) and digital payments (GCash, Maya, cards via PayMongo). A transparent service fee applies to checkout orders to cover payment gateway processing and platform support. Once an order is confirmed, it constitutes a binding agreement between buyer and artisan."
        },
        {
            title: "Shipping and Delivery",
            icon: Truck,
            content: "Shipping costs and delivery times vary depending on the seller's location and the chosen fulfillment method. Orders may be dispatched via integrated third-party on-demand couriers (such as Lalamove) or authorized artisan in-house delivery personnel with electronic proof of delivery. Sellers are responsible for packaging fragile ceramic and pottery items securely. LikhangKamay provides tracking updates but is not liable for carrier delays or force majeure events. Delivered orders initiate a 24-hour inspection window prior to automatic completion."
        },
        {
            title: "Returns and Refunds",
            icon: RefreshCw,
            content: "Returns are accepted for items that arrive damaged, defective, or significantly different from their description. Buyers must report issues within 1 day (24 hours) of delivery with photo or video evidence. Refunds and dispute resolutions are processed through our internal dispute resolution center. Custom or personalized items may not be eligible for returns unless defective."
        },
        {
            title: "Subscriptions and Billing",
            icon: CreditCard,
            content: "Sellers may subscribe to Basic, Premium, or Elite membership plans. All subscription fees are billed in advance on a monthly or annual basis, processed securely via PayMongo, and are strictly non-refundable once processed. Tier entitlements include active product limits (8 for Basic, 25 for Premium, 75 for Elite), automated thank-you messages on order completion (Premium & Elite), and the Discounts & Campaign Engine (Elite) alongside Sponsorship credits. Upgrades are applied immediately upon payment. Cancellations prevent future auto-renewals while paid plan benefits remain 100% active until billing cycle completion; past payments will not be refunded. Downgrades take effect upon period completion and enforce standard listing caps and suspend staff access."
        },
        {
            title: "User Conduct & Account Standing",
            icon: AlertOctagon,
            content: "Users agree not to post fraudulent information, harass others, manipulate reviews, or conduct off-platform fee circumvention. LikhangKamay enforces a 3-stage review model: (1) Stage 1: Advisory Notice with educational guidance, (2) Stage 2: Temporary Hold (3–30 days) pausing checkout, review submissions, or storefront discovery, and (3) Stage 3: Account Closure. Zero-tolerance offenses (payment fraud, severe harassment, counterfeit goods) bypass progressive stages and result in immediate account closure."
        },
        {
            title: "Intellectual Property",
            icon: FileText,
            content: "All content on LikhangKamay, including logos, text, graphics, images, and software, is the property of LikhangKamay or its content suppliers and is protected by Philippine and international intellectual property laws. Users retain ownership of content they submit but grant LikhangKamay a non-exclusive, royalty-free license to use and display such content on the Platform."
        },
        {
            title: "Limitation of Liability",
            icon: ShieldAlert,
            content: "LikhangKamay shall not be liable for any indirect, incidental, special, consequential, or punitive damages arising from your use of the Platform. We do not guarantee the quality, safety, or legality of products sold by third-party sellers. Our total liability shall not exceed the amount paid by you for the specific transaction in question."
        },
        {
            title: "Dispute Resolution",
            icon: Scale,
            content: "Any disputes arising from these Terms or your use of the Platform shall first be attempted to be resolved through our internal dispute resolution process. If unresolved, disputes shall be subject to the exclusive jurisdiction of the courts of the Philippines."
        },
        {
            title: "Modifications to Terms",
            icon: Edit3,
            content: "LikhangKamay reserves the right to modify these Terms at any time. We will notify users of material changes via email or through the Platform. Your continued use of the Platform after such modifications constitutes acceptance of the updated Terms."
        }
    ];
    const iconPool = [CheckCircle2, UserCheck, Lock, Store, Layers, CreditCard, Truck, RefreshCw, CreditCard, AlertOctagon, FileText, ShieldAlert, Scale, Edit3];
    const sections = Array.isArray(policy?.sections) && policy.sections.length > 0 ? policy.sections.map((sec, idx) => ({ title: sec.title, content: sec.content, icon: defaultSections[idx]?.icon || iconPool[idx % iconPool.length] })) : defaultSections;
    const versionLabel = policy?.version ? `Version ${policy.version}` : 'Version 1.0';
    const updatedLabel = policy?.published_at_formatted || 'September 2026';
    const introText = policy?.intro || 'Welcome to LikhangKamay. These Terms of Service govern your access and use of our platform. Please read them carefully before creating an account or making any transactions.';
    const scrollToSection = (idx) => {
        const element = document.getElementById(`section-${idx}`);
        if (element) {
            element.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };
    const params = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null;
    const fromSource = params ? params.get('from') : null;
    const isFromRegister = fromSource === 'register';
    return (
        <div className="min-h-screen bg-stone-50/50 font-sans text-stone-800 py-12 px-4 sm:px-6 lg:px-8">
            <Head title="Terms of Service" />
            <div className="max-w-6xl mx-auto"><div className="mb-8 print:hidden"> <Link href={isFromRegister ? route('register') : '/'} className="inline-flex items-center gap-2 text-stone-500 hover:text-stone-900 transition-colors text-sm font-bold"><ArrowLeft size={16} /> {isFromRegister ? 'Back to Register' : 'Back to Home'}</Link></div>
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    <aside className="lg:col-span-4 lg:sticky lg:top-8 space-y-6 print:hidden">
                        <div className="border-b border-stone-200/80 pb-5"><span className="text-[10px] font-bold tracking-widest text-clay-600 uppercase">Legal Agreement • {versionLabel}</span> <h1 className="font-serif text-3xl font-bold text-stone-900 mt-1">{policy?.title || 'Terms of Service'}</h1> <p className="text-xs text-stone-500 mt-1.5 font-medium">Last updated: {updatedLabel}</p></div>
                        <div className="hidden lg:block">
                            <p className="text-[10px] font-bold uppercase tracking-wider text-stone-400 mb-3 px-3">Table of Contents</p>
                            <nav className="space-y-1">
                                {sections.map((section, idx) => (
                                    <button key={idx} onClick={() => scrollToSection(idx)} className="w-full text-left px-3 py-2 text-xs font-bold text-stone-600 hover:text-clay-600 hover:bg-stone-100/50 rounded-xl transition-all flex items-center gap-2.5">
                                        <span className="w-5 h-5 bg-stone-200/60 text-stone-600 rounded-lg flex items-center justify-center text-[10px]">{idx + 1}</span>
                                        <span className="truncate">{section.title}</span>
                                    </button>
                                ))}
                            </nav>
                        </div>
                        <div className="bg-white border border-stone-200/60 p-5 rounded-2xl shadow-sm space-y-4">
                            {isFromRegister ? (
                                <>
                                    <div><h4 className="text-xs font-bold text-stone-900">Agreement Confirmation</h4> <p className="text-[11px] text-stone-500 mt-1 leading-relaxed">By registering an account with LikhangKamay, you accept and agree to all terms outlined in this document.</p></div>
                                    <Link href={route('register')} className="w-full flex items-center justify-center py-2.5 bg-clay-600 hover:bg-clay-700 text-white rounded-xl font-bold transition text-xs shadow-sm">Accept & Continue</Link>
                                </>
                            ) : (
                                <>
                                    <div><h4 className="text-xs font-bold text-stone-900">Join LikhangKamay</h4> <p className="text-[11px] text-stone-500 mt-1 leading-relaxed">Create an account to start exploring and supporting local Filipino pottery and clay artisans.</p></div>
                                    <Link href={route('register')} className="w-full flex items-center justify-center py-2.5 bg-clay-600 hover:bg-clay-700 text-white rounded-xl font-bold transition text-xs shadow-sm">Register Account</Link>
                                </>
                            )}
                        </div>
                    </aside>
                    <main className="lg:col-span-8 bg-white border border-stone-200/60 rounded-3xl p-6 sm:p-8 shadow-sm space-y-8 print:border-none print:shadow-none print:p-0">
                        <div className="lg:hidden border-b border-stone-200/80 pb-5 mb-6"><span className="text-[9px] font-bold tracking-widest text-clay-600 uppercase">Legal Agreement • {versionLabel}</span> <h1 className="font-serif text-2xl font-bold text-stone-900 mt-0.5">{policy?.title || 'Terms of Service'}</h1> <p className="text-[10px] text-stone-500 mt-1">Last updated: {updatedLabel}</p></div>
                        <p className="text-stone-600 text-sm leading-relaxed pb-4 border-b border-stone-100 whitespace-pre-line">{introText}</p>
                        <div className="space-y-8">
                            {sections.map((section, idx) => {
                                const SectionIcon = section.icon;
                                return (
                                    <section key={idx} id={`section-${idx}`} className="scroll-mt-6 border-b border-stone-50 pb-6 last:border-0 last:pb-0">
                                        <h2 className="font-serif text-base sm:text-lg font-bold text-stone-900 flex items-center gap-3">
                                            <span className="w-7 h-7 bg-clay-50 text-clay-700 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 border border-clay-100">{idx + 1}</span>
                                            <span className="flex items-center gap-2"><SectionIcon size={16} className="text-clay-500 shrink-0" /> {section.title}</span>
                                        </h2>
                                        <p className="text-stone-600 text-sm leading-relaxed mt-3 pl-0 sm:pl-10 whitespace-pre-line">{section.content}</p>
                                    </section>
                                );
                            })}
                        </div>
                    </main>
                </div>
            </div>
        </div>
    );
}