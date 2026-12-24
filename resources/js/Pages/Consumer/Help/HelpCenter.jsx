/* global route */
import React, { useState, useMemo, useEffect, useCallback } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft, Search, X, ShoppingBag, Store, Building2,
    HelpCircle, ChevronDown, Link2, Check,
    ThumbsUp, ThumbsDown, ArrowRight, MessageSquare, Mail,
    Package, ShieldCheck, CreditCard, RefreshCw, FileText,
    ChevronsUpDown, ChevronUp, Clock,
} from 'lucide-react';
import BuyerNavbar from '@/Layouts/BuyerNavbar';
import Footer from '@/Layouts/Footer';
import SupportContactModal from '@/Components/Consumer/Help/SupportContactModal';

const CATEGORY_ICONS = {
    'Ordering & Cavite Delivery': Package,
    'Pottery Care & Breakage': ShieldCheck,
    'Returns & Disputes': RefreshCw,
    'Payments & Invoices': CreditCard,
    'Account & Biometrics': ShieldCheck,
    'Studio Onboarding & Legal': FileText,
    'POS & In-Store Sales': Store,
    'Payouts & Finance': CreditCard,
    'Inventory & Supplies': Package,
    'Warehouse Onboarding & Legal': FileText,
    'Wholesale Materials & Catalog': Package,
    'Workshop Orders & Logistics': Store,
    'B2B Payouts & Invoices': CreditCard,
};

const DISPLAY_CATEGORY_LABELS = {
    'Account & Biometrics': 'Account & Face Check',
};

const PERSONA_META = {
    buyer: {
        title: 'Hi, how can we help?',
        backRoute: null,
        backLabel: null,
        placeholder: 'Search delivery, broken pottery, refunds, BIR invoice...',
        quickTags: ['Delivery', 'Broken pottery', 'Refund', 'BIR invoice'],
        primaryRoute: 'my-orders.index',
        primaryTitle: 'Active order issue?',
        primaryLabel: 'Go to My Purchases',
        primaryIcon: MessageSquare,
        deskLabel: 'Email Platform Support',
        agreementRoute: 'seller.agreement',
        agreementLabel: 'Seller Agreement',
    },
    artisan: {
        title: 'Artisan Help Center',
        backRoute: 'dashboard',
        backLabel: 'Back to Studio Dashboard',
        placeholder: 'Search payouts, BIR VAT, Lalamove dispatch, POS...',
        quickTags: ['Payouts', 'BIR VAT', 'POS', 'Supply Hub'],
        primaryRoute: 'orders.index',
        primaryTitle: 'Fulfillment or rider issue?',
        primaryLabel: 'Open Studio Orders',
        primaryIcon: Package,
        deskLabel: 'Contact Merchant Desk',
        agreementRoute: 'seller.agreement',
        agreementLabel: 'Seller Agreement',
    },
    supplier: {
        title: 'Supplier Help Center',
        backRoute: 'supplier.dashboard',
        backLabel: 'Back to Warehouse Dashboard',
        placeholder: 'Search bulk clay, MOQ, wholesale dispatch, invoices...',
        quickTags: ['Wholesale', 'Payouts', 'MOQ', 'Permits'],
        primaryRoute: 'supplier.orders.index',
        primaryTitle: 'Wholesale dispatch issue?',
        primaryLabel: 'Open Wholesale Orders',
        primaryIcon: Package,
        deskLabel: 'Contact Supplier Desk',
        agreementRoute: 'supplier.agreement',
        agreementLabel: 'Supplier Agreement',
    },
};

export default function HelpCenter({ buyerFaqs = [], artisanFaqs = [], supplierFaqs = [], initialTab = 'buyer', allowedPersona = 'buyer', initialSearch = '' }) {
    const effectiveInitialTab = useMemo(() => {
        if (allowedPersona === 'supplier' || allowedPersona === 'artisan' || allowedPersona === 'buyer') return allowedPersona;
        if (initialTab === 'supplier' || initialTab === 'artisan') return initialTab;
        return 'buyer';
    }, [allowedPersona, initialTab]);

    const [activeTab, setActiveTab] = useState(effectiveInitialTab);
    const [searchTerm, setSearchTerm] = useState(initialSearch);
    const [selectedCategory, setSelectedCategory] = useState('All');
    const [expandedIds, setExpandedIds] = useState(() => {
        if (typeof window === 'undefined') return new Set();
        const hash = window.location.hash.replace('#', '');
        return hash ? new Set([hash]) : new Set();
    });
    const [copiedId, setCopiedId] = useState(null);
    const [feedbackState, setFeedbackState] = useState({});
    const [isContactModalOpen, setIsContactModalOpen] = useState(false);

    const meta = PERSONA_META[activeTab] || PERSONA_META.buyer;
    const PrimaryIcon = meta.primaryIcon;

    const currentFaqList = useMemo(() => {
        if (activeTab === 'supplier') return supplierFaqs;
        if (activeTab === 'artisan') return artisanFaqs;
        return buyerFaqs;
    }, [activeTab, supplierFaqs, artisanFaqs, buyerFaqs]);

    const categoriesWithCounts = useMemo(() => {
        const counts = {};
        currentFaqList.forEach((f) => { counts[f.category] = (counts[f.category] || 0) + 1; });
        const list = Object.keys(counts).map((cat) => ({
            name: cat,
            label: DISPLAY_CATEGORY_LABELS[cat] || cat,
            count: counts[cat],
            icon: CATEGORY_ICONS[cat] || HelpCircle,
        }));
        return [{ name: 'All', label: 'All Topics', count: currentFaqList.length, icon: HelpCircle }, ...list];
    }, [currentFaqList]);

    const filteredFaqs = useMemo(() => {
        const query = searchTerm.trim().toLowerCase();
        return currentFaqList.filter((faq) => {
            if (selectedCategory !== 'All' && faq.category !== selectedCategory) return false;
            if (!query) return true;
            return (
                faq.question.toLowerCase().includes(query)
                || faq.answer.toLowerCase().includes(query)
                || faq.category.toLowerCase().includes(query)
                || Boolean(faq.tags?.some((t) => t.toLowerCase().includes(query)))
            );
        });
    }, [currentFaqList, searchTerm, selectedCategory]);

    const isAllExpanded = useMemo(
        () => filteredFaqs.length > 0 && filteredFaqs.every((f) => expandedIds.has(f.id)),
        [filteredFaqs, expandedIds]
    );

    const handleTabChange = useCallback((newTab) => {
        setActiveTab(newTab);
        setSelectedCategory('All');
        setExpandedIds(new Set());
    }, []);

    const toggleFaq = useCallback((id) => {
        setExpandedIds((prev) => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    }, []);

    const handleToggleExpandAll = useCallback(() => {
        setExpandedIds(isAllExpanded ? new Set() : new Set(filteredFaqs.map((f) => f.id)));
    }, [isAllExpanded, filteredFaqs]);

    const handleCopyAnchor = useCallback((e, id) => {
        e.stopPropagation();
        if (typeof window === 'undefined') return;
        const url = new window.URL(window.location.href);
        url.hash = id;
        navigator.clipboard?.writeText(url.toString()).then(() => {
            setCopiedId(id);
            setTimeout(() => setCopiedId(null), 2000);
        });
    }, []);

    const handleFeedback = useCallback((faqId, type) => {
        setFeedbackState((prev) => ({ ...prev, [faqId]: type }));
    }, []);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const hash = window.location.hash.replace('#', '');
        if (!hash) return;
        const timer = setTimeout(() => {
            document.getElementById(hash)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 150);
        return () => clearTimeout(timer);
    }, []);

    const activeCategoryLabel = DISPLAY_CATEGORY_LABELS[selectedCategory] || (selectedCategory === 'All' ? 'Frequently Asked Questions' : selectedCategory);

    return (
        <div className="min-h-screen bg-[#FDFBF9] font-sans text-stone-800 flex flex-col">
            <Head title="Help Center & FAQ - LikhangKamay" />
            <BuyerNavbar />

            {/* Artisan Pottery Studio Search Banner */}
            <section className="relative overflow-hidden bg-stone-900 text-white border-b border-stone-800">
                <img
                    src="/images/help-center-banner.jpg"
                    alt=""
                    aria-hidden="true"
                    loading="eager"
                    onError={(e) => { e.currentTarget.style.display = 'none'; }}
                    className="absolute inset-0 h-full w-full object-cover object-center scale-[1.01]"
                />
                <div
                    aria-hidden="true"
                    className="absolute inset-0 bg-gradient-to-r from-stone-950/80 via-stone-950/55 to-stone-950/70"
                />

                <div className="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9">
                    {(meta.backRoute || allowedPersona === 'all') && (
                        <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
                            {meta.backRoute ? (
                                <Link
                                    href={route(meta.backRoute)}
                                    className="inline-flex items-center gap-1.5 text-stone-200 hover:text-white text-xs font-semibold transition-colors"
                                >
                                    <ArrowLeft size={14} />
                                    <span>{meta.backLabel}</span>
                                </Link>
                            ) : <span />}

                            {allowedPersona === 'all' && (
                                <div className="inline-flex items-center rounded-xl bg-black/40 p-1 border border-white/15 gap-0.5" role="tablist" aria-label="Help Center audience">
                                    {[
                                        { id: 'buyer', label: 'Buyer', Icon: ShoppingBag },
                                        { id: 'artisan', label: 'Artisan', Icon: Store },
                                        { id: 'supplier', label: 'Supplier', Icon: Building2 },
                                    ].map(({ id, label, Icon }) => (
                                        <button
                                            key={id}
                                            type="button"
                                            role="tab"
                                            aria-selected={activeTab === id}
                                            onClick={() => handleTabChange(id)}
                                            className={`inline-flex h-8 items-center gap-1.5 rounded-lg px-3 text-xs font-bold transition-all ${
                                                activeTab === id ? 'bg-white text-stone-900 shadow-sm' : 'text-stone-200 hover:text-white'
                                            }`}
                                        >
                                            <Icon size={13} />
                                            <span>{label}</span>
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

                    <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div className="shrink-0">
                            <h1 className="font-serif text-2xl sm:text-3xl font-bold text-white tracking-tight drop-shadow-sm">
                                {meta.title}
                            </h1>
                        </div>

                        <div className="w-full lg:max-w-2xl space-y-2.5">
                            <div className="relative">
                                <Search size={18} className="absolute left-4 top-1/2 -translate-y-1/2 text-stone-400 pointer-events-none" />
                                <input
                                    type="search"
                                    inputMode="search"
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    placeholder={meta.placeholder}
                                    aria-label="Search help articles"
                                    className="w-full h-11 sm:h-12 pl-11 pr-10 bg-white/95 rounded-xl border border-white/20 text-base sm:text-sm text-stone-900 placeholder-stone-400 shadow-md focus:outline-none focus:bg-white focus:ring-2 focus:ring-clay-400"
                                />
                                {searchTerm && (
                                    <button
                                        type="button"
                                        onClick={() => setSearchTerm('')}
                                        aria-label="Clear search"
                                        className="absolute right-2 top-1/2 -translate-y-1/2 flex h-8 w-8 items-center justify-center text-stone-400 hover:text-stone-700 rounded-lg"
                                    >
                                        <X size={16} />
                                    </button>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                <span className="text-stone-200 font-medium mr-1">Popular:</span>
                                {meta.quickTags.map((tag) => (
                                    <button
                                        key={tag}
                                        type="button"
                                        onClick={() => { setSearchTerm(tag); setSelectedCategory('All'); }}
                                        className="px-2.5 py-0.5 rounded-full bg-black/35 hover:bg-black/55 text-stone-100 border border-white/20 transition-colors font-medium"
                                    >
                                        {tag}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Main Marketplace Help Workspace */}
            <main id="main-content" tabIndex={-1} className="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 focus:outline-none">
                {/* Horizontal Browse-by-Topic Cards */}
                <section aria-label="Browse help topics">
                    <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
                        {categoriesWithCounts.map((cat) => {
                            const isSelected = selectedCategory === cat.name;
                            const IconComponent = cat.icon;
                            return (
                                <button
                                    key={cat.name}
                                    type="button"
                                    onClick={() => setSelectedCategory(cat.name)}
                                    className={`text-left rounded-xl border p-3 transition-all flex items-center gap-2.5 ${
                                        isSelected
                                            ? 'bg-clay-50/80 border-clay-300 ring-1 ring-clay-400/25 shadow-sm'
                                            : 'bg-white border-stone-200 hover:border-clay-200 hover:bg-stone-50/60 shadow-sm'
                                    }`}
                                >
                                    <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${
                                        isSelected ? 'bg-clay-100 text-clay-700' : 'bg-stone-100 text-stone-500'
                                    }`}>
                                        <IconComponent size={16} />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className={`text-xs font-bold leading-tight line-clamp-2 ${isSelected ? 'text-stone-900' : 'text-stone-800'}`}>
                                            {cat.label}
                                        </p>
                                        <p className={`text-[11px] font-medium mt-0.5 tabular-nums ${isSelected ? 'text-clay-700/80' : 'text-stone-400'}`}>
                                            {cat.count} {cat.count === 1 ? 'article' : 'articles'}
                                        </p>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </section>

                {/* 8:4 Split — FAQ Accordion List + Sticky Contact Card */}
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    {/* Left: Classic FAQ Accordion List */}
                    <section className="lg:col-span-8 bg-white border border-stone-200 rounded-2xl shadow-sm overflow-hidden">
                        <div className="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-stone-100 bg-stone-50/70">
                            <div className="flex items-center gap-2 min-w-0">
                                <h2 className="text-sm font-bold text-stone-900 truncate">{activeCategoryLabel}</h2>
                                <span className="text-xs bg-clay-100 text-clay-700 px-2 py-0.5 rounded-full font-bold tabular-nums">
                                    {filteredFaqs.length}
                                </span>
                                {(searchTerm || selectedCategory !== 'All') && (
                                    <button
                                        type="button"
                                        onClick={() => { setSearchTerm(''); setSelectedCategory('All'); }}
                                        className="text-xs font-bold text-clay-700 hover:underline shrink-0"
                                    >
                                        Reset
                                    </button>
                                )}
                            </div>
                            {filteredFaqs.length > 0 && (
                                <button
                                    type="button"
                                    onClick={handleToggleExpandAll}
                                    className="inline-flex items-center gap-1 text-xs font-bold text-clay-700 hover:text-clay-900 shrink-0"
                                >
                                    {isAllExpanded ? <><ChevronUp size={14} /> Collapse All</> : <><ChevronsUpDown size={14} /> Expand All</>}
                                </button>
                            )}
                        </div>

                        {filteredFaqs.length > 0 ? (
                            <div className="divide-y divide-stone-100">
                                {filteredFaqs.map((faq) => {
                                    const isOpen = expandedIds.has(faq.id);
                                    const isCopied = copiedId === faq.id;
                                    const feedback = feedbackState[faq.id];
                                    const categoryLabel = DISPLAY_CATEGORY_LABELS[faq.category] || faq.category;

                                    return (
                                        <div key={faq.id} id={faq.id} className="scroll-mt-24">
                                            <button
                                                type="button"
                                                onClick={() => toggleFaq(faq.id)}
                                                aria-expanded={isOpen}
                                                className="w-full min-h-[54px] px-5 py-3.5 flex items-center justify-between gap-4 text-left hover:bg-stone-50/70 transition-colors focus:outline-none group"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <span className={`block text-sm font-semibold leading-snug transition-colors ${isOpen ? 'text-clay-800' : 'text-stone-900 group-hover:text-clay-700'}`}>
                                                        {faq.question}
                                                    </span>
                                                    {(selectedCategory === 'All' || searchTerm.trim()) && (
                                                        <span className="block text-[11px] text-stone-400 font-medium mt-0.5">
                                                            {categoryLabel}
                                                        </span>
                                                    )}
                                                </div>
                                                <ChevronDown
                                                    size={18}
                                                    className={`shrink-0 transition-transform duration-200 ${isOpen ? 'rotate-180 text-clay-700' : 'text-stone-400 group-hover:text-stone-600'}`}
                                                />
                                            </button>

                                            {isOpen && (
                                                <div className="px-5 pb-4 pt-0.5 space-y-3 bg-stone-50/40">
                                                    <p className="text-sm text-stone-600 leading-relaxed whitespace-pre-line pl-3.5 border-l-2 border-clay-300">
                                                        {faq.answer}
                                                    </p>

                                                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2.5 border-t border-stone-200/60 text-xs">
                                                        <div className="flex items-center gap-4">
                                                            {faq.deep_link && (
                                                                <Link
                                                                    href={route(faq.deep_link.route)}
                                                                    className="inline-flex items-center gap-1 font-bold text-clay-700 hover:text-clay-900 hover:underline group"
                                                                >
                                                                    <span>{faq.deep_link.label}</span>
                                                                    <ArrowRight size={13} className="group-hover:translate-x-0.5 transition-transform" />
                                                                </Link>
                                                            )}
                                                            <button
                                                                type="button"
                                                                onClick={(e) => handleCopyAnchor(e, faq.id)}
                                                                className="inline-flex items-center gap-1 text-stone-400 hover:text-stone-700 transition-colors font-medium"
                                                            >
                                                                {isCopied ? <Check size={13} className="text-emerald-600" /> : <Link2 size={13} />}
                                                                <span className={isCopied ? 'text-emerald-700' : ''}>{isCopied ? 'Link copied' : 'Copy link'}</span>
                                                            </button>
                                                        </div>

                                                        <div className="flex items-center gap-1.5 text-[11px] text-stone-500">
                                                            {feedback ? (
                                                                <span className="text-emerald-700 font-semibold">Thanks for your feedback</span>
                                                            ) : (
                                                                <>
                                                                    <span>Was this helpful?</span>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleFeedback(faq.id, 'yes')}
                                                                        className="inline-flex h-7 items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 text-stone-600 hover:border-clay-300 hover:text-clay-700 font-semibold transition-colors"
                                                                    >
                                                                        <ThumbsUp size={11} /> Yes
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleFeedback(faq.id, 'no')}
                                                                        className="inline-flex h-7 items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 text-stone-600 hover:border-stone-300 hover:text-stone-900 font-semibold transition-colors"
                                                                    >
                                                                        <ThumbsDown size={11} /> No
                                                                    </button>
                                                                </>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="py-12 px-5 text-center">
                                <HelpCircle size={28} className="text-stone-300 mx-auto mb-2" />
                                <h3 className="text-sm font-bold text-stone-900">No matching answers</h3>
                                <p className="text-xs text-stone-500 mt-1">Try another keyword or browse a topic above.</p>
                                <button
                                    type="button"
                                    onClick={() => { setSearchTerm(''); setSelectedCategory('All'); }}
                                    className="mt-3 inline-flex h-9 items-center rounded-xl bg-clay-600 hover:bg-clay-700 px-4 text-xs font-bold text-white transition-colors"
                                >
                                    Show all articles
                                </button>
                            </div>
                        )}
                    </section>

                    {/* Right: Sticky Contact & Quick Links Card */}
                    <aside className="lg:col-span-4 lg:sticky lg:top-24 space-y-4">
                        <div className="bg-white border border-stone-200 rounded-2xl p-5 shadow-sm space-y-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <h2 className="text-base font-bold text-stone-900">Still need help?</h2>
                                    <p className="text-xs text-stone-500 mt-0.5">{meta.primaryTitle}</p>
                                </div>
                                <span className="inline-flex items-center gap-1 rounded-full bg-stone-100 px-2.5 py-1 text-[11px] font-semibold text-stone-600 shrink-0">
                                    <Clock size={12} className="text-stone-400" />
                                    24–48h
                                </span>
                            </div>

                            <div className="space-y-2.5">
                                <Link
                                    href={route(meta.primaryRoute)}
                                    className="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-xl bg-clay-600 hover:bg-clay-700 px-4 text-xs font-bold text-white transition-colors shadow-sm"
                                >
                                    <PrimaryIcon size={15} />
                                    <span>{meta.primaryLabel}</span>
                                </Link>

                                <button
                                    type="button"
                                    onClick={() => setIsContactModalOpen(true)}
                                    className="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-xl border border-stone-200 bg-stone-50 hover:bg-stone-100 px-4 text-xs font-bold text-stone-800 transition-colors"
                                >
                                    <Mail size={15} className="text-stone-500" />
                                    <span>{meta.deskLabel}</span>
                                </button>
                            </div>

                            <div className="pt-3 border-t border-stone-100 space-y-1.5">
                                <p className="text-[11px] font-bold uppercase tracking-wider text-stone-400">Policies & Legal</p>
                                <div className="flex flex-col gap-1 text-xs font-medium text-stone-600">
                                    <Link href={route('terms')} className="inline-flex items-center justify-between py-1 hover:text-clay-700 transition-colors">
                                        <span>Terms of Service</span>
                                        <ArrowRight size={13} className="text-stone-400" />
                                    </Link>
                                    <Link href={route('privacy')} className="inline-flex items-center justify-between py-1 hover:text-clay-700 transition-colors">
                                        <span>Privacy Policy</span>
                                        <ArrowRight size={13} className="text-stone-400" />
                                    </Link>
                                    <Link href={route(meta.agreementRoute)} className="inline-flex items-center justify-between py-1 hover:text-clay-700 transition-colors">
                                        <span>{meta.agreementLabel}</span>
                                        <ArrowRight size={13} className="text-stone-400" />
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </aside>
                </div>
            </main>

            <Footer />

            <SupportContactModal
                show={isContactModalOpen}
                initialPersona={activeTab}
                lockedPersona={allowedPersona !== 'all' ? allowedPersona : null}
                onClose={() => setIsContactModalOpen(false)}
            />
        </div>
    );
}
