import React from 'react';
import { CreditCard, ArrowLeft, CheckCircle2, Wallet, Store, MapPin, ShieldCheck, Phone, AlertTriangle } from 'lucide-react';
import InputLabel from '@/Components/InputLabel';
import InputError from '@/Components/InputError';
import TextInput from '@/Components/TextInput';
export default function PaymentStep({ data, setData, errors, submit, processing, setStep, flaggedKeys = new Set(), addressedKeys = new Set(), highlightedKey = null, revisionNotes = {}, hasActiveRevision = false }) {
    React.useEffect(() => {
        const errorKeys = Object.keys(errors);
        if (errorKeys.length > 0) {
            for (const key of errorKeys) {
                const element = document.getElementById(key) || document.getElementsByName(key)[0];
                if (element) {
                    element.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    element.focus();
                    break;
                }
            }
        }
    }, [errors]);
    const methods = [
        { id: 'GCash', name: 'GCash', badge: 'E-Wallet', description: 'Direct payouts to your 11-digit GCash mobile number.', colorClass: 'text-blue-600' },
        { id: 'Maya', name: 'Maya', badge: 'E-Wallet', description: 'Direct deposits to your Maya digital wallet account.', colorClass: 'text-emerald-600' },
    ];
    const maskAccountNumber = (num) => {
        if (!num) return '';
        const clean = String(num).trim();
        if (clean.length < 7) return clean;
        return clean.substring(0, 4) + ' •••• ' + clean.substring(clean.length - 3);
    };
    return (
        <form onSubmit={submit} className="p-4 sm:p-8 md:p-10">
            <div className="mb-5 sm:mb-6 flex items-center justify-between gap-3">
                <div className="flex items-center gap-2.5 sm:gap-3"><div className="flex h-9 w-9 sm:h-11 sm:w-11 items-center justify-center rounded-xl bg-clay-50 border border-clay-200 text-clay-700 shadow-xs shrink-0"> <CreditCard className="w-4 h-4 sm:w-5 sm:h-5" strokeWidth={2} /></div>
                    <div><h2 className="text-lg sm:text-xl font-bold text-stone-900 tracking-tight">Payout Details</h2> <p className="text-xs text-stone-500 hidden sm:block">Configure where earnings from your sales are deposited.</p></div>
                </div>
                <span className="text-[11px] font-bold text-stone-400 uppercase tracking-wider sm:hidden">Step 3 of 3</span>
            </div>
            <div className="space-y-4 sm:space-y-6">
                {hasActiveRevision && flaggedKeys.has('payout_info') && (() => {
                    const payoutDone = addressedKeys.has('payout_info');
                    return (
                        <div className={`rounded-xl border p-3.5 text-xs space-y-1 transition-colors ${
                            payoutDone
                                ? 'border-emerald-300 bg-emerald-50/80 text-emerald-950'
                                : 'border-amber-300 bg-amber-50/80 text-amber-950'
                        }`}>
                            <p className="font-bold flex items-center gap-1.5">
                                {payoutDone ? (
                                    <CheckCircle2 size={14} className="text-emerald-700 shrink-0" />
                                ) : (
                                    <AlertTriangle size={14} className="text-amber-700 shrink-0" />
                                )}
                                <span>{payoutDone ? 'Payout Details Updated' : 'Payout Details Need Revision'}</span>
                            </p>
                            {revisionNotes.payout_info && (<p className="text-[11px] pl-5">{revisionNotes.payout_info}</p>)}
                        </div>
                    );
                })()}
                <div data-revision-target="payout_info" className={`scroll-mt-20 space-y-4 sm:space-y-6 rounded-2xl p-2.5 -m-2.5 transition-all duration-300 ${ highlightedKey === 'payout_info' ? 'ring-2 ring-clay-500 bg-clay-50/35' : '' }`}>
                <div>
                    <InputLabel value="Select Payout Method *" className="mb-2" />
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        {methods.map((method) => {
                            const isSelected = data.payout_method === method.id;
                            return (
                                <button key={method.id} type="button" onClick={() => setData('payout_method', method.id)} className={`relative flex flex-col justify-between rounded-xl border p-4 text-left transition-all ${ isSelected ? 'border-clay-600 bg-clay-50/30 ring-1 ring-clay-600 shadow-xs' : 'border-stone-200 bg-white hover:border-stone-300 hover:bg-stone-50/30 cursor-pointer' }`}>
                                    <div className="flex items-center justify-between mb-2">
                                        <div className="flex items-center gap-2"><Wallet size={16} className={isSelected ? 'text-clay-600' : 'text-stone-400'} /> <span className="text-sm font-bold text-stone-900">{method.name}</span></div>
                                        <span className={`rounded-md px-1.5 py-0.5 text-[10px] font-bold ${
                                            isSelected
                                                ? 'bg-clay-100 text-clay-800'
                                                : 'bg-stone-100 text-stone-600'
                                        }`}>
                                            {method.badge}
                                        </span>
                                    </div>
                                    <p className="text-[11px] text-stone-500 leading-normal">{method.description}</p>
                                </button>
                            );
                        })}
                    </div>
                    <InputError message={errors.payout_method} className="mt-2" />
                </div>
                <div>
                    <InputLabel htmlFor="payout_account_name" value="Account Name *" />
                    <div className="mt-1"><TextInput id="payout_account_name" value={data.payout_account_name} onChange={(e) => setData('payout_account_name', e.target.value)} placeholder="Full name registered on your e-wallet" /></div>
                    <p className="mt-1.5 text-xs text-stone-500">The full name registered on your GCash or Maya account.</p>
                    <InputError message={errors.payout_account_name} className="mt-2" />
                </div>
                <div>
                    <InputLabel htmlFor="payout_account_number" value={data.payout_method?.toLowerCase() === 'maya' ? 'Maya Mobile Number *' : 'GCash Mobile Number *'} />
                    <div className="mt-1"><TextInput id="payout_account_number" value={data.payout_account_number} onChange={(e) => setData('payout_account_number', e.target.value)} placeholder="09XX XXX XXXX (11 digits)" icon={Phone} /></div>
                    <p className="mt-1.5 text-xs text-stone-500">Standard Philippine 11-digit mobile number starting with 09.</p>
                    <InputError message={errors.payout_account_number} className="mt-2" />
                </div>
                </div>
                <div className="pt-2">
                    <div className="rounded-2xl border border-stone-200 bg-stone-50/50 p-5">
                        <h3 className="text-xs font-bold uppercase tracking-wider text-stone-600 mb-3 flex items-center gap-2"><ShieldCheck size={15} className="text-stone-400" /> Application Summary</h3>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div className="flex items-start gap-2.5"><Store size={14} className="mt-0.5 text-clay-600 shrink-0" /> <div><span className="font-semibold text-stone-900">{data.shop_name || 'Shop Name'}</span> <p className="text-stone-500">{data.phone_number || 'No contact specified'}</p></div></div>
                            <div className="flex items-start gap-2.5"><MapPin size={14} className="mt-0.5 text-clay-600 shrink-0" /> <div><span className="font-semibold text-stone-900">{data.city || 'Location'}</span> <p className="text-stone-500 truncate">{data.barangay ? `${data.barangay}, ` : ''}{data.region || 'Region'}</p></div></div>
                            <div className="flex items-start gap-2.5"><ShieldCheck size={14} className="mt-0.5 text-clay-600 shrink-0" /> <div><span className="font-semibold text-stone-900">Verification Credentials</span> <p className="text-stone-500">Permit, DTI, Valid ID, and TIN ready</p></div></div>
                            <div className="flex items-start gap-2.5"><CreditCard size={14} className="mt-0.5 text-clay-600 shrink-0" /> <div><span className="font-semibold text-stone-900">{data.payout_method || 'GCash'} Payout</span> <p className="text-stone-500">{maskAccountNumber(data.payout_account_number) || 'Pending number'}</p></div></div>
                        </div>
                    </div>
                </div>
            </div>
            <div className="mt-8 sm:mt-10 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-stone-100 pt-5 sm:pt-6">
                <button type="button" onClick={() => setStep(2)} className="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl border border-stone-200 px-5 py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 active:bg-stone-100 cursor-pointer min-h-[44px]">
                    <ArrowLeft size={16} />
                    <span>Back to Documents</span>
                </button>
                <button type="submit" disabled={processing} className="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-clay-600 px-7 py-3 text-sm font-semibold text-white shadow-xs transition hover:bg-clay-700 active:bg-clay-800 disabled:opacity-50 cursor-pointer min-h-[44px]">
                    <span>{processing ? 'Submitting Application...' : 'Complete & Submit Application'}</span>
                    <CheckCircle2 size={16} />
                </button>
            </div>
        </form>
    );
}