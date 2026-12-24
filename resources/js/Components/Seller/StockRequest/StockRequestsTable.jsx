import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { AlertTriangle, Truck, Package, ArrowRight, Inbox, Store } from 'lucide-react';
import WorkspaceEmptyState from '@/Components/WorkspaceEmptyState';
import SlideOverDrawer from '@/Components/SlideOverDrawer';
import StatusBadge from './StatusBadge';
import RequestDetailsCard from './RequestDetailsCard';
import { formatPeso } from '@/utils/stockRequestHelpers';
import RevisionFeedbackBanner from '@/Components/Common/RevisionFeedbackBanner';
export default function StockRequestsTable({ filteredRequests, activeTab, canEdit, processingId, onMarkOrdered, onReceiveClick, onTransferClick }) {
    const [viewingRevisionRequest, setViewingRevisionRequest] = useState(null);
    if (filteredRequests.length === 0) {
        const descriptions = {
            'all': 'Stock requests from inventory will appear here once created.',
            'pending': 'No requests with "Pending" status.',
            'finance_approved': 'No requests with "Approved" status.',
            'accounting_approved': 'No requests with "Ready" status.',
            'ordered': 'No requests with "Ordered" status.',
            'partially_received': 'No requests with "Partially Received" status.',
            'received': 'No requests with "In Buffer" status.',
            'completed': 'No requests with "Completed" status.',
            'rejected': 'No declined requests.',
        };
        return (<div className="p-6 sm:p-12"><WorkspaceEmptyState icon={Inbox} title="No restock requests found" description={descriptions[activeTab] || 'No requests match the selected filter.'} compact={true} /></div>);
    }
    return (
        <>
            <div className="space-y-3 p-3.5 sm:hidden">
                {filteredRequests.map((req) => (
                    <div key={req.id} className="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs space-y-3">
                        <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0 flex-1">
                                <div className="flex items-center gap-2 flex-wrap">
                                    <span className="inline-flex items-center font-mono text-[11px] font-bold text-stone-600 bg-stone-100 px-2 py-0.5 rounded-lg border border-stone-200/70 whitespace-nowrap">#{req.id}</span>
                                    <StatusBadge status={req.status} />
                                    {req.urgency_level === 'immediate' && (<span className="inline-flex items-center text-[9px] font-extrabold uppercase tracking-widest text-rose-700 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded-md whitespace-nowrap">Urgent</span>)}
                                    {req.urgency_level === 'soon' && (<span className="inline-flex items-center text-[9px] font-extrabold uppercase tracking-widest text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md whitespace-nowrap">High Priority</span>)}
                                </div>
                                <h4 className="mt-2 text-sm font-black text-stone-900 truncate">{req.supply?.name || 'Item'}</h4>
                                <p className="text-[11px] text-stone-500 font-medium mt-0.5">
                                    {req.supply?.category && <span className="font-semibold text-stone-700">{req.supply.category} • </span>}
                                    Requested by <span className="font-bold text-stone-700">{req.requester?.name || 'Store Owner'}</span>
                                    {req.needed_by_date && (<span className="block text-[10px] text-stone-400 font-semibold mt-0.5">Needed by {req.needed_by_date}</span>)}
                                </p>
                            </div>
                        </div>
                        <RequestDetailsCard request={req} isMobile={true} />
                        {req.status === 'rejected' && (req.active_revision || req.rejection_reason) && (
                            <div className="flex items-center justify-between rounded-xl border border-stone-200/90 bg-stone-50/80 px-3.5 py-2.5 shadow-2xs">
                                <div className="flex items-center gap-2 text-stone-700 min-w-0"><AlertTriangle size={14} className="text-clay-600 shrink-0" /> <span className="text-xs font-semibold truncate">Revision feedback available</span></div>
                                <button type="button" onClick={() => setViewingRevisionRequest(req)} className="text-xs font-bold text-clay-700 hover:text-clay-900 underline underline-offset-2 shrink-0 ml-2">
                                    View Notes
                                </button>
                            </div>
                        )}
                        <div className="pt-1 flex items-center justify-end gap-2 flex-wrap">
                            {req.status === 'accounting_approved' && (
                                <>
                                    <Link href={route('seller.supply-hub.index', { search: req.supply?.name })} className="flex-1 min-w-[120px] inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3 bg-stone-900 text-white text-xs font-bold rounded-xl hover:bg-stone-800 transition-all active:scale-95 shadow-2xs"><Store size={13} /> <span>Supply Hub</span></Link>
                                    <button disabled={!canEdit || processingId === `ordered-${req.id}`} onClick={() => onMarkOrdered(req)} className="flex-1 min-w-[120px] inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3 bg-white border border-stone-200 text-stone-700 text-xs font-bold rounded-xl hover:bg-stone-50 transition-all active:scale-95 shadow-2xs disabled:cursor-not-allowed disabled:opacity-50">
                                        <Truck size={13} /> 
                                        {processingId === `ordered-${req.id}` ? 'Updating...' : 'Mark Ordered'}
                                    </button>
                                </>
                            )}
                            {(req.status === 'ordered' || req.status === 'partially_received' || req.status === 'received') && (
                                <button disabled={!canEdit || processingId === `receive-${req.id}`} onClick={() => onReceiveClick(req)} className="w-full inline-flex items-center justify-center gap-1.5 min-h-[44px] px-4 bg-amber-600 text-white text-xs font-bold rounded-xl hover:bg-amber-700 transition-all active:scale-95 shadow-2xs disabled:cursor-not-allowed disabled:opacity-50">
                                    <Package size={14} /> 
                                    {processingId === `receive-${req.id}` ? 'Receiving...' : 'Receive Material Intake'}
                                </button>
                            )}
                            {(req.status === 'received' && (req.received_quantity - req.transferred_quantity > 0)) && (
                                <button disabled={!canEdit || processingId === `transfer-${req.id}`} onClick={() => onTransferClick(req)} className="w-full inline-flex items-center justify-center gap-1.5 min-h-[44px] px-4 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 active:scale-95 shadow-2xs transition-all disabled:cursor-not-allowed disabled:opacity-50">
                                    <ArrowRight size={14} /> 
                                    {processingId === `transfer-${req.id}` ? 'Transferring...' : 'Transfer to Active Inventory'}
                                </button>
                            )}
                        </div>
                    </div>
                ))}
            </div>
            <div className="hidden overflow-x-auto sm:block">
                <table className="w-full min-w-[920px] text-left">
                    <thead>
                        <tr className="border-b border-stone-100 bg-stone-50/50">
                            <th className="px-4 py-3 text-[10px] font-bold text-stone-400 uppercase tracking-wider whitespace-nowrap">Request</th>
                            <th className="px-4 py-3 text-[10px] font-bold text-stone-400 uppercase tracking-wider whitespace-nowrap">Item & Requester</th>
                            <th className="px-4 py-3 text-[10px] font-bold text-stone-400 uppercase tracking-wider whitespace-nowrap">Order Qty</th>
                            <th className="px-4 py-3 text-[10px] font-bold text-stone-400 uppercase tracking-wider whitespace-nowrap">Intake Progress</th>
                            <th className="px-4 py-3 text-[10px] font-bold text-stone-400 uppercase tracking-wider whitespace-nowrap">Total Cost</th>
                            <th className="px-4 py-3 text-[10px] font-bold text-stone-400 uppercase tracking-wider whitespace-nowrap">Status</th>
                            <th className="px-4 py-3 text-[10px] font-bold text-stone-400 uppercase tracking-wider text-right whitespace-nowrap">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-stone-100/80">
                        {filteredRequests.map((req) => (
                            <tr key={req.id} className="group hover:bg-stone-50/60 transition-colors duration-150">
                                <td className="px-4 py-3.5 align-middle whitespace-nowrap"><span className="inline-flex items-center font-mono text-xs font-bold text-stone-600 bg-stone-100 px-2 py-1 rounded-lg border border-stone-200/70 shadow-2xs whitespace-nowrap">#{req.id}</span></td>
                                <td className="px-4 py-3.5 align-middle">
                                    <div className="flex items-center gap-1.5 flex-wrap">
                                        <p className="font-black text-stone-900 text-sm leading-snug">{req.supply?.name || 'Item'}</p>
                                        {req.urgency_level === 'immediate' && (<span className="inline-flex items-center text-[9px] font-extrabold uppercase tracking-widest text-rose-700 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded whitespace-nowrap">Urgent</span>)}
                                        {req.urgency_level === 'soon' && (<span className="inline-flex items-center text-[9px] font-extrabold uppercase tracking-widest text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded whitespace-nowrap">High Priority</span>)}
                                    </div>
                                    <p className="text-[11px] text-stone-500 font-medium mt-0.5">
                                        {req.supply?.category && <span className="text-stone-700 font-semibold">{req.supply.category} • </span>}
                                        By <span className="font-bold text-stone-700">{req.requester?.name || 'Store Owner'}</span>
                                        {req.needed_by_date && (<span className="text-stone-400 font-semibold ml-1.5">&bull; Needed by {req.needed_by_date}</span>)}
                                    </p>
                                </td>
                                <td className="px-4 py-3.5 align-middle whitespace-nowrap"><span className="text-sm font-black text-stone-900">{req.quantity}</span> <span className="text-xs text-stone-400 font-medium ml-1">{req.supply?.unit || 'pcs'}</span></td>
                                <td className="px-4 py-3.5 align-middle"><RequestDetailsCard request={req} isMobile={false} /></td>
                                <td className="px-4 py-3.5 align-middle whitespace-nowrap"><span className="text-sm font-black text-clay-700">{formatPeso(req.total_cost)}</span></td>
                                <td className="px-4 py-3.5 align-middle whitespace-nowrap">
                                    <div className="flex flex-col items-start gap-1">
                                        <StatusBadge status={req.status} />
                                        {req.status === 'rejected' && (req.active_revision || req.rejection_reason) && (
                                            <button type="button" onClick={() => setViewingRevisionRequest(req)} className="inline-flex items-center gap-1.5 text-[11px] font-bold text-clay-700 hover:text-clay-900 underline underline-offset-2 transition cursor-pointer mt-0.5">
                                                <span>View Feedback</span>
                                                {req.active_revision?.items?.length > 0 && (<span className="inline-flex items-center justify-center rounded-full bg-clay-100 text-clay-800 text-[10px] px-1.5 py-0.2 font-extrabold">{req.active_revision.items.length}</span>)}
                                            </button>
                                        )}
                                    </div>
                                </td>
                                <td className="px-4 py-3.5 align-middle text-right">
                                    <div className="flex items-center justify-end gap-1.5 flex-nowrap">
                                        {req.status === 'accounting_approved' && (
                                            <>
                                                <Link href={route('seller.supply-hub.index', { search: req.supply?.name })} className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-stone-900 text-white text-xs font-bold rounded-xl hover:bg-stone-800 transition-all active:scale-95 shadow-2xs min-h-[44px] sm:min-h-[36px]" title="Source on Supply Hub"><Store size={13} /> <span>Source</span></Link>
                                                <button disabled={!canEdit || processingId === `ordered-${req.id}`} onClick={() => onMarkOrdered(req)} className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-stone-200 text-stone-700 text-xs font-bold rounded-xl hover:bg-stone-50 transition-all active:scale-95 shadow-2xs disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] sm:min-h-[36px]" title="Mark as Ordered">
                                                    <Truck size={13} /> 
                                                    {processingId === `ordered-${req.id}` ? 'Updating...' : 'Mark Ordered'}
                                                </button>
                                            </>
                                        )}
                                        {(req.status === 'ordered' || req.status === 'partially_received' || req.status === 'received') && (
                                            <button disabled={!canEdit || processingId === `receive-${req.id}`} onClick={() => onReceiveClick(req)} className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-600 text-white text-xs font-bold rounded-xl hover:bg-amber-700 transition-all active:scale-95 shadow-2xs disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] sm:min-h-[36px]">
                                                <Package size={13} /> 
                                                <span>Receive</span>
                                            </button>
                                        )}
                                        {(req.status === 'received' && (req.received_quantity - req.transferred_quantity > 0)) && (
                                            <button disabled={!canEdit || processingId === `transfer-${req.id}`} onClick={() => onTransferClick(req)} className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 transition-all active:scale-95 shadow-2xs disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] sm:min-h-[36px]">
                                                <ArrowRight size={13} /> 
                                                <span>Transfer</span>
                                            </button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <SlideOverDrawer show={Boolean(viewingRevisionRequest)} onClose={() => setViewingRevisionRequest(null)} title={`Restock Request #${viewingRevisionRequest?.id || ''}`} subtitle={viewingRevisionRequest?.supply?.name ? `${viewingRevisionRequest.supply.name} • ${viewingRevisionRequest.quantity} ${viewingRevisionRequest.supply.unit || 'units'}` : 'Revision Details'} widthClass="max-w-lg">
                {viewingRevisionRequest && (
                    <div className="space-y-4">
                        <div className="rounded-xl border border-stone-200/90 bg-stone-50/70 p-3.5 space-y-2.5">
                            <div className="flex items-center justify-between text-xs"><span className="text-stone-500 font-medium">Status</span> <StatusBadge status={viewingRevisionRequest.status} /></div>
                            <div className="flex items-center justify-between text-xs"><span className="text-stone-500 font-medium">Material Supply</span> <span className="font-bold text-stone-900">{viewingRevisionRequest.supply?.name || 'Item'}</span></div>
                            <div className="flex items-center justify-between text-xs"><span className="text-stone-500 font-medium">Quantity Requested</span> <span className="font-bold text-stone-900">{viewingRevisionRequest.quantity} {viewingRevisionRequest.supply?.unit || 'pcs'}</span></div>
                            <div className="flex items-center justify-between text-xs"><span className="text-stone-500 font-medium">Total Cost</span> <span className="font-bold text-clay-700">{formatPeso(viewingRevisionRequest.total_cost)}</span></div>
                        </div>
                        <div><h4 className="text-xs font-bold uppercase tracking-wider text-stone-500 mb-2">Reviewer Feedback</h4> <RevisionFeedbackBanner revision={viewingRevisionRequest.active_revision} fallbackReason={viewingRevisionRequest.rejection_reason} title="Revision Requested" variant="rose" /></div>
                    </div>
                )}
            </SlideOverDrawer>
        </>
    );
}