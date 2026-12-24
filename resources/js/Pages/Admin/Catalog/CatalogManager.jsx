import React, { useMemo } from 'react';
import { motion, AnimatePresence } from '@/lib/motion';
import { usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import CatalogKPIs from '@/Components/Admin/Catalog/CatalogKPIs';
import SponsorshipRequestsTable from '@/Components/Admin/Catalog/SponsorshipRequestsTable';
import ProductModerationTable from '@/Components/Admin/Catalog/ProductModerationTable';
export default function CatalogManager({ requests, products, filters, statusCounts, shops = [] }) {
    const { url } = usePage();
    const activeTab = useMemo(() => {
        if (typeof window === 'undefined') return 'moderation';
        const params = new URL(url, window.location.origin).searchParams;
        return params.get('tab') || 'moderation';
    }, [url]);
    const requestRows = useMemo(() => requests?.data || [], [requests?.data]);
    const totalRequests = requestRows.length;
    const pendingRequests = useMemo(() => requestRows.filter(r => r.status === 'pending').length, [requestRows]);
    const approvedRequests = useMemo(() => requestRows.filter(r => r.status === 'approved').length, [requestRows]);
    const uniqueShops = useMemo(() => new Set(requestRows.map(r => r.user?.id).filter(Boolean)).size, [requestRows]);
    return (
        <div className="max-w-6xl mx-auto space-y-6">
            <AnimatePresence mode="wait">
                {activeTab === 'sponsorships' && (<motion.div key="sponsorships-tab" initial={{ opacity: 0, y: 5 }} className="space-y-6"><CatalogKPIs totalRequests={totalRequests} pendingRequests={pendingRequests} approvedRequests={approvedRequests} uniqueShops={uniqueShops} /> <SponsorshipRequestsTable requests={requests} /></motion.div>)}
                {activeTab === 'moderation' && (<motion.div key="moderation-tab" initial={{ opacity: 0, y: 5 }} className="space-y-6"><ProductModerationTable products={products} filters={filters} statusCounts={statusCounts} shops={shops} /></motion.div>)}
            </AnimatePresence>
        </div>
    );
}
CatalogManager.layout = (page) => (<AdminLayout title="Catalog Manager">{page}</AdminLayout>);