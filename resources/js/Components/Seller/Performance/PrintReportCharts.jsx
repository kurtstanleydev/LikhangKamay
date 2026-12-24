import React, { useMemo } from 'react';
import ContentTransition from '@/Components/ContentTransition';
import WorkspaceEmptyState from '@/Components/WorkspaceEmptyState';
import { DollarSign, Package } from 'lucide-react';
import { AreaChart, Area, XAxis, YAxis, CartesianGrid, ResponsiveContainer, PieChart, Pie, Cell, Tooltip as RechartsTooltip } from 'recharts';
const COLORS = ['#c07251', '#d97706', '#059669', '#57534e', '#e11d48', '#8c5a44'];
const pesoFormatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 0, maximumFractionDigits: 0 });
const formatPeso = (value) => pesoFormatter.format(Number(value || 0));
const formatYAxisPeso = (value) => {
    const num = Number(value || 0);
    if (num === 0) return '₱0';
    const abs = Math.abs(num);
    const sign = num < 0 ? '-' : '';
    if (abs >= 1000000) {
        return `${sign}₱${(abs / 1000000).toFixed(1).replace(/\.0$/, '')}M`;
    }
    if (abs >= 10000) {
        return `${sign}₱${(abs / 1000).toFixed(0)}k`;
    }
    return `${sign}₱${abs.toLocaleString()}`;
};
export default function PrintReportCharts({ isLoading, chartFilter = '', currentChartData = [], categoryData = [] }) {
    const chartDataList = Array.isArray(currentChartData) ? currentChartData : [];
    const categoryDataList = useMemo(() => {
        return Array.isArray(categoryData) ? categoryData : [];
    }, [categoryData]);
    const pieData = useMemo(() => {
        const active = categoryDataList.filter(c => Number(c.value || 0) > 0);
        if (active.length > 0) return active;
        return [{ category: 'No Sales', value: 1, isEmpty: true }];
    }, [categoryDataList]);
    return (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 performance-charts-container">
            <div className="min-w-0 lg:col-span-2 bg-white p-5 rounded-2xl shadow-sm border border-stone-100 flex flex-col relative overflow-hidden">
                <ContentTransition isShowingPlaceholder={isLoading} placeholder={ <div className="absolute inset-0 bg-white/60 z-10 flex items-center justify-center"><div className="h-full w-full relative overflow-hidden bg-stone-50/30"><div className="absolute inset-0 -translate-x-full animate-[shimmer_1.5s_infinite] bg-gradient-to-r from-transparent via-white/40 to-transparent"></div></div></div> }>
                    <div className="flex items-center justify-between mb-5">
                        <div><h3 className="text-base font-bold text-stone-900 leading-none">Revenue Trend</h3> <p className="text-xs text-stone-500 mt-1 font-medium">Income over time ({chartFilter.toLowerCase()} view)</p></div>
                        <span className="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-bold bg-clay-50 text-clay-700 border border-clay-200/50">{chartFilter}</span>
                    </div>
                    <div className="h-64 min-h-[250px] w-full min-w-0">
                        {chartDataList.length > 0 ? (
                            <>
                                <div className="print:hidden h-full w-full">
                                    <ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={0}>
                                        <AreaChart data={chartDataList} margin={{ top: 10, right: 15, left: 10, bottom: 15 }}>
                                            <defs><linearGradient id="colorRevenuePrintScreen" x1="0" y1="0" x2="0" y2="1"><stop offset="5%" stopColor="#c07251" stopOpacity={0.15} /> <stop offset="95%" stopColor="#c07251" stopOpacity={0} /></linearGradient></defs>
                                            <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f5f5f4" />
                                            <XAxis dataKey="name" axisLine={false} tickLine={false} tick={{ fill: '#a8a29e', fontSize: 12 }} dy={10} />
                                            <YAxis width={56} axisLine={false} tickLine={false} tick={{ fill: '#a8a29e', fontSize: 11 }} tickFormatter={(val) => formatYAxisPeso(val)} />
                                            <RechartsTooltip contentStyle={{ borderRadius: '16px', border: 'none', boxShadow: '0 10px 15px -3px rgb(0 0 0 / 0.1)' }} formatter={(value) => formatPeso(value)} cursor={{ stroke: '#c07251', strokeWidth: 1, strokeDasharray: '4 4' }} />
                                            <Area type="monotone" dataKey="value" stroke="#c07251" strokeWidth={3} fillOpacity={1} fill="url(#colorRevenuePrintScreen)" dot={{ r: 4, fill: '#c07251', strokeWidth: 2, stroke: '#fff' }} activeDot={{ r: 6, strokeWidth: 0 }} />
                                        </AreaChart>
                                    </ResponsiveContainer>
                                </div>
                                <div className="hidden print:flex print:justify-center w-full h-[230px]">
                                    <AreaChart width={445} height={220} data={chartDataList} margin={{ top: 10, right: 15, left: 10, bottom: 15 }}>
                                        <defs><linearGradient id="colorRevenuePrintPrint" x1="0" y1="0" x2="0" y2="1"><stop offset="5%" stopColor="#c07251" stopOpacity={0.15} /> <stop offset="95%" stopColor="#c07251" stopOpacity={0} /></linearGradient></defs>
                                        <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f5f5f4" />
                                        <XAxis dataKey="name" axisLine={false} tickLine={false} tick={{ fill: '#a8a29e', fontSize: 12 }} dy={10} />
                                        <YAxis width={56} axisLine={false} tickLine={false} tick={{ fill: '#a8a29e', fontSize: 11 }} tickFormatter={(val) => formatYAxisPeso(val)} />
                                        <Area type="monotone" dataKey="value" stroke="#c07251" strokeWidth={3} fillOpacity={1} fill="url(#colorRevenuePrintPrint)" dot={{ r: 4, fill: '#c07251', strokeWidth: 2, stroke: '#fff' }} isAnimationActive={false} />
                                    </AreaChart>
                                </div>
                            </>
                        ) : (
                            <div className="h-full"><WorkspaceEmptyState compact icon={DollarSign} title="No revenue data yet" description="Completed orders for this filter will appear here once your shop starts converting sales." actionLabel="View Orders" actionHref="/orders" /></div>
                        )}
                    </div>
                </ContentTransition>
            </div>
            <div className="min-w-0 bg-white p-5 rounded-2xl shadow-sm border border-stone-100 flex flex-col justify-between">
                <div><h3 className="text-lg font-bold text-stone-900">Sales by Category</h3> <p className="text-sm text-stone-500 mb-4">Total items sold</p></div>
                {categoryDataList.length > 0 ? (
                    <div className="h-[180px] w-full flex items-center justify-center relative">
                        <PieChart width={160} height={160}>
                            <Pie data={pieData} nameKey="category" cx={80} cy={80} innerRadius={45} outerRadius={70} paddingAngle={pieData.length > 1 ? 4 : 0} dataKey="value" stroke="none" isAnimationActive={false}>
                                {pieData.map((entry, index) => {
                                    const originalIndex = categoryDataList.findIndex(c => c.category === entry.category);
                                    const sliceColor = entry.isEmpty ? '#e7e5e4' : COLORS[originalIndex % COLORS.length];
                                    return (
                                        <Cell key={`cell-${index}`} fill={sliceColor} />
                                    );
                                })}
                            </Pie>
                            <RechartsTooltip contentStyle={{ borderRadius: '16px', border: 'none', boxShadow: '0 10px 15px -3px rgb(0 0 0 / 0.1)', fontSize: '11px', fontWeight: 600 }} formatter={(value, name) => [`${value} items`, name]} />
                        </PieChart>
                    </div>
                ) : (
                    <WorkspaceEmptyState compact icon={Package} title="No category sales yet" description="Category performance becomes available after your first completed orders." actionLabel="Manage Products" actionHref="/products" />
                )}
                {categoryDataList.length > 0 && (
                    <div className="mt-4 space-y-2 pt-3 border-t border-stone-100 max-h-[140px] overflow-y-auto pr-1">
                        {(() => {
                            const total = categoryDataList.reduce((sum, item) => sum + item.value, 0);
                            return categoryDataList.map((item, index) => (
                                <div key={index} className="flex flex-col gap-0.5">
                                    <div className="flex items-center justify-between text-[11px]">
                                        <div className="flex items-center gap-1.5 min-w-0"><span className="w-2 h-2 rounded-full shrink-0" style={{ backgroundColor: COLORS[index % COLORS.length] }} /> <span className="font-bold text-stone-900 truncate max-w-[120px]">{item.category || item.name}</span></div>
                                        <span className="font-black text-clay-700">{formatPeso(item.profit)}</span>
                                    </div>
                                    <div className="flex items-center justify-between text-[10px] text-stone-400"><span>{item.value} sold • {item.margin}% margin</span> <span className="font-bold">{total > 0 ? Math.round((item.value / total) * 100) : 0}% share</span></div>
                                </div>
                            ));
                        })()}
                    </div>
                )}
            </div>
        </div>
    );
}