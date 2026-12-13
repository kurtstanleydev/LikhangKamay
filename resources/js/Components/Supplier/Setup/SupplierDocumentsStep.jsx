import React from 'react';
import { motion } from 'framer-motion';
import {
    Upload, FileCheck, AlertCircle, ChevronLeft, Loader2, X, FileText, Eye,
} from 'lucide-react';
import PrimaryButton from '@/Components/PrimaryButton';
import KycFaceAndIdCheckCard from '@/Pages/Auth/Partials/KycFaceAndIdCheckCard';
import { DOCUMENT_DEFINITIONS, formatFileSize } from './supplierSetupConstants';

export default function SupplierDocumentsStep({
    data,
    errors,
    processing,
    existingData,
    docFiles,
    docPreviews,
    docErrors,
    uploadingDoc,
    processDocumentFile,
    handleRemoveDocument,
    handleSelfieCaptured,
    setViewingDoc,
    onBack,
}) {
    return (
        <motion.div
            key="step2"
            initial={{ opacity: 0, x: 10 }}
            animate={{ opacity: 1, x: 0 }}
            exit={{ opacity: 0, x: -10 }}
            transition={{ duration: 0.15 }}
            className="space-y-6"
        >
            {/* 4 Core Verification Documents Suite */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                {DOCUMENT_DEFINITIONS.map((docDef) => {
                    const docKey = docDef.id;
                    const localFile = docFiles[docKey];
                    const localPreview = docPreviews[docKey];
                    const hasExisting = Boolean(existingData[docDef.existingKey]);
                    const existingUrl = existingData[docDef.urlKey];
                    const isUploading = Boolean(uploadingDoc[docKey]);
                    const docError = docErrors[docKey] || errors[docKey];
                    const effectiveUrl = localPreview || existingUrl;

                    return (
                        <div
                            key={docKey}
                            className="rounded-2xl border border-stone-200 bg-stone-50/40 p-4 sm:p-5 flex flex-col justify-between space-y-3.5"
                        >
                            <div>
                                <div className="flex items-center justify-between gap-2 mb-1">
                                    <h3 className="text-xs font-bold text-stone-900">
                                        {docDef.label} {docDef.required && <span className="text-rose-500">*</span>}
                                    </h3>
                                    <span className={`text-[10px] font-bold px-2 py-0.5 rounded-md border ${docDef.badgeColor}`}>
                                        {docDef.badge}
                                    </span>
                                </div>
                                <p className="text-[11px] text-stone-500 leading-relaxed">
                                    {docDef.description}
                                </p>
                            </div>

                            {docError && (
                                <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 flex items-center gap-2 text-rose-700 text-xs font-medium">
                                    <AlertCircle size={14} className="shrink-0" />
                                    <span>{docError}</span>
                                </div>
                            )}

                            <input
                                type="file"
                                id={`file_${docKey}`}
                                accept=".pdf,.png,.jpg,.jpeg,.webp"
                                className="hidden"
                                onChange={(e) => {
                                    const file = e.target.files?.[0];
                                    if (file) processDocumentFile(docKey, file);
                                    e.target.value = '';
                                }}
                            />

                            {isUploading ? (
                                <div className="p-5 rounded-xl border border-stone-200 bg-white flex flex-col items-center justify-center space-y-2 text-center">
                                    <Loader2 size={22} className="animate-spin text-clay-600" />
                                    <p className="text-xs font-bold text-stone-800">Optimizing &amp; Uploading...</p>
                                    <p className="text-[10px] text-stone-400">Compressing on canvas &amp; presigned storage PUT</p>
                                </div>
                            ) : localFile ? (
                                <div className="p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/60 flex items-center justify-between gap-2 shadow-2xs">
                                    <div className="flex items-center gap-2.5 min-w-0">
                                        <div className="p-2 rounded-lg bg-emerald-100 text-emerald-800 shrink-0">
                                            <FileCheck size={18} />
                                        </div>
                                        <div className="min-w-0">
                                            <p className="text-xs font-bold text-stone-900 truncate">{localFile.name}</p>
                                            <p className="text-[10px] text-stone-500">
                                                {formatFileSize(localFile.size)} • Ready for submission
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-1 shrink-0">
                                        {effectiveUrl && (
                                            <button
                                                type="button"
                                                onClick={() => setViewingDoc({ url: effectiveUrl, title: docDef.label })}
                                                className="p-1.5 text-stone-500 hover:text-stone-800 hover:bg-stone-200/60 rounded-lg transition"
                                                title="Preview Document"
                                            >
                                                <Eye size={15} />
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() => handleRemoveDocument(docKey)}
                                            className="p-1.5 text-stone-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition"
                                            title="Remove Document"
                                        >
                                            <X size={15} />
                                        </button>
                                    </div>
                                </div>
                            ) : hasExisting ? (
                                <div className="p-3.5 rounded-xl border border-stone-200 bg-white flex items-center justify-between gap-2 shadow-2xs">
                                    <div className="flex items-center gap-2.5 min-w-0">
                                        <div className="p-2 rounded-lg bg-stone-100 text-stone-700 shrink-0">
                                            <FileText size={18} />
                                        </div>
                                        <div className="min-w-0">
                                            <p className="text-xs font-bold text-stone-800">Document on File</p>
                                            <p className="text-[10px] text-stone-500">Previously verified or recorded</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-2 shrink-0">
                                        {existingUrl && (
                                            <button
                                                type="button"
                                                onClick={() => setViewingDoc({ url: existingUrl, title: docDef.label })}
                                                className="p-1.5 text-stone-500 hover:text-stone-800 hover:bg-stone-100 rounded-lg transition"
                                                title="View Existing Document"
                                            >
                                                <Eye size={15} />
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const el = document.getElementById(`file_${docKey}`);
                                                if (el) el.click();
                                            }}
                                            className="px-2.5 py-1 rounded-lg border border-stone-200 text-stone-700 hover:bg-stone-50 text-[11px] font-semibold transition"
                                        >
                                            Replace
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div
                                    onClick={() => {
                                        const el = document.getElementById(`file_${docKey}`);
                                        if (el) el.click();
                                    }}
                                    onDragOver={(e) => e.preventDefault()}
                                    onDrop={(e) => {
                                        e.preventDefault();
                                        const file = e.dataTransfer.files?.[0];
                                        if (file) processDocumentFile(docKey, file);
                                    }}
                                    className="p-4 sm:p-5 rounded-xl border-2 border-dashed border-stone-200 hover:border-stone-300 hover:bg-stone-50/60 bg-white transition text-center cursor-pointer flex flex-col items-center justify-center space-y-1.5"
                                >
                                    <div className="w-8 h-8 rounded-xl bg-stone-100 flex items-center justify-center text-stone-500">
                                        <Upload size={16} />
                                    </div>
                                    <p className="text-xs font-bold text-stone-800">Upload or Drag Document</p>
                                    <p className="text-[10px] text-stone-400">PDF, JPG, PNG or WEBP (Max 4MB)</p>
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>

            {/* Live Face Check & ID Match Card */}
            <div className="pt-2">
                <KycFaceAndIdCheckCard
                    selfieDataUrl={data.selfie_data_url}
                    kycSelfieUrl={existingData.kyc_selfie_url}
                    kycLivenessVerified={Boolean(existingData.kyc_liveness_verified)}
                    matchScore={data.face_match_score ?? existingData.match_score ?? null}
                    idFaceDetected={data.id_face_detected ?? existingData.id_face_detected ?? null}
                    hasValidId={Boolean(data.valid_id || existingData.has_valid_id || docPreviews.valid_id || docFiles.valid_id)}
                    onSelfieCaptured={handleSelfieCaptured}
                    error={errors.selfie_data_url}
                />
            </div>

            {/* Action Buttons */}
            <div className="pt-6 flex items-center justify-between border-t border-stone-100">
                <button
                    type="button"
                    onClick={onBack}
                    className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl border border-stone-200 text-stone-600 hover:text-stone-900 hover:bg-stone-50 text-xs font-bold transition cursor-pointer"
                >
                    <ChevronLeft size={15} />
                    <span>Back to Warehouse</span>
                </button>

                <PrimaryButton
                    className="py-3 px-6 bg-stone-900 hover:bg-stone-800 rounded-xl text-xs font-bold uppercase tracking-wider shadow-sm hover:shadow transition-all duration-200 active:scale-[0.99]"
                    disabled={processing}
                >
                    <span className="flex items-center gap-2">
                        {processing ? (
                            <>
                                <Loader2 size={15} className="animate-spin" />
                                <span>Submitting Application...</span>
                            </>
                        ) : (
                            'Complete Setup & Submit'
                        )}
                    </span>
                </PrimaryButton>
            </div>
        </motion.div>
    );
}
