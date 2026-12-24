import React from 'react';
import { router } from '@inertiajs/react';
import { ArrowLeft, Clock3, Send } from 'lucide-react';
import RevisionFeedbackBanner from '@/Components/Common/RevisionFeedbackBanner';
const shortDateTime = (value) => value ? new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(value)) : '-';
export default function PayrollHeroHeader({ payroll }) {
    const isDraft = payroll?.status === 'Draft';
    const isPaid = payroll?.status === 'Paid';
    const isPending = payroll?.status === 'Pending';
    const isDeclined = payroll?.status === 'Rejected' || payroll?.status === 'Declined';
    const [submitting, setSubmitting] = React.useState(false);
    const handleBack = () => {
        if (typeof window !== 'undefined' && window.history.length > 1) {
            window.history.back();
        } else {
            router.visit(route('hr.index', { tab: 'payroll' }));
        }
    };
    const handleSubmitForApproval = () => {
        if (!confirm('Submit this payroll run for owner accounting review?')) return;
        setSubmitting(true);
        router.post(route('hr.payroll.submit', payroll.id), {}, { preserveScroll: true, onFinish: () => setSubmitting(false) });
    };
    const statusBadge = () => {
        if (isPaid) {
            return (<span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"><span className="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Disbursed</span>);
        }
        if (isPending) {
            return (<span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200"><span className="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span> Pending Approval</span>);
        }
        if (isDeclined) {
            return (<span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200"><span className="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Declined</span>);
        }
        return (<span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-stone-100 text-stone-700 border border-stone-200"><span className="w-1.5 h-1.5 rounded-full bg-stone-400"></span> Draft</span>);
    };
    return (
        <div className="rounded-2xl border border-stone-200 bg-white p-5 shadow-2xs">
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2.5"><h1 className="text-xl font-bold tracking-tight text-stone-900 sm:text-2xl">{payroll?.month || 'Payroll Run'}</h1> <span className="font-mono text-xs font-bold text-stone-600 bg-stone-100 px-2 py-0.5 rounded-md border border-stone-200">{payroll?.run_number || `Payroll #${payroll?.id}`}</span> {statusBadge()}</div>
                    <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-stone-500">
                        <span>{payroll?.employee_count || 0} Employees</span>
                        <span>&bull;</span>
                        <span className="inline-flex items-center gap-1"><Clock3 size={12} className="text-stone-400" /> Created {shortDateTime(payroll?.created_at)}</span>
                        {payroll?.submitted_at && (
                            <>
                                <span>&bull;</span>
                                <span>Submitted {shortDateTime(payroll?.submitted_at)}</span>
                            </>
                        )}
                        {payroll?.requester?.name && (
                            <>
                                <span>&bull;</span>
                                <span>By {payroll?.requester?.name}</span>
                            </>
                        )}
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2 shrink-0 sm:pt-0.5">
                    {isDraft && (<button type="button" disabled={submitting} onClick={handleSubmitForApproval} className="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-clay-700 text-white text-xs font-bold hover:bg-clay-800 disabled:opacity-50 transition shadow-2xs cursor-pointer min-h-[38px]"><Send size={13} /> {submitting ? 'Submitting...' : 'Submit for Approval'}</button>)}
                    <button type="button" onClick={handleBack} className="inline-flex items-center gap-1.5 text-xs font-bold text-stone-700 hover:text-stone-900 transition cursor-pointer bg-stone-100 hover:bg-stone-200/80 px-3.5 py-2 rounded-xl border border-stone-200 min-h-[38px]" title="Back to previous page"><ArrowLeft size={14} /> Back</button>
                </div>
            </div>
            {payroll?.notes && (<div className="mt-3.5 pt-3.5 border-t border-stone-100 text-xs text-stone-600 leading-relaxed"><span className="font-semibold text-stone-700">Note:</span> {payroll.notes}</div>)}
            {(payroll?.active_revision || payroll?.rejection_reason) && (<div className="mt-3.5"><RevisionFeedbackBanner revision={payroll?.active_revision} fallbackReason={payroll?.rejection_reason} title="Payroll Revision / Decline Notes" variant="rose" /></div>)}
        </div>
    );
}