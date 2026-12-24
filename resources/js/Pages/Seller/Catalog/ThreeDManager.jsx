/* global route */
import React, { useMemo, useState, Suspense, lazy } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import ConfirmationModal from '@/Components/ConfirmationModal';
import SellerHeader from '@/Layouts/SellerHeader';
import ReadOnlyCapabilityNotice from '@/Components/Seller/Shared/ReadOnlyCapabilityNotice';
import SellerWorkspaceLayout, { useSellerWorkspaceShell } from '@/Layouts/SellerWorkspaceLayout';
import useSellerModuleAccess from '@/hooks/useSellerModuleAccess';
import { UploadCloud, Cuboid, Trash2, Search, X, Package, AlertTriangle } from 'lucide-react';
import WorkspaceEmptyState from '@/Components/WorkspaceEmptyState';
const ProductViewer3D = lazy(() => import('@/Components/ThreeD/ProductViewer3D'));
const ThreeDUploadModal = lazy(() => import('@/Components/Seller/Catalog/ThreeDUploadModal'));
export default function ThreeDManager({ auth, models = [], products = [], storage = { percent: 0, used: '0MB', max: '500MB' } }) {
    const [selectedModelId, setSelectedModelId] = useState(models[0]?.id ?? null);
    const [searchQuery, setSearchQuery] = useState('');
    const { openSidebar } = useSellerWorkspaceShell();
    const [showUploadModal, setShowUploadModal] = useState(false);
    const [deleteCandidate, setDeleteCandidate] = useState(null);
    const { canEdit: canEditThreeD, isReadOnly: isThreeDReadOnly } = useSellerModuleAccess('3d');
    const filteredModels = useMemo(() => (
        models.filter((model) =>
            model.name.toLowerCase().includes(searchQuery.toLowerCase())
        )
    ), [models, searchQuery]);
    const activeModel = useMemo(() => {
        if (!filteredModels.length) return null;
        if (selectedModelId) {
            const found = filteredModels.find((model) => model.id === selectedModelId);
            if (found) return found;
        }
        return filteredModels[0];
    }, [filteredModels, selectedModelId]);
    const handleDelete = (productId) => {
        if (!canEditThreeD) return;
        setDeleteCandidate(productId);
    };
    const handleDeleteConfirm = () => {
        if (!canEditThreeD) return;
        router.delete(route('3d.destroy', deleteCandidate), {
            onSuccess: () => { setDeleteCandidate(null); },
        });
    };
    return (
        <>
            <Head title="3D Models" />
            <SellerHeader title="3D Models" subtitle="Manage 3D models for your handcrafted products." auth={auth} onMenuClick={openSidebar} />
            <main className="flex-1 p-5 overflow-hidden flex flex-col gap-4">
                {isThreeDReadOnly && (<ReadOnlyCapabilityNotice label="3D assets are read only for your account. Upload and delete actions are disabled." />)}
                <div className="flex min-h-0 flex-1 flex-col gap-5 lg:flex-row">
                    <div className="flex-1 bg-gradient-to-b from-stone-50 to-stone-100 rounded-3xl border border-stone-200 relative overflow-hidden shadow-inner flex flex-col group min-h-[400px]">
                        <div className="flex-1 w-full h-full relative">
                            {activeModel ? (
                                <Suspense fallback={<div className="h-full w-full flex items-center justify-center text-stone-400">Loading 3D Canvas...</div>}>
                                    <ProductViewer3D
                                        key={activeModel.id}
                                        modelUrl={activeModel.url}
                                        productName={activeModel.name}
                                        dimensions={{ height: activeModel.height, width: activeModel.width }}
                                        topLeftAction={
                                            <div className="flex items-center gap-1.5">
                                                <div className="bg-white/90 px-3 py-1.5 rounded-xl border border-stone-200 text-[10px] font-black uppercase tracking-widest text-stone-700 flex items-center gap-2 shadow-xs min-h-[44px]"><div className={`w-2 h-2 rounded-full ${activeModel.status === 'Active' ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'}`}></div> <span>{activeModel.name}</span></div>
                                                <button type="button" onClick={() => handleDelete(activeModel.id)} disabled={!canEditThreeD} aria-label="Delete 3D Asset" className="p-2 bg-white/90 border border-stone-200 rounded-xl text-stone-600 hover:bg-rose-50 hover:text-rose-600 transition shadow-xs disabled:cursor-not-allowed disabled:opacity-50 min-h-[44px] min-w-[44px] flex items-center justify-center cursor-pointer active:scale-95" title="Delete 3D Asset">
                                                    <Trash2 size={16} />
                                                </button>
                                            </div>
                                        }
                                        hideBadge
                                        className="h-full w-full rounded-3xl border-0 bg-transparent"
                                    />
                                </Suspense>
                            ) : (
                                <div className="h-full w-full flex flex-col items-center justify-center p-8 text-center text-stone-400"><Cuboid size={48} className="text-stone-300 mb-3" /> <p className="font-bold text-stone-600 text-sm">No 3D Model Selected</p> <p className="text-xs text-stone-400 mt-1">Select a model from your library on the right to inspect.</p></div>
                            )}
                        </div>
                    </div>
                    <div className="w-full lg:w-[320px] flex flex-col gap-4">
                        <div className="bg-white p-4 rounded-2xl border border-stone-100 shadow-sm">
                            <div className="flex justify-between items-center mb-2"><span className="text-[9px] font-black text-stone-400 uppercase tracking-widest">Storage</span> <span className="text-[10px] font-black text-clay-600 uppercase tracking-widest">{storage.used} / {storage.max}</span></div>
                            <div className="w-full bg-stone-100 rounded-full h-1.5 overflow-hidden"><div className="bg-clay-500 h-full rounded-full transition-all duration-500" style={{ width: `${storage.percent}%` }}></div></div>
                        </div>
                        <div className="flex-1 bg-white rounded-2xl border border-stone-100 shadow-sm flex flex-col overflow-hidden">
                            <div className="p-3.5 border-b border-stone-100 bg-stone-50/50 space-y-2.5">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-1.5 min-w-0"><h3 className="text-xs font-bold text-stone-900 truncate">Model Library</h3> <span className="inline-flex items-center justify-center rounded-full bg-stone-200/70 px-2 py-0.5 text-[10px] font-bold text-stone-600">{models.length}</span></div>
                                    <button onClick={() => canEditThreeD && setShowUploadModal(true)} disabled={!canEditThreeD} className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-clay-600 px-3 py-1.5 text-xs font-bold text-white shadow-2xs transition hover:bg-clay-700 disabled:cursor-not-allowed disabled:opacity-50 active:scale-95 shrink-0">
                                        <UploadCloud size={13} />
                                        <span>Upload</span>
                                    </button>
                                </div>
                                <div className="relative">
                                    <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-stone-400" />
                                    <input type="text" placeholder="Search models..." value={searchQuery} onChange={(e) => setSearchQuery(e.target.value)} className="w-full pl-9 pr-8 py-2 bg-white border border-stone-200 rounded-xl text-xs font-medium focus:ring-1 focus:ring-clay-500 focus:border-clay-500 transition-all shadow-2xs placeholder:text-stone-300 h-[36px]" />
                                    {searchQuery && (
                                        <button type="button" onClick={() => setSearchQuery('')} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-stone-400 hover:text-stone-600 transition" aria-label="Clear search">
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>
                            <div className="flex-1 overflow-y-auto p-2 space-y-1">
                                {filteredModels.length > 0 ? (
                                    filteredModels.map((model) => (
                                        <div key={model.id} className={`w-full flex items-center gap-3 p-2.5 rounded-xl transition group ${ activeModel?.id === model.id ? 'bg-clay-50 border border-clay-100 shadow-sm' : 'hover:bg-gray-50 border border-transparent' }`}>
                                            <button type="button" onClick={() => setSelectedModelId(model.id)} className="flex min-w-0 flex-1 items-center gap-3 text-left">
                                                <div className={`w-9 h-9 rounded-lg flex items-center justify-center transition ${activeModel?.id === model.id ? 'bg-white text-clay-600 shadow-sm' : 'bg-stone-100 text-stone-400 group-hover:bg-white group-hover:shadow-sm'}`}><Cuboid size={16} /></div>
                                                <div className="flex-1 min-w-0">
                                                    <h4 className={`text-xs font-bold truncate ${activeModel?.id === model.id ? 'text-stone-900' : 'text-stone-700'}`}>{model.name}</h4>
                                                    <div className="flex items-center gap-2 mt-0.5"><span className="text-[9px] font-bold text-stone-400">{model.size || '0MB'}</span> <span className="text-[9px] text-stone-300">&bull;</span> <span className="text-[9px] font-bold text-stone-400">{model.date}</span></div>
                                                </div>
                                                {activeModel?.id === model.id && (<div className="w-1.5 h-1.5 bg-clay-500 rounded-full"></div>)}
                                            </button>
                                            <Link href={route('products.index')} className="shrink-0 text-[9px] font-bold text-clay-600 hover:underline flex items-center gap-0.5 uppercase tracking-wide">Products Module <Package size={10} /></Link>
                                        </div>
                                    ))
                                ) : (
                                    <WorkspaceEmptyState icon={Cuboid} title="No 3D models found" description="Upload .glb or .gltf files to showcase your products in 3D" actionLabel="Upload Asset" onAction={() => canEditThreeD && setShowUploadModal(true)} compact={true} />
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </main>
            {showUploadModal && (<Suspense fallback={null}><ThreeDUploadModal show={showUploadModal} onClose={() => setShowUploadModal(false)} products={products} canEditThreeD={canEditThreeD} /></Suspense>)}
            <ConfirmationModal isOpen={deleteCandidate !== null} onClose={() => setDeleteCandidate(null)} onConfirm={handleDeleteConfirm} title="Remove 3D model?" message="This will remove the saved 3D model from the selected product." icon={AlertTriangle} iconBg="bg-rose-100 text-rose-600" confirmText="Remove" confirmColor="bg-rose-600 hover:bg-rose-700" isHighRisk={true} />
        </>
    );
}
ThreeDManager.layout = (page) => <SellerWorkspaceLayout active="3d">{page}</SellerWorkspaceLayout>;