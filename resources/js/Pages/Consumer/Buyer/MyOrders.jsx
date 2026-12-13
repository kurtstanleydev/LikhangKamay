/* global route */
import React, { useState, useEffect } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Search, ShoppingBag, CheckCircle, XCircle, Store, ArrowRight, User, Star } from 'lucide-react';
import { motion } from 'framer-motion';

import BuyerNavbar from '@/Layouts/BuyerNavbar';
import WorkspaceEmptyState from '@/Components/WorkspaceEmptyState';
import RatingModal from '@/Components/Consumer/RatingModal';
import ConfirmationModal from '@/Components/ConfirmationModal';
import UserAvatar from '@/Components/UserAvatar';
import CompactPagination from '@/Components/CompactPagination';

// Extracted Subcomponents
import OrderListItemCard from '@/Components/Consumer/Buyer/MyOrders/OrderListItemCard/OrderListItemCard';
import ReturnRequestModal from '@/Components/Consumer/Buyer/MyOrders/ReturnRequestModal';
import EscalateDisputeModal from '@/Components/Consumer/Buyer/MyOrders/EscalateDisputeModal';
import CancelOrderModal from '@/Components/Consumer/Buyer/MyOrders/CancelOrderModal';

export default function MyOrders({ auth, orders = [], returnPolicy = null }) {
    const activeOrders = Array.isArray(orders) ? orders : [];
    const [activeTab, setActiveTab] = useState('All');
    const [searchQuery, setSearchQuery] = useState('');
    const [processing, setProcessing] = useState(false);
    
    const [ratingModal, setRatingModal] = useState({ isOpen: false, order: null });
    const [returnModalState, setReturnModalState] = useState({ isOpen: false, order: null });
    const [escalateModalState, setEscalateModalState] = useState({ isOpen: false, disputeId: null });
    const [cancelModalState, setCancelModalState] = useState({ isOpen: false, order: null });

    // Modal state
    const [confirmModal, setConfirmModal] = useState({
        isOpen: false,
        type: null, // 'receive', 'return'
        orderId: null
    });

    const { props: { flash } } = usePage();

    useEffect(() => {
        if (typeof window !== 'undefined') {
            try {
                window.localStorage.removeItem('lk_cart_backup');
            } catch {
                // ignore
            }
        }
    }, []);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const params = new URLSearchParams(window.location.search);
        const disputeId = params.get('dispute');
        if (disputeId && activeOrders.length > 0) {
            const targetOrder = activeOrders.find(
                (o) => String(o.id) === String(disputeId) || String(o.order_number) === String(disputeId)
            );
            if (targetOrder) {
                setReturnModalState({ isOpen: true, order: targetOrder });
            }
        }
    }, [activeOrders]);

    // Order list polling & focus sync are coordinated centrally by useRealtime in BuyerNavbar (20s operational interval)

    const tabs = [
        { id: 'All', label: 'All Orders', count: activeOrders.length },
        { id: 'Pending', label: 'To Pay' },
        { id: 'Accepted', label: 'To Ship' },
        { id: 'Shipped', label: 'To Receive' },
        { id: 'Ready for Pickup', label: 'To Pick Up' },
        { id: 'Completed', label: 'Completed' },
        { id: 'Refund/Return', label: 'Returns' },
    ];

    const getTabCount = (tabId) => {
        if (tabId === 'All') return activeOrders.length;
        if (tabId === 'Pending') return activeOrders.filter(o => o.status === 'Pending' && o.shipping_method !== 'Pick Up').length;
        if (tabId === 'Accepted') return activeOrders.filter(o => ['Accepted', 'Processing'].includes(o.status) && o.shipping_method !== 'Pick Up').length;
        if (tabId === 'Shipped') return activeOrders.filter(o => ['Shipped', 'Delivered'].includes(o.status) && o.shipping_method !== 'Pick Up').length;
        if (tabId === 'Ready for Pickup') return activeOrders.filter(o => o.shipping_method === 'Pick Up' && !['Completed', 'Cancelled', 'Rejected'].includes(o.status)).length;
        if (tabId === 'Refund/Return') return activeOrders.filter(o => ['Refund/Return', 'Refunded', 'Replaced'].includes(o.status)).length;
        return activeOrders.filter(o => o.status === tabId).length;
    };

    const filteredOrders = activeOrders.filter(order => {
        let tabMatch = true;
        if (activeTab !== 'All') {
            if (activeTab === 'Pending') {
                tabMatch = order.status === 'Pending' && order.shipping_method !== 'Pick Up';
            } else if (activeTab === 'Accepted') {
                tabMatch = ['Accepted', 'Processing'].includes(order.status) && order.shipping_method !== 'Pick Up';
            } else if (activeTab === 'Shipped') {
                tabMatch = ['Shipped', 'Delivered'].includes(order.status) && order.shipping_method !== 'Pick Up';
            } else if (activeTab === 'Ready for Pickup') {
                tabMatch = order.shipping_method === 'Pick Up' && !['Completed', 'Cancelled', 'Rejected'].includes(order.status);
            } else if (activeTab === 'Refund/Return') {
                tabMatch = ['Refund/Return', 'Refunded', 'Replaced'].includes(order.status);
            } else {
                tabMatch = order.status === activeTab;
            }
        }

        let searchMatch = true;
        if (searchQuery.trim()) {
            const query = searchQuery.toLowerCase();
            searchMatch = order.items.some(item => 
                item.name.toLowerCase().includes(query)
            ) || order.order_number?.toLowerCase().includes(query);
        }

        return tabMatch && searchMatch;
    });

    const [currentPage, setCurrentPage] = useState(1);
    const itemsPerPage = 6;

    useEffect(() => {
        // eslint-disable-next-line react-hooks/set-state-in-effect
        setCurrentPage(1);
    }, [activeTab, searchQuery]);

    const totalPages = Math.ceil(filteredOrders.length / itemsPerPage);
    const paginatedOrders = filteredOrders.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

    const confirmReceiveOrder = activeOrders.find((o) => o.id === confirmModal.orderId);
    const receiveWindowHours = Math.max(
        1,
        Number(
            confirmReceiveOrder?.return_window_hours
            ?? returnPolicy?.structured_criteria?.return_window_hours
            ?? 24
        ) || 24
    );
    const receiveWindowLabel = receiveWindowHours % 24 === 0
        ? (receiveWindowHours / 24 === 1 ? '1 day' : `${receiveWindowHours / 24} days`)
        : `${receiveWindowHours} hours`;

    const modalConfigs = {
        receive: {
            title: 'Confirm Order Received',
            message: `By confirming, you acknowledge receiving this order in good condition. You will have ${receiveWindowLabel} to request a return if there are any issues.`,
            icon: CheckCircle,
            iconBg: 'bg-green-100 text-green-600',
            confirmText: 'Confirm Receipt',
            confirmColor: 'bg-green-600 hover:bg-green-700 shadow-lg shadow-green-200',
            action: (id) => router.post(route('my-orders.receive', id), {}, {
                onStart: () => setProcessing(true),
                onFinish: () => { setProcessing(false); closeModal(); }
            })
        },
        cancel: {
            title: 'Cancel Order',
            message: 'Are you sure you want to cancel this order? This action cannot be undone.',
            icon: XCircle,
            iconBg: 'bg-red-100 text-red-600',
            confirmText: 'Yes, Cancel Order',
            confirmColor: 'bg-red-600 hover:bg-red-700 shadow-lg shadow-red-200',
            isHighRisk: true,
            action: (id) => router.post(route('my-orders.cancel', id), {}, {
                onStart: () => setProcessing(true),
                onFinish: () => { setProcessing(false); closeModal(); }
            })
        },
        cancelReturn: {
            title: 'Cancel Return Request',
            message: 'Are you sure? cancelling your return request will mark this order as Completed. This action cannot be undone.',
            icon: CheckCircle,
            iconBg: 'bg-green-100 text-green-600',
            confirmText: 'Yes, Keep Item',
            confirmColor: 'bg-green-600 hover:bg-green-700 shadow-lg shadow-green-200',
            action: (id) => router.post(route('my-orders.cancel-return', id), {}, {
                onStart: () => setProcessing(true),
                onFinish: () => { setProcessing(false); closeModal(); }
            })
        }
    };

    const openModal = (type, orderId) => setConfirmModal({ isOpen: true, type, orderId });
    const closeModal = () => setConfirmModal({ isOpen: false, type: null, orderId: null });

    const handleConfirm = () => {
        if (confirmModal.type && confirmModal.orderId) {
            modalConfigs[confirmModal.type].action(confirmModal.orderId);
        }
    };

    const contactSeller = (sellerId) => {
        router.visit(route('buyer.chat', { user_id: sellerId }));
    };

    const buyAgain = (orderId) => {
        router.post(route('cart.buy-again', orderId));
    };

    const currentConfig = confirmModal.type ? modalConfigs[confirmModal.type] : null;

    return (
        <div className="min-h-screen bg-[#FDFBF9] font-sans text-stone-800 flex flex-col">
            <Head title="My Purchases" />
            <BuyerNavbar />

            <main id="main-content" tabIndex={-1} className="w-full max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-3 sm:py-6 min-w-0 flex-1 focus:outline-none">
                
                {/* --- FLASH MESSAGES --- */}
                {flash?.success && (
                    <div className="mb-4 rounded-xl border border-green-200 bg-green-50 p-4 text-green-800 shadow-sm flex items-start gap-2.5 animate-in fade-in duration-200">
                        <CheckCircle className="h-5 w-5 text-green-600 shrink-0 mt-0.5" />
                        <span className="text-sm font-medium">{flash.success}</span>
                    </div>
                )}
                {flash?.error && (
                    <div className="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-red-800 shadow-sm flex items-start gap-2.5 animate-in fade-in duration-200">
                        <XCircle className="h-5 w-5 text-red-600 shrink-0 mt-0.5" />
                        <span className="text-sm font-medium">{flash.error}</span>
                    </div>
                )}
                {flash?.warning && (
                    <div role="status" className="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm font-medium text-amber-900">
                        {flash.warning}
                    </div>
                )}

                {/* Artisan Studio Procurement Purchases Banner */}
                {auth?.user?.role === 'artisan' && (
                    <div className="mb-6 rounded-2xl border border-stone-200 bg-white p-4 text-xs text-stone-700 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5">
                            <Store size={18} className="text-clay-600 shrink-0" />
                            <div>
                                <span className="font-bold text-stone-900 block">Workshop Materials & Supplies</span>
                                <span className="text-stone-500">Confirming delivery of supplies will automatically add them to your inventory.</span>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Link
                                href={route('seller.supply-hub.index')}
                                className="inline-flex items-center gap-1.5 rounded-xl bg-stone-900 px-3.5 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-stone-800 shrink-0 transition-colors"
                            >
                                <span>Supply Hub</span>
                                <ArrowRight size={13} />
                            </Link>
                            <Link
                                href={route('procurement.index')}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 py-1.5 text-xs font-bold text-stone-700 hover:bg-stone-50 shrink-0 transition-colors"
                            >
                                <span>Inventory</span>
                            </Link>
                        </div>
                    </div>
                )}

                <div className="flex flex-col lg:flex-row gap-8 items-start">
                    {/* Left Column: Account Profile & Navigation (Desktop sidebar, hidden on mobile) */}
                    <aside className="hidden lg:flex flex-col w-full lg:w-64 shrink-0 lg:sticky lg:top-24 self-start bg-white border border-stone-200 rounded-2xl shadow-sm divide-y divide-stone-100">
                        {/* Account Profile Section */}
                        <div className="p-5">
                            <div className="flex items-center gap-3.5">
                                <UserAvatar user={auth?.user} className="w-12 h-12 shadow-sm border border-stone-100" />
                                <div className="min-w-0 flex-1">
                                    <h2 className="text-sm font-bold text-stone-900 truncate">{auth?.user?.name || 'My Account'}</h2>
                                    <p className="text-[10px] text-stone-500 font-semibold truncate mt-0.5">{auth?.user?.email}</p>
                                </div>
                            </div>
                            <div className="grid grid-cols-2 gap-3 text-center mt-4">
                                <div className="bg-stone-50/50 border border-stone-100/80 rounded-xl p-2.5">
                                    <p className="text-[10px] font-bold text-stone-400">Purchases</p>
                                    <p className="text-base font-black text-clay-700 mt-0.5">{activeOrders.length}</p>
                                </div>
                                <div className="bg-stone-50/50 border border-stone-100/80 rounded-xl p-2.5">
                                    <p className="text-[10px] font-bold text-stone-400">Active</p>
                                    <p className="text-base font-black text-clay-700 mt-0.5">
                                        {activeOrders.filter(o => !['Completed', 'Cancelled', 'Rejected', 'Refunded', 'Replaced'].includes(o.status)).length}
                                    </p>
                                </div>
                            </div>
                        </div>

                        {/* Vertical Navigation Menu Section */}
                        <nav className="p-3 flex flex-col gap-1 w-full">
                            {tabs.map((tab) => {
                                const count = getTabCount(tab.id);
                                const isActive = activeTab === tab.id;
                                return (
                                    <button
                                        key={tab.id}
                                        onClick={() => setActiveTab(tab.id)}
                                        className={`flex items-center justify-between px-3.5 py-3 text-left text-xs font-bold rounded-xl transition-all w-full select-none ${
                                            isActive 
                                                ? 'bg-clay-50 text-clay-700 font-bold' 
                                                : 'text-stone-500 hover:text-clay-650 hover:bg-stone-50/50'
                                        }`}
                                    >
                                        <span>{tab.label}</span>
                                        {count > 0 && (
                                            <span className={`text-[9px] px-2 py-0.5 rounded-full font-bold leading-none ${
                                                isActive ? 'bg-clay-600 text-white' : 'bg-stone-100 text-stone-500'
                                            }`}>
                                                {count}
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </nav>
                    </aside>

                    {/* Right Column: Main Feed Area */}
                    <div className="flex-1 min-w-0 w-full">
                        {/* Page Header (Desktop version, hidden on mobile) */}
                        <div className="hidden lg:flex items-center justify-between mb-6">
                            <div className="flex items-center gap-3">
                                <h1 className="text-xl font-black tracking-tight text-stone-900">My Purchases</h1>
                                <span className="text-xs bg-clay-100 text-clay-700 px-3 py-1 rounded-full font-bold">
                                    {getTabCount(activeTab)} Orders
                                </span>
                            </div>
                            <div className="flex items-center gap-2">
                                <Link
                                    href={route('profile.edit')}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-xs font-semibold text-stone-700 hover:text-stone-900 hover:border-stone-300 hover:bg-stone-50 transition-colors shadow-2xs"
                                >
                                    <User size={13} className="text-stone-400" />
                                    <span>Profile</span>
                                </Link>
                                <Link
                                    href={route('buyer.reviews')}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-xs font-semibold text-stone-700 hover:text-stone-900 hover:border-stone-300 hover:bg-stone-50 transition-colors shadow-2xs"
                                >
                                    <Star size={13} className="text-stone-400" />
                                    <span>My Reviews</span>
                                </Link>
                            </div>
                        </div>

                        {/* Mobile-only Header */}
                        <div className="mb-4 lg:hidden flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2 min-w-0">
                                <h1 className="text-lg font-black tracking-tight text-stone-900 truncate">My Purchases</h1>
                                <span className="text-[10px] bg-clay-100 text-clay-700 px-2 py-0.5 rounded-full font-bold shrink-0">
                                    {getTabCount(activeTab)}
                                </span>
                            </div>
                            <div className="flex items-center gap-1.5 shrink-0">
                                <Link
                                    href={route('profile.edit')}
                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-stone-200 bg-white text-xs font-semibold text-stone-700 hover:text-stone-900 shadow-2xs active:scale-95 transition-all shrink-0 min-h-[34px]"
                                >
                                    <User size={12} className="text-stone-400" />
                                    <span>Profile</span>
                                </Link>
                                <Link
                                    href={route('buyer.reviews')}
                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border border-stone-200 bg-white text-xs font-semibold text-stone-700 hover:text-stone-900 shadow-2xs active:scale-95 transition-all shrink-0 min-h-[34px]"
                                >
                                    <Star size={12} className="text-stone-400" />
                                    <span>Reviews</span>
                                </Link>
                            </div>
                        </div>

                        {/* Mobile-only Tabs Slider Container */}
                        <div className="lg:hidden mb-4 overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm">
                            <div className="flex overflow-x-auto scrollbar-hide">
                                {tabs.map(tab => {
                                    const count = getTabCount(tab.id);
                                    return (
                                        <button
                                            key={tab.id}
                                            onClick={() => setActiveTab(tab.id)}
                                            className={`relative flex min-w-[95px] flex-1 items-center justify-center gap-2 px-2.5 py-3.5 text-center text-[10px] font-bold transition-all sm:min-w-[100px] sm:text-sm sm:py-4 focus:outline-none ${
                                                activeTab === tab.id 
                                                ? 'text-clay-700 bg-clay-50/50' 
                                                : 'text-stone-400 hover:text-clay-600 hover:bg-stone-50'
                                            }`}
                                        >
                                            <span className="relative z-10 flex items-center gap-2">
                                                {tab.label}
                                                {count > 0 && (
                                                    <span className={`text-[9px] px-1.5 py-0.5 rounded-full font-bold transition-colors ${
                                                        activeTab === tab.id ? 'bg-clay-600 text-white' : 'bg-stone-100 text-stone-500'
                                                    }`}>
                                                        {count}
                                                    </span>
                                                )}
                                            </span>
                                            {activeTab === tab.id && (
                                                <motion.div 
                                                    layoutId="activeTabUnderline"
                                                    className="absolute bottom-0 left-0 right-0 h-[2px] bg-clay-600"
                                                    transition={{ type: 'spring', stiffness: 380, damping: 30 }}
                                                />
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        {/* --- SEARCH BAR --- */}
                        <div className="relative mb-5">
                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-stone-400" size={14} />
                            <input 
                                type="text" 
                                placeholder="Search items or order IDs..." 
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                className="w-full rounded-xl border border-stone-200 bg-white py-1.5 pl-8 pr-3 text-base font-medium placeholder:text-stone-400 shadow-sm transition-all focus:border-clay-500 focus:ring-0 sm:py-2.5 sm:pl-9 sm:text-[12px]"
                            />
                        </div>

                        {/* --- ORDER LIST --- */}
                        <div className="space-y-4 sm:space-y-5">
                            {filteredOrders.length > 0 ? (
                                paginatedOrders.map((order) => (
                                    <OrderListItemCard
                                        key={order.id}
                                        order={order}
                                        onContactSeller={contactSeller}
                                        onBuyAgain={buyAgain}
                                        onOpenModal={openModal}
                                        onOpenCancelModal={(ord) => setCancelModalState({ isOpen: true, order: ord })}
                                        onOpenReturnModal={(ord) => setReturnModalState({ isOpen: true, order: ord })}
                                        onOpenEscalateModal={(dispId) => setEscalateModalState({ isOpen: true, disputeId: dispId })}
                                        onOpenRatingModal={(ord) => setRatingModal({ isOpen: true, order: ord })}
                                    />
                                ))
                            ) : searchQuery.trim() ? (
                                <WorkspaceEmptyState
                                    icon={Search}
                                    title="No matching orders"
                                    description={`We couldn't find any orders matching "${searchQuery}". Try using different terms or click below to clear the search.`}
                                    actionLabel="Clear Search"
                                    onAction={() => setSearchQuery('')}
                                />
                            ) : (
                                <WorkspaceEmptyState
                                    icon={ShoppingBag}
                                    title="No orders found"
                                    description={
                                        activeTab === 'All' 
                                            ? "You haven't placed any orders yet. Start exploring artisan products." 
                                            : `No orders found in the "${tabs.find(t => t.id === activeTab)?.label}" category.`
                                    }
                                    actionLabel="Start Shopping"
                                    actionHref="/shop"
                                />
                            )}
                        </div>

                        {/* Pagination Component */}
                        <CompactPagination
                            currentPage={currentPage}
                            totalPages={totalPages}
                            totalItems={filteredOrders.length}
                            itemsPerPage={itemsPerPage}
                            onPageChange={setCurrentPage}
                            itemLabel="orders"
                            className="mt-6 rounded-2xl border border-stone-200 bg-white"
                        />
                    </div>
                </div>

            </main>

            {/* --- CANCEL ORDER MODAL --- */}
            <CancelOrderModal
                isOpen={cancelModalState.isOpen}
                onClose={() => setCancelModalState({ isOpen: false, order: null })}
                order={cancelModalState.order}
            />

            {/* --- RATING MODAL --- */}
            <RatingModal 
                isOpen={ratingModal.isOpen} 
                onClose={() => setRatingModal({ ...ratingModal, isOpen: false })}
                order={ratingModal.order}
            />

            {/* --- RETURN FORM MODAL --- */}
            <ReturnRequestModal
                isOpen={returnModalState.isOpen}
                onClose={() => setReturnModalState({ isOpen: false, order: null })}
                order={returnModalState.order}
                returnPolicy={returnPolicy}
            />

            {/* --- ESCALATE DISPUTE MODAL --- */}
            <EscalateDisputeModal
                isOpen={escalateModalState.isOpen}
                onClose={() => setEscalateModalState({ isOpen: false, disputeId: null })}
                disputeId={escalateModalState.disputeId}
            />

            {/* --- CONFIRMATION MODAL --- */}
            {currentConfig && (
                <ConfirmationModal
                    isOpen={confirmModal.isOpen}
                    onClose={closeModal}
                    onConfirm={handleConfirm}
                    title={currentConfig.title}
                    message={currentConfig.message}
                    icon={currentConfig.icon}
                    iconBg={currentConfig.iconBg}
                    confirmText={currentConfig.confirmText}
                    confirmColor={currentConfig.confirmColor}
                    processing={processing}
                    isHighRisk={!!currentConfig.isHighRisk}
                />
            )}
        </div>
    );
}
