import React, { useState } from 'react';
import { Zap, Crown, Sparkles, CheckCircle2, Plus, Trash2, RotateCcw, Users, Package, Tag, Layers, Settings as SettingsIcon, ToggleLeft, ToggleRight, HelpCircle, Gift, Calendar, Percent } from 'lucide-react';
import { DEFAULT_AVAILABLE_MODULES } from './subscriptionModulesConfig';
export default function SubscriptionTiers({ data, setData, errors, availableModules = [] }) {
    const modulesCatalog = availableModules.length > 0 ? availableModules : DEFAULT_AVAILABLE_MODULES;
    const [newFeatureInputs, setNewFeatureInputs] = useState({ free: '', premium: '', super_premium: '' });
    const [searchFilter, setSearchFilter] = useState('');
    const plans = [
        {
            id: 'free',
            name: 'Basic',
            icon: Zap,
            colorName: 'stone',
            badgeKey: 'tier_free_badge',
            descKey: 'tier_free_description',
            priceKey: 'tier_free_price',
            limitKey: 'tier_free_limit',
            staffKey: 'tier_free_staff_limit',
            modulesKey: 'tier_free_modules',
            labelsKey: 'tier_free_feature_labels',
            customFeaturesKey: 'tier_free_custom_features',
            cardClass: 'border-stone-200 bg-white shadow-sm hover:border-stone-300',
            iconClass: 'bg-stone-100 text-stone-700 border border-stone-200',
            badgeClass: 'bg-stone-100 text-stone-700 border border-stone-200',
            checkColor: 'text-stone-500',
            switchActiveClass: 'bg-stone-900',
            panelBg: 'bg-stone-50/70 border-stone-200/70',
            inputFocus: 'focus:border-stone-400 focus:ring-stone-300',
        },
        {
            id: 'premium',
            name: 'Premium',
            icon: Crown,
            colorName: 'amber',
            badgeKey: 'tier_premium_badge',
            descKey: 'tier_premium_description',
            priceKey: 'tier_premium_price',
            limitKey: 'tier_premium_limit',
            staffKey: 'tier_premium_staff_limit',
            modulesKey: 'tier_premium_modules',
            labelsKey: 'tier_premium_feature_labels',
            customFeaturesKey: 'tier_premium_custom_features',
            cardClass: 'border-amber-200/80 bg-white shadow-sm ring-1 ring-amber-100 hover:border-amber-300',
            iconClass: 'bg-gradient-to-br from-amber-400 to-amber-600 text-white shadow-sm',
            badgeClass: 'bg-amber-50 text-amber-800 border border-amber-200',
            checkColor: 'text-amber-600',
            switchActiveClass: 'bg-amber-600',
            panelBg: 'bg-amber-50/40 border-amber-200/60',
            inputFocus: 'focus:border-amber-400 focus:ring-amber-300',
        },
        {
            id: 'super_premium',
            name: 'Elite',
            icon: Sparkles,
            colorName: 'violet',
            badgeKey: 'tier_super_premium_badge',
            descKey: 'tier_super_premium_description',
            priceKey: 'tier_super_premium_price',
            limitKey: 'tier_super_premium_limit',
            staffKey: 'tier_super_premium_staff_limit',
            modulesKey: 'tier_super_premium_modules',
            labelsKey: 'tier_super_premium_feature_labels',
            customFeaturesKey: 'tier_super_premium_custom_features',
            cardClass: 'border-violet-200/80 bg-white shadow-sm ring-1 ring-violet-100 hover:border-violet-300',
            iconClass: 'bg-gradient-to-br from-violet-500 to-indigo-600 text-white shadow-sm',
            badgeClass: 'bg-violet-50 text-violet-800 border border-violet-200',
            checkColor: 'text-violet-600',
            switchActiveClass: 'bg-violet-600',
            panelBg: 'bg-violet-50/40 border-violet-200/60',
            inputFocus: 'focus:border-violet-400 focus:ring-violet-300',
        },
    ];
    const isModuleActive = (plan, moduleId) => {
        const modules = data[plan.modulesKey] || {};
        if (modules[moduleId] !== undefined) { return Boolean(modules[moduleId]); }
        const meta = modulesCatalog.find(m => m.id === moduleId);
        return Boolean(meta?.defaults?.[plan.id]);
    };
    const toggleModule = (plan, moduleId) => {
        const currentActive = isModuleActive(plan, moduleId);
        const currentModules = { ...(data[plan.modulesKey] || {}) };
        currentModules[moduleId] = !currentActive;
        setData(plan.modulesKey, currentModules);
    };
    const getModuleLabel = (plan, module) => {
        const labels = data[plan.labelsKey] || {};
        if (labels[module.id] && String(labels[module.id]).trim() !== '') { return labels[module.id]; }
        return module.default_name;
    };
    const handleLabelChange = (plan, moduleId, value) => {
        const currentLabels = { ...(data[plan.labelsKey] || {}) };
        currentLabels[moduleId] = value;
        setData(plan.labelsKey, currentLabels);
    };
    const handleAddCustomPerk = (planId, customKey) => {
        const text = (newFeatureInputs[planId] || '').trim();
        if (!text) return;
        const currentList = Array.isArray(data[customKey]) ? [...data[customKey]] : [];
        currentList.push(text);
        setData(customKey, currentList);
        setNewFeatureInputs((prev) => ({ ...prev, [planId]: '' }));
    };
    const handleRemoveCustomPerk = (customKey, index) => {
        const currentList = Array.isArray(data[customKey]) ? [...data[customKey]] : [];
        currentList.splice(index, 1);
        setData(customKey, currentList);
    };
    const handleEditCustomPerk = (customKey, index, value) => {
        const currentList = Array.isArray(data[customKey]) ? [...data[customKey]] : [];
        currentList[index] = value;
        setData(customKey, currentList);
    };
    const handleResetPlan = (plan) => {
        const defaultModules = {};
        const defaultLabels = {};
        modulesCatalog.forEach((m) => {
            defaultModules[m.id] = Boolean(m.defaults?.[plan.id]);
            defaultLabels[m.id] = m.default_name;
        });
        setData((prev) => ({ ...prev, [plan.modulesKey]: defaultModules, [plan.labelsKey]: defaultLabels, [plan.customFeaturesKey]: [] }));
    };
    return (
        <div className="space-y-6">
            <div className="rounded-[1.75rem] border border-amber-200/90 bg-gradient-to-br from-amber-50/60 via-white to-stone-50 p-6 shadow-sm space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-amber-200/60 pb-4">
                    <div className="flex items-center gap-3"><div className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-amber-600 text-white shadow-sm"> <Gift className="h-5 w-5" /></div>
                        <div>
                            <h3 className="text-base font-black text-stone-900 tracking-tight flex items-center gap-2"><span>Introductory Free Trial & Annual Billing Policy</span> <span className="text-[10px] uppercase font-extrabold bg-amber-100 text-amber-800 px-2 py-0.5 rounded-full border border-amber-200">Adviser Directives</span></h3>
                            <p className="text-xs text-stone-500 font-medium">Configure the 14-day introductory full-access trial for newly approved artisan accounts and the annual billing commitment discount.</p>
                        </div>
                    </div>
                </div>
                <div className="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div className="space-y-1.5 bg-white p-4 rounded-2xl border border-stone-200 shadow-2xs">
                        <label className="block text-xs font-bold text-stone-800 flex items-center gap-1.5"><Calendar size={14} className="text-amber-600" /> <span>New Artisan Free Trial</span></label>
                        <div className="flex items-center gap-2">
                            <input type="number" min="0" max="90" value={data.subscription_trial_days ?? 14} onChange={(e) => setData('subscription_trial_days', Math.max(0, parseInt(e.target.value) || 0))} className="w-24 rounded-xl border-stone-200 bg-stone-50 text-xs font-bold text-stone-900 focus:border-amber-500 focus:ring-1 focus:ring-amber-500" />
                            <span className="text-xs font-semibold text-stone-600">Days</span>
                        </div>
                        <p className="text-[11px] text-stone-500 font-medium leading-relaxed">Full premium perks granted on new artisan approval. Downgrades to Basic upon expiration unless upgraded. Set to 0 to disable.</p>
                    </div>
                    <div className="space-y-1.5 bg-white p-4 rounded-2xl border border-stone-200 shadow-2xs">
                        <label className="block text-xs font-bold text-stone-800 flex items-center gap-1.5"><Percent size={14} className="text-emerald-600" /> <span>Annual Commitment Discount</span></label>
                        <div className="flex items-center gap-2">
                            <input type="number" min="0" max="90" step="1" value={data.subscription_annual_discount ?? 20} onChange={(e) => setData('subscription_annual_discount', Math.max(0, parseFloat(e.target.value) || 0))} className="w-24 rounded-xl border-stone-200 bg-stone-50 text-xs font-bold text-stone-900 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500" />
                            <span className="text-xs font-semibold text-stone-600">% Off</span>
                        </div>
                        <p className="text-[11px] text-stone-500 font-medium leading-relaxed">Discount rate applied when artisans select Yearly billing on the subscription upgrade screen.</p>
                    </div>
                    <div className="space-y-2 bg-stone-900 text-white p-4 rounded-2xl shadow-sm flex flex-col justify-between">
                        <div>
                            <span className="text-[10px] font-black uppercase tracking-wider text-amber-400 block">Calculated Annual Checkouts</span>
                            <div className="mt-2 space-y-1 text-xs">
                                <div className="flex items-center justify-between"><span className="text-stone-300">Premium Annual:</span> <span className="font-bold text-white font-mono">₱{Math.round((Number(data.tier_premium_price) || 199) * 12 * (1 - (Number(data.subscription_annual_discount) || 20) / 100)).toLocaleString()}/yr</span></div>
                                <div className="flex items-center justify-between"><span className="text-stone-300">Elite Annual:</span> <span className="font-bold text-white font-mono">₱{Math.round((Number(data.tier_super_premium_price) || 399) * 12 * (1 - (Number(data.subscription_annual_discount) || 20) / 100)).toLocaleString()}/yr</span></div>
                            </div>
                        </div>
                        <span className="text-[10px] text-stone-400 font-mono">Auto-syncs with PayMongo checkout API</span>
                    </div>
                </div>
            </div>
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                {plans.map((plan) => {
                    const PlanIcon = plan.icon;
                    const customFeatures = Array.isArray(data[plan.customFeaturesKey]) ? data[plan.customFeaturesKey] : [];
                    const activeModulesCount = modulesCatalog.filter(m => isModuleActive(plan, m.id)).length;
                    return (
                        <div key={plan.id} className={`flex flex-col rounded-[1.75rem] border p-6 transition-all duration-200 ${plan.cardClass}`}>
                            <div className="flex items-start justify-between gap-3 mb-4">
                                <div className="flex items-center gap-3">
                                    <div className={`inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl ${plan.iconClass}`}><PlanIcon className="h-5 w-5" /></div>
                                    <div><h3 className="text-xl font-black tracking-tight text-stone-900 leading-tight">{plan.name}</h3> <span className={`inline-block text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full mt-1 ${plan.badgeClass}`}>{data[plan.badgeKey] || (plan.id === 'free' ? 'Foundational' : plan.id === 'premium' ? 'Most Popular' : 'Full Access')}</span></div>
                                </div>
                                <button type="button" onClick={() => handleResetPlan(plan)} className="inline-flex items-center gap-1 text-[10px] font-bold text-stone-400 hover:text-stone-700 transition cursor-pointer p-1 rounded-lg hover:bg-stone-100" title="Restore recommended default modules & labels">
                                    <RotateCcw size={11} />
                                    <span>Reset</span>
                                </button>
                            </div>
                            <div className="space-y-2 mb-4">
                                <div>
                                    <label className="block text-[10px] font-bold text-stone-600 uppercase tracking-wider mb-1 flex items-center gap-1"><Tag size={11} className="text-stone-400" /> <span>Badge Label / Tagline</span></label>
                                    <input type="text" value={data[plan.badgeKey] ?? ''} onChange={(e) => setData(plan.badgeKey, e.target.value)} placeholder="e.g. Foundational, Most Popular..." className={`w-full rounded-xl border border-stone-200 bg-stone-50/50 py-1.5 px-3 text-xs text-stone-900 font-semibold ${plan.inputFocus}`} />
                                </div>
                                <div>
                                    <label className="block text-[10px] font-bold text-stone-600 uppercase tracking-wider mb-1">Plan Summary Description</label>
                                    <textarea rows={2} value={data[plan.descKey] ?? ''} onChange={(e) => setData(plan.descKey, e.target.value)} placeholder="Short overview of what this plan delivers..." className={`w-full rounded-xl border border-stone-200 bg-stone-50/50 py-1.5 px-3 text-xs text-stone-800 resize-none ${plan.inputFocus}`} />
                                </div>
                            </div>
                            <div className={`rounded-2xl border p-4 mb-5 ${plan.panelBg}`}>
                                <div className="text-[9px] font-black text-stone-400 uppercase tracking-wider flex items-center gap-1.5 mb-2.5"><Layers size={11} /> <span>Pricing & Capacity Quotas</span></div>
                                <div className="space-y-2">
                                    <div className="flex items-center justify-between gap-3 bg-white border border-stone-200/80 rounded-xl px-3 py-2 shadow-2xs">
                                        <div className="flex items-center gap-2 min-w-0"><div className="w-6 h-6 rounded-lg bg-stone-100 flex items-center justify-center text-stone-700 font-black text-[11px] shrink-0"> ₱</div>
                                            <div><p className="text-xs font-bold text-stone-800 leading-tight">Monthly Price</p> <p className="text-[10px] text-stone-400 leading-tight">Subscription billing</p></div>
                                        </div>
                                        {plan.priceKey ? (
                                            <div className="flex items-center gap-1.5 shrink-0">
                                                <span className="text-xs font-bold text-stone-400">₱</span>
                                                <input type="number" min="0" step="1" value={data[plan.priceKey] ?? ''} onChange={(e) => setData(plan.priceKey, e.target.value)} className={`w-20 rounded-lg border border-stone-200 bg-stone-50/70 py-1 px-2 text-xs font-bold text-stone-900 text-right [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none ${plan.inputFocus}`} placeholder="0" />
                                                <span className="text-[10px] font-bold text-stone-400">/ mo</span>
                                            </div>
                                        ) : (
                                            <span className="inline-flex items-center px-2 py-0.5 rounded-md bg-stone-100 text-stone-600 text-[11px] font-bold border border-stone-200/60">Free (₱0)</span>
                                        )}
                                    </div>
                                    <div className="flex items-center justify-between gap-3 bg-white border border-stone-200/80 rounded-xl px-3 py-2 shadow-2xs">
                                        <div className="flex items-center gap-2 min-w-0"><div className="w-6 h-6 rounded-lg bg-stone-100 flex items-center justify-center text-stone-600 shrink-0"> <Package size={13} /></div>
                                            <div><p className="text-xs font-bold text-stone-800 leading-tight">Active Products</p> <p className="text-[10px] text-stone-400 leading-tight">Max live listings</p></div>
                                        </div>
                                        <div className="flex items-center gap-1.5 shrink-0">
                                            <input type="number" min="1" step="1" value={data[plan.limitKey] ?? ''} onChange={(e) => setData(plan.limitKey, e.target.value)} className={`w-16 rounded-lg border border-stone-200 bg-stone-50/70 py-1 px-2 text-xs font-bold text-stone-900 text-right [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none ${plan.inputFocus}`} placeholder="3" />
                                            <span className="text-[10px] font-bold text-stone-400 w-10">items</span>
                                        </div>
                                    </div>
                                    <div className="flex items-center justify-between gap-3 bg-white border border-stone-200/80 rounded-xl px-3 py-2 shadow-2xs">
                                        <div className="flex items-center gap-2 min-w-0"><div className="w-6 h-6 rounded-lg bg-stone-100 flex items-center justify-center text-stone-600 shrink-0"> <Users size={13} /></div>
                                            <div><p className="text-xs font-bold text-stone-800 leading-tight">Staff Accounts</p> <p className="text-[10px] text-stone-400 leading-tight">Team login seats</p></div>
                                        </div>
                                        <div className="flex items-center gap-1.5 shrink-0">
                                            <input type="number" min="0" step="1" value={data[plan.staffKey] ?? ''} onChange={(e) => setData(plan.staffKey, e.target.value)} className={`w-16 rounded-lg border border-stone-200 bg-stone-50/70 py-1 px-2 text-xs font-bold text-stone-900 text-right [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none ${plan.inputFocus}`} placeholder="0" />
                                            <span className="text-[10px] font-bold text-stone-400 w-10">seats</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div className="space-y-3 mb-5">
                                <div className="flex items-center justify-between border-b border-stone-100 pb-2">
                                    <div className="flex items-center gap-1.5"><SettingsIcon size={12} className="text-stone-400" /> <span className="text-[10px] font-black text-stone-700 uppercase tracking-wider">Included System Modules ({activeModulesCount}/{modulesCatalog.length})</span></div>
                                    <span className="text-[9px] font-bold text-stone-400">Toggle & Rename</span>
                                </div>
                                <div className="space-y-2 max-h-[360px] overflow-y-auto pr-1 overscroll-contain divide-y divide-stone-100">
                                    {modulesCatalog.map((module) => {
                                        const active = isModuleActive(plan, module.id);
                                        const currentLabel = getModuleLabel(plan, module);
                                        return (
                                            <div key={module.id} className={`pt-2.5 pb-2.5 first:pt-1 rounded-xl transition-all ${ active ? 'bg-transparent' : 'opacity-60 hover:opacity-100' }`}>
                                                <div className="flex items-center justify-between gap-2.5">
                                                    <button type="button" onClick={() => toggleModule(plan, module.id)} className={`relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none ${ active ? plan.switchActiveClass : 'bg-stone-200' }`} aria-label={`Toggle ${module.default_name}`}>
                                                        <span className={`pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-sm ring-0 transition duration-200 ease-in-out ${ active ? 'translate-x-4' : 'translate-x-0' }`} />
                                                    </button>
                                                    <div className="flex-1 min-w-0">
                                                        <input type="text" value={currentLabel} disabled={!active} onChange={(e) => handleLabelChange(plan, module.id, e.target.value)} className={`w-full text-xs font-bold rounded-lg border py-1 px-2 transition ${ active ? 'text-stone-900 border-transparent hover:border-stone-200 focus:border-stone-400 bg-stone-50/50 focus:bg-white' : 'text-stone-400 border-transparent bg-transparent cursor-not-allowed line-through' }`} />
                                                    </div>
                                                    <span className="text-[9px] font-bold text-stone-400 shrink-0 uppercase tracking-wider px-1.5 py-0.5 rounded bg-stone-100">{module.category.split(' ')[0]}</span>
                                                </div>
                                                <p className="text-[10px] text-stone-500 font-medium pl-11 mt-1 leading-snug">{module.description}</p>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                            <div className="pt-3 border-t border-stone-100 flex-1 flex flex-col space-y-3">
                                <div className="flex items-center justify-between"><span className="text-[10px] font-black text-stone-600 uppercase tracking-wider">Extra Perks & Highlights ({customFeatures.length})</span></div>
                                {customFeatures.length > 0 && (
                                    <ul className="space-y-2 max-h-40 overflow-y-auto pr-1">
                                        {customFeatures.map((perk, idx) => (
                                            <li key={idx} className="flex items-center gap-2 group">
                                                <CheckCircle2 className={`h-3.5 w-3.5 shrink-0 ${plan.checkColor}`} />
                                                <input type="text" value={perk} onChange={(e) => handleEditCustomPerk(plan.customFeaturesKey, idx, e.target.value)} className="flex-1 rounded-lg border border-transparent hover:border-stone-200 focus:border-stone-400 bg-stone-50/60 focus:bg-white py-1 px-2 text-xs text-stone-800 font-medium transition" />
                                                <button type="button" onClick={() => handleRemoveCustomPerk(plan.customFeaturesKey, idx)} className="text-stone-300 hover:text-red-500 p-1 transition opacity-60 group-hover:opacity-100 cursor-pointer" title="Remove this perk">
                                                    <Trash2 size={13} />
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <div className="flex items-center gap-2 mt-auto">
                                    <input
                                        type="text"
                                        placeholder="Add custom plan highlight..."
                                        value={newFeatureInputs[plan.id] || ''}
                                        onChange={(e) => setNewFeatureInputs((prev) => ({ ...prev, [plan.id]: e.target.value }))}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                handleAddCustomPerk(plan.id, plan.customFeaturesKey);
                                            }
                                        }}
                                        className="flex-1 rounded-xl border border-stone-200 bg-stone-50/60 py-1.5 px-3 text-xs text-stone-800 placeholder-stone-400 focus:bg-white focus:border-stone-400 focus:ring-1 focus:ring-stone-200 transition"
                                    />
                                    <button type="button" onClick={() => handleAddCustomPerk(plan.id, plan.customFeaturesKey)} className="inline-flex items-center gap-1 px-3 py-1.5 bg-stone-900 hover:bg-stone-800 text-white rounded-xl text-xs font-bold transition active:scale-95 cursor-pointer shrink-0">
                                        <Plus size={13} />
                                        <span>Add</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}