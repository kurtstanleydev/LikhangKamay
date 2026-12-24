import React from 'react';
import { AreaChart, Area, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer } from 'recharts';
import WidgetErrorBoundary from '@/Components/Common/WidgetErrorBoundary';
export default function RevenueAnalyticsChart({ chartFilter, setChartFilter, currentChartData, isLoading }) {
    return (
        <div className="lg:col-span-2">
            <WidgetErrorBoundary widgetName="Revenue Analytics">
                <div className="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
            <div className="flex justify-between items-center mb-6">
                <h2 className="text-lg font-bold text-gray-900">Revenue Analytics</h2>
                <div className="flex bg-gray-100 p-1 rounded-lg">
                    {['Monthly', 'Yearly'].map((filter) => (
                        <button key={filter} onClick={() => setChartFilter(filter)} className={`px-4 py-1.5 rounded-md text-xs font-bold transition-all active:scale-95 min-h-[36px] sm:min-h-0 ${chartFilter === filter ? 'bg-white text-clay-700 shadow-sm' : 'text-gray-500 hover:text-gray-700'}`}>
                            {filter}
                        </button>
                    ))}
                </div>
            </div>
            <div className="h-80 w-full relative">
                {isLoading ? (
                    <div className="absolute inset-0 flex items-center justify-center bg-white/50 z-10 rounded-xl transition-all"><div className="h-full w-full relative overflow-hidden rounded-xl bg-stone-50/50"><div className="absolute inset-0 -translate-x-full animate-[shimmer_1.5s_infinite] bg-gradient-to-r from-transparent via-white/40 to-transparent"></div></div></div>
                ) : null}
                {currentChartData.length > 0 ? (
                    <ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={0} debounce={50}>
                        <AreaChart data={currentChartData} margin={{ top: 10, right: 15, left: 10, bottom: 15 }}>
                            <defs><linearGradient id="colorRevenue" x1="0" y1="0" x2="0" y2="1"><stop offset="5%" stopColor="#c07251" stopOpacity={0.15}/> <stop offset="95%" stopColor="#c07251" stopOpacity={0}/></linearGradient></defs>
                            <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#f3f4f6" />
                            <XAxis dataKey="name" axisLine={false} tickLine={false} tick={{fill: '#9ca3af', fontSize: 12}} dy={10} />
                            <YAxis 
                                width={56} 
                                axisLine={false} 
                                tickLine={false} 
                                tick={{fill: '#9ca3af', fontSize: 11}} 
                                tickFormatter={(val) => {
                                    const num = Number(val || 0);
                                    if (num === 0) return '₱0';
                                    const abs = Math.abs(num);
                                    const sign = num < 0 ? '-' : '';
                                    if (abs >= 1000000) return `${sign}₱${(abs / 1000000).toFixed(1).replace(/\.0$/, '')}M`;
                                    if (abs >= 10000) return `${sign}₱${(abs / 1000).toFixed(0)}k`;
                                    return `${sign}₱${abs.toLocaleString()}`;
                                }} 
                            />
                            <Tooltip contentStyle={{ borderRadius: '12px', border: 'none', boxShadow: '0 10px 15px -3px rgb(0 0 0 / 0.1)' }} formatter={(value) => { const num = Number(value || 0); return num < 0 ? `-₱${Math.abs(num).toLocaleString()}` : `₱${num.toLocaleString()}`; }} cursor={{ stroke: '#c07251', strokeWidth: 1, strokeDasharray: '4 4' }} />
                            <Area type="monotone" dataKey="value" stroke="#c07251" strokeWidth={3} fillOpacity={1} fill="url(#colorRevenue)" dot={{ r: 4, fill: '#c07251', strokeWidth: 2, stroke: '#fff' }} activeDot={{ r: 6, strokeWidth: 0 }} />
                        </AreaChart>
                    </ResponsiveContainer>
                ) : (
                    <div className="h-full flex items-center justify-center text-gray-400">No revenue data available for this period.</div>
                )}
            </div>
            </div>
        </WidgetErrorBoundary>
        </div>
    );
}