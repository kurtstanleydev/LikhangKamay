/* global route */
import React, { useState, useMemo, useEffect, lazy, Suspense } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle, Users, ShoppingBag, 
    ClipboardCheck, ArrowRight, Printer, Download,
    Mail, Check, Loader2, Award, ExternalLink
} from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import UserAvatar from '@/Components/UserAvatar';
import KPICard from '@/Components/KPICard';
import ExportButton from '@/Components/ExportButton';
import { useToast } from '@/Components/ToastContext';
import ErrorBoundary from '@/Components/ErrorBoundary';

const AdminGmvChart = lazy(() => import('@/Components/Admin/Analytics/AdminGmvChart'));
const AdminCategoryPieChart = lazy(() => import('@/Components/Admin/Analytics/AdminCategoryPieChart'));
const AdminPrintReportView = lazy(() => import('@/Components/Admin/Analytics/AdminPrintReportView'));

// Earthy & Premium Palette
const PIE_COLORS = ['#c07251', '#d97706', '#10b981', '#78716c', '#a8a29e', '#d6d3d1'];

export default function Insights({ 
    transactions = { currentGmv: 0, growthRate: 0, seven_days: [], monthly: [], yearly: [] }, 
    churn = { active: 0, atRisk: 0, churned: 0, atRiskList: [] }, 
    categories = [], 
    health = { completionRate: 0, aov: 0, reviewRate: 0, refundRate: 0 },
    topArtisans = []
}) {
    const { addToast } = useToast();
    const [hoveredCategoryIndex, setHoveredCategoryIndex] = useState(null);
    const [chartFilter, setChartFilter] = useState('Monthly');
    const [reengagingId, setReengagingId] = useState(null);
    const [contactedIds, setContactedIds] = useState(new Set());
    const [isPrintReportReady, setIsPrintReportReady] = useState(false);

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;
        const handleBeforePrint = () => setIsPrintReportReady(true);
        window.addEventListener('beforeprint', handleBeforePrint);
        return () => window.removeEventListener('beforeprint', handleBeforePrint);
    }, []);

    const handlePrintReport = () => {
        setIsPrintReportReady(true);
        setTimeout(() => window.print(), 250);
    };

    const handleReengageArtisan = async (artisan) => {
        if (reengagingId) return;
        setReengagingId(artisan.id);
        try {
            const res = await window.axios.post(route('admin.insights.reengage-artisan', artisan.id));
            if (res.data?.success) {
                addToast(res.data.message || `Re-engagement sent to ${artisan.name}`, 'success');
                setContactedIds(prev => new Set(prev).add(artisan.id));
            } else {
                addToast(res.data?.message || 'Failed to send outreach.', 'error');
            }
        } catch (err) {
            addToast(err.response?.data?.message || 'Failed to send re-engagement outreach.', 'error');
        } finally {
            setReengagingId(null);
        }
    };

    const totalCategoryGmv = categories.reduce((sum, category) => sum + Number(category.gmv || 0), 0);

    const currentChartData = useMemo(() => {
        if (chartFilter === '7D') return transactions.seven_days || [];
        if (chartFilter === 'Monthly') return transactions.monthly || [];
        return transactions.yearly || [];
    }, [transactions, chartFilter]);

    const pieData = useMemo(() => {
        if (!categories) return [];
        const active = categories.filter(c => Number(c.gmv || 0) > 0);
        if (active.length > 0) return active;
        return [{ category: 'No Sales', gmv: 1, isEmpty: true }];
    }, [categories]);

    return (
        <>
            <Head title="Platform Insights" />

            {/* Analytics Header & Actions */}
            <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 bg-white p-3.5 sm:p-4 rounded-2xl border border-stone-200/80 shadow-2xs print:hidden mb-6">
                <h2 className="text-sm font-bold text-stone-900">Platform Analytics & Insights</h2>
                <div className="flex items-center gap-2 w-full sm:w-auto justify-end">
                    <ExportButton onClick={handlePrintReport} icon={Printer} variant="secondary" className="h-[38px] min-h-[38px] px-3.5 rounded-xl shadow-2xs font-bold text-xs">
                        <span className="hidden sm:inline">Print Report</span>
                        <span className="sm:hidden">Print</span>
                    </ExportButton>
                    <ExportButton href={route('admin.insights.export')} icon={Download} variant="secondary" className="h-[38px] min-h-[38px] px-3.5 rounded-xl shadow-2xs font-bold text-xs">
                        <span className="hidden sm:inline">Export CSV</span>
                        <span className="sm:hidden">Export</span>
                    </ExportButton>
                    <Link 
                        href={route('admin.settings.index', { tab: 'monetization' })} 
                        className="inline-flex items-center justify-center gap-1.5 h-[38px] min-h-[38px] rounded-xl bg-clay-600 hover:bg-clay-700 text-white px-3.5 text-xs font-bold shadow-2xs transition active:scale-95 shrink-0"
                    >
                        <span>Monetization</span>
                        <ArrowRight size={13} strokeWidth={2.5} />
                    </Link>
                </div>
            </div>

            {/* Interactive Screen Dashboard (Hidden during print) */}
            <div className="space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-300 print:hidden">
                {/* SECTION 1: TOP STAT CARDS (Strict 4-Column in Print) */}
                <div className="flex overflow-x-auto gap-4 pb-2.5 flex-nowrap snap-x snap-mandatory lg:grid lg:grid-cols-4 no-scrollbar -mx-4 px-4 lg:mx-0 lg:px-0 kpi-print-grid print:grid print:grid-cols-4 print:gap-3 print:w-full print:m-0 print:p-0">
                    <div className="w-[85vw] max-w-[280px] shrink-0 snap-center lg:w-auto h-full print:w-full print:max-w-none print:shrink print:snap-none">
                        <KPICard
                            title="Active Sellers"
                            value={churn.active}
                            icon={Users}
                            bg="bg-clay-50"
                            color="text-clay-600"
                            subtitle={churn.atRisk > 0 ? `${churn.atRisk} needing check-in` : 'All sellers active'}
                        />
                    </div>
                    <div className="w-[85vw] max-w-[280px] shrink-0 snap-center lg:w-auto h-full print:w-full print:max-w-none print:shrink print:snap-none">
                        <KPICard
                            title="Avg Order Value"
                            value={Number(health.aov)}
                            icon={ShoppingBag}
                            bg="bg-emerald-50"
                            color="text-emerald-600"
                            formatter={(v) => `₱${Math.round(v).toLocaleString()}`}
                            subtitle="Fulfilled orders benchmark"
                        />
                    </div>
                    <div className="w-[85vw] max-w-[280px] shrink-0 snap-center lg:w-auto h-full print:w-full print:max-w-none print:shrink print:snap-none">
                        <KPICard
                            title="Completion Rate"
                            value={`${health.completionRate}%`}
                            icon={ClipboardCheck}
                            bg="bg-blue-50"
                            color="text-blue-600"
                            subtitle="Successful deliveries"
                        />
                    </div>
                    <div className="w-[85vw] max-w-[280px] shrink-0 snap-center lg:w-auto h-full print:w-full print:max-w-none print:shrink print:snap-none">
                        <KPICard
                            title="Refund Rate"
                            value={`${health.refundRate}%`}
                            icon={AlertTriangle}
                            bg={health.refundRate > 5 ? 'bg-red-50' : 'bg-stone-50'}
                            color={health.refundRate > 5 ? 'text-red-650 animate-pulse' : 'text-stone-400'}
                            subtitle={health.refundRate > 5 ? 'Above safety threshold!' : 'Returns within safety limit'}
                        />
                    </div>
                </div>

            {/* MASTER THREE-COLUMN GRID */}
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 print:grid print:grid-cols-2 print:gap-4 print-avoid-break">
                
                {/* Left 2 Columns - Marketplace Growth & Sales */}
                <div className="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden flex flex-col relative">
                    <div className="px-5 py-4 border-b border-stone-100 flex items-center justify-between bg-stone-50/30 flex-wrap gap-2">
                        <div>
                            <h3 className="font-bold text-stone-900 text-sm sm:text-base">
                                Marketplace Growth &amp; Sales
                            </h3>
                            <p className="text-xs font-medium text-stone-500 mt-0.5">Order volume and platform sales over time</p>
                        </div>
                        <div className="flex bg-stone-150 p-1 rounded-lg border border-stone-200/50">
                            {['7D', 'Monthly', 'Yearly'].map((filter) => (
                                <button
                                    key={filter}
                                    type="button"
                                    onClick={() => setChartFilter(filter)}
                                    className={`px-3 py-1.5 rounded-md text-[10px] font-bold transition-all min-h-[30px] ${
                                        chartFilter === filter 
                                            ? 'bg-white text-clay-700 shadow-sm' 
                                            : 'text-stone-500 hover:text-stone-800'
                                    }`}
                                >
                                    {filter}
                                </button>
                            ))}
                        </div>
                    </div>
                    <div className="p-4 sm:p-6 flex-grow flex items-center">
                        <ErrorBoundary
                            resetKey={chartFilter}
                            fallback={({ retry }) => (
                                <div className="h-[260px] w-full flex flex-col items-center justify-center gap-2 bg-stone-50/50 p-4 rounded-xl text-center">
                                    <span className="text-xs text-stone-500 font-medium">Unable to load GMV chart.</span>
                                    <button
                                        type="button"
                                        onClick={retry}
                                        className="text-xs font-bold text-clay-700 hover:text-clay-800 underline"
                                    >
                                        Retry
                                    </button>
                                </div>
                            )}
                        >
                            <Suspense fallback={
                                <div className="h-[260px] w-full flex flex-col justify-end gap-2 bg-stone-50/50 p-4 rounded-xl animate-pulse">
                                    <div className="w-full h-full bg-stone-100/70 rounded-lg flex items-center justify-center">
                                        <span className="text-xs text-stone-400 font-medium">Loading sales analytics...</span>
                                    </div>
                                </div>
                            }>
                                <AdminGmvChart currentChartData={currentChartData} />
                            </Suspense>
                        </ErrorBoundary>
                    </div>
                </div>

                {/* Right 1 Column - Categories by GMV */}
                <div className="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden flex flex-col">
                    <div className="px-5 py-4 border-b border-stone-100 bg-stone-50/30">
                        <h3 className="font-bold text-stone-900 text-sm sm:text-base">
                            Categories by GMV
                        </h3>
                        <p className="text-xs font-medium text-stone-500 mt-0.5">Top product categories driving sales</p>
                    </div>
                    <div className="p-4 sm:p-5 flex flex-col justify-center flex-grow">
                        {pieData.length > 0 ? (
                            <div className="space-y-4">
                                <ErrorBoundary
                                    fallback={({ retry }) => (
                                        <div className="h-44 w-full flex flex-col items-center justify-center gap-2 text-center">
                                            <span className="text-xs text-stone-500 font-medium">Unable to load category chart.</span>
                                            <button
                                                type="button"
                                                onClick={retry}
                                                className="text-xs font-bold text-clay-700 hover:text-clay-800 underline"
                                            >
                                                Retry
                                            </button>
                                        </div>
                                    )}
                                >
                                    <Suspense fallback={
                                        <div className="h-44 w-full flex items-center justify-center animate-pulse">
                                            <div className="w-28 h-28 rounded-full border-4 border-stone-100 border-t-clay-600 animate-spin" />
                                        </div>
                                    }>
                                        <AdminCategoryPieChart
                                            pieData={pieData}
                                            pieColors={PIE_COLORS}
                                            hoveredCategoryIndex={hoveredCategoryIndex}
                                            setHoveredCategoryIndex={setHoveredCategoryIndex}
                                        />
                                    </Suspense>
                                </ErrorBoundary>
                                <div className="space-y-2 max-h-36 overflow-y-auto pr-1">
                                    {categories.map((item, index) => (
                                        <div 
                                            key={item.category} 
                                            className="flex items-center justify-between text-xs py-1 px-1.5 rounded hover:bg-stone-50 transition"
                                            onMouseEnter={() => setHoveredCategoryIndex(index)}
                                            onMouseLeave={() => setHoveredCategoryIndex(null)}
                                        >
                                            <div className="flex items-center gap-2 min-w-0">
                                                <span className="w-2 h-2 rounded-full shrink-0" style={{ backgroundColor: PIE_COLORS[index % PIE_COLORS.length] }} />
                                                <span className="font-bold text-stone-700 truncate">{item.category}</span>
                                            </div>
                                            <div className="flex items-center gap-3 shrink-0">
                                                <span className="font-bold text-stone-900">₱{Number(item.gmv).toLocaleString()}</span>
                                                <span className="text-stone-400 font-medium w-8 text-right">
                                                    {totalCategoryGmv > 0 ? Math.round((Number(item.gmv) / totalCategoryGmv) * 100) : 0}%
                                                </span>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ) : (
                            <div className="text-center py-10 text-stone-400">No data available</div>
                        )}
                    </div>
                </div>
            </div>

            {/* BOTTOM SECTION: TOP PERFORMING ARTISANS & SELLER ACTIVITY OUTREACH */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                
                {/* Top Performing Artisans Leaderboard */}
                <div className="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden flex flex-col">
                    <div className="px-5 py-4 border-b border-stone-100 bg-stone-50/30 flex items-center justify-between">
                        <div>
                            <h3 className="font-bold text-stone-900 text-sm sm:text-base flex items-center gap-2">
                                <Award className="text-amber-500" size={16} />
                                Top Performing Artisans
                            </h3>
                            <p className="text-xs font-medium text-stone-500 mt-0.5">Leading shops driving marketplace sales and orders.</p>
                        </div>
                    </div>
                    <div className="overflow-x-auto flex-1">
                        {topArtisans?.length > 0 ? (
                             <>
                                 {/* Desktop Table View */}
                                 <table className="hidden sm:table print:table w-full text-left border-collapse">
                                     <thead className="bg-stone-50 border-b border-stone-100">
                                         <tr>
                                             <th className="px-5 py-3 text-[9px] font-bold text-stone-400 uppercase tracking-widest">Rank &amp; Artisan</th>
                                             <th className="px-5 py-3 text-right text-[9px] font-bold text-stone-400 uppercase tracking-widest">Sales &amp; Orders</th>
                                             <th className="px-5 py-3 text-right text-[9px] font-bold text-stone-400 uppercase tracking-widest print:hidden">Storefront</th>
                                         </tr>
                                     </thead>
                                    <tbody className="divide-y divide-stone-100">
                                        {topArtisans.map((artisan, index) => (
                                            <tr key={artisan.id} className="hover:bg-[#FCF7F2]/20 transition duration-150">
                                                <td className="px-5 py-3.5">
                                                    <div className="flex items-center gap-3">
                                                        <span className={`flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-extrabold shrink-0 ${
                                                            index === 0 ? 'bg-amber-100 text-amber-800' :
                                                            index === 1 ? 'bg-stone-200 text-stone-700' :
                                                            index === 2 ? 'bg-orange-100 text-orange-800' :
                                                            'bg-stone-100 text-stone-500'
                                                        }`}>
                                                            {index + 1}
                                                        </span>
                                                        <UserAvatar user={artisan} className="w-8 h-8 shrink-0" />
                                                        <div className="min-w-0">
                                                            <p className="font-bold text-stone-900 text-xs tracking-tight truncate">{artisan.name}</p>
                                                            <p className="text-[10px] font-medium text-stone-500 truncate">{artisan.shop_name}</p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="px-5 py-3.5 text-right">
                                                    <p className="font-extrabold text-stone-900 text-xs">₱{Number(artisan.total_gmv).toLocaleString()}</p>
                                                    <p className="text-[10px] text-stone-400 font-medium">{artisan.orders_count} {artisan.orders_count === 1 ? 'order' : 'orders'}</p>
                                                </td>
                                                <td className="px-5 py-3.5 text-right print:hidden">
                                                    <a
                                                        href={artisan.shop_slug ? route('shop.seller', artisan.shop_slug) : '#'}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex items-center gap-1 rounded-lg bg-stone-50 hover:bg-stone-100 px-2.5 py-1 text-[10px] font-bold text-stone-700 transition border border-stone-200 shadow-sm"
                                                        title="View Public Storefront"
                                                    >
                                                        <span>View</span>
                                                        <ExternalLink size={10} />
                                                    </a>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>

                                {/* Mobile Stacked Card View */}
                                <div className="sm:hidden print:hidden divide-y divide-stone-100">
                                    {topArtisans.map((artisan, index) => (
                                        <div key={artisan.id} className="p-3.5 space-y-2.5 hover:bg-[#FCF7F2]/20 transition duration-150">
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <span className={`flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-extrabold shrink-0 ${
                                                        index === 0 ? 'bg-amber-100 text-amber-800' :
                                                        index === 1 ? 'bg-stone-200 text-stone-700' :
                                                        index === 2 ? 'bg-orange-100 text-orange-800' :
                                                        'bg-stone-100 text-stone-500'
                                                    }`}>
                                                        {index + 1}
                                                    </span>
                                                    <UserAvatar user={artisan} className="w-8 h-8 shrink-0" />
                                                    <div className="min-w-0">
                                                        <p className="font-bold text-stone-900 text-xs tracking-tight truncate">{artisan.name}</p>
                                                        <p className="text-[10px] font-medium text-stone-500 truncate">{artisan.shop_name}</p>
                                                    </div>
                                                </div>
                                                <a
                                                    href={artisan.shop_slug ? route('shop.seller', artisan.shop_slug) : '#'}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="inline-flex items-center gap-1 rounded-lg bg-stone-50 hover:bg-stone-100 px-2.5 py-1 text-[10px] font-bold text-stone-700 transition border border-stone-200 shadow-sm shrink-0"
                                                    title="View Public Storefront"
                                                >
                                                    <span>View</span>
                                                    <ExternalLink size={10} />
                                                </a>
                                            </div>
                                            <div className="flex items-center justify-between pt-1 border-t border-stone-100/80 text-xs">
                                                <span className="text-[10px] text-stone-400 font-medium">{artisan.orders_count} {artisan.orders_count === 1 ? 'order' : 'orders'}</span>
                                                <p className="font-extrabold text-stone-900 text-xs">₱{Number(artisan.total_gmv).toLocaleString()}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <div className="flex flex-col items-center justify-center p-12 text-center">
                                <p className="text-sm font-bold text-stone-400">No sales recorded yet.</p>
                            </div>
                        )}
                    </div>
                </div>

                {/* Seller Activity & Outreach */}
                <div className="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden flex flex-col print-avoid-break">
                    <div className="px-5 py-4 border-b border-stone-100 bg-stone-50/30">
                        <h3 className="font-bold text-stone-900 text-sm sm:text-base flex items-center gap-2">
                            <AlertTriangle className="text-amber-500" size={16} />
                            Seller Activity &amp; Outreach
                        </h3>
                        <p className="text-xs font-medium text-stone-500 mt-0.5">Artisans needing check-in due to storefront inactivity.</p>
                    </div>
                    <div className="px-5 py-3 bg-stone-50/50 border-b border-stone-100 flex items-center justify-around text-center text-xs">
                        <div className="flex items-center gap-1.5">
                            <span className="w-1.5 h-1.5 rounded-full" style={{ backgroundColor: '#10b981' }}></span>
                            <span className="text-stone-500 text-[10px] uppercase font-bold tracking-wider">Active Recently:</span>
                            <span className="text-emerald-700 font-extrabold text-xs">{churn.active}</span>
                        </div>
                        <div className="border-l border-stone-200 h-3"></div>
                        <div className="flex items-center gap-1.5">
                            <span className="w-1.5 h-1.5 rounded-full" style={{ backgroundColor: '#d97706' }}></span>
                            <span className="text-stone-500 text-[10px] uppercase font-bold tracking-wider">Needs Check-in:</span>
                            <span className="text-amber-700 font-extrabold text-xs">{churn.atRisk}</span>
                        </div>
                        <div className="border-l border-stone-200 h-3"></div>
                        <div className="flex items-center gap-1.5">
                            <span className="w-1.5 h-1.5 rounded-full" style={{ backgroundColor: '#78716c' }}></span>
                            <span className="text-stone-500 text-[10px] uppercase font-bold tracking-wider">Inactive:</span>
                            <span className="text-stone-700 font-extrabold text-xs">{churn.churned}</span>
                        </div>
                    </div>
                    <div className="overflow-x-auto flex-1">
                        {churn.atRiskList?.length > 0 ? (
                            <>
                                {/* Desktop Table View */}
                                <table className="hidden sm:table print:table w-full text-left border-collapse">
                                    <thead className="bg-stone-50 border-b border-stone-100">
                                        <tr>
                                            <th className="px-5 py-3 text-[9px] font-bold text-stone-400 uppercase tracking-widest">Artisan</th>
                                            <th className="px-4 py-3 text-left text-[9px] font-bold text-stone-400 uppercase tracking-widest">Activity Status</th>
                                            <th className="px-5 py-3 text-right text-[9px] font-bold text-stone-400 uppercase tracking-widest print:hidden">Outreach</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-stone-100">
                                        {churn.atRiskList.map(artisan => (
                                            <tr key={artisan.id} className="hover:bg-[#FCF7F2]/20 transition duration-150">
                                                <td className="px-5 py-3.5">
                                                    <div className="flex items-center gap-3">
                                                        <UserAvatar user={artisan} className="w-8 h-8 shrink-0" />
                                                        <div className="min-w-0">
                                                            <p className="font-bold text-stone-900 text-xs tracking-tight truncate">{artisan.name}</p>
                                                            <p className="text-[10px] font-medium text-stone-500 truncate">{artisan.shop_name}</p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <div className="flex flex-col gap-0.5">
                                                        <span className={`inline-flex self-start px-2 py-0.5 rounded-full text-[9px] font-extrabold ${
                                                            artisan.status === 'Needs Check-in' || artisan.status === 'At Risk'
                                                                ? 'bg-amber-50 text-amber-700 border border-amber-200' 
                                                                : 'bg-stone-100 text-stone-600 border border-stone-200'
                                                        }`}>
                                                            {artisan.status === 'At Risk' ? 'Needs Check-in' : (artisan.status || 'Inactive')}
                                                        </span>
                                                        <span className="text-[10px] text-stone-450 font-medium">
                                                            {artisan.last_seen === 'Never' ? 'No recent activity' : artisan.last_seen}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td className="px-5 py-3.5 text-right print:hidden">
                                                    <button
                                                        type="button"
                                                        disabled={reengagingId === artisan.id}
                                                        onClick={() => handleReengageArtisan(artisan)}
                                                        className={`inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-[10px] font-bold transition border shadow-sm min-h-[30px] active:scale-95 disabled:opacity-60 ${
                                                            contactedIds.has(artisan.id)
                                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
                                                                : 'bg-stone-150 hover:bg-stone-200 text-stone-700 border-stone-200'
                                                        }`}
                                                        title={`Send friendly check-in reminder to ${artisan.email || artisan.name}`}
                                                    >
                                                        {reengagingId === artisan.id ? (
                                                            <>
                                                                <Loader2 size={11} className="animate-spin text-stone-500" />
                                                                <span>Sending...</span>
                                                            </>
                                                        ) : contactedIds.has(artisan.id) ? (
                                                            <>
                                                                <Check size={12} className="text-emerald-600" />
                                                                <span>Reminded</span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Mail size={12} className="text-stone-500" />
                                                                <span>Send Reminder</span>
                                                            </>
                                                        )}
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>

                                {/* Mobile Stacked Card View */}
                                <div className="sm:hidden print:hidden divide-y divide-stone-100">
                                    {churn.atRiskList.map(artisan => (
                                        <div key={artisan.id} className="p-3.5 space-y-2.5 hover:bg-[#FCF7F2]/20 transition duration-150">
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <UserAvatar user={artisan} className="w-8 h-8 shrink-0" />
                                                    <div className="min-w-0">
                                                        <p className="font-bold text-stone-900 text-xs tracking-tight truncate">{artisan.name}</p>
                                                        <p className="text-[10px] font-medium text-stone-500 truncate">{artisan.shop_name}</p>
                                                    </div>
                                                </div>
                                                <span className={`inline-flex shrink-0 px-2 py-0.5 rounded-full text-[9px] font-extrabold ${
                                                    artisan.status === 'Needs Check-in' || artisan.status === 'At Risk'
                                                        ? 'bg-amber-50 text-amber-700 border border-amber-200' 
                                                        : 'bg-stone-100 text-stone-600 border border-stone-200'
                                                }`}>
                                                    {artisan.status === 'At Risk' ? 'Needs Check-in' : (artisan.status || 'Inactive')}
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between pt-1 border-t border-stone-100/80 gap-2">
                                                <span className="text-[10px] text-stone-450 font-medium">
                                                    {artisan.last_seen === 'Never' ? 'No recent activity' : artisan.last_seen}
                                                </span>
                                                <button
                                                    type="button"
                                                    disabled={reengagingId === artisan.id}
                                                    onClick={() => handleReengageArtisan(artisan)}
                                                    className={`inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-[10px] font-bold transition border shadow-sm min-h-[30px] active:scale-95 disabled:opacity-60 shrink-0 ${
                                                        contactedIds.has(artisan.id)
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
                                                            : 'bg-stone-150 hover:bg-stone-200 text-stone-700 border-stone-200'
                                                    }`}
                                                    title={`Send friendly check-in reminder to ${artisan.email || artisan.name}`}
                                                >
                                                    {reengagingId === artisan.id ? (
                                                        <>
                                                            <Loader2 size={11} className="animate-spin text-stone-500" />
                                                            <span>Sending...</span>
                                                        </>
                                                    ) : contactedIds.has(artisan.id) ? (
                                                        <>
                                                            <Check size={12} className="text-emerald-600" />
                                                            <span>Reminded</span>
                                                        </>
                                                    ) : (
                                                        <>
                                                            <Mail size={12} className="text-stone-500" />
                                                            <span>Reminder</span>
                                                        </>
                                                    )}
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <div className="flex flex-col items-center justify-center p-12 text-center">
                                <p className="text-sm font-bold text-stone-400">All sellers active.</p>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </div>

        {/* Dedicated Executive Print Report (Standard 2-Page Layout — lazy-loaded on print) */}
        {isPrintReportReady && (
            <Suspense fallback={null}>
                <AdminPrintReportView
                    transactions={transactions}
                    churn={churn}
                    categories={categories}
                    health={health}
                    topArtisans={topArtisans}
                    chartFilter={chartFilter}
                    currentChartData={currentChartData}
                    pieData={pieData}
                />
            </Suspense>
        )}
        </>
    );
}

Insights.layout = page => <AdminLayout title="Platform Insights">{page}</AdminLayout>;