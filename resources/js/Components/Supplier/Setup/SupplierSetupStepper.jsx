import React from 'react';
import { MapPin, ShieldCheck, Clock } from 'lucide-react';
import StepPill from '@/Pages/Auth/Partials/StepPill';

export default function SupplierSetupStepper({
    currentStep,
    setCurrentStep,
    isStepOneValid,
    hasCoreDocuments,
}) {
    return (
        <div className="mb-6 sm:mb-8">
            {/* Mobile Segmented Progress Bar */}
            <div className="sm:hidden">
                <div className="grid grid-cols-2 gap-2">
                    {[
                        { num: 1, label: 'Warehouse' },
                        { num: 2, label: 'Documents' },
                    ].map((s) => {
                        const isCurrent = currentStep === s.num;
                        const isPast = currentStep > s.num;
                        const canNavigate = isPast || (s.num === 2 && isStepOneValid);
                        const isDone = s.num === 1 ? isStepOneValid : hasCoreDocuments;

                        return (
                            <button
                                key={s.num}
                                type="button"
                                disabled={!canNavigate}
                                onClick={canNavigate ? () => setCurrentStep(s.num) : undefined}
                                className={`flex flex-col gap-1.5 p-2 rounded-xl border text-left transition-all ${
                                    isCurrent
                                        ? 'bg-clay-50/90 border-clay-300 ring-1 ring-clay-300/40 shadow-2xs'
                                        : canNavigate
                                            ? 'bg-white border-stone-200 hover:bg-stone-50 cursor-pointer shadow-2xs'
                                            : 'bg-stone-50/50 border-stone-200/60 opacity-60 cursor-default'
                                }`}
                            >
                                <div className="flex items-center justify-between gap-1">
                                    <div className="flex items-center gap-1.5 min-w-0">
                                        <span
                                            className={`flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[10px] font-bold ${
                                                isDone
                                                    ? 'bg-emerald-600 text-white'
                                                    : isCurrent
                                                        ? 'bg-clay-600 text-white'
                                                        : 'bg-stone-200 text-stone-600'
                                            }`}
                                        >
                                            {isDone ? '✓' : s.num}
                                        </span>
                                        <span
                                            className={`text-xs font-bold truncate ${
                                                isCurrent ? 'text-clay-900' : 'text-stone-800'
                                            }`}
                                        >
                                            {s.label}
                                        </span>
                                    </div>
                                </div>
                                <div className="h-1 w-full rounded-full bg-stone-200/80 overflow-hidden">
                                    <div
                                        className={`h-full transition-all duration-300 ${
                                            isDone || isPast
                                                ? 'bg-emerald-600 w-full'
                                                : isCurrent
                                                    ? 'bg-clay-600 w-full'
                                                    : 'w-0'
                                        }`}
                                    />
                                </div>
                            </button>
                        );
                    })}
                </div>
            </div>

            {/* Desktop Step Pills */}
            <div className="hidden sm:flex justify-center">
                <div className="inline-flex items-center gap-1 rounded-2xl border border-stone-200 bg-white p-1.5 shadow-xs">
                    <StepPill
                        number={1}
                        icon={<MapPin size={14} />}
                        label="Warehouse Location"
                        active={currentStep >= 1}
                        current={currentStep === 1}
                        stepResolved={isStepOneValid}
                        onClick={currentStep > 1 ? () => setCurrentStep(1) : undefined}
                    />
                    <div className={`h-0.5 w-8 shrink-0 transition-colors ${currentStep >= 2 ? 'bg-clay-600' : 'bg-stone-200'}`} />
                    <StepPill
                        number={2}
                        icon={<ShieldCheck size={14} />}
                        label="Business Documents"
                        active={currentStep >= 2}
                        current={currentStep === 2}
                        stepResolved={hasCoreDocuments}
                        onClick={isStepOneValid && currentStep !== 2 ? () => setCurrentStep(2) : undefined}
                    />
                    <div className="h-0.5 w-8 shrink-0 bg-stone-200" />
                    <StepPill
                        icon={<Clock size={14} />}
                        label="Verification Review"
                        active={false}
                        current={false}
                    />
                </div>
            </div>
        </div>
    );
}
