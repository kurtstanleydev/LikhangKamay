import React, { useState, useEffect, useCallback, useRef, lazy, Suspense } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import SellerWorkspaceLayout, { useSellerWorkspaceShell } from '@/Layouts/SellerWorkspaceLayout';
import SellerHeader from '@/Layouts/SellerHeader';
import DashboardKPIs from '@/Components/Seller/Dashboard/DashboardKPIs';
import ShopHealthStrip from '@/Components/Seller/Dashboard/ShopHealthStrip';
import RecentOrdersPreview from '@/Components/Seller/Dashboard/RecentOrdersPreview';
import WelcomeModal from '@/Components/Seller/Dashboard/WelcomeModal';
import ErrorBoundary from '@/Components/ErrorBoundary';
import WidgetErrorBoundary from '@/Components/Common/WidgetErrorBoundary';
const RevenueAnalyticsChart = lazy(() => import('@/Components/Seller/Dashboard/RevenueAnalyticsChart'));
const SalesByCategoryChart = lazy(() => import('@/Components/Seller/Dashboard/SalesByCategoryChart'));
export default function Dashboard({ auth }) {
    const { metrics = {}, chartData = {}, categoryData = [], recentOrders = {}, filters = {} } = usePage().props;
    const { openSidebar } = useSellerWorkspaceShell();
    const [chartFilter, setChartFilter] = useState('Monthly');
    const [search, setSearch] = useState(filters?.search || '');
    const [status, setStatus] = useState(filters?.status || 'All');
    const [date, setDate] = useState(filters?.date || '');
    const [isLoading, setIsLoading] = useState(false);
    const searchTimeoutRef = useRef(null);
    const [shouldAnimateKPI, setShouldAnimateKPI] = useState(true);
    useEffect(() => {
        const timer = setTimeout(() => setShouldAnimateKPI(false), 2000);
        return () => clearTimeout(timer);
    }, []);
    const isNewlyApproved = auth?.user?.approved_at ? (new Date() - new Date(auth?.user?.approved_at)) / (1000 * 60 * 60 * 24) <= 7 : false;
    const [showWelcome, setShowWelcome] = useState(
        auth?.user?.role === 'artisan' && 
        (auth?.user?.artisan_welcomed === 0 || auth?.user?.artisan_welcomed === false) &&
        isNewlyApproved
    );
    const closeWelcomeModal = () => {
        setShowWelcome(false);
        router.post(route('artisan.welcome.dismiss'), {}, { preserveScroll: true, preserveState: true });
    };
    const currentChartData = chartFilter === 'Monthly' ? (chartData?.monthly || []) : (chartData?.yearly || []);
    const applyFilters = useCallback((overrides = {}) => {
        const params = { search, status, date, ...overrides };
        setIsLoading(true);
        router.get(route('dashboard'), params, { preserveState: true, preserveScroll: true, replace: true, only: ['recentOrders', 'filters'], onFinish: () => setIsLoading(false) });
    }, [search, status, date]);
    const handleSearchChange = (e) => {
        const val = e.target.value;
        setSearch(val);
        if (searchTimeoutRef.current) clearTimeout(searchTimeoutRef.current);
        searchTimeoutRef.current = setTimeout(() => applyFilters({ search: val }), 400);
    };
    useEffect(() => () => clearTimeout(searchTimeoutRef.current), []);
    const handleStatusChange = (e) => {
        const val = e.target.value;
        setStatus(val);
        applyFilters({ status: val });
    };
    const handleDateChange = (e) => {
        const val = e.target.value;
        setDate(val);
        applyFilters({ date: val });
    };
    return (
        <>
            <Head title="Dashboard" />
            <SellerHeader title={(() => { const hour = new Date().getHours(); const firstName = auth?.user?.name ? auth.user.name.split(' ')[0] : 'Artisan'; if (hour < 12) return `Good morning, ${firstName}`; if (hour < 18) return `Good afternoon, ${firstName}`; return `Good evening, ${firstName}`; })()} subtitle="Monitor daily sales, active orders, and shop performance." auth={auth} onMenuClick={openSidebar} />
            <div className="flex-1 p-6 space-y-6">
                <WidgetErrorBoundary widgetName="Overview KPIs"><DashboardKPIs metrics={metrics} isLoading={isLoading} shouldAnimateKPI={shouldAnimateKPI} /></WidgetErrorBoundary>
                <WidgetErrorBoundary widgetName="Shop Health"><ShopHealthStrip metrics={metrics} /></WidgetErrorBoundary>
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <ErrorBoundary
                        resetKey={chartFilter}
                        fallback={({ retry }) => (
                            <div className="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex flex-col items-center justify-center min-h-[416px] text-center gap-3">
                                <p className="text-xs text-stone-500 font-medium">Unable to load revenue chart.</p>
                                <button type="button" onClick={retry} className="px-3 py-1.5 text-xs font-bold text-clay-700 hover:text-clay-800 bg-clay-50 hover:bg-clay-100 rounded-lg transition">Retry</button>
                            </div>
                        )}
                    >
                        <Suspense fallback={
                            <div className="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex flex-col justify-between min-h-[416px] animate-pulse">
                                <div className="flex justify-between items-center mb-6"><div className="space-y-2"><div className="h-5 w-36 bg-stone-100 rounded-lg" /> <div className="h-3 w-24 bg-stone-100 rounded-lg" /></div> <div className="h-8 w-32 bg-stone-100 rounded-lg" /></div>
                                <div className="flex-1 w-full bg-stone-50/60 rounded-xl flex items-center justify-center"><span className="text-xs text-stone-400 font-medium">Loading revenue chart...</span></div>
                            </div>
                        }>
                            <RevenueAnalyticsChart chartFilter={chartFilter} setChartFilter={setChartFilter} currentChartData={currentChartData} isLoading={isLoading} />
                        </Suspense>
                    </ErrorBoundary>
                    <ErrorBoundary
                        fallback={({ retry }) => (
                            <div className="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex flex-col items-center justify-center min-h-[416px] text-center gap-3">
                                <p className="text-xs text-stone-500 font-medium">Unable to load sales by category.</p>
                                <button type="button" onClick={retry} className="px-3 py-1.5 text-xs font-bold text-clay-700 hover:text-clay-800 bg-clay-50 hover:bg-clay-100 rounded-lg transition">Retry</button>
                            </div>
                        )}
                    >
                        <Suspense fallback={
                            <div className="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex flex-col justify-between min-h-[416px] animate-pulse">
                                <div className="space-y-2 mb-4"><div className="h-5 w-36 bg-stone-100 rounded-lg" /> <div className="h-3 w-24 bg-stone-100 rounded-lg" /></div>
                                <div className="flex-1 flex items-center justify-center"><div className="w-36 h-36 rounded-full border-4 border-stone-100 border-t-clay-600 animate-spin" /></div>
                            </div>
                        }>
                            <SalesByCategoryChart categoryData={categoryData} isLoading={isLoading} />
                        </Suspense>
                    </ErrorBoundary>
                </div>
                <RecentOrdersPreview recentOrders={recentOrders} search={search} handleSearchChange={handleSearchChange} status={status} handleStatusChange={handleStatusChange} date={date} handleDateChange={handleDateChange} isLoading={isLoading} />
            </div>
            <WelcomeModal show={showWelcome} onClose={closeWelcomeModal} />
        </>
    );
}
Dashboard.layout = (page) => (<SellerWorkspaceLayout active="overview">{page}</SellerWorkspaceLayout>);