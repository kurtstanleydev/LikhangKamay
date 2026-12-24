/* global route */
import React from 'react';
import { router } from '@inertiajs/react';
import { Download, MessageCircle, CreditCard, XCircle, PackageCheck, CheckCircle, ShoppingBag, Star, RotateCcw, AlertTriangle, EllipsisVertical, Clock, RefreshCw } from 'lucide-react';
import Dropdown from '@/Components/Dropdown';
export default function OrderCardActions({ order, onContactSeller, onBuyAgain, onOpenModal, onOpenCancelModal, onOpenReturnModal, onOpenEscalateModal, onOpenRatingModal }) {
    const [isAcceptingReplacement, setIsAcceptingReplacement] = React.useState(false);
    const [isVerifyingPayment, setIsVerifyingPayment] = React.useState(false);
    const [isOpeningPayment, setIsOpeningPayment] = React.useState(false);
    const isPayableOnline = ['Accepted', 'Processing', 'Ready for Pickup'].includes(order.status)
        && order.payment_status === 'pending'
        && order.payment_method !== 'COD';
    const isAwaitingAcceptance = order.status === 'Pending'
        && order.payment_status === 'pending'
        && order.payment_method !== 'COD';
    const handlePay = () => {
        if (isOpeningPayment || isVerifyingPayment) return;
        setIsOpeningPayment(true);
        router.post(route('payment.pay', order.order_number), {}, { preserveScroll: true, onFinish: () => setIsOpeningPayment(false) });
    };
    const payLabel = order.has_payment_session ? 'Continue payment' : 'Pay now';
    const handleVerifyPayment = () => {
        if (isVerifyingPayment || isOpeningPayment) return;
        setIsVerifyingPayment(true);
        router.post(
            route('payment.verify', order.order_number),
            {},
            { preserveScroll: true, onFinish: () => setIsVerifyingPayment(false) }
        );
    };
    const handleAcceptReplacement = () => {
        if (isAcceptingReplacement || !order.dispute?.id) return;
        setIsAcceptingReplacement(true);
        router.post(
            route('disputes.react', order.dispute.id),
            { action: 'accept_replacement' },
            { onFinish: () => setIsAcceptingReplacement(false) }
        );
    };
    const hasUnratedItems = Boolean(order.items?.some(item => !item.is_rated));
    const hasManageableReviewItems = Boolean(order.items?.some(item => item.review?.can_manage_review));
    const hasRateOrReviewActions = hasUnratedItems || hasManageableReviewItems;
    const formatPHP = (val) => {
        const num = Number(val);
        return isNaN(num) ? `PHP ${val}` : `PHP ${num.toFixed(2)}`;
    };
    const getPaymentLabel = (method, status) => {
        const isPaid = status?.toLowerCase() === 'paid';
        if (method === 'COD') { return isPaid ? 'Paid via Cash on Delivery' : 'Pay via Cash on Delivery'; }
        return isPaid ? `Paid via ${method}` : `To pay via ${method}`;
    };
    const getMobileSecondaryActions = () => {
        const actions = [];
        actions.push({ label: 'Download Invoice', icon: Download, href: `/my-orders/${order.id}/receipt?download=1`, type: 'link' });
        if (order.status !== 'Completed' && order.status !== 'Refund/Return') {
            actions.push({ label: 'Chat', icon: MessageCircle, onClick: () => onContactSeller(order.seller_id), type: 'button' });
        }
        if (order.can_cancel) {
            actions.push({ label: 'Cancel Order', icon: XCircle, onClick: () => onOpenCancelModal ? onOpenCancelModal(order) : onOpenModal('cancel', order.id), type: 'button', danger: true });
        }
        if (['Completed', 'Cancelled', 'Rejected', 'Refunded', 'Replaced'].includes(order.status)) {
            actions.push({ label: 'Buy Again', icon: ShoppingBag, onClick: () => onBuyAgain(order.id), type: 'button' });
        }
        if (order.status === 'Completed' && order.can_return) {
            actions.push({ label: 'Return', icon: RotateCcw, onClick: () => onOpenReturnModal(order), type: 'button', warning: true });
        }
        if (order.status === 'Refund/Return' && ['seller_proposed_replacement', 'seller_rejected'].includes(order.dispute?.status)) {
            actions.push({ label: 'Ask Support', icon: AlertTriangle, onClick: () => onOpenEscalateModal(order.dispute.id), type: 'button', warning: true });
        }
        if (order.status === 'Refund/Return') {
            actions.push({ label: 'Cancel Return', icon: XCircle, onClick: () => onOpenModal('cancelReturn', order.id), type: 'button', danger: true });
        }
        return actions;
    };
    return (
        <div className="flex flex-row items-center justify-end gap-2 border-t border-stone-200/60 bg-stone-50/50 px-4 py-3 w-full">
            <div className="hidden sm:flex flex-row items-center gap-2 flex-wrap justify-end overflow-visible">
                {/* Download Sales Invoice (Desktop header already has invoice; footer only shows if not in active dispute) */}
                {order.status !== 'Refund/Return' && (
                    <a href={`/my-orders/${order.id}/receipt?download=1`} target="_blank" rel="noreferrer" title="Download official BIR sales invoice (RA 11976)" className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-stone-200 bg-white px-3.5 text-[11px] font-bold text-stone-700 shadow-2xs transition hover:border-clay-300 hover:bg-stone-50 min-h-[36px] cursor-pointer">
                        <Download size={13} className="text-stone-500" /> Download Invoice
                    </a>
                )}
                {/* Contact Seller (Suppressed during Refund/Return to prevent duplicate with Negotiate Return) */}
                {order.status !== 'Completed' && order.status !== 'Refund/Return' && (
                    <button onClick={() => onContactSeller(order.seller_id)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-4 border border-stone-200 bg-white rounded-lg text-[12px] font-bold text-stone-600 hover:bg-stone-50 hover:border-stone-300 transition shadow-sm min-h-[38px]">
                        <MessageCircle size={15} /> Chat
                    </button>
                )}
                {isAwaitingAcceptance && (<div className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-3.5 rounded-lg border border-amber-200 bg-amber-50 text-[11px] font-semibold text-amber-800 shadow-2xs min-h-[36px]" title="Payment will be available once the artisan shop accepts your order."><Clock size={13} className="text-amber-600" /> Waiting for seller</div>)}
                {isPayableOnline && (
                    <div className="inline-flex items-center gap-1.5">
                        <button type="button" onClick={handlePay} disabled={isOpeningPayment || isVerifyingPayment} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-5 bg-blue-600 text-white rounded-lg text-[12px] font-bold hover:bg-blue-700 shadow-md shadow-blue-200 transition-all hover:-translate-y-0.5 min-h-[38px]">
                            <CreditCard size={15} /> {isOpeningPayment ? 'Opening payment…' : payLabel}
                        </button>
                        {order.has_payment_session && (
                            <button type="button" onClick={handleVerifyPayment} disabled={isVerifyingPayment || isOpeningPayment} title="Check payment status with GCash/Maya" className="inline-flex h-9 shrink-0 items-center justify-center gap-1 px-3 border border-stone-200 bg-white rounded-lg text-[11px] font-bold text-stone-600 hover:bg-stone-50 hover:border-stone-300 transition shadow-2xs min-h-[38px]">
                                <RefreshCw size={12} className={isVerifyingPayment ? "animate-spin text-blue-600" : "text-stone-500"} />
                                {isVerifyingPayment ? 'Checking...' : 'Check'}
                            </button>
                        )}
                    </div>
                )}
                {order.can_cancel && (
                    <button onClick={() => onOpenCancelModal ? onOpenCancelModal(order) : onOpenModal('cancel', order.id)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-4 border border-red-200 bg-red-50 rounded-lg text-[12px] font-bold text-red-600 hover:bg-red-100 transition min-h-[38px]">
                        <XCircle size={15} /> Cancel
                    </button>
                )}
                {(order.status === 'Delivered' && !order.received_at) && (
                    <button 
                        onClick={() => onOpenModal('receive', order.id)}
                        className={`inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-5 rounded-lg text-[12px] font-bold shadow-md transition-all hover:-translate-y-0.5 min-h-[38px] ${
                            order.shipping_method === 'Pick Up'
                            ? 'bg-orange-600 text-white hover:bg-orange-700 shadow-orange-200'
                            : 'bg-green-600 text-white hover:bg-green-700 shadow-green-200'
                        }`}
                    >
                        {order.shipping_method === 'Pick Up' ? <PackageCheck size={16} /> : <CheckCircle size={16} />}
                        {order.shipping_method === 'Pick Up' ? 'Confirm Pick Up' : 'Order Received'}
                    </button>
                )}
                {['Completed', 'Cancelled', 'Rejected', 'Refunded', 'Replaced'].includes(order.status) && (
                    <button onClick={() => onBuyAgain(order.id)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-4 border border-stone-200 bg-white text-stone-700 rounded-lg text-[12px] font-bold hover:bg-stone-50 hover:border-clay-300 transition shadow-2xs min-h-[38px]">
                        <ShoppingBag size={15} className="text-clay-600" /> Buy Again
                    </button>
                )}
                {order.status === 'Completed' && (
                    <>
                        {(!order.replacement_in_progress && hasRateOrReviewActions) && (
                            <button onClick={() => onOpenRatingModal(order)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-5 bg-clay-600 text-white rounded-lg text-[12px] font-bold hover:bg-clay-700 shadow-md shadow-clay-200 transition-all hover:-translate-y-0.5 min-h-[38px]">
                                <Star size={15} /> {hasManageableReviewItems ? 'Manage Reviews' : 'Rate'}
                            </button>
                        )}
                        {order.can_return && (
                            <button onClick={() => onOpenReturnModal(order)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-4 border border-orange-200 bg-orange-50 rounded-lg text-[12px] font-bold text-orange-600 hover:bg-orange-100 transition min-h-[38px]">
                                <RotateCcw size={15} /> Return
                            </button>
                        )}
                    </>
                )}
                {order.status === 'Refund/Return' && (
                    <>
                        {order.dispute?.status === 'seller_proposed_replacement' && (
                            <button onClick={handleAcceptReplacement} disabled={isAcceptingReplacement} className={`inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-5 bg-teal-700 text-white rounded-lg text-[12px] font-bold hover:bg-teal-800 shadow-md shadow-teal-200 transition-all hover:-translate-y-0.5 min-h-[38px] ${ isAcceptingReplacement ? 'opacity-60 cursor-not-allowed' : '' }`}>
                                <CheckCircle size={15} /> {isAcceptingReplacement ? 'Accepting...' : 'Accept Replacement'}
                            </button>
                        )}
                        {['seller_proposed_replacement', 'seller_rejected'].includes(order.dispute?.status) && (
                            <button onClick={() => onOpenEscalateModal(order.dispute.id)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-4 border border-amber-200 bg-amber-50 text-amber-800 rounded-lg text-[12px] font-bold hover:bg-amber-100 transition shadow-2xs min-h-[38px]">
                                <AlertTriangle size={15} /> Ask Support
                            </button>
                        )}
                        {order.dispute?.status === 'escalated' && (<span className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-3.5 rounded-lg bg-stone-100 border border-stone-200 text-stone-500 text-[11px] font-bold shadow-2xs"><Clock size={13} /> Under Platform Review</span>)}
                        <button onClick={() => onOpenModal('cancelReturn', order.id)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-4 border border-rose-200 bg-rose-50 text-rose-700 rounded-lg text-[12px] font-bold hover:bg-rose-100 transition shadow-2xs min-h-[38px]">
                            <XCircle size={15} /> Cancel Return
                        </button>
                        <button onClick={() => onContactSeller(order.seller_id)} className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 px-5 bg-clay-600 text-white rounded-lg text-[12px] font-bold hover:bg-clay-700 shadow-md shadow-clay-200 transition-all hover:-translate-y-0.5 min-h-[38px]">
                            <MessageCircle size={15} /> Negotiate Return
                        </button>
                    </>
                )}
            </div>
            <div className="sticky bottom-0 sm:relative bg-white z-10 border-t border-stone-100 sm:border-t-0 py-2.5 px-4 sm:p-0 shadow-[0_-4px_12px_rgba(0,0,0,0.05)] sm:shadow-none flex sm:hidden w-full flex-row items-center gap-2 justify-end">
                {isAwaitingAcceptance && (<div className="flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-3 rounded-lg border border-amber-200 bg-amber-50 text-xs font-semibold text-amber-800 min-h-[44px]" title="Payment will be available once the artisan shop accepts your order."><Clock size={14} className="text-amber-600" /> Waiting for seller</div>)}
                {isPayableOnline && (
                    <div className="flex-1 flex items-center gap-1.5">
                        <button type="button" onClick={handlePay} disabled={isOpeningPayment || isVerifyingPayment} className="flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-4 bg-blue-600 text-white rounded-lg text-[12px] font-bold hover:bg-blue-700 shadow-md shadow-blue-200 transition-all active:scale-95 min-h-[44px]">
                            <CreditCard size={15} /> {isOpeningPayment ? 'Opening payment…' : payLabel}
                        </button>
                        {order.has_payment_session && (
                            <button type="button" onClick={handleVerifyPayment} disabled={isVerifyingPayment || isOpeningPayment} title="Check payment status with GCash/Maya" className="inline-flex h-11 items-center justify-center gap-1 px-3 border border-stone-200 bg-white rounded-lg text-[11px] font-bold text-stone-600 hover:bg-stone-50 hover:border-stone-300 transition shadow-xs min-h-[44px]">
                                <RefreshCw size={13} className={isVerifyingPayment ? "animate-spin text-blue-600" : "text-stone-500"} />
                                {isVerifyingPayment ? '...' : 'Check'}
                            </button>
                        )}
                    </div>
                )}
                {(order.status === 'Delivered' && !order.received_at) && (
                    <button 
                        onClick={() => onOpenModal('receive', order.id)}
                        className={`flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-5 rounded-lg text-[12px] font-bold shadow-md transition-all active:scale-95 min-h-[44px] ${
                            order.shipping_method === 'Pick Up'
                            ? 'bg-orange-600 text-white hover:bg-orange-700 shadow-orange-200'
                            : 'bg-green-600 text-white hover:bg-green-700 shadow-green-200'
                        }`}
                    >
                        {order.shipping_method === 'Pick Up' ? <PackageCheck size={16} /> : <CheckCircle size={16} />}
                        {order.shipping_method === 'Pick Up' ? 'Confirm Pick Up' : 'Order Received'}
                    </button>
                )}
                {(order.status === 'Completed' && !order.replacement_in_progress && hasRateOrReviewActions) && (
                    <button onClick={() => onOpenRatingModal(order)} className="flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-5 bg-clay-600 text-white rounded-lg text-[12px] font-bold hover:bg-clay-700 shadow-md shadow-clay-200 transition-all active:scale-95 min-h-[44px]">
                        <Star size={15} /> {hasManageableReviewItems ? 'Manage Reviews' : 'Rate'}
                    </button>
                )}
                {(order.status === 'Refund/Return' && order.dispute?.status === 'seller_proposed_replacement') && (
                    <button onClick={handleAcceptReplacement} disabled={isAcceptingReplacement} className={`flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-5 bg-teal-600 text-white rounded-lg text-[12px] font-bold hover:bg-teal-700 shadow-md shadow-teal-200 transition-all active:scale-95 min-h-[44px] ${ isAcceptingReplacement ? 'opacity-60 cursor-not-allowed' : 'animate-pulse' }`}>
                        <CheckCircle size={15} /> {isAcceptingReplacement ? 'Accepting...' : 'Accept Replacement'}
                    </button>
                )}
                {(order.status === 'Refund/Return') && (
                    <button onClick={() => onContactSeller(order.seller_id)} className="flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-5 bg-clay-600 text-white rounded-lg text-[12px] font-bold hover:bg-clay-700 shadow-md shadow-clay-200 transition-all active:scale-95 min-h-[44px]">
                        <MessageCircle size={15} /> Negotiate Return
                    </button>
                )}
                {(!isPayableOnline &&
                 !(order.status === 'Delivered' && !order.received_at) &&
                 !(order.status === 'Completed' && !order.replacement_in_progress && hasRateOrReviewActions) &&
                 !(order.status === 'Refund/Return') &&
                 order.status !== 'Completed') && (
                    <button onClick={() => onContactSeller(order.seller_id)} className="flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-4 border border-stone-200 bg-white rounded-lg text-[12px] font-bold text-stone-600 hover:bg-stone-50 hover:border-stone-300 transition shadow-sm active:scale-95 min-h-[44px]">
                        <MessageCircle size={15} /> Chat
                    </button>
                )}
                {(['Completed', 'Cancelled', 'Rejected', 'Refunded', 'Replaced'].includes(order.status) && 
                  !(order.status === 'Completed' && !order.replacement_in_progress && hasRateOrReviewActions)) && (
                    <button onClick={() => onBuyAgain(order.id)} className="flex-1 inline-flex h-11 items-center justify-center gap-1.5 px-4 border border-stone-200 bg-white text-stone-700 rounded-lg text-[12px] font-bold hover:bg-stone-50 hover:border-clay-300 transition shadow-2xs active:scale-95 min-h-[44px]">
                        <ShoppingBag size={15} className="text-clay-600" /> Buy Again
                    </button>
                )}
                {(() => {
                    const isChatPromoted = !isPayableOnline &&
                         !(order.status === 'Delivered' && !order.received_at) &&
                         !(order.status === 'Completed' && !order.replacement_in_progress && hasRateOrReviewActions) &&
                         !(order.status === 'Refund/Return') &&
                         order.status !== 'Completed';
                    const isBuyAgainPromoted = ['Completed', 'Cancelled', 'Rejected', 'Refunded', 'Replaced'].includes(order.status) && 
                         !(order.status === 'Completed' && !order.replacement_in_progress && hasRateOrReviewActions);
                    const finalMobileSecondaryActions = getMobileSecondaryActions().filter(act => {
                        if (isChatPromoted && act.label === 'Chat') return false;
                        if (isBuyAgainPromoted && act.label === 'Buy Again') return false;
                        return true;
                    });
                    if (finalMobileSecondaryActions.length === 0) return null;
                    if (finalMobileSecondaryActions.length === 1) {
                        const act = finalMobileSecondaryActions[0];
                        const Icon = act.icon;
                        if (act.type === 'link') {
                            return (
                                <a href={act.href} target="_blank" rel="noreferrer" className="inline-flex h-11 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-stone-200 bg-white px-4 text-[12px] font-bold text-stone-600 shadow-sm transition hover:border-stone-300 hover:bg-stone-50 active:scale-95 min-h-[44px]"><Icon size={15} /> {act.label}</a>
                            );
                        }
                        return (
                            <button
                                type="button"
                                onClick={act.onClick}
                                className={`inline-flex h-11 shrink-0 items-center justify-center gap-1.5 px-4 border rounded-lg text-[12px] font-bold shadow-sm transition active:scale-95 min-h-[44px] ${
                                    act.danger
                                        ? 'border-red-200 bg-red-50 text-red-600 hover:bg-red-100'
                                        : act.warning
                                            ? 'border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100'
                                            : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-50 hover:border-stone-300'
                                }`}
                            >
                                <Icon size={15} /> {act.label}
                            </button>
                        );
                    }
                    return (
                        <Dropdown>
                            <Dropdown.Trigger><button type="button" className="flex h-11 items-center justify-center rounded-lg border border-stone-200 bg-white px-3 text-stone-500 hover:bg-stone-50 transition shadow-sm min-w-[44px] active:scale-95"><EllipsisVertical size={16} /></button></Dropdown.Trigger>
                            <Dropdown.Content align="top-right" width="48" contentClasses="py-1 bg-white">
                                {finalMobileSecondaryActions.map((act, i) => {
                                    const Icon = act.icon;
                                    if (act.type === 'link') {
                                        return (
                                            <a key={i} href={act.href} target="_blank" rel="noreferrer" className="flex items-center gap-2 w-full px-4 py-2.5 text-left text-[13px] font-bold text-stone-700 hover:bg-stone-50 transition-colors"><Icon size={14} className="text-stone-400" /> {act.label}</a>
                                        );
                                    }
                                    return (
                                        <button key={i} type="button" onClick={act.onClick} className={`flex items-center gap-2 w-full px-4 py-2.5 text-left text-[13px] font-bold transition-colors ${ act.danger ? 'text-red-600 hover:bg-red-50' : act.warning ? 'text-amber-700 hover:bg-amber-50' : 'text-stone-700 hover:bg-stone-50' }`}>
                                            <Icon size={14} className={act.danger ? 'text-red-500' : act.warning ? 'text-amber-500' : 'text-stone-400'} />
                                            {act.label}
                                        </button>
                                    );
                                })}
                            </Dropdown.Content>
                        </Dropdown>
                    );
                })()}
            </div>
        </div>
    );
}