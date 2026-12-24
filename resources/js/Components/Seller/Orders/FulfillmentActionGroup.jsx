import React from "react";
import { router } from "@inertiajs/react";
import { AlertTriangle, LoaderCircle, Play, XCircle, CheckCircle2, PackageCheck, Truck, MapPin, MessageCircle, Printer, RefreshCw } from "lucide-react";
import { sellerDeliverySummary, isLalamoveManagedOrder, getBOMWarning } from "@/utils/orderHelpers";
export default function FulfillmentActionGroup({ order, canAccessMessages, canEditOrders, openChat, initiateStatusUpdate, openShippingModal, openDispatchModal, createLalamoveDelivery, bookingOrderId, submitRefundApproval, openReplacementModal, returnActionKey, openDisputeModal, replacementModal, markAsPaidAction }) {
    const bomWarnings = getBOMWarning(order);
    const deliverySummary = sellerDeliverySummary(order);
    const usesTrackedCourier = order.shipping_method === "Delivery"
        && (isLalamoveManagedOrder(order) || order.delivery?.provider === "in_house");
    const [isVerifyingPayment, setIsVerifyingPayment] = React.useState(false);
    const handleVerifyPayment = () => {
        if (isVerifyingPayment) return;
        setIsVerifyingPayment(true);
        router.post(
            route('payment.verify', order.order_number),
            {},
            { preserveScroll: true, onFinish: () => setIsVerifyingPayment(false) }
        );
    };
    const renderStickyActions = (children) => {
        return (
            <div className="sticky bottom-0 left-0 right-0 bg-white border-t border-stone-100 p-3 -mx-4 -mb-4 rounded-b-2xl shadow-[0_-4px_12px_rgba(0,0,0,0.04)] z-10 md:relative md:bottom-auto md:bg-transparent md:border-t-0 md:p-0 md:mx-0 md:mb-0 md:rounded-none md:shadow-none">{children}</div>
        );
    };
    return (
        <div className="space-y-2">
            {deliverySummary && (<div className={`rounded-lg border px-2.5 py-2 text-left ${deliverySummary.tone}`}><p className="text-[11px] font-bold">{deliverySummary.title}</p> <p className="mt-0.5 text-[9px] leading-snug opacity-90">{deliverySummary.detail}</p></div>)}
            {order.status === "Pending" && renderStickyActions(
                <div className="space-y-2">
                    {canAccessMessages && order.user_id && (
                        <button onClick={() => openChat(order.user_id)} aria-label={`Open chat for order ${order.id}`} className="flex w-full items-center justify-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm font-bold text-gray-600 shadow-sm transition-all hover:bg-gray-50 active:scale-95 focus-visible:outline-none min-h-[44px]" type="button">
                            <MessageCircle size={16} /> Discuss Shipping
                        </button>
                    )}
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <button disabled={!canEditOrders} onClick={() => initiateStatusUpdate(order.id, "Rejected")} className="flex-1 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-xs font-bold text-red-600 transition-all hover:bg-red-100 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] flex items-center justify-center" type="button">
                            <XCircle size={14} className="inline mr-1" /> Decline
                        </button>
                        <button disabled={!canEditOrders} onClick={() => initiateStatusUpdate(order.id, "Accepted")} className="flex-1 rounded-lg bg-clay-600 px-3 py-2.5 text-xs font-bold text-white shadow-md transition-all hover:bg-clay-700 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] flex items-center justify-center" type="button">
                            <CheckCircle2 size={14} className="inline mr-1" /> Accept
                        </button>
                    </div>
                </div>
            )}
            {order.status === "Accepted" && renderStickyActions(
                <div className="space-y-3">
                    {bomWarnings.length > 0 && (
                        <div className="rounded-xl border border-rose-100 bg-rose-50 p-3">
                            <div className="flex gap-2 text-rose-700 font-bold text-[11px] mb-1.5"><AlertTriangle size={14} className="shrink-0" /> <span>Supply Shortage Warning</span></div>
                            <ul className="space-y-1">{bomWarnings.map((msg, i) => ( <li key={i} className="text-[10px] text-rose-600 flex gap-2"><div className="mt-1 h-1 w-1 rounded-full bg-rose-400 shrink-0" /> {msg}</li> ))}</ul>
                        </div>
                    )}
                    <div className="flex flex-col gap-1.5">
                        <button
                            disabled={!canEditOrders || bomWarnings.length > 0}
                            onClick={() => initiateStatusUpdate(order.id, "Processing")}
                            className={`flex w-full items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold text-white shadow-sm transition-all active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] sm:min-h-[38px] ${
                                bomWarnings.length > 0 ? "bg-stone-400 shadow-stone-200" : "bg-indigo-600 shadow-indigo-200/50 hover:bg-indigo-700"
                            }`}
                            type="button"
                        >
                            <Play size={14} /> Start Crafting
                        </button>
                        <button disabled={!canEditOrders} onClick={() => initiateStatusUpdate(order.id, "Rejected")} className="flex w-full items-center justify-center gap-1.5 rounded-xl border border-red-200/80 bg-red-50/60 px-3 py-1.5 text-xs font-bold text-red-600 transition-all hover:bg-red-100/60 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] sm:min-h-[34px]" type="button">
                            <XCircle size={13} /> Decline Order
                        </button>
                    </div>
                </div>
            )}
            {order.status === "Processing" && renderStickyActions(
                <>
                    <div className="mb-4 rounded-xl border border-indigo-100 bg-indigo-50/50 p-3 text-center">
                        <div className="flex items-center justify-center gap-2 text-indigo-700 font-bold text-xs mb-1"><LoaderCircle size={14} className="animate-spin" /> <span>Currently Being Crafted</span></div>
                        <p className="text-[10px] text-indigo-600">Materials have been deducted. Finish crafting the item then hand over for delivery.</p>
                    </div>
                    {order.payment_method !== "COD" && order.payment_status !== "paid" ? (
                        <div className="rounded-lg border border-red-100 bg-red-50 p-3 text-center">
                            <div className="flex items-center justify-center gap-2 text-red-600 font-bold text-xs mb-1"><AlertTriangle size={14} /> <span>Payment Pending</span></div>
                            <p className="text-[10px] text-red-500 font-medium">Wait for payment before shipping.</p>
                            {order.paymongo_session_id && (
                                <button type="button" onClick={handleVerifyPayment} disabled={isVerifyingPayment} className="mt-2.5 inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-md border border-red-200 bg-white text-[11px] font-bold text-red-700 hover:bg-red-50 transition shadow-2xs w-full min-h-[32px]">
                                    <RefreshCw size={12} className={isVerifyingPayment ? "animate-spin text-red-600" : "text-red-500"} />
                                    {isVerifyingPayment ? 'Checking PayMongo...' : 'Check Payment Status'}
                                </button>
                            )}
                        </div>
                    ) : order.shipping_method === "Pick Up" ? (
                        <button disabled={!canEditOrders} onClick={() => openShippingModal(order, "pickup-ready")} className="flex w-full items-center justify-center gap-2 rounded-lg bg-orange-500 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-orange-200 transition-colors hover:bg-orange-600 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px]" type="button">
                            <PackageCheck size={18} /> Mark as Ready for Pickup
                        </button>
                    ) : (
                        <div className="space-y-2">
                            <button disabled={!canEditOrders} onClick={() => openDispatchModal ? openDispatchModal(order) : openShippingModal(order, "ship")} className="flex w-full items-center justify-center gap-2 rounded-lg bg-clay-700 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-clay-200 transition-colors hover:bg-clay-800 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px]" type="button">
                                <Truck size={18} /> Dispatch Order
                            </button>
                            <button disabled={!canEditOrders} onClick={() => openShippingModal(order, "ship")} className="flex w-full items-center justify-center gap-1.5 rounded-lg border border-stone-200 bg-white px-3 py-2 text-xs font-bold text-stone-700 shadow-2xs transition-all active:scale-95 hover:bg-stone-50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] sm:min-h-[38px]" type="button">
                                <PackageCheck size={15} /> Manual Tracking
                            </button>
                        </div>
                    )}
                </>
            )}
            {(order.status === "Ready for Pickup" || (order.status === "Shipped" && !usesTrackedCourier)) && renderStickyActions(
                <button disabled={!canEditOrders} onClick={() => openShippingModal(order, "deliver")} className="flex w-full items-center justify-center gap-2 rounded-lg bg-teal-600 px-4 py-2.5 text-xs sm:text-sm font-bold text-white shadow-sm transition-colors hover:bg-teal-700 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 min-h-[40px]" type="button">
                    <MapPin size={16} />
                    {order.status === "Ready for Pickup" ? "Mark as Picked Up" : "Mark as Delivered"}
                </button>
            )}
            {order.status === "Delivered" && !order.replacement_in_progress && !usesTrackedCourier && renderStickyActions(
                <div className="space-y-2">
                    <div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-2.5 py-2"><CheckCircle2 size={13} className="text-green-500 shrink-0" /> <div className="min-w-0"><p className="text-[11px] font-bold text-green-700">Delivered to Buyer</p> <p className="text-[9px] text-green-600 font-medium">Complete when buyer has confirmed.</p></div></div>
                    <button disabled={!canEditOrders} onClick={() => initiateStatusUpdate(order.id, "Completed")} className="flex w-full items-center justify-center gap-2 rounded-lg bg-green-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-green-200 transition-colors hover:bg-green-700 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px]" type="button">
                        <CheckCircle2 size={18} /> Complete Transaction
                    </button>
                </div>
            )}
            {order.status === "Delivered" && !order.replacement_in_progress && usesTrackedCourier && (
                <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-2"><CheckCircle2 size={13} className="text-emerald-500 shrink-0" /> <div className="min-w-0"><p className="text-[11px] font-bold text-emerald-700">Courier marked delivered</p> <p className="text-[9px] text-emerald-600 font-medium">Awaiting buyer receipt confirmation.</p></div></div>
            )}
            {order.status === "Delivered" && order.replacement_in_progress && (
                <div className="flex items-center gap-2 rounded-lg border border-teal-200 bg-teal-50 px-2.5 py-2"><PackageCheck size={13} className="text-teal-500 shrink-0" /> <div className="min-w-0"><p className="text-[11px] font-bold text-teal-700">Waiting for Buyer Confirmation</p> <p className="text-[9px] text-teal-600 font-medium">Replacement unresolved until receipt.</p></div></div>
            )}
            {order.status === "Refund/Return" && renderStickyActions(
                <>
                    {canAccessMessages && order.user_id && (
                        <button onClick={() => openChat(order.user_id)} aria-label={`Open chat for order ${order.id}`} className="w-full flex items-center justify-center gap-2 rounded-lg bg-clay-600 px-4 py-2.5 text-sm font-bold text-white shadow-md transition hover:bg-clay-700 min-h-[44px] mb-2" type="button">
                            <MessageCircle size={16} /> Negotiate
                        </button>
                    )}
                    <div className="flex flex-col gap-2">
                        {order.dispute ? (
                            order.dispute.status === "pending" ? (
                                <button disabled={!canEditOrders} onClick={() => openDisputeModal(order)} className="w-full px-4 py-2.5 bg-clay-600 text-white rounded-lg text-xs font-bold hover:bg-clay-700 transition shadow-md disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] flex items-center justify-center" type="button">
                                    Respond to Dispute
                                </button>
                            ) : (
                                <div className="rounded-lg border border-stone-200 bg-stone-50 p-2.5 text-center"><p className="text-[11px] font-bold text-stone-600">Status: <span className="capitalize">{order.dispute.status.replace(/_/g, " ")}</span></p></div>
                            )
                        ) : (
                            <>
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <button onClick={() => submitRefundApproval(order.id)} disabled={ !canEditOrders || !!returnActionKey || replacementModal?.processing } className="flex-1 px-2 py-2 border border-clay-300 text-clay-700 bg-white rounded-lg text-[10px] font-bold hover:bg-clay-50 transition shadow-sm disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px]" title="Refunds money without deducting stock" type="button">
                                        {returnActionKey === `${order.id}:refund` ? "Refunding..." : "Approve (Refund)"}
                                    </button>
                                    <button onClick={() => openReplacementModal(order.id)} disabled={ !canEditOrders || !!returnActionKey || replacementModal?.processing } className="flex-1 px-2 py-2 border border-clay-300 text-clay-700 bg-white rounded-lg text-[10px] font-bold hover:bg-clay-50 transition shadow-sm disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px]" title="Restarts shipping process to replace product" type="button">
                                        Approve (Replace)
                                    </button>
                                </div>
                                <button disabled={!canEditOrders} onClick={() => initiateStatusUpdate(order.id, "Completed")} className="w-full px-4 py-2 bg-red-50 text-red-600 border border-red-200 rounded-lg text-[10px] font-bold hover:bg-red-100 transition shadow-sm disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px]" type="button">
                                    Decline Return Request
                                </button>
                            </>
                        )}
                    </div>
                </>
            )}
            {order.status === "Completed" && (
                <div className="pt-1">
                    <a
                        href={ order.order_type === "pos_walkin" && order.db_id ? route("seller.pos.receipt", order.db_id) : route("orders.receipt", order.id) }
                        target="_blank"
                        rel="noopener noreferrer"
                        className="flex w-full items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold text-stone-700 bg-white border border-stone-200 rounded-lg hover:bg-stone-50 hover:border-stone-300 transition shadow-2xs min-h-[38px]"
                        title={order.order_type === "pos_walkin" ? "Print 80mm POS Receipt" : "Print Packing Slip & Customer Receipt"}
                    >
                        <Printer size={13} className="text-stone-400" />
                        <span>{order.order_type === "pos_walkin" ? "80mm Receipt" : "Print Receipt"}</span>
                    </a>
                </div>
            )}
            {(order.status === "Cancelled" || order.status === "Rejected") && (<div className="flex items-center justify-center gap-1.5 rounded-lg bg-gray-50 border border-gray-100 px-2.5 py-2"><XCircle size={12} className="text-gray-400" /> <p className="text-[11px] font-medium text-gray-500">Order {order.status.toLowerCase()}</p></div>)}
        </div>
    );
}