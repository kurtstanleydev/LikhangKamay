/* global route */
import React from "react";
import { usePage, Link } from "@inertiajs/react";
import Checkbox from "@/Components/Checkbox";
import WorkspaceEmptyState from "@/Components/WorkspaceEmptyState";
import { Settings, Plus, Trash2, Store, Crown, Sparkles } from "lucide-react";
export default function ProductFormRecipePanel({ data, setData, supplies = [], addRecipeItem, removeRecipeItem, updateRecipeItem, highlightedKey = null }) {
    const { sellerSubscription, auth } = usePage().props;
    const currentTierKey = sellerSubscription?.tierKey 
        || auth?.user?.premium_tier 
        || auth?.user?.subscription_tier 
        || 'free';
    const hasProcurementAccess = currentTierKey === 'premium' || currentTierKey === 'super_premium';
    return (
        <div className="space-y-6 animate-fadeIn">
            <div data-product-revision-target="materials_bom" className={`scroll-mt-6 rounded-2xl border border-stone-200 bg-white p-6 shadow-sm transition-all duration-300 ${ highlightedKey === "materials_bom" ? "ring-2 ring-clay-500 ring-offset-4 bg-clay-50/20" : "" }`}>
                <div className="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div><h3 className="text-sm font-bold text-gray-900 flex items-center gap-2"><Settings size={18} className="text-stone-400" /> Production Method</h3> <p className="mt-1 text-xs text-stone-500">Define how this product is made or sourced.</p></div>
                    <div className="flex bg-stone-100 p-1 rounded-xl shrink-0 w-fit select-none">
                        <button type="button" onClick={() => setData("production_method", "resell")} className={`px-4 py-2 rounded-lg text-xs font-bold transition min-h-[44px] ${data.production_method === "resell" ? "bg-white text-clay-700 shadow-sm" : "text-stone-500 hover:text-stone-700"}`}>
                            Ready-to-Sell
                        </button>
                        <button type="button" onClick={() => setData("production_method", "manufactured")} className={`px-4 py-2 rounded-lg text-xs font-bold transition min-h-[44px] ${data.production_method === "manufactured" ? "bg-white text-clay-700 shadow-sm" : "text-stone-500 hover:text-stone-700"}`}>
                            Crafted / Made with Materials
                        </button>
                    </div>
                </div>
                {data.production_method === "manufactured" ? (
                    hasProcurementAccess ? (
                        <div className="space-y-6">
                            <div className="flex items-center justify-between"><h4 className="text-xs font-bold text-stone-500 uppercase tracking-wider">Product Recipe (Materials Needed)</h4> <button type="button" onClick={addRecipeItem} className="flex items-center gap-1.5 text-xs font-bold text-clay-600 hover:text-clay-700 transition p-1"><Plus size={14} /> Add Material</button></div>
                            {data.recipes.length > 0 ? (
                                <div className="space-y-3">
                                    {data.recipes.map((item, idx) => (
                                        <div key={idx} className="flex flex-col sm:flex-row sm:items-center gap-3 border border-stone-100 p-3.5 rounded-2xl sm:border-0 sm:p-0 sm:rounded-none animate-fadeIn">
                                            <div className="flex-1">
                                                <select className="w-full rounded-xl border-gray-300 bg-white text-sm text-gray-900 focus:border-clay-500 focus:ring-clay-500 py-3 pl-4 pr-10 min-h-[44px]" value={item.supply_id} onChange={(e) => updateRecipeItem(idx, "supply_id", e.target.value)}>
                                                    <option value="" disabled>Select Material</option>
                                                    {supplies.map((s) => (
                                                        <option key={s.id} value={s.id}>{s.name} ({s.unit || "pcs"})</option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div className="flex items-center gap-3 justify-between sm:justify-start w-full sm:w-auto">
                                                <div className="w-24 sm:w-24 flex-1 sm:flex-none">
                                                    <input type="number" className="w-full rounded-xl border-gray-300 text-sm focus:border-clay-500 focus:ring-clay-500 py-3 px-4 min-h-[44px]" placeholder="Qty" value={item.quantity_required} onKeyDown={(e) => { if (e.key === '-') e.preventDefault(); }} onChange={(e) => updateRecipeItem(idx, "quantity_required", e.target.value.replace(/-/g, ""))} min="0.01" step="any" />
                                                </div>
                                                <button type="button" onClick={() => removeRecipeItem(idx)} className="text-stone-400 hover:text-rose-600 p-2 rounded-lg transition min-h-[44px] min-w-[44px] flex items-center justify-center shrink-0">
                                                    <Trash2 size={16} />
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <WorkspaceEmptyState icon={Settings} title="No materials added" description="Add materials from your supplies to define the recipe for this product." compact={true} />
                            )}
                            <div className="border-t border-stone-150 pt-4 flex flex-col gap-4">
                                <div className="flex items-center gap-3">
                                    <label className="flex items-center gap-3 cursor-pointer group">
                                        <Checkbox name="track_as_supply" checked={data.track_as_supply} onChange={(e) => setData("track_as_supply", e.target.checked)} />
                                        <div><span className="text-sm font-bold text-gray-700 transition group-hover:text-clay-600">Auto-Deduct Materials</span> <p className="text-xs text-gray-500">Deduct materials automatically when crafted goods are added to stock.</p></div>
                                    </label>
                                </div>
                            </div>
                        </div>
                    ) : (
                        <div className="rounded-2xl border border-stone-200 bg-stone-50/60 p-6 text-center space-y-4"><div className="mx-auto w-12 h-12 rounded-2xl bg-amber-50 border border-amber-200/80 flex items-center justify-center text-amber-700 shadow-2xs"> <Crown size={22} /></div>
                            <div className="max-w-md mx-auto space-y-1.5">
                                <div className="flex items-center justify-center gap-2 flex-wrap"><h4 className="text-sm font-bold text-stone-900">Material Recipes & Automatic Stock Deduction</h4> <span className="inline-flex items-center gap-1 text-[9px] font-black uppercase px-2 py-0.5 rounded-md bg-amber-100/80 text-amber-900 border border-amber-200/70 shadow-2xs">Premium & Elite Feature</span></div>
                                <p className="text-xs text-stone-500 leading-relaxed">Track the exact raw materials needed to craft each product. Material recipe tracking and automated supply deductions require a Premium or Elite subscription.</p>
                            </div>
                            <div className="pt-1"><Link href={route('seller.subscription')} className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold bg-stone-900 text-white hover:bg-stone-800 transition-all shadow-xs active:scale-[0.98]"><Sparkles size={14} className="text-amber-400" /> <span>Upgrade Plan to Unlock Material Recipe Tracking</span></Link></div>
                        </div>
                    )
                ) : (
                    <div className="rounded-xl bg-stone-50 p-6 text-center border border-stone-100">
                        <Store className="mx-auto text-stone-400 mb-3" size={32} />
                        <h4 className="text-sm font-bold text-gray-900">Ready-to-Sell Mode Active</h4>
                        <p className="mt-2 text-xs text-stone-500 max-w-xs mx-auto">In ready-to-sell mode, manage stock quantities and prices directly without tracking individual materials. Perfect for finished crafts.</p>
                    </div>
                )}
            </div>
        </div>
    );
}