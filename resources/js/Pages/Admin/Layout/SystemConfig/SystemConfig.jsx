import React, { useState, useEffect } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { motion, AnimatePresence } from '@/lib/motion';
import AdminLayout from '@/Layouts/AdminLayout';
import { useToast } from '@/Components/ToastContext';
import { Settings, ShieldCheck, RotateCcw, Mail, Send } from 'lucide-react';
import GeneralPlatformTab from './GeneralPlatformTab';
import SystemOperationsTab from './SystemOperationsTab';
import TrashRestorationTable from '@/Components/Admin/Compliance/TrashRestorationTable';
import ConfirmationModal from '@/Components/ConfirmationModal';
const ADMIN_AUTH_CACHE_KEY = 'admin_settings_last_auth';
const AUTH_CACHE_DURATION = 15 * 60 * 1000; // 15 minutes
const isSecuritySessionActive = () => {
    if (typeof window === 'undefined') return false;
    const lastAuth = sessionStorage.getItem(ADMIN_AUTH_CACHE_KEY);
    if (!lastAuth) return false;
    const elapsed = Date.now() - parseInt(lastAuth, 10);
    return elapsed < AUTH_CACHE_DURATION;
};
export default function SystemConfig({ auth, settings, metrics, recentSubscribers, recentSponsorships, categories = [], trashQueue = [], trashStats }) {
    const { addToast } = useToast();
    const [sessionAuthActive, setSessionAuthActive] = useState(() => isSecuritySessionActive());
    useEffect(() => {
        const checkAuth = () => setSessionAuthActive(isSecuritySessionActive());
        checkAuth();
        const interval = setInterval(checkAuth, 15000);
        return () => clearInterval(interval);
    }, []);
    const [activeTab, setActiveTab] = useState(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            const tabParam = params.get('tab');
            if (tabParam === 'branding' || !tabParam) return 'branding_contact';
            if (tabParam === 'email') return 'branding_smtp';
            return tabParam;
        }
        return 'branding_contact';
    });
    const [isConfirmOpen, setIsConfirmOpen] = useState(false);
    const handleTabChange = (tabId) => {
        setActiveTab(tabId);
        if (typeof window !== 'undefined') {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabId);
            window.history.pushState({}, '', url.toString());
        }
    };
    const { data, setData, post, processing, errors, recentlySuccessful, isDirty } = useForm({
        contact_info: { email: settings?.contact_info?.email || 'likhangkamaybusiness@gmail.com', phone: settings?.contact_info?.phone || '', address: settings?.contact_info?.address || '' },
        social_links: { facebook: settings?.social_links?.facebook || '', instagram: settings?.social_links?.instagram || '', twitter: settings?.social_links?.twitter || '' },
        convenience_fee: settings?.convenience_fee || 3.0,
        maintenance_mode: settings?.maintenance_mode || false,
        paymongo_enabled: settings?.paymongo_enabled || true,
        tier_free_limit: settings?.tier_free_limit ?? 3,
        tier_free_staff_limit: settings?.tier_free_staff_limit ?? 0,
        tier_free_badge: settings?.tier_free_badge ?? 'Foundational',
        tier_free_description: settings?.tier_free_description ?? 'Keep your shop live with essentials for catalog, orders, and seller workspace.',
        tier_free_modules: settings?.tier_free_modules ?? {},
        tier_free_feature_labels: settings?.tier_free_feature_labels ?? {},
        tier_free_custom_features: settings?.tier_free_custom_features ?? [],
        tier_free_features: settings?.tier_free_features ?? [],
        tier_premium_price: settings?.tier_premium_price ?? 199,
        tier_premium_limit: settings?.tier_premium_limit ?? 10,
        tier_premium_staff_limit: settings?.tier_premium_staff_limit ?? 3,
        tier_premium_badge: settings?.tier_premium_badge ?? 'Most Popular',
        tier_premium_description: settings?.tier_premium_description ?? 'Add more shelf space and stronger operational tools for growing artisan shops.',
        tier_premium_modules: settings?.tier_premium_modules ?? {},
        tier_premium_feature_labels: settings?.tier_premium_feature_labels ?? {},
        tier_premium_custom_features: settings?.tier_premium_custom_features ?? [],
        tier_premium_features: settings?.tier_premium_features ?? [],
        tier_super_premium_price: settings?.tier_super_premium_price ?? 399,
        tier_super_premium_limit: settings?.tier_super_premium_limit ?? 50,
        tier_super_premium_staff_limit: settings?.tier_super_premium_staff_limit ?? 15,
        tier_super_premium_badge: settings?.tier_super_premium_badge ?? 'Full Access',
        tier_super_premium_description: settings?.tier_super_premium_description ?? 'Unlock the complete seller suite, B2B wholesale access, and sponsored placements.',
        tier_super_premium_modules: settings?.tier_super_premium_modules ?? {},
        tier_super_premium_feature_labels: settings?.tier_super_premium_feature_labels ?? {},
        tier_super_premium_custom_features: settings?.tier_super_premium_custom_features ?? [],
        tier_super_premium_features: settings?.tier_super_premium_features ?? [],
        subscription_trial_days: settings?.subscription_trial_days ?? 14,
        subscription_annual_discount: settings?.subscription_annual_discount ?? 20,
        mail_driver: settings?.mail_driver || 'resend',
        resend_api_key: settings?.resend_api_key || '',
        mail_from_address: settings?.mail_from_address || 'noreply@likhangkamay.app',
        mail_from_name: settings?.mail_from_name || 'LikhangKamay',
    });
    const submit = (e) => {
        if (e && e.preventDefault) e.preventDefault();
        setIsConfirmOpen(true);
    };
    const confirmSubmit = () => {
        setIsConfirmOpen(false);
        post(route('admin.settings.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (typeof window !== 'undefined') { sessionStorage.setItem(ADMIN_AUTH_CACHE_KEY, Date.now().toString()); }
                setSessionAuthActive(true);
                addToast('System settings synchronized successfully.', 'success');
            },
            onError: (errs) => {
                const errorMsg = Object.values(errs)[0] || 'Validation failed. Please check the fields.';
                addToast(errorMsg, 'error');
            }
        });
    };
    useEffect(() => {
        if (settings) {
            setData({
                contact_info: { email: settings.contact_info?.email || 'likhangkamaybusiness@gmail.com', phone: settings.contact_info?.phone || '', address: settings.contact_info?.address || '' },
                social_links: { facebook: settings.social_links?.facebook || '', instagram: settings.social_links?.instagram || '', twitter: settings.social_links?.twitter || '' },
                convenience_fee: settings.convenience_fee || 3.0,
                maintenance_mode: settings.maintenance_mode || false,
                paymongo_enabled: settings.paymongo_enabled || true,
                tier_free_limit: settings.tier_free_limit ?? 3,
                tier_premium_price: settings.tier_premium_price ?? 199,
                tier_premium_limit: settings.tier_premium_limit ?? 10,
                tier_super_premium_price: settings.tier_super_premium_price ?? 399,
                tier_super_premium_limit: settings.tier_super_premium_limit ?? 50,
                subscription_trial_days: settings.subscription_trial_days ?? 14,
                subscription_annual_discount: settings.subscription_annual_discount ?? 20,
                mail_driver: settings.mail_driver || 'resend',
                resend_api_key: settings.resend_api_key || '',
                mail_from_address: settings.mail_from_address || 'noreply@likhangkamay.app',
                mail_from_name: settings.mail_from_name || 'LikhangKamay',
            });
        }
    }, [settings]);
    const updateNested = (parent, field, value) => {
        setData(prev => ({ ...prev, [parent]: { ...prev[parent], [field]: value } }));
    };
    const tabs = [
        { id: 'branding_contact', name: 'Contact & Socials', icon: Mail },
        { id: 'branding_ops', name: 'Platform & Operations', icon: Settings },
        { id: 'branding_smtp', name: 'Email Engine', icon: Send },
        { id: 'plans', name: 'Subscription Tiers', icon: ShieldCheck },
        { id: 'trash', name: 'Deleted Items', icon: RotateCcw, count: trashQueue?.length || 0 },
    ];
    return (
        <>
            <Head title="System Configuration" />
            <div className="space-y-6 pb-20">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-1.5 p-1 bg-stone-100 rounded-xl w-full sm:w-fit overflow-x-auto no-scrollbar scroll-smooth">
                        {tabs.map((tab) => {
                            const Icon = tab.icon;
                            const isActive = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => handleTabChange(tab.id)}
                                    className={`
                                        flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-bold transition-all whitespace-nowrap outline-none min-h-[38px] shrink-0 snap-start active:scale-95 cursor-pointer
                                        ${isActive 
                                            ? 'bg-white text-stone-900 shadow-2xs font-bold ring-1 ring-stone-900/5' 
                                            : 'text-stone-500 hover:text-stone-700 hover:bg-stone-200/50'}
                                    `}
                                >
                                    <Icon size={13} className={isActive ? 'text-clay-700' : 'text-stone-400'} />
                                    <span>{tab.name}</span>
                                    {tab.count !== undefined && tab.count > 0 && (<span className={`px-1.5 py-0.5 rounded-full text-[10px] font-black ${isActive ? 'bg-clay-100 text-clay-800' : 'bg-stone-200 text-stone-600'}`}>{tab.count}</span>)}
                                </button>
                            );
                        })}
                    </div>
                    <div className="shrink-0">
                        {sessionAuthActive ? (
                            <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold border border-emerald-200 bg-emerald-50 text-emerald-800 shadow-2xs"><ShieldCheck size={13} className="text-emerald-600" /> <span>Security Session Active (15m Cache)</span></div>
                        ) : (
                            <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold border border-stone-200 bg-stone-50 text-stone-600 shadow-2xs"><ShieldCheck size={13} className="text-stone-400" /> <span>Password Verification Required</span></div>
                        )}
                    </div>
                </div>
                <AnimatePresence mode="wait">
                    {['branding_contact', 'branding_ops', 'branding_smtp'].includes(activeTab) && (<GeneralPlatformTab key={activeTab} activeSubTab={activeTab} data={data} setData={setData} updateNested={updateNested} errors={errors} processing={processing} recentlySuccessful={recentlySuccessful} isDirty={isDirty} onSubmit={submit} />)}
                    {activeTab === 'plans' && (<SystemOperationsTab data={data} setData={setData} errors={errors} processing={processing} recentlySuccessful={recentlySuccessful} isDirty={isDirty} availablePlanModules={settings?.available_plan_modules || []} onSubmit={submit} />)}
                    {activeTab === 'trash' && (<motion.div key="trash-tab" initial={{ opacity: 0, y: 10 }} className="space-y-6"><TrashRestorationTable trashQueue={trashQueue} stats={trashStats} /></motion.div>)}
                </AnimatePresence>
                <ConfirmationModal
                    isOpen={isConfirmOpen}
                    onClose={() => setIsConfirmOpen(false)}
                    onConfirm={confirmSubmit}
                    title={activeTab === 'plans' ? "Confirm Subscription Plan Update" : "Confirm System Config Update"}
                    message={sessionAuthActive
                        ? (activeTab === 'plans' ? "Subscription plan changes will take effect immediately. Security session is active (verified within last 15 min)." : "System configuration changes will apply immediately. Security session is active (verified within last 15 min).")
                        : (activeTab === 'plans' 
                            ? "Are you sure you want to update subscription plans? Lowering limits will automatically move excess active listings to draft for affected artisans."
                            : "Are you sure you want to update the system configuration? Operational settings and parameters will apply immediately to all active processes.")}
                    icon={activeTab === 'plans' ? ShieldCheck : Settings}
                    iconBg="bg-clay-50 text-clay-700"
                    confirmText={activeTab === 'plans' ? "Apply Plan Changes" : "Apply Config Changes"}
                    confirmColor="bg-clay-600 hover:bg-clay-700 focus-visible:ring-clay-500/30"
                    isVeryHighRisk={!sessionAuthActive}
                    processing={processing}
                />
            </div>
        </>
    );
}
SystemConfig.layout = page => <AdminLayout title="System Config">{page}</AdminLayout>;