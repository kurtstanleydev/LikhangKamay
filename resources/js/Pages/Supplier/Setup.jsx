/* global route, CustomEvent */
import React, { useState, useMemo, useCallback, useEffect } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { motion, AnimatePresence } from 'framer-motion';
import { AlertCircle, LogOut, ShieldCheck, Truck } from 'lucide-react';
import axios from 'axios';
import DocumentViewerModal from '@/Components/Seller/Approvals/DocumentViewerModal';
import SupplierSetupStepper from '@/Components/Supplier/Setup/SupplierSetupStepper';
import SupplierWarehouseStep from '@/Components/Supplier/Setup/SupplierWarehouseStep';
import SupplierDocumentsStep from '@/Components/Supplier/Setup/SupplierDocumentsStep';
import {
    compressSelfieDataUrl,
    REGIONAL_SUPPLIER_BOUNDS,
    MAX_UPLOAD_BYTES,
} from '@/Components/Supplier/Setup/supplierSetupConstants';
import { compareSelfieToId, computeDistance, distanceToMatchPercentage } from '@/lib/faceVerification';
import { compressImage } from '@/utils/imageCompressor';
import {
    CAVITE_BARANGAYS,
    normalizeCaviteAddressText,
    resolveCanonicalCaviteCity,
    getCaviteBarangaysForCity,
} from '@/lib/caviteAddresses';

export default function SupplierSetup({
    auth = {},
    supportedProvinces = [],
    regionalCities = {},
    existingData = {},
    rejectionReason = null,
}) {
    const user = auth?.user || {};
    const [currentStep, setCurrentStep] = useState(1);
    const [locationNotice, setLocationNotice] = useState(null);
    const [viewingDoc, setViewingDoc] = useState(null);

    const [docFiles, setDocFiles] = useState({
        business_permit: null,
        dti_registration: null,
        valid_id: null,
        tin_id: null,
    });

    const [docPreviews, setDocPreviews] = useState({
        business_permit: null,
        dti_registration: null,
        valid_id: null,
        tin_id: null,
    });

    const [docErrors, setDocErrors] = useState({});
    const [uploadingDoc, setUploadingDoc] = useState({});

    const initialProvince = existingData.province || supportedProvinces[0] || 'Cavite';

    const { data, setData, post, processing, errors, clearErrors, setError } = useForm({
        phone_number: existingData.phone_number ? existingData.phone_number.replace(/\D/g, '').slice(0, 11) : '',
        province: initialProvince,
        city: existingData.city || '',
        barangay: existingData.barangay || '',
        postal_code: existingData.postal_code ? existingData.postal_code.replace(/\D/g, '').slice(0, 4) : '',
        street_address: existingData.street_address || '',
        latitude: existingData.latitude ? Number(existingData.latitude) : null,
        longitude: existingData.longitude ? Number(existingData.longitude) : null,
        business_permit: null,
        dti_registration: null,
        valid_id: null,
        tin_id: null,
        tin_number: existingData.tin_number || '',
        selfie_data_url: null,
        face_descriptor: null,
        id_face_descriptor: existingData.id_face_descriptor ?? null,
        id_face_detected: existingData.id_face_detected ?? null,
        face_match_score: existingData.match_score ?? null,
    });

    useEffect(() => {
        return () => {
            Object.values(docPreviews).forEach((url) => {
                if (url && String(url).startsWith('blob:')) {
                    URL.revokeObjectURL(url);
                }
            });
        };
    }, [docPreviews]);

    const availableCities = useMemo(() => regionalCities[data.province] || [], [regionalCities, data.province]);

    const availableBarangays = useMemo(() => {
        if (data.province !== 'Cavite' || !data.city) return null;
        const normalized = normalizeCaviteAddressText(data.city);
        return CAVITE_BARANGAYS[normalized] || null;
    }, [data.province, data.city]);

    const handleProvinceChange = (newProvince) => {
        setData((prev) => ({ ...prev, province: newProvince, city: '', barangay: '' }));
        setLocationNotice(null);
        clearErrors(['province', 'city', 'barangay']);
    };

    const handleCityChange = (newCity) => {
        setData((prev) => ({ ...prev, city: newCity, barangay: '' }));
        setLocationNotice(null);
        clearErrors(['city', 'barangay']);
    };

    const handlePhoneNumberChange = (e) => {
        setData('phone_number', e.target.value.replace(/\D/g, '').slice(0, 11));
        if (errors.phone_number) clearErrors('phone_number');
    };

    const handlePostalCodeChange = (e) => {
        setData('postal_code', e.target.value.replace(/\D/g, '').slice(0, 4));
        if (errors.postal_code) clearErrors('postal_code');
    };

    const handleSelfieCaptured = useCallback(async (payload) => {
        let photoData = payload?.photoData || null;
        const selfieDescriptor = payload?.descriptor || null;

        if (photoData && photoData.length > 120000) {
            photoData = await compressSelfieDataUrl(photoData, 640, 0.82);
        }

        let nextScore = data.face_match_score ?? existingData.match_score ?? null;
        let nextIdDetected = data.id_face_detected ?? existingData.id_face_detected ?? null;
        let nextIdDescriptor = data.id_face_descriptor ?? existingData.id_face_descriptor ?? null;

        if (selfieDescriptor && nextIdDescriptor) {
            const dist = computeDistance(selfieDescriptor, nextIdDescriptor);
            nextScore = distanceToMatchPercentage(dist);
            nextIdDetected = true;
        } else if (selfieDescriptor) {
            const validIdSource = docPreviews.valid_id || docFiles.valid_id || existingData.valid_id_url;
            if (validIdSource) {
                const isPdf = typeof validIdSource === 'string'
                    ? validIdSource.toLowerCase().includes('.pdf')
                    : (validIdSource.name?.toLowerCase().endsWith('.pdf') || validIdSource.type === 'application/pdf');
                if (!isPdf) {
                    try {
                        const res = await compareSelfieToId(validIdSource, selfieDescriptor);
                        nextScore = res.score;
                        nextIdDetected = res.idFaceDetected;
                        nextIdDescriptor = res.descriptor || null;
                    } catch (err) {
                        console.warn('ID comparison skipped:', err);
                    }
                }
            }
        }

        setData((prev) => ({
            ...prev,
            selfie_data_url: photoData,
            face_descriptor: selfieDescriptor,
            id_face_descriptor: nextIdDescriptor,
            id_face_detected: nextIdDetected,
            face_match_score: nextScore,
        }));
        if (errors.selfie_data_url) clearErrors('selfie_data_url');
    }, [data.face_match_score, data.id_face_detected, data.id_face_descriptor, docPreviews.valid_id, docFiles.valid_id, existingData, errors.selfie_data_url, clearErrors, setData]);

    const handleLocationSelect = useCallback(({ latitude, longitude, addressDetails = null }) => {
        const numLat = Number(latitude);
        const numLng = Number(longitude);

        const isWithinRegionalBounds =
            numLat >= REGIONAL_SUPPLIER_BOUNDS[0][0] && numLat <= REGIONAL_SUPPLIER_BOUNDS[1][0] &&
            numLng >= REGIONAL_SUPPLIER_BOUNDS[0][1] && numLng <= REGIONAL_SUPPLIER_BOUNDS[1][1];

        if (!isWithinRegionalBounds) {
            setLocationNotice({
                type: 'error',
                title: 'Location Outside Scope',
                message: 'Pinned location is outside the supported operating area. Supplier fulfillment warehouses must be located within Cavite or Greater Manila Area (NCR, Laguna, Rizal, Bulacan, Batangas).',
            });
            if (typeof window !== 'undefined') {
                window.dispatchEvent(new CustomEvent('app-toast', {
                    detail: { type: 'warning', message: 'Pinned location is outside the supported supplier region (Cavite & GMA).' },
                }));
            }
            return;
        }

        setData((prev) => {
            const next = {
                ...prev,
                latitude: Number(numLat.toFixed(7)),
                longitude: Number(numLng.toFixed(7)),
            };

            if (addressDetails) {
                let detectedProvince = null;
                if (addressDetails.is_within_cavite) {
                    detectedProvince = 'Cavite';
                } else {
                    const candidateProvince = (addressDetails.province || addressDetails.region || '').trim().toLowerCase();
                    detectedProvince = supportedProvinces.find((p) => {
                        const pLower = p.toLowerCase();
                        return pLower === candidateProvince || candidateProvince.includes(pLower) || pLower.includes(candidateProvince);
                    }) || null;
                }

                if (!detectedProvince || !supportedProvinces.includes(detectedProvince)) {
                    setLocationNotice({
                        type: 'error',
                        title: 'Location Outside Supported Region',
                        message: `The detected location (${[addressDetails.city, addressDetails.province || addressDetails.region].filter(Boolean).join(', ')}) is outside our supported operating regions (Cavite & GMA).`,
                    });
                    return prev;
                }

                setLocationNotice(null);
                next.province = detectedProvince;

                const provinceCities = regionalCities[detectedProvince] || [];
                let resolvedCity = '';

                if (detectedProvince === 'Cavite' && addressDetails.city) {
                    resolvedCity = resolveCanonicalCaviteCity(addressDetails.city) || addressDetails.city;
                } else if (addressDetails.city) {
                    const candCity = addressDetails.city.trim().toLowerCase();
                    resolvedCity = provinceCities.find((c) => {
                        const cLower = c.toLowerCase();
                        const cNoCity = cLower.replace(/\s+city$/i, '');
                        return cLower === candCity || cNoCity === candCity.replace(/\s+city$/i, '') || candCity.includes(cNoCity);
                    }) || addressDetails.city;
                }

                if (resolvedCity) next.city = resolvedCity;

                if (addressDetails.barangay) {
                    if (detectedProvince === 'Cavite' && resolvedCity) {
                        const caviteBrgyList = getCaviteBarangaysForCity(resolvedCity);
                        const cleanDetected = normalizeCaviteAddressText(addressDetails.barangay)
                            .toLowerCase()
                            .replace(/^(?:barangay|brgy\.?|bgy\.?)\s+/i, '');

                        next.barangay = caviteBrgyList.find((b) => {
                            const bNorm = normalizeCaviteAddressText(b).toLowerCase();
                            return bNorm === cleanDetected || bNorm.replace(/^(?:barangay|brgy\.?|bgy\.?)\s+/i, '') === cleanDetected;
                        }) || addressDetails.barangay;
                    } else {
                        next.barangay = addressDetails.barangay;
                    }
                }

                if (addressDetails.postal_code) {
                    const cleanPostal = String(addressDetails.postal_code).replace(/\D/g, '').slice(0, 4);
                    if (cleanPostal.length === 4) next.postal_code = cleanPostal;
                }

                if (addressDetails.street_address) {
                    next.street_address = addressDetails.street_address;
                }

                if (typeof window !== 'undefined') {
                    const hint = [next.street_address, next.barangay, next.city].filter(Boolean).join(', ');
                    window.dispatchEvent(new CustomEvent('app-toast', {
                        detail: {
                            type: 'info',
                            message: hint ? `Address auto-filled: ${hint}` : 'Address auto-filled from pinned location.',
                            duration: 3500,
                        },
                    }));
                }
            }

            return next;
        });

        clearErrors(['latitude', 'longitude', 'province', 'city', 'barangay', 'postal_code', 'street_address']);
    }, [supportedProvinces, regionalCities, clearErrors, setData]);

    const handleClearCoordinates = () => {
        setData((prev) => ({ ...prev, latitude: null, longitude: null }));
        setLocationNotice(null);
    };

    const processDocumentFile = async (docKey, rawFile) => {
        if (!rawFile) return;

        setDocErrors((prev) => ({ ...prev, [docKey]: '' }));
        setUploadingDoc((prev) => ({ ...prev, [docKey]: true }));

        try {
            const isPdf = rawFile.type === 'application/pdf' || rawFile.name.toLowerCase().endsWith('.pdf');
            let fileToProcess = rawFile;

            if (!isPdf && rawFile.type.startsWith('image/')) {
                fileToProcess = await compressImage(rawFile, 1600, 1600, 0.85);
            }

            if (fileToProcess.size > MAX_UPLOAD_BYTES) {
                setDocErrors((prev) => ({
                    ...prev,
                    [docKey]: 'File exceeds 4MB serverless payload limit. Please upload a smaller document.',
                }));
                setUploadingDoc((prev) => ({ ...prev, [docKey]: false }));
                return;
            }

            if (docPreviews[docKey] && String(docPreviews[docKey]).startsWith('blob:')) {
                URL.revokeObjectURL(docPreviews[docKey]);
            }
            const localPreview = URL.createObjectURL(fileToProcess);
            setDocPreviews((prev) => ({ ...prev, [docKey]: localPreview }));
            setDocFiles((prev) => ({ ...prev, [docKey]: fileToProcess }));

            if (isPdf || fileToProcess.size > 1024 * 1024) {
                const presignRes = await axios.post(route('api.uploads.presign'), {
                    folder: 'legal_docs',
                    filename: fileToProcess.name,
                    contentType: isPdf ? 'application/pdf' : (fileToProcess.type || 'image/jpeg'),
                });
                const { url, key, contentType } = presignRes.data;
                const uploadRes = await fetch(url, {
                    method: 'PUT',
                    headers: { 'Content-Type': contentType },
                    body: fileToProcess,
                });
                if (!uploadRes.ok) throw new Error('Direct cloud storage upload failed.');
                setData(docKey, key);
            } else {
                setData(docKey, fileToProcess);
            }

            if (docKey === 'valid_id' && !isPdf && data.face_descriptor) {
                try {
                    const res = await compareSelfieToId(fileToProcess, data.face_descriptor);
                    setData((prev) => ({
                        ...prev,
                        id_face_descriptor: res.descriptor || prev.id_face_descriptor,
                        id_face_detected: res.idFaceDetected,
                        face_match_score: res.score ?? prev.face_match_score,
                    }));
                } catch (bioErr) {
                    console.warn('Live biometric face match check skipped:', bioErr);
                }
            }

            if (errors[docKey]) clearErrors(docKey);
        } catch (err) {
            console.error(`Document upload failed for ${docKey}:`, err);
            setDocErrors((prev) => ({ ...prev, [docKey]: 'Upload failed. Please try again with a valid document.' }));
        } finally {
            setUploadingDoc((prev) => ({ ...prev, [docKey]: false }));
        }
    };

    const handleRemoveDocument = (docKey) => {
        if (docPreviews[docKey] && String(docPreviews[docKey]).startsWith('blob:')) {
            URL.revokeObjectURL(docPreviews[docKey]);
        }
        setDocFiles((prev) => ({ ...prev, [docKey]: null }));
        setDocPreviews((prev) => ({ ...prev, [docKey]: null }));
        setDocErrors((prev) => ({ ...prev, [docKey]: '' }));
        if (docKey === 'valid_id') {
            setData((prev) => ({
                ...prev,
                valid_id: null,
                id_face_descriptor: null,
                id_face_detected: null,
                face_match_score: null,
            }));
        } else {
            setData(docKey, null);
        }
    };

    const validateStepOne = () => {
        const stepErrors = {};
        if (locationNotice?.type === 'error') {
            stepErrors.latitude = locationNotice.message;
            setError(stepErrors);
            return false;
        }
        if (!data.phone_number.trim()) {
            stepErrors.phone_number = 'A mobile phone number is required.';
        } else if (!/^09\d{9}$/.test(data.phone_number)) {
            stepErrors.phone_number = 'Please enter a valid 11-digit mobile number starting with 09 (e.g. 09171234567).';
        }
        if (!data.province) {
            stepErrors.province = 'Please select a province.';
        } else if (!supportedProvinces.includes(data.province)) {
            stepErrors.province = 'Please select a supported province in Cavite or Greater Manila Area.';
        }
        if (!data.city) stepErrors.city = 'Please select a city or municipality.';
        if (!data.barangay.trim()) stepErrors.barangay = 'Barangay name is required.';
        if (!data.postal_code.trim()) {
            stepErrors.postal_code = 'Postal code is required.';
        } else if (!/^\d{4}$/.test(data.postal_code)) {
            stepErrors.postal_code = 'Postal code must be exactly 4 digits (e.g. 4114).';
        }
        if (!data.street_address.trim()) {
            stepErrors.street_address = 'Street address or warehouse compound is required.';
        } else if (data.street_address.trim().length < 5) {
            stepErrors.street_address = 'Street address must be at least 5 characters.';
        }
        if (data.latitude !== null && data.longitude !== null) {
            const numLat = Number(data.latitude);
            const numLng = Number(data.longitude);
            const inBounds =
                numLat >= REGIONAL_SUPPLIER_BOUNDS[0][0] && numLat <= REGIONAL_SUPPLIER_BOUNDS[1][0] &&
                numLng >= REGIONAL_SUPPLIER_BOUNDS[0][1] && numLng <= REGIONAL_SUPPLIER_BOUNDS[1][1];
            if (!inBounds) {
                stepErrors.latitude = 'GPS coordinates are outside the supported operating area (Cavite & GMA).';
            }
        }
        if (Object.keys(stepErrors).length > 0) {
            setError(stepErrors);
            return false;
        }
        clearErrors();
        return true;
    };

    const handleNextStep = (e) => {
        e.preventDefault();
        if (validateStepOne()) setCurrentStep(2);
    };

    const validateStepTwo = () => {
        const stepErrors = {};
        if (!data.business_permit && !existingData.has_permit) {
            stepErrors.business_permit = "Mayor's Permit or Business License is required for verification.";
        }
        if (!data.dti_registration && !existingData.has_dti) {
            stepErrors.dti_registration = 'DTI Registration or SEC Certificate is required for wholesale supplier verification.';
        }
        if (!data.valid_id && !existingData.has_valid_id) {
            stepErrors.valid_id = 'Authorized Representative Valid ID is required for verification.';
        }
        if (Object.keys(stepErrors).length > 0) {
            setError(stepErrors);
            return false;
        }
        return true;
    };

    const submit = (e) => {
        e.preventDefault();
        if (!validateStepOne()) {
            setCurrentStep(1);
            return;
        }
        if (!validateStepTwo()) return;

        let totalRawBytes = 0;
        Object.values(docFiles).forEach((f) => {
            if (f instanceof File) totalRawBytes += f.size;
        });
        if (data.selfie_data_url) {
            totalRawBytes += Math.round(data.selfie_data_url.length * 0.75);
        }

        if (totalRawBytes > MAX_UPLOAD_BYTES) {
            if (typeof window !== 'undefined') {
                window.dispatchEvent(new CustomEvent('app-toast', {
                    detail: { type: 'error', message: 'Total upload size exceeds 4MB. Some documents are still processing.' },
                }));
            }
            return;
        }

        post(route('supplier.setup.store'), { preserveScroll: true });
    };

    const isStepOneValid = Boolean(
        /^09\d{9}$/.test(data.phone_number) &&
        data.province &&
        supportedProvinces.includes(data.province) &&
        data.city &&
        data.barangay.trim() &&
        /^\d{4}$/.test(data.postal_code) &&
        data.street_address.trim().length >= 5 &&
        !locationNotice
    );

    const hasCoreDocuments = Boolean(
        (data.business_permit || existingData.has_permit) &&
        (data.dti_registration || existingData.has_dti) &&
        (data.valid_id || existingData.has_valid_id)
    );

    const formattedAddressPreview = [
        data.street_address, data.barangay, data.city, data.province, data.postal_code,
    ].filter(Boolean).join(', ');

    return (
        <div className="min-h-screen bg-stone-50 text-stone-900 flex flex-col justify-between selection:bg-stone-800 selection:text-white">
            <Head title="Supplier Setup - LikhangKamay" />

            <header className="sticky top-0 z-40 border-b border-stone-200 bg-white/95 backdrop-blur-md">
                <div className="mx-auto flex max-w-4xl items-center justify-between px-4 py-3.5 sm:px-6">
                    <div className="flex items-center gap-3">
                        <img
                            src="/images/logo.png"
                            alt="LikhangKamay"
                            className="h-9 w-9 object-contain"
                            onError={(e) => { e.currentTarget.style.display = 'none'; }}
                        />
                        <div>
                            <h1 className="text-base font-bold text-stone-900 leading-tight">LikhangKamay</h1>
                            <p className="text-[11px] font-medium text-stone-500">Supplier Onboarding</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-4">
                        <span className="hidden sm:inline-block text-xs text-stone-500 font-medium">
                            Logged in as <strong className="text-stone-800">{user.shop_name || user.name}</strong>
                        </span>
                        <Link
                            href={route('logout')}
                            method="post"
                            as="button"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-stone-200 bg-white px-3 py-1.5 text-xs font-semibold text-stone-600 transition hover:bg-stone-50 hover:text-stone-900 cursor-pointer"
                        >
                            <LogOut size={14} />
                            <span>Sign Out</span>
                        </Link>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-4xl w-full px-3 sm:px-6 py-4 sm:py-8 md:py-10 flex-1">
                {rejectionReason && (
                    <motion.div
                        initial={{ opacity: 0, y: -10 }}
                        animate={{ opacity: 1, y: 0 }}
                        className="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 flex items-start gap-3 shadow-xs"
                    >
                        <AlertCircle className="w-5 h-5 text-rose-600 shrink-0 mt-0.5" />
                        <div className="text-xs">
                            <h4 className="font-bold text-rose-900 mb-1">Application Revision Requested</h4>
                            <p className="text-rose-700 leading-relaxed">{rejectionReason}</p>
                        </div>
                    </motion.div>
                )}

                <div className="mb-6 sm:mb-8 text-center">
                    <div className="mb-2 sm:mb-3 inline-flex items-center gap-1.5 rounded-full border border-clay-200 bg-clay-50 px-2.5 py-0.5 sm:px-3 sm:py-1 text-[11px] sm:text-xs font-semibold text-clay-800">
                        <Truck size={13} className="text-clay-600" />
                        <span>Supplier Verification</span>
                    </div>
                    <h1 className="mb-1 sm:mb-2 font-serif text-xl sm:text-3xl font-bold text-stone-900 tracking-tight">
                        Setup Your Supply Hub
                    </h1>
                    <p className="mx-auto max-w-lg text-xs sm:text-sm text-stone-500 hidden sm:block">
                        Configure your dispatch warehouse, doorstep GPS coordinates, and business credentials to supply pottery studios.
                    </p>
                </div>

                <SupplierSetupStepper
                    currentStep={currentStep}
                    setCurrentStep={setCurrentStep}
                    isStepOneValid={isStepOneValid}
                    hasCoreDocuments={hasCoreDocuments}
                />

                <div className="overflow-hidden rounded-2xl sm:rounded-3xl border border-stone-200 bg-white shadow-xs">
                    <form onSubmit={submit} encType="multipart/form-data" className="p-4 sm:p-8 md:p-10">
                        <div className="mb-6 flex items-center justify-between gap-3 border-b border-stone-100 pb-5">
                            <div className="flex items-center gap-3">
                                <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-clay-50 border border-clay-200 text-clay-700 shadow-xs shrink-0">
                                    {currentStep === 1 ? <Truck className="w-5 h-5" strokeWidth={2} /> : <ShieldCheck className="w-5 h-5" strokeWidth={2} />}
                                </div>
                                <div>
                                    <h2 className="text-lg sm:text-xl font-bold text-stone-900 tracking-tight">
                                        {currentStep === 1 ? 'Warehouse & Dispatch Hub' : 'Wholesale Business Verification'}
                                    </h2>
                                    <p className="text-xs text-stone-500 hidden sm:block">
                                        {currentStep === 1
                                            ? 'Primary fulfillment location and GPS pin for studio raw material dispatches'
                                            : 'Official business credentials and tax documentation for verified wholesale status'}
                                    </p>
                                </div>
                            </div>
                            <span className="text-[11px] font-bold text-stone-400 uppercase tracking-wider">
                                Step {currentStep} of 2
                            </span>
                        </div>

                        <AnimatePresence mode="wait">
                            {currentStep === 1 ? (
                                <SupplierWarehouseStep
                                    data={data}
                                    setData={setData}
                                    errors={errors}
                                    clearErrors={clearErrors}
                                    supportedProvinces={supportedProvinces}
                                    availableCities={availableCities}
                                    availableBarangays={availableBarangays}
                                    locationNotice={locationNotice}
                                    formattedAddressPreview={formattedAddressPreview}
                                    handlePhoneNumberChange={handlePhoneNumberChange}
                                    handleProvinceChange={handleProvinceChange}
                                    handleCityChange={handleCityChange}
                                    handlePostalCodeChange={handlePostalCodeChange}
                                    handleLocationSelect={handleLocationSelect}
                                    handleClearCoordinates={handleClearCoordinates}
                                    handleNextStep={handleNextStep}
                                />
                            ) : (
                                <SupplierDocumentsStep
                                    data={data}
                                    errors={errors}
                                    processing={processing}
                                    existingData={existingData}
                                    docFiles={docFiles}
                                    docPreviews={docPreviews}
                                    docErrors={docErrors}
                                    uploadingDoc={uploadingDoc}
                                    processDocumentFile={processDocumentFile}
                                    handleRemoveDocument={handleRemoveDocument}
                                    handleSelfieCaptured={handleSelfieCaptured}
                                    setViewingDoc={setViewingDoc}
                                    onBack={() => setCurrentStep(1)}
                                />
                            )}
                        </AnimatePresence>
                    </form>
                </div>
            </main>

            <DocumentViewerModal
                isOpen={Boolean(viewingDoc)}
                onClose={() => setViewingDoc(null)}
                doc={viewingDoc}
            />

            <footer className="border-t border-stone-200/80 bg-white/60 py-4 text-center text-xs text-stone-400">
                <p>&copy; {new Date().getFullYear()} LikhangKamay Platform • Cavite &amp; Regional Supply Hub</p>
            </footer>
        </div>
    );
}
