import React, { useDeferredValue, useEffect, useMemo, useRef, useState } from 'react';
import { motion, AnimatePresence } from '@/lib/motion';
import { router, usePage } from '@inertiajs/react';
import { Users, Store } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import SlideOverDrawer from '@/Components/SlideOverDrawer';
import ConfirmationModal from '@/Components/ConfirmationModal';
import UserAvatar from '@/Components/UserAvatar';
import { useToast } from '@/Components/ToastContext';
import UserManagerFilters from '@/Components/Admin/Users/UserManagerFilters';
import UserTable from '@/Components/Admin/Users/UserTable';
import ArtisanApprovalsTab from '@/Components/Admin/Users/ArtisanApprovalsTab';
import DisciplinaryActionModal from '@/Components/Admin/DisciplinaryActionModal';
import { getAutoExpandedRows } from '@/utils/userManagerHelpers';
export default function UserManager({ users, filters, unlinkedStaffGroup = null, artisans, load_error = null }) {
    const { addToast } = useToast();
    const { pendingArtisanCount, url } = usePage().props;
    const activeTab = useMemo(() => {
        if (filters?.tab) return filters.tab;
        if (typeof window === 'undefined') return 'directory';
        const params = new URL(url || window.location.href, window.location.origin).searchParams;
        return params.get('tab') || 'directory';
    }, [url, filters?.tab]);
    const [search, setSearch] = useState(filters?.search || '');
    const [quickView, setQuickView] = useState('all');
    const [statusToggleTarget, setStatusToggleTarget] = useState(null);
    const [disciplinaryTarget, setDisciplinaryTarget] = useState(null);
    const [drawerArtisan, setDrawerArtisan] = useState(null);
    const [expandedRows, setExpandedRows] = useState(() =>
        filters?.search ? getAutoExpandedRows(users?.data || []) : {}
    );
    const deferredSearch = useDeferredValue(search);
    const searchTimeoutRef = useRef(null);
    const prevSearchProp = useRef(filters?.search);
    useEffect(() => {
        const visibleRowIds = new Set((users?.data || []).map((account) => String(account.id)));
        setExpandedRows((currentRows) => {
            const nextRows = Object.fromEntries(
                Object.entries(currentRows).filter(([accountId]) => visibleRowIds.has(accountId))
            );
            if (filters?.search) {
                return { ...nextRows, ...getAutoExpandedRows(users?.data || []) };
            }
            return nextRows;
        });
    }, [filters?.search, users?.data]);
    useEffect(() => {
        if (prevSearchProp.current !== filters?.search) {
            prevSearchProp.current = filters?.search;
            setSearch(filters?.search || '');
        }
    }, [filters?.search]);
    const executeSearch = (searchTerm) => {
        router.get(
            route('admin.users.manager'),
            {
                search: (searchTerm !== undefined ? searchTerm : search).trim(),
                role: filters.role || 'all',
                status: filters.status || 'all',
                verification: filters.verification || 'all',
                start_date: filters.start_date || '',
                end_date: filters.end_date || '',
                tab: 'directory',
            },
            { preserveState: true, preserveScroll: true, showProgress: false, replace: true }
        );
    };
    const handleSearchChange = (value) => {
        setSearch(value);
        if (searchTimeoutRef.current) { clearTimeout(searchTimeoutRef.current); }
        if (!value || value.trim() === '') {
            executeSearch('');
        } else {
            searchTimeoutRef.current = setTimeout(() => {
                executeSearch(value);
            }, 300);
        }
    };
    const handleSearch = (event) => {
        if (event) event.preventDefault();
        executeSearch(search);
    };
    const handleRoleFilter = (role) => {
        router.get(
            route('admin.users.manager'),
            { search: search.trim(), role, status: filters.status || 'all', verification: filters.verification || 'all', start_date: filters.start_date || '', end_date: filters.end_date || '', tab: 'directory' },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };
    const clearSearch = () => {
        setSearch('');
        router.get(
            route('admin.users.manager'),
            { search: '', role: filters.role || 'all', status: filters.status || 'all', verification: filters.verification || 'all', start_date: filters.start_date || '', end_date: filters.end_date || '', tab: 'directory' },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };
    const confirmToggleStatus = () => {
        if (statusToggleTarget) {
            router.post(route('admin.users.toggle-status', statusToggleTarget.id), {}, {
                preserveScroll: true,
                onStart: () => setStatusToggleTarget(null),
                onSuccess: () => { addToast('User status updated successfully.', 'success'); }
            });
        }
    };
    const toggleExpandedRow = (accountId) => {
        setExpandedRows((currentRows) => ({ ...currentRows, [String(accountId)]: !currentRows[String(accountId)] }));
    };
    const handleRowKeyDown = (event, accountId) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            toggleExpandedRow(accountId);
        }
    };
    const visibleNestedStaffCount = (users?.data || []).reduce(
        (total, account) => total + (account.staff_members?.length || 0),
        0
    ) + (unlinkedStaffGroup?.staff_members?.length || 0);
    const filteredAccounts = useMemo(() => {
        const accountRows = users?.data || [];
        if (quickView === 'all') return accountRows;
        return accountRows.filter((account) => {
            if (quickView === 'artisan_staff') { return account.role === 'artisan' && (account.staff_count ?? 0) > 0; }
            if (quickView === 'buyer_unverified') { return account.role === 'buyer' && !account.email_verified; }
            if (quickView === 'workspace_attention') {
                return account.role === 'artisan' &&
                    (account.staff_members || []).some((staffMember) => !staffMember.workspace_access_enabled || !staffMember.email_verified);
            }
            return true;
        });
    }, [quickView, users?.data]);
    return (
        <>
            <div className="space-y-6">
                {load_error && (<div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-800"><span>{load_error}</span></div>)}
                <AnimatePresence mode="wait">
                    <motion.div key={activeTab} initial={{ opacity: 0, y: 15 }}>
                        {activeTab === 'directory' && (
                            <div className="space-y-6">
                                <UserManagerFilters filters={filters} search={search} setSearch={handleSearchChange} handleSearch={handleSearch} handleRoleFilter={handleRoleFilter} clearSearch={clearSearch} quickView={quickView} setQuickView={setQuickView} visibleNestedStaffCount={visibleNestedStaffCount} usersTotal={users?.total || 0} deferredSearch={deferredSearch} />
                                <UserTable filteredAccounts={filteredAccounts} filters={filters} expandedRows={expandedRows} toggleExpandedRow={toggleExpandedRow} handleRowKeyDown={handleRowKeyDown} setDrawerArtisan={setDrawerArtisan} handleToggleStatus={setStatusToggleTarget} handleDiscipline={setDisciplinaryTarget} unlinkedStaffGroup={unlinkedStaffGroup} users={users} search={search} deferredSearch={deferredSearch} />
                            </div>
                        )}
                        {activeTab === 'approvals' && (<ArtisanApprovalsTab artisans={artisans} addToast={addToast} />)}
                    </motion.div>
                </AnimatePresence>
            </div>
            <ConfirmationModal
                isOpen={!!statusToggleTarget}
                onClose={() => setStatusToggleTarget(null)}
                onConfirm={confirmToggleStatus}
                title={statusToggleTarget?.banned_at ? "Reactivate Account" : "Suspend Account"}
                message={statusToggleTarget?.banned_at 
                    ? `Are you sure you want to reactivate the account for ${statusToggleTarget?.name}? They will immediately recover access to their account and workspace.` 
                    : `Are you sure you want to suspend the account for ${statusToggleTarget?.name}? They will be logged out and their platform access will be paused.`}
                icon={Users}
                iconBg={statusToggleTarget?.banned_at ? "bg-emerald-50 text-emerald-600" : "bg-red-50 text-red-600"}
                confirmText={statusToggleTarget?.banned_at ? "Reactivate User" : "Suspend User"}
                confirmColor={statusToggleTarget?.banned_at ? "bg-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500/30" : "bg-red-600 hover:bg-red-700 focus-visible:ring-red-500/30"}
                isVeryHighRisk={true}
            />
            <SlideOverDrawer show={!!drawerArtisan} onClose={() => setDrawerArtisan(null)} title={drawerArtisan ? `${drawerArtisan.shop_name || drawerArtisan.name}'s Staff` : 'Connected Staff'} widthClass="max-w-xl">
                {drawerArtisan && (
                    <div className="space-y-6">
                        <div className="rounded-2xl bg-stone-50 p-4 border border-stone-100">
                            <div className="flex items-center gap-3"><UserAvatar user={drawerArtisan} className="h-12 w-12 border border-white shadow-sm" /> <div><h4 className="text-sm font-bold text-stone-900">{drawerArtisan.shop_name || 'Primary Account'}</h4> <p className="text-xs text-stone-500 font-medium">{drawerArtisan.name} • {drawerArtisan.email}</p></div></div>
                        </div>
                        <div className="min-h-[400px]"><UserTable filteredAccounts={drawerArtisan.staff_members || []} filters={{}} expandedRows={{}} toggleExpandedRow={() => {}} handleRowKeyDown={() => {}} setDrawerArtisan={() => {}} unlinkedStaffGroup={null} users={{ last_page: 1 }} search="" deferredSearch="" /></div>
                    </div>
                )}
            </SlideOverDrawer>
            <DisciplinaryActionModal user={disciplinaryTarget} onClose={() => setDisciplinaryTarget(null)} onSuccess={() => { setDisciplinaryTarget(null); addToast('Account action applied successfully.', 'success'); }} />
        </>
    );
}
UserManager.layout = page => <AdminLayout title="User Directory & Approvals Center">{page}</AdminLayout>;