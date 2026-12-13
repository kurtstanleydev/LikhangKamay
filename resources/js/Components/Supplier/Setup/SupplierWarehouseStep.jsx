import React, { lazy, Suspense } from 'react';
import { motion } from 'framer-motion';
import {
    MapPin, CheckCircle2, ChevronRight, Phone, Compass, AlertTriangle,
} from 'lucide-react';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import AddressSelect from '@/Components/Address/AddressSelect';
import { REGIONAL_SUPPLIER_BOUNDS } from './supplierSetupConstants';

const AddressLocationPicker = lazy(() => import('@/Components/Address/AddressLocationPicker'));

export default function SupplierWarehouseStep({
    data,
    setData,
    errors,
    clearErrors,
    supportedProvinces,
    availableCities,
    availableBarangays,
    locationNotice,
    formattedAddressPreview,
    handlePhoneNumberChange,
    handleProvinceChange,
    handleCityChange,
    handlePostalCodeChange,
    handleLocationSelect,
    handleClearCoordinates,
    handleNextStep,
}) {
    return (
        <motion.div
            key="step1"
            initial={{ opacity: 0, x: -10 }}
            animate={{ opacity: 1, x: 0 }}
            exit={{ opacity: 0, x: 10 }}
            transition={{ duration: 0.15 }}
            className="space-y-5"
        >
            {/* Mobile Contact Phone */}
            <div>
                <div className="flex items-center justify-between mb-1">
                    <InputLabel htmlFor="phone_number" value="Mobile Contact Number *" />
                    <span className="text-[11px] font-medium text-stone-400">11 digits (09XX)</span>
                </div>
                <TextInput
                    id="phone_number"
                    type="tel"
                    inputMode="numeric"
                    value={data.phone_number}
                    icon={Phone}
                    onChange={handlePhoneNumberChange}
                    className="mt-1 block w-full"
                    placeholder="09171234567"
                    maxLength={11}
                    hasError={Boolean(errors.phone_number)}
                />
                <InputError message={errors.phone_number} className="mt-1.5" />
            </div>

            {/* Province & City Selection */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-5">
                <div>
                    <InputLabel htmlFor="province" value="Province / Region *" />
                    <AddressSelect
                        id="province"
                        value={data.province}
                        options={supportedProvinces}
                        onChange={handleProvinceChange}
                        placeholder="Select Province"
                        hasError={Boolean(errors.province)}
                    />
                    <InputError message={errors.province} className="mt-1.5" />
                </div>

                <div>
                    <InputLabel htmlFor="city" value="City / Municipality *" />
                    <AddressSelect
                        id="city"
                        value={data.city}
                        options={availableCities}
                        onChange={handleCityChange}
                        placeholder={data.province ? 'Select City / Municipality' : 'Select province first'}
                        disabled={!data.province}
                        hasError={Boolean(errors.city)}
                    />
                    <InputError message={errors.city} className="mt-1.5" />
                </div>
            </div>

            {/* Barangay & Postal Code Grid */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-5">
                <div>
                    <InputLabel htmlFor="barangay" value="Barangay *" />
                    {availableBarangays ? (
                        <AddressSelect
                            id="barangay"
                            value={data.barangay}
                            options={availableBarangays}
                            onChange={(val) => {
                                setData('barangay', val);
                                if (errors.barangay) clearErrors('barangay');
                            }}
                            placeholder="Select Barangay"
                            hasError={Boolean(errors.barangay)}
                        />
                    ) : (
                        <TextInput
                            id="barangay"
                            value={data.barangay}
                            onChange={(e) => {
                                setData('barangay', e.target.value);
                                if (errors.barangay) clearErrors('barangay');
                            }}
                            className="mt-1 block w-full"
                            placeholder="e.g. Salitran II, San Vicente"
                            hasError={Boolean(errors.barangay)}
                        />
                    )}
                    <InputError message={errors.barangay} className="mt-1.5" />
                </div>

                <div>
                    <div className="flex items-center justify-between mb-1">
                        <InputLabel htmlFor="postal_code" value="Postal Code *" />
                        <span className="text-[11px] font-medium text-stone-400">4 digits</span>
                    </div>
                    <TextInput
                        id="postal_code"
                        type="text"
                        inputMode="numeric"
                        value={data.postal_code}
                        onChange={handlePostalCodeChange}
                        className="mt-1 block w-full"
                        placeholder="e.g. 4114"
                        maxLength={4}
                        hasError={Boolean(errors.postal_code)}
                    />
                    <InputError message={errors.postal_code} className="mt-1.5" />
                </div>
            </div>

            {/* Street Address / Warehouse Unit */}
            <div>
                <InputLabel htmlFor="street_address" value="Street Address / Warehouse Unit *" />
                <TextInput
                    id="street_address"
                    value={data.street_address}
                    onChange={(e) => {
                        setData('street_address', e.target.value);
                        if (errors.street_address) clearErrors('street_address');
                    }}
                    className="mt-1 block w-full"
                    placeholder="e.g. Lot 4 Industrial Compound, Governor's Drive"
                    hasError={Boolean(errors.street_address)}
                />
                <InputError message={errors.street_address} className="mt-1.5" />
            </div>

            {/* Interactive GPS Doorstep Location Picker */}
            <div className="pt-2">
                <div className="mb-2 flex items-center justify-between">
                    <InputLabel value="Warehouse Doorstep GPS Pin" />
                    {data.latitude && data.longitude ? (
                        <div className="flex items-center gap-2">
                            <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200">
                                <CheckCircle2 size={12} className="text-emerald-600" />
                                GPS Pinned ({Number(data.latitude).toFixed(4)}, {Number(data.longitude).toFixed(4)})
                            </span>
                            <button
                                type="button"
                                onClick={handleClearCoordinates}
                                className="text-[11px] font-semibold text-stone-400 hover:text-rose-600 transition cursor-pointer"
                            >
                                Clear Pin
                            </button>
                        </div>
                    ) : (
                        <span className="text-[11px] font-medium text-stone-400">
                            Drag pin or tap map to auto-fill address
                        </span>
                    )}
                </div>

                <Suspense fallback={
                    <div className="rounded-2xl border border-stone-200 bg-stone-50/50 p-4 animate-pulse space-y-3">
                        <div className="flex items-center justify-between">
                            <div className="h-4 w-32 bg-stone-200 rounded-lg" />
                            <div className="h-6 w-20 bg-stone-200 rounded-md" />
                        </div>
                        <div className="h-44 w-full bg-stone-200/70 rounded-xl" />
                    </div>
                }>
                    <AddressLocationPicker
                        latitude={data.latitude}
                        longitude={data.longitude}
                        city={data.city}
                        onLocationSelect={handleLocationSelect}
                        maxBounds={REGIONAL_SUPPLIER_BOUNDS}
                        height="240px"
                    />
                </Suspense>

                {locationNotice && (
                    <div className="mt-3 flex items-start gap-2.5 rounded-xl bg-amber-50 border border-amber-200/80 p-3 text-xs text-amber-800">
                        <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                        <div className="flex-1">
                            <p className="font-bold">{locationNotice.title}</p>
                            <p className="mt-0.5 text-amber-700 leading-relaxed">{locationNotice.message}</p>
                        </div>
                    </div>
                )}

                <InputError message={errors.latitude || errors.longitude} className="mt-1.5" />
            </div>

            {/* Address Preview Strip */}
            {formattedAddressPreview && (
                <div className="rounded-xl border border-stone-200 bg-stone-50/80 p-3.5 flex items-start gap-3">
                    <MapPin className="w-4 h-4 text-clay-600 shrink-0 mt-0.5" />
                    <div className="min-w-0 flex-1">
                        <p className="text-[11px] font-bold uppercase tracking-wider text-stone-400">
                            Dispatch Address Preview
                        </p>
                        <p className="text-xs font-semibold text-stone-800 mt-0.5 truncate">
                            {formattedAddressPreview}
                        </p>
                    </div>
                    {data.latitude && data.longitude && (
                        <div className="shrink-0 flex items-center gap-1 text-[11px] font-semibold text-clay-700 bg-clay-100/60 px-2 py-0.5 rounded-md border border-clay-200/80">
                            <Compass size={12} />
                            <span>GPS Set</span>
                        </div>
                    )}
                </div>
            )}

            {/* Next Step Action */}
            <div className="pt-6 flex justify-end border-t border-stone-100">
                <button
                    type="button"
                    onClick={handleNextStep}
                    className="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-stone-900 hover:bg-stone-800 text-white font-bold text-xs uppercase tracking-wider shadow-sm hover:shadow transition-all duration-200 active:scale-[0.99] cursor-pointer"
                >
                    <span>Continue to Documents</span>
                    <ChevronRight size={15} />
                </button>
            </div>
        </motion.div>
    );
}
