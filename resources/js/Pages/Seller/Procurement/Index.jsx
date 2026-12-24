import React, { useState, useEffect } from 'react';
import { Head, useForm, router, usePage, Link } from '@inertiajs/react';
import { Plus, AlertCircle, Store, ArrowRight, AlertTriangle } from 'lucide-react';
import { useToast } from '@/Components/ToastContext';
import SellerHeader from '@/Layouts/SellerHeader';
import useSellerModuleAccess from '@/hooks/useSellerModuleAccess';
import useConstraintValidation from '@/hooks/useConstraintValidation';
import SellerWorkspaceLayout, { useSellerWorkspaceShell } from '@/Layouts/SellerWorkspaceLayout';
import useFlashToast from '@/hooks/useFlashToast';
import ReadOnlyCapabilityNotice from '@/Components/Seller/Shared/ReadOnlyCapabilityNotice';
import ProcurementMetrics from '@/Components/Seller/Procurement/ProcurementMetrics';
import SuppliesTable from '@/Components/Seller/Procurement/SuppliesTable';
import AddSupplyModal from '@/Components/Seller/Procurement/AddSupplyModal';
import EditSupplyModal from '@/Components/Seller/Procurement/EditSupplyModal';
import RestockSupplyModal from '@/Components/Seller/Procurement/RestockSupplyModal';
import RequestRestockModal from '@/Components/Seller/Procurement/RequestRestockModal';
import DeleteSupplyModal from '@/Components/Seller/Procurement/DeleteSupplyModal';
const FALLBACK_CATEGORIES = ['Finished Goods', 'Tools', 'Packaging', 'Glazes', 'Other'];
const FALLBACK_UNITS = ['pcs', 'kg', 'liters', 'bags', 'boxes', 'sets'];
const generateSKU = () =>
    "LK-" +
    Math.floor(Math.random() * 0xffff)
        .toString(16)
        .toUpperCase()
        .padStart(4, "0");
export default function ProcurementIndex({ auth, supplies, totalItems, lowStockItems, totalValue, initTab, availableCategories = [], availableUnits = [] }) {
    const { addToast } = useToast();
    const { canEdit: canEditProcurement, isReadOnly: isProcurementReadOnly } = useSellerModuleAccess('procurement');
    const { canEdit: canEditStockRequests } = useSellerModuleAccess('stock_requests');
    const { openSidebar } = useSellerWorkspaceShell();
    const { flash, filters = {} } = usePage().props;
    const [showAddModal, setShowAddModal] = useState(false);
    const [showEditModal, setShowEditModal] = useState(false);
    const [showRestockModal, setShowRestockModal] = useState(false);
    const [showConfirmRequest, setShowConfirmRequest] = useState(false);
    const [showDeleteModal, setShowDeleteModal] = useState(false);
    const [selectedSupply, setSelectedSupply] = useState(null);
    const [supplyToEdit, setSupplyToEdit] = useState(null);
    const [supplyToDelete, setSupplyToDelete] = useState(null);
    const [supplyToRequest, setSupplyToRequest] = useState(null);
    const [requestQuantity, setRequestQuantity] = useState(0);
    const [neededByDate, setNeededByDate] = useState('');
    const [urgencyLevel, setUrgencyLevel] = useState('routine');
    const [requestNotes, setRequestNotes] = useState('');
    const [isSubmittingRequest, setIsSubmittingRequest] = useState(false);
    const [actionNotice, setActionNotice] = useState(null);
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [filterCategory, setFilterCategory] = useState('all');
    const [isNavigating, setIsNavigating] = useState(false);
    const [shouldAnimateKPI, setShouldAnimateKPI] = useState(true);
    useEffect(() => {
        const timer = setTimeout(() => setShouldAnimateKPI(false), 2000);
        return () => clearTimeout(timer);
    }, []);
    useEffect(() => {
        const unbindStart = router.on('start', () => setIsNavigating(true));
        const unbindFinish = router.on('finish', () => setIsNavigating(false));
        return () => { unbindStart(); unbindFinish(); };
    }, []);
    // Sync search from URL (for Global Search support)
    useEffect(() => {
        if (filters.search && filters.search !== searchTerm) { setSearchTerm(filters.search); }
    }, [filters.search]);
    useFlashToast(flash, addToast);
    const { data, setData, post, processing, reset, errors } = useForm({ name: '', category: 'Finished Goods', quantity: 0, unit: 'pcs', min_stock: 10, max_stock: 500, unit_cost: '', supplier: '', notes: '', sku: '' });
    const categoriesList = availableCategories.length > 0 ? availableCategories : FALLBACK_CATEGORIES;
    const unitsList = availableUnits.length > 0 ? availableUnits : FALLBACK_UNITS;
    const skuValidation = useConstraintValidation('supply_sku_uniqueness', data.sku);
    const restockForm = useForm({ quantity: 0 });
    const openAddModal = () => {
        reset();
        setData({ name: '', category: 'Finished Goods', quantity: 0, unit: 'pcs', min_stock: 10, max_stock: 500, unit_cost: '', supplier: '', notes: '', sku: generateSKU() });
        setShowAddModal(true);
    };
    const handleAddSubmit = (e) => {
        e.preventDefault();
        if (!canEditProcurement) return;
        post(route('supplies.store'), {
            onSuccess: () => {
                reset();
                setShowAddModal(false);
                setActionNotice(null);
            },
            onError: () => {
                setActionNotice('Supply could not be saved yet. Review the form and try again.');
                addToast('Supply could not be saved yet.', 'error');
            },
        });
    };
    const handleRestockSubmit = (e) => {
        e.preventDefault();
        if (!canEditProcurement) return;
        restockForm.post(route('supplies.restock', selectedSupply.id), {
            onSuccess: () => {
                restockForm.reset();
                setShowRestockModal(false);
                setSelectedSupply(null);
                setActionNotice(null);
            },
            onError: () => {
                setActionNotice('Restock update failed. Try again once the quantity looks correct.');
                addToast('Restock update failed.', 'error');
            },
        });
    };
    const handleEditClick = (supply) => {
        if (!canEditProcurement) return;
        setSupplyToEdit(supply);
        setShowEditModal(true);
    };
    const handleDeleteClick = (supply) => {
        if (!canEditProcurement) return;
        setSupplyToDelete(supply);
        setShowDeleteModal(true);
    };
    const confirmDelete = () => {
        if (!canEditProcurement) return;
        router.delete(route('supplies.destroy', supplyToDelete.id), {
            onSuccess: () => {
                setShowDeleteModal(false);
                setSupplyToDelete(null);
                setActionNotice(null);
                addToast('Material archived.', 'success');
            },
            onError: () => {
                setActionNotice('This supply could not be archived right now.');
                addToast('Archiving failed.', 'error');
            },
        });
    };
    const handleRequestRestockClick = (supply) => {
        setSupplyToRequest(supply);
        setRequestQuantity(supply.min_stock * 2);
        setNeededByDate('');
        setUrgencyLevel('routine');
        setRequestNotes('');
        setShowConfirmRequest(true);
    };
    const handleRequestRestockSubmit = () => {
        if (!canEditStockRequests || !supplyToRequest) return;
        setIsSubmittingRequest(true);
        router.post(route('supplies.request', supplyToRequest.id), {
            quantity: requestQuantity,
            needed_by_date: neededByDate || null,
            urgency_level: urgencyLevel,
            notes: requestNotes || null,
        }, { 
            preserveScroll: true,
            onSuccess: () => {
                setShowConfirmRequest(false);
                setActionNotice(null);
                addToast('Restock request submitted to Finance.', 'success');
            },
            onError: () => {
                setActionNotice('Restock request could not be submitted right now.');
                addToast('Restock request failed.', 'error');
            },
            onFinish: () => { setIsSubmittingRequest(false); }
        });
    };
    const handleQuickRestock = (supply, amount) => {
        if (!canEditProcurement) return;
        router.post(route('supplies.restock', supply.id), { 
            quantity: amount 
        }, {
            preserveScroll: true,
            onSuccess: () => {
                addToast(`Added ${amount} ${supply.unit} to ${supply.name}`, 'success');
            },
            onError: () => { addToast('Failed to update stock', 'error'); }
        });
    };
    return (
        <div className="min-h-screen bg-[#FDFBF9] flex font-sans text-gray-800">
            <Head title="Inventory" />
            <div className="flex-1 flex flex-col min-w-0 transition-all duration-300">
                <SellerHeader title="Inventory" subtitle="Track raw materials, inventory levels, and stock purchase orders." auth={auth} onMenuClick={openSidebar} badge={{ label: 'Enterprise', iconColor: 'text-emerald-400' }} />
                <main className="p-4 sm:p-6 space-y-6">
                    {isProcurementReadOnly && (<ReadOnlyCapabilityNotice label="Inventory are read only for your account. Supply updates are disabled." />)}
                    {actionNotice && (<div className="inline-flex items-center gap-2 rounded-full border border-amber-200 bg-amber-50 px-3 py-1.5 text-[11px] font-semibold text-amber-700"><AlertCircle size={13} /> {actionNotice}</div>)}
                    {lowStockItems > 0 && (
                        <div className="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-xs text-amber-900 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div className="flex items-center gap-3"><div className="rounded-xl bg-amber-100 p-2 text-amber-700 shrink-0"> <AlertTriangle size={18} /></div>
                                <div><span className="font-bold block text-sm text-stone-900">{lowStockItems} {lowStockItems === 1 ? 'material is' : 'materials are'} running low</span> <p className="text-stone-500 text-xs">Stock levels have dropped below your workshop minimum thresholds.</p></div>
                            </div>
                            <Link href={route('seller.supply-hub.index')} className="inline-flex items-center gap-1.5 rounded-xl bg-clay-600 px-3.5 py-2 text-xs font-bold text-white shadow-2xs hover:bg-clay-700 transition-colors shrink-0"><Store size={14} /> <span>Source on Supply Hub</span> <ArrowRight size={13} /></Link>
                        </div>
                    )}
                    <ProcurementMetrics totalItems={totalItems} lowStockItems={lowStockItems} totalValue={totalValue} shouldAnimateKPI={shouldAnimateKPI} />
                    <SuppliesTable 
                        supplies={supplies}
                        categoriesList={categoriesList}
                        canEditProcurement={canEditProcurement}
                        canEditStockRequests={canEditStockRequests}
                        isNavigating={isNavigating}
                        searchTerm={searchTerm}
                        setSearchTerm={setSearchTerm}
                        filterCategory={filterCategory}
                        setFilterCategory={setFilterCategory}
                        onQuickRestock={handleQuickRestock}
                        onRequestRestock={handleRequestRestockClick}
                        onEdit={handleEditClick}
                        onDelete={handleDeleteClick}
                        onOpenAddSupply={openAddModal}
                    />
                    {canEditProcurement && (
                        <button type="button" onClick={openAddModal} aria-label="Add new raw material" className="fixed bottom-6 right-4 z-40 md:hidden flex items-center gap-2 rounded-full bg-clay-600 px-4 py-3 text-sm font-bold text-white shadow-xl shadow-clay-900/20 active:scale-95 transition-all hover:bg-clay-700 min-h-[48px] focus:outline-none focus:ring-2 focus:ring-clay-500 focus:ring-offset-2">
                            <Plus size={18} className="shrink-0" />
                            <span>Add Material</span>
                        </button>
                    )}
                </main>
            </div>
            <AddSupplyModal show={showAddModal} onClose={() => setShowAddModal(false)} canEditProcurement={canEditProcurement} categoriesList={categoriesList} unitsList={unitsList} data={data} setData={setData} errors={errors} processing={processing} onSubmit={handleAddSubmit} skuValidation={skuValidation} />
            <EditSupplyModal show={showEditModal} onClose={() => { setShowEditModal(false); setSupplyToEdit(null); }} canEditProcurement={canEditProcurement} supply={supplyToEdit} categoriesList={categoriesList} unitsList={unitsList} onSuccess={() => { addToast('Supply item updated successfully.', 'success'); }} />
            <RestockSupplyModal show={showRestockModal} onClose={() => { setShowRestockModal(false); setSelectedSupply(null); }} canEditProcurement={canEditProcurement} selectedSupply={selectedSupply} restockForm={restockForm} onSubmit={handleRestockSubmit} />
            <RequestRestockModal 
                show={showConfirmRequest}
                onClose={() => {
                    setShowConfirmRequest(false);
                    setSupplyToRequest(null);
                }}
                canEditStockRequests={canEditStockRequests}
                supply={supplyToRequest}
                requestQuantity={requestQuantity}
                setRequestQuantity={setRequestQuantity}
                neededByDate={neededByDate}
                setNeededByDate={setNeededByDate}
                urgencyLevel={urgencyLevel}
                setUrgencyLevel={setUrgencyLevel}
                notes={requestNotes}
                setNotes={setRequestNotes}
                onSubmit={handleRequestRestockSubmit}
                isSubmitting={isSubmittingRequest}
            />
            <DeleteSupplyModal show={showDeleteModal} onClose={() => { setShowDeleteModal(false); setSupplyToDelete(null); }} canEditProcurement={canEditProcurement} supply={supplyToDelete} onConfirm={confirmDelete} />
        </div>
    );
}
ProcurementIndex.layout = (page) => <SellerWorkspaceLayout active="procurement">{page}</SellerWorkspaceLayout>;