import React, { useEffect, useMemo, useState, useCallback } from 'react'; 
import { router, usePage } from '@inertiajs/react';
import StaffAttendanceMonitor from '@/Components/StaffAttendanceMonitor';
import { LayoutDashboard, Package, ShoppingBag, BarChart3, Box, Users, MessageCircle, X, ChevronLeft, ClipboardList, Warehouse, FileQuestion, Banknote, Star, Award, Tag, ShieldCheck, Truck, Store } from 'lucide-react';
import SidebarSettingsPopover from '@/Components/Seller/Sidebar/SidebarSettingsPopover';
import SidebarPlanPromo from '@/Components/Seller/Sidebar/SidebarPlanPromo';
import CategoryGroup from '@/Components/Seller/Sidebar/CategoryGroup';
import NavItem from '@/Components/Seller/Sidebar/NavItem';
import StaffAttendanceDock from '@/Components/Seller/Sidebar/StaffAttendanceDock';
import SidebarResizeHandle from '@/Components/Common/SidebarResizeHandle';
const GROUPS_STORAGE_KEY = 'seller_sidebar_expanded_groups_v1';
const GEAR_HINT_STORAGE_KEY = 'seller_sidebar_gear_hint_seen_v1';
const resolveActiveGroup = (active) => {
    if (['staff-dashboard', 'deliveries'].includes(active)) return 'workspace';
    if (['overview', 'products', 'analytics', '3d', 'approvals'].includes(active)) return 'core';
    if (['pos', 'orders', 'chat', 'team-messages', 'reviews'].includes(active)) return 'crm';
    if (['sponsorships', 'discounts'].includes(active)) return 'marketing';
    if (['hr', 'accounting', 'procurement', 'stock-requests', 'supply-hub', 'audit-log'].includes(active)) return 'advanced';
    return null;
};
const getInitialExpandedGroups = (active) => {
    const defaultGroups = { workspace: true, core: true, crm: true, marketing: true, advanced: true };
    if (typeof window === 'undefined') { return defaultGroups; }
    try {
        const raw = window.localStorage.getItem(GROUPS_STORAGE_KEY);
        const parsed = raw ? JSON.parse(raw) : null;
        const activeGroup = resolveActiveGroup(active);
        if (parsed && typeof parsed === 'object') {
            return {
                ...defaultGroups,
                ...parsed,
                ...(activeGroup ? { [activeGroup]: true } : {}),
            };
        }
    } catch { /* noop */ }
    return defaultGroups;
};
export default function SellerSidebar({ active, user, mobileOpen = false, onClose = () => {}, isCollapsed = false, onToggleCollapse = () => {}, sidebarWidth, isDragging = false, isDesktop = true, onStartResize = () => {}, onResetWidth = () => {} }) {
    const { sellerSubscription, sellerSidebar, attendance, pendingApprovalsCount } = usePage().props;
    const currentTierKey = sellerSubscription?.tierKey
        || sellerSidebar?.tierKey
        || (user?.premium_tier === 'super_premium' ? 'super_premium' : user?.premium_tier === 'premium' ? 'premium' : 'free');
    const isElite = currentTierKey === 'super_premium';
    const isPremium = currentTierKey === 'premium';
    const entitlement = useMemo(() => {
        if (sellerSidebar) return sellerSidebar;
        return {
            tierLabel: isElite ? 'Elite' : isPremium ? 'Premium' : 'Basic',
            visibleModules: isElite ? ['overview', 'products', 'vouchers', 'analytics', '3d', 'orders', 'messages', 'reviews', 'shop_settings', 'sponsorships', 'discounts', 'supply_hub', 'hr', 'accounting', 'procurement', 'stock_requests', 'approvals', 'team_messages'] : isPremium
                    ? ['overview', 'products', 'vouchers', 'analytics', '3d', 'orders', 'messages', 'reviews', 'shop_settings', 'procurement', 'stock_requests', 'approvals', 'team_messages']
                    : ['overview', 'products', 'vouchers', 'analytics', '3d', 'orders', 'messages', 'reviews', 'shop_settings'],
            toggleableModules: isElite || isPremium ? ['hr', 'accounting', 'procurement'] : [],
            enabledToggleableModules: isElite ? ['hr', 'accounting', 'procurement'] : ['procurement'],
            showGear: user?.role === 'artisan' && (isElite || isPremium),
            allModulesUnlocked: isElite,
            canManageSubscription: user?.role === 'artisan',
            showPlanPanel: user?.role === 'artisan',
        };
    }, [isElite, isPremium, sellerSidebar, user?.role]);
    const visibleModulesSet = useMemo(() => new Set(entitlement.visibleModules || []), [entitlement.visibleModules]);
    const showGear = !!entitlement.showGear;
    const canManagePlan = sellerSubscription?.canManageSubscription ?? entitlement.canManageSubscription ?? user?.role === 'artisan';
    const showPlanPanel = sellerSubscription?.showPlanPanel ?? entitlement.showPlanPanel ?? user?.role === 'artisan';
    const isStaffActor = (entitlement.actorType || (user?.role === 'staff' ? 'staff' : 'owner')) === 'staff';
    const staffRolePreset = entitlement.rolePresetKey || user?.staff_role_preset_key || user?.role_preset_key;
    const isDriverStaff = isStaffActor && (staffRolePreset === 'driver' || user?.employee?.role === 'Logistics & Driver' || user?.employee?.role === 'Logistics / Driver' || user?.employee?.role === 'Driver');
    const enabledToggles = useMemo(() => {
        return { hr: isElite || visibleModulesSet.has('hr'), accounting: isElite || visibleModulesSet.has('accounting'), procurement: isElite || visibleModulesSet.has('procurement') || visibleModulesSet.has('stock_requests') };
    }, [isElite, visibleModulesSet]);
    const hasActiveAttendanceSession = !isStaffActor || !!attendance?.has_open_session;
    const [modules, setModules] = useState(enabledToggles);
    const [showModulePanel, setShowModulePanel] = useState(false);
    const [showGearHint, setShowGearHint] = useState(false);
    const [expandedGroups, setExpandedGroups] = useState(() => getInitialExpandedGroups(active));
    const [activeTooltip, setActiveTooltip] = useState(null);
    const navRef = React.useRef(null);
    const isRestoringScrollRef = React.useRef(false);
    const { url } = usePage();
    const handleTooltipShow = useCallback((e, text, subtext = null) => {
        if (!isCollapsed) return;
        const rect = e.currentTarget.getBoundingClientRect();
        setActiveTooltip({ text: text || '', subtext: subtext || null, y: rect.top + rect.height / 2, x: rect.right + 12 });
    }, [isCollapsed]);
    const handleTooltipLeave = useCallback(() => {
        setActiveTooltip(null);
    }, []);
    const handleNavScroll = useCallback(() => {
        if (isRestoringScrollRef.current) return;
        if (navRef.current && typeof window !== 'undefined') {
            const top = navRef.current.scrollTop;
            window.sessionStorage.setItem('seller_sidebar_scroll_top', String(top));
        }
        if (activeTooltip) { setActiveTooltip(null); }
    }, [activeTooltip]);
    React.useLayoutEffect(() => {
        if (typeof window === 'undefined' || !navRef.current) return;
        const savedScroll = window.sessionStorage.getItem('seller_sidebar_scroll_top');
        if (savedScroll !== null) {
            const targetScroll = Number(savedScroll);
            isRestoringScrollRef.current = true;
            navRef.current.scrollTop = targetScroll;
            const rafId = requestAnimationFrame(() => {
                if (navRef.current) { navRef.current.scrollTop = targetScroll; }
                setTimeout(() => {
                    isRestoringScrollRef.current = false;
                }, 100);
            });
            return () => cancelAnimationFrame(rafId);
        }
    }, [url, active]);
    useEffect(() => {
        setActiveTooltip(null);
    }, [isCollapsed]);
    useEffect(() => {
        setModules(enabledToggles);
    }, [enabledToggles]);
    useEffect(() => {
        const activeGroup = resolveActiveGroup(active);
        if (activeGroup) {
            setExpandedGroups(prev => {
                if (prev[activeGroup]) return prev;
                return { ...prev, [activeGroup]: true };
            });
        }
    }, [active]);
    useEffect(() => {
        if (typeof window === 'undefined') return;
        window.localStorage.setItem(GROUPS_STORAGE_KEY, JSON.stringify(expandedGroups));
    }, [expandedGroups]);
    useEffect(() => {
        if (!showGear || !user?.id || typeof window === 'undefined') return;
        const key = `${GEAR_HINT_STORAGE_KEY}_${user.id}`;
        const hasSeen = window.localStorage.getItem(key);
        if (!hasSeen) { setShowGearHint(true); }
    }, [showGear, user?.id]);
    const dismissGearHint = useCallback(() => {
        if (typeof window !== 'undefined' && user?.id) {
            window.localStorage.setItem(`${GEAR_HINT_STORAGE_KEY}_${user.id}`, '1');
        }
        setShowGearHint(false);
    }, [user?.id]);
    const toggleGroup = useCallback((key) => {
        setExpandedGroups(prev => ({ ...prev, [key]: !prev[key] }));
    }, []);
    const toggleModule = useCallback((moduleName) => {
        if (!showGear || isElite) return;
        if (moduleName === 'procurement') return;
        const newState = !modules[moduleName];
        const newModules = { ...modules, [moduleName]: newState };
        setModules(newModules);
        router.post(route('settings.modules'), newModules, {
            preserveScroll: true,
            preserveState: true,
            onError: () => {
                setModules(prev => ({ ...prev, [moduleName]: !newState }));
                console.error("Failed to save module settings");
            }
        });
    }, [showGear, isElite, modules]);
    const hasCore = (!isStaffActor || hasActiveAttendanceSession) && (isStaffActor ? ['products', 'analytics', '3d'].some((moduleName) => visibleModulesSet.has(moduleName)) : ['overview', 'products', 'analytics', '3d'].some((moduleName) => visibleModulesSet.has(moduleName)));
    const hasCrm = (!isStaffActor || hasActiveAttendanceSession) && (
        isDriverStaff ? ['messages', 'team_messages', 'reviews'].some((moduleName) => visibleModulesSet.has(moduleName)) : ['orders', 'messages', 'team_messages', 'reviews'].some((moduleName) => visibleModulesSet.has(moduleName))
    );
    const hasMarketing = (!isStaffActor || hasActiveAttendanceSession) && (
        visibleModulesSet.has('sponsorships') || visibleModulesSet.has('discounts') || visibleModulesSet.has('vouchers')
    );
    const hasAdvanced = (!isStaffActor || hasActiveAttendanceSession) && (
        ['hr', 'accounting', 'procurement', 'stock_requests', 'supply_hub'].some(moduleName => visibleModulesSet.has(moduleName))
    );
    const activeModuleCount = [modules.hr, modules.accounting, modules.procurement].filter(Boolean).length;
    return (
        <>
            <StaffAttendanceMonitor />
            {mobileOpen && (<div className="fixed inset-0 bg-stone-900/40 z-40 lg:hidden transition-opacity duration-200" onClick={onClose} />)}
            <aside 
                style={isDesktop ? { width: `${sidebarWidth}px` } : undefined}
                className={`fixed inset-y-0 left-0 z-50 w-64 max-w-[80vw] lg:max-w-none bg-white border-r border-clay-100/50 shadow-2xl lg:shadow-none flex flex-col transform-gpu will-change-transform ${
                    isDragging ? 'select-none transition-none' : 'transition-[width,transform] duration-300 ease-out'
                } lg:translate-x-0 ${mobileOpen ? 'translate-x-0' : '-translate-x-full'}`}
            >
                <SidebarResizeHandle onMouseDown={onStartResize} onDoubleClick={onResetWidth} isDragging={isDragging} isCollapsed={isCollapsed} />
                <button
                    onClick={() => onToggleCollapse(!isCollapsed)}
                    className="hidden lg:flex absolute -right-3 top-6 z-[110] w-6 h-6 bg-white border border-clay-100/80 rounded-full items-center justify-center text-gray-400 hover:text-clay-600 shadow-sm hover:shadow-md transition-[color,box-shadow,transform] duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clay-500/30"
                    aria-label={isCollapsed ? "Expand sidebar" : "Collapse sidebar"}
                >
                    <ChevronLeft size={12} className={`transition-transform duration-300 ${isCollapsed ? 'rotate-180' : ''}`} />
                </button>
                <div className={`relative flex shrink-0 items-center border-b border-clay-100/30 bg-transparent py-3 min-w-0 transition-[padding] duration-300 ${
                    isCollapsed ? 'px-5 justify-center overflow-hidden' : 'px-4 pr-7 justify-between overflow-visible'
                }`}>
                    <div className="flex min-w-0 items-center overflow-hidden">
                        <img src="/images/logo.png" alt="LikhangKamay" className="w-6 h-6 object-contain shrink-0" loading="lazy" onError={(e) => { e.currentTarget.style.display = 'none'; }} />
                        <span className={`font-serif text-base font-bold text-gray-900 tracking-tight truncate overflow-hidden min-w-0 transition-[max-width,opacity,margin-left] duration-300 ${
                            isCollapsed ? 'max-w-0 opacity-0 ml-0 pointer-events-none' : 'max-w-full opacity-100 ml-2'
                        }`}>
                            LikhangKamay
                        </span>
                    </div>
                    <button onClick={onClose} aria-label="Close sidebar" className="lg:hidden rounded-lg p-1 text-gray-400 transition-colors hover:text-gray-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clay-500/30"><X size={20} /></button>
                    {showGear && (
                        <div className={`transition-[max-width,opacity,margin-left] duration-300 ${
                            isCollapsed ? 'opacity-0 pointer-events-none max-w-0 overflow-hidden' : 'opacity-100 max-w-[50px] ml-2'
                        }`}>
                            <SidebarSettingsPopover showGear={showGear} showModulePanel={showModulePanel} setShowModulePanel={setShowModulePanel} showGearHint={showGearHint} dismissGearHint={dismissGearHint} activeModuleCount={activeModuleCount} isElite={isElite} modules={modules} toggleModule={toggleModule} />
                        </div>
                    )}
                </div>
                <SidebarPlanPromo showPlanPanel={showPlanPanel} isCollapsed={isCollapsed} isElite={isElite} isPremium={isPremium} entitlement={entitlement} sellerSubscription={sellerSubscription} canManagePlan={canManagePlan} currentTierKey={currentTierKey} handleTooltipShow={handleTooltipShow} handleTooltipLeave={handleTooltipLeave} />
                <nav ref={navRef} onScroll={handleNavScroll} className={`flex-1 overflow-y-auto ${isCollapsed ? 'no-scrollbar px-1.5' : 'px-3'} py-1 scrollbar-thin scrollbar-thumb-gray-200 scrollbar-track-transparent`}>
                    {isStaffActor && (
                        <CategoryGroup title="Workspace" open={expandedGroups.workspace} onToggle={() => toggleGroup('workspace')} isCollapsed={isCollapsed}>
                            {isDriverStaff ? (
                                <NavItem href={route('staff.deliveries')} icon={Truck} active={active === 'deliveries' || active === 'staff-dashboard'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Deliveries')} onMouseLeave={handleTooltipLeave}>
                                    Deliveries
                                </NavItem>
                            ) : (
                                <NavItem href={route('staff.dashboard')} icon={LayoutDashboard} active={active === 'staff-dashboard'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Staff Hub')} onMouseLeave={handleTooltipLeave}>
                                    Staff Hub
                                </NavItem>
                            )}
                        </CategoryGroup>
                    )}
                    {hasCore && (
                        <div>
                            <CategoryGroup title="Core Operations" open={expandedGroups.core} onToggle={() => toggleGroup('core')} isCollapsed={isCollapsed}>
                                {!isStaffActor && visibleModulesSet.has('overview') && (<NavItem href={route('dashboard')} icon={LayoutDashboard} active={active === 'overview'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Overview')} onMouseLeave={handleTooltipLeave}>Overview</NavItem>)}
                                {visibleModulesSet.has('products') && (<NavItem href={route('products.index')} icon={Package} active={active === 'products'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Products')} onMouseLeave={handleTooltipLeave}>Products</NavItem>)}
                                {visibleModulesSet.has('analytics') && (<NavItem href={route('analytics.index')} icon={BarChart3} active={active === 'analytics'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Analytics')} onMouseLeave={handleTooltipLeave}>Analytics</NavItem>)}
                                {visibleModulesSet.has('3d') && (<NavItem href={route('3d.index')} icon={Box} active={active === '3d'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, '3D Models')} onMouseLeave={handleTooltipLeave}>3D Models</NavItem>)}
                                {visibleModulesSet.has('approvals') && (user?.role === 'artisan' || user?.is_workspace_owner || isStaffActor) && (
                                    <NavItem href={route('seller.approvals.index')} icon={ShieldCheck} active={active === 'approvals'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Team Requests', pendingApprovalsCount > 0 ? `${pendingApprovalsCount} pending` : null)} onMouseLeave={handleTooltipLeave} badge={pendingApprovalsCount}>
                                        Team Requests
                                    </NavItem>
                                )}
                            </CategoryGroup>
                        </div>
                    )}
                    {hasCrm && (
                        <div>
                            <CategoryGroup title="Sales & Support" open={expandedGroups.crm} onToggle={() => toggleGroup('crm')} isCollapsed={isCollapsed}>
                                {!isDriverStaff && visibleModulesSet.has('orders') && (<NavItem href={route('seller.pos.index')} icon={Store} active={active === 'pos'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Walk-In POS')} onMouseLeave={handleTooltipLeave}>Walk-In POS</NavItem>)}
                                {!isDriverStaff && visibleModulesSet.has('orders') && (<NavItem href={route('orders.index')} icon={ShoppingBag} active={active === 'orders' || (!isStaffActor && active === 'deliveries')} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Orders')} onMouseLeave={handleTooltipLeave}>Orders</NavItem>)}
                                {visibleModulesSet.has('messages') && (<NavItem href={route('chat.index')} icon={MessageCircle} active={active === 'chat'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Messages')} onMouseLeave={handleTooltipLeave}>Messages</NavItem>)}
                                {visibleModulesSet.has('team_messages') && (<NavItem href={route('team-messages.index')} icon={Users} active={active === 'team-messages'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Team Inbox')} onMouseLeave={handleTooltipLeave}>Team Inbox</NavItem>)}
                                {visibleModulesSet.has('reviews') && (<NavItem href={route('reviews.index')} icon={Star} active={active === 'reviews'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Reviews')} onMouseLeave={handleTooltipLeave}>Reviews</NavItem>)}
                            </CategoryGroup>
                        </div>
                    )}
                    {hasMarketing && (
                        <div>
                            <CategoryGroup title="Marketing" open={expandedGroups.marketing} onToggle={() => toggleGroup('marketing')} isCollapsed={isCollapsed}>
                                {visibleModulesSet.has('discounts') ? (
                                    <NavItem href={route('discounts.index')} icon={Tag} active={active === 'discounts'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Discounts & Vouchers')} onMouseLeave={handleTooltipLeave}>Discounts & Vouchers</NavItem>
                                ) : visibleModulesSet.has('vouchers') ? (
                                    <NavItem href={route('vouchers.index')} icon={Tag} active={active === 'discounts'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Shop Vouchers')} onMouseLeave={handleTooltipLeave}>Shop Vouchers</NavItem>
                                ) : null}
                                {visibleModulesSet.has('sponsorships') && (<NavItem href={route('seller.sponsorships')} icon={Award} active={active === 'sponsorships'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Featured Items')} onMouseLeave={handleTooltipLeave}>Featured Items</NavItem>)}
                            </CategoryGroup>
                        </div>
                    )}
                    {hasAdvanced && (
                        <div>
                            <CategoryGroup title="Store Operations" open={expandedGroups.advanced} onToggle={() => toggleGroup('advanced')} isCollapsed={isCollapsed}>
                                {visibleModulesSet.has('hr') && (<NavItem href={route('hr.index')} icon={Users} active={active === 'hr'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Employees & Payroll')} onMouseLeave={handleTooltipLeave}>Employees & Payroll</NavItem>)}
                                {visibleModulesSet.has('accounting') && (<NavItem href={route('accounting.index')} icon={Banknote} active={active === 'accounting'} onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Finance')} onMouseLeave={handleTooltipLeave}>Finance</NavItem>)}
                                {(visibleModulesSet.has('procurement') || visibleModulesSet.has('stock_requests') || visibleModulesSet.has('supply_hub')) && (
                                    <div className="space-y-0.5">
                                        <div className={`overflow-hidden transition-[max-height,opacity] duration-300 ${
                                            isCollapsed ? 'max-h-0 opacity-0 pointer-events-none' : 'max-h-8 opacity-100'
                                        }`}>
                                            <p className="px-3 py-1.5 text-[10px] font-bold text-stone-600 uppercase tracking-wider flex items-center gap-1"><ClipboardList size={11} /> Inventory</p>
                                        </div>
                                        <div className={`transition-[padding-left] duration-300 ${isCollapsed ? 'space-y-0.5 pl-0' : 'pl-2 space-y-0.5'}`}>
                                            {visibleModulesSet.has('procurement') && (<NavItem href={route('procurement.index')} icon={Warehouse} active={active === 'procurement'} compact onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Inventory')} onMouseLeave={handleTooltipLeave}>Inventory</NavItem>)}
                                            {visibleModulesSet.has('stock_requests') && (<NavItem href={route('stock-requests.index')} icon={FileQuestion} active={active === 'stock-requests'} compact onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Restock Requests')} onMouseLeave={handleTooltipLeave}>Restock Requests</NavItem>)}
                                            {visibleModulesSet.has('supply_hub') && (<NavItem href={route('seller.supply-hub.index')} icon={Truck} active={active === 'supply-hub'} compact onClick={onClose} isCollapsed={isCollapsed} onMouseEnter={(e) => handleTooltipShow(e, 'Supply Hub', 'B2B Wholesale')} onMouseLeave={handleTooltipLeave}>Supply Hub</NavItem>)}
                                        </div>
                                    </div>
                                )}
                            </CategoryGroup>
                        </div>
                    )}
                </nav>
                {isStaffActor && (<div className={`border-t border-gray-100 transition-[padding] duration-300 flex justify-center ${isCollapsed ? 'px-2 py-3' : 'px-3 py-3'}`}><StaffAttendanceDock attendance={attendance} isCollapsed={isCollapsed} onMouseEnter={handleTooltipShow} onMouseLeave={handleTooltipLeave} /></div>)}
            </aside>
            <style>{`
                @keyframes tooltipFadeIn {
                    from {
                        opacity: 0;
                        transform: translateY(-50%) scale(0.95) translateX(-8px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(-50%) scale(1) translateX(0);
                    }
                }
            `}</style>
            {isCollapsed && activeTooltip && (
                <div style={{ position: 'fixed', top: `${activeTooltip.y}px`, left: `${activeTooltip.x}px`, animation: 'tooltipFadeIn 0.2s cubic-bezier(0.16, 1, 0.3, 1) forwards', }} className="pointer-events-none z-[9999] bg-[#1c1917] text-white text-xs rounded-xl px-3.5 py-2.5 shadow-xl border border-stone-800/80 whitespace-nowrap text-center">
                    <p className="font-bold text-white text-xs leading-none">{activeTooltip.text || activeTooltip.label}</p>
                    {activeTooltip.subtext && (<p className="text-[10px] text-stone-400 font-medium mt-1.5 leading-none">{activeTooltip.subtext}</p>)}
                </div>
            )}
        </>
    );
}