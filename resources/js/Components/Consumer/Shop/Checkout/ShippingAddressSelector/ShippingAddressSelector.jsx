/* global route */
import React, { useState, useEffect, useRef } from 'react';
import { router } from '@inertiajs/react';
import { MapPin, AlertTriangle } from 'lucide-react';
import ConfirmationModal from '@/Components/ConfirmationModal';
import WorkspaceEmptyState from '@/Components/WorkspaceEmptyState';
import { typeLabel, resolveAddressDisplay } from '@/utils/addressHelpers';
import AddressCard from './AddressCard';
import AddressFormDrawer from './AddressFormDrawer';
import AddressIncompleteWarning from './AddressIncompleteWarning';
export default function ShippingAddressSelector({ auth, data, setData, errors, setError, clearErrors, needsDeliveryContactDetails }) {
    const [editingAddressId, setEditingAddressId] = useState(null);
    const [deleteAddressTarget, setDeleteAddressTarget] = useState(null);
    const [isAddingNew, setIsAddingNew] = useState(false);
    const recipientNameRef = useRef(null);
    const phoneNumberRef = useRef(null);
    const streetRef = useRef(null);
    const cityRef = useRef(null);
    const barangayRef = useRef(null);
    const postalCodeRef = useRef(null);
    const regionRef = useRef(null);
    const isNewAddress = data.selected_address_id === 'new' || !auth?.user?.addresses?.length;
    const showAddressForm = isAddingNew || editingAddressId !== null;
    const chooseSavedAddress = (address) => {
        setEditingAddressId(null);
        setData((current) => ({
            ...current,
            selected_address_id: address.id,
            address_label: address.label || typeLabel(address.address_type || 'home'),
            shipping_address: resolveAddressDisplay(address),
            shipping_address_type: address.address_type || 'home',
            shipping_street_address: address.street_address || '',
            shipping_barangay: address.barangay || '',
            shipping_city: address.city || '',
            shipping_region: address.region || '',
            shipping_postal_code: address.postal_code || '',
            latitude: address.latitude ?? null,
            longitude: address.longitude ?? null,
            shipping_latitude: address.latitude ?? null,
            shipping_longitude: address.longitude ?? null,
            recipient_name: address.recipient_name || auth?.user?.name || '',
            phone_number: address.phone_number || auth?.user?.phone_number || '',
            save_address: false,
        }));
    };
    useEffect(() => {
        if (!auth?.user?.addresses?.length) {
            if (data.selected_address_id !== 'new') { setData('selected_address_id', 'new'); }
            return;
        }
        if (data.selected_address_id === 'new') return;
        const stillExists = auth?.user?.addresses?.some((address) => String(address.id) === String(data.selected_address_id));
        if (!stillExists) {
            const fallback = auth?.user?.addresses?.find((address) => address.is_default) || auth?.user?.addresses?.[0];
            if (fallback) { chooseSavedAddress(fallback); }
        }
    }, [auth?.user?.addresses, data.selected_address_id]);
    const chooseNewAddress = () => {
        setEditingAddressId(null);
        setData((current) => ({
            ...current,
            selected_address_id: 'new',
            address_label: typeLabel(current.shipping_address_type || 'home'),
            shipping_address: '',
            shipping_address_type: current.shipping_address_type || 'home',
            shipping_street_address: auth?.user?.street_address || '',
            shipping_barangay: auth?.user?.barangay || '',
            shipping_city: auth?.user?.city || '',
            shipping_region: auth?.user?.region || '',
            shipping_postal_code: auth?.user?.zip_code || '',
            latitude: null,
            longitude: null,
            shipping_latitude: null,
            shipping_longitude: null,
            recipient_name: auth?.user?.name || '',
            phone_number: auth?.user?.phone_number || '',
            save_address: false,
        }));
    };
    const startEditingAddress = (address) => {
        setEditingAddressId(address.id);
        setData((current) => ({
            ...current,
            selected_address_id: address.id,
            address_label: address.label || typeLabel(address.address_type || 'home'),
            shipping_address: resolveAddressDisplay(address),
            shipping_address_type: address.address_type || 'home',
            shipping_street_address: address.street_address || '',
            shipping_barangay: address.barangay || '',
            shipping_city: address.city || '',
            shipping_region: address.region || '',
            shipping_postal_code: address.postal_code || '',
            latitude: address.latitude ?? null,
            longitude: address.longitude ?? null,
            shipping_latitude: address.latitude ?? null,
            shipping_longitude: address.longitude ?? null,
            recipient_name: address.recipient_name || auth?.user?.name || '',
            phone_number: address.phone_number || auth?.user?.phone_number || '',
            save_address: false,
        }));
    };
    const cancelAddressForm = () => {
        setEditingAddressId(null);
        setIsAddingNew(false);
        if (auth?.user?.addresses?.length && data.selected_address_id !== 'new') {
            const fallback = auth?.user?.addresses?.find((address) => String(address.id) === String(data.selected_address_id));
            if (fallback) {
                chooseSavedAddress(fallback);
                return;
            }
        }
        chooseNewAddress();
    };
    const saveAddress = () => {
        const localErrors = {};
        let firstInvalidRef = null;
        if (!data.recipient_name || data.recipient_name.trim() === '') {
            localErrors.recipient_name = 'Recipient name is required';
            if (!firstInvalidRef) firstInvalidRef = recipientNameRef;
        }
        if (!data.phone_number || data.phone_number.trim() === '') {
            localErrors.phone_number = 'Phone number is required';
            if (!firstInvalidRef) firstInvalidRef = phoneNumberRef;
        } else if (!/^(09|\+639)\d{9}$/.test(data.phone_number.replace(/\s+/g, ''))) { localErrors.phone_number = 'Please enter a valid Philippine mobile number (e.g. 09171234567)'; if (!firstInvalidRef) firstInvalidRef = phoneNumberRef; }
        if (!data.shipping_street_address || data.shipping_street_address.trim() === '') {
            localErrors.shipping_street_address = 'Street address is required';
            if (!firstInvalidRef) firstInvalidRef = streetRef;
        }
        if (!data.shipping_city || data.shipping_city.trim() === '') {
            localErrors.shipping_city = 'City/Municipality is required';
            if (!firstInvalidRef) firstInvalidRef = cityRef;
        }
        if (!data.shipping_barangay || data.shipping_barangay.trim() === '') {
            localErrors.shipping_barangay = 'Barangay is required';
            if (!firstInvalidRef) firstInvalidRef = barangayRef;
        }
        if (!data.shipping_region || data.shipping_region.trim() === '') {
            localErrors.shipping_region = 'Province/Region is required';
            if (!firstInvalidRef) firstInvalidRef = regionRef;
        }
        if (Object.keys(localErrors).length > 0) {
            setError(localErrors);
            firstInvalidRef?.current?.focus();
            return;
        }
        clearErrors();
        const payload = {
            label: data.address_label || typeLabel(data.shipping_address_type || 'home'),
            address_type: data.shipping_address_type,
            recipient_name: data.recipient_name,
            phone_number: data.phone_number,
            street_address: data.shipping_street_address,
            barangay: data.shipping_barangay,
            city: data.shipping_city,
            region: data.shipping_region,
            postal_code: data.shipping_postal_code,
            latitude: data.shipping_latitude ?? data.latitude ?? null,
            longitude: data.shipping_longitude ?? data.longitude ?? null,
        };
        const onSuccess = () => {
            setEditingAddressId(null);
            setIsAddingNew(false);
        };
        if (editingAddressId) {
            router.patch(route('user-addresses.update', editingAddressId), payload, { preserveScroll: true, onSuccess });
            return;
        }
        router.post(route('user-addresses.store'), payload, { preserveScroll: true, onSuccess });
    };
    const setDefaultAddress = (addressId) => {
        router.patch(route('user-addresses.set-default', addressId), {}, { preserveScroll: true });
    };
    const deleteAddress = () => {
        if (!deleteAddressTarget) return;
        router.delete(route('user-addresses.destroy', deleteAddressTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                if (String(data.selected_address_id) === String(deleteAddressTarget.id)) {
                    setData('selected_address_id', 'new');
                    setEditingAddressId(null);
                    setIsAddingNew(false);
                }
                setDeleteAddressTarget(null);
            },
        });
    };
    const drawerTitle = editingAddressId ? 'Edit Shipping Address' : 'Add New Address';
    return (
        <div className="rounded-2xl border border-stone-200 bg-white p-3.5 sm:p-4 shadow-sm space-y-2.5">
            <div className="flex items-center justify-between"><div className="flex items-center gap-2 text-clay-700"><MapPin size={15} /> <h2 className="text-sm font-bold text-stone-900">Shipping Address</h2></div></div>
            {auth?.user?.addresses?.length > 0 ? (
                <div className="flex md:grid overflow-x-auto md:overflow-visible flex-nowrap md:grid-cols-2 gap-2.5 pb-1 md:pb-0 snap-x scrollbar-hide">
                    {auth?.user?.addresses?.map((address) => (
                        <div key={address.id} className="w-[250px] sm:w-[265px] md:w-auto shrink-0 md:shrink snap-start h-full"><AddressCard address={address} selectedAddressId={data.selected_address_id} onSelect={chooseSavedAddress} onSetDefault={setDefaultAddress} onEdit={startEditingAddress} onDelete={setDeleteAddressTarget} /></div>
                    ))}
                    <div className="w-[250px] sm:w-[265px] md:w-auto shrink-0 md:shrink snap-start h-full">
                        <div 
                            onClick={() => { setIsAddingNew(true); chooseNewAddress(); }}
                            className={`flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed p-2 text-center transition-all duration-200 hover:shadow-xs min-h-[76px] h-full ${
                                data.selected_address_id === 'new' 
                                    ? 'border-clay-600 bg-clay-50/20 text-clay-700 shadow-2xs' 
                                    : 'border-stone-250 text-stone-400 hover:border-clay-400 hover:text-clay-600'
                            }`}
                        >
                            <span className="text-lg font-light leading-none">+</span>
                            <span className="text-[11px] font-semibold">Use New Address</span>
                        </div>
                    </div>
                </div>
            ) : (
                <WorkspaceEmptyState icon={MapPin} title="No Saved Addresses" description="Estimate shipping options and place orders by adding a delivery address." actionLabel="Add Shipping Address" onAction={() => { setIsAddingNew(true); chooseNewAddress(); }} compact={true} />
            )}
            <AddressFormDrawer isOpen={showAddressForm} onClose={cancelAddressForm} title={drawerTitle} data={data} setData={setData} errors={errors} onSave={saveAddress} recipientNameRef={recipientNameRef} phoneNumberRef={phoneNumberRef} streetRef={streetRef} cityRef={cityRef} barangayRef={barangayRef} postalCodeRef={postalCodeRef} regionRef={regionRef} />
            {!isNewAddress && needsDeliveryContactDetails && (<AddressIncompleteWarning data={data} setData={setData} errors={errors} />)}
            {errors.shipping_address && <p className="mt-1 text-sm text-red-500">{errors.shipping_address}</p>}
            {errors.selected_address_id && <p className="mt-1 text-sm text-red-500">{errors.selected_address_id}</p>}
            <ConfirmationModal isOpen={!!deleteAddressTarget} onClose={() => setDeleteAddressTarget(null)} onConfirm={deleteAddress} title="Delete address?" message={deleteAddressTarget ? `Remove ${deleteAddressTarget.label} from your address book?` : 'Delete this address?'} icon={AlertTriangle} iconBg="bg-red-50 text-red-600" confirmText="Delete" confirmColor="bg-red-600 hover:bg-red-700" isHighRisk={true} />
        </div>
    );
}