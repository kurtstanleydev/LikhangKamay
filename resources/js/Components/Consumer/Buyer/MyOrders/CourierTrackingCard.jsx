import React, { useState, useMemo, useCallback, lazy, Suspense } from 'react';
import { Truck, Bike, Car, Motorbike, ExternalLink, ChevronDown, ChevronRight, Hash, AlertTriangle, Map, Phone, MessageSquare, PackageCheck, Check, Loader2 } from 'lucide-react';
import { buyerCourierTrackingState, humanizeAddressType, buyerProofLabel } from '@/utils/orderHelpers';
import { copyToClipboard } from '@/utils/clipboard';
import { useToast } from '@/Components/ToastContext';

const BuyerDeliveryTrackingMap = lazy(() => import('./BuyerDeliveryTrackingMap'));

export function getVehicleIcon(vehicleType) {
    const raw = String(vehicleType || '').toLowerCase();
    if (raw.includes('bike') || raw.includes('bicycle')) return Bike;
    if (raw.includes('motor') || raw.includes('scooter')) return Motorbike;
    if (raw.includes('sedan') || raw.includes('car')) return Car;
    return Truck;
}

function renderVehicleIcon(vehicleType, size = 15) {
    const raw = String(vehicleType || '').toLowerCase();
    if (raw.includes('bike') || raw.includes('bicycle')) return <Bike size={size} />;
    if (raw.includes('motor') || raw.includes('scooter')) return <Motorbike size={size} />;
    if (raw.includes('sedan') || raw.includes('car')) return <Car size={size} />;
    return <Truck size={size} />;
}

export default function CourierTrackingCard({ order, isExpanded: controlledExpanded, onToggle }) {
    const { addToast } = useToast() || {};
    const [copiedPhoneType, setCopiedPhoneType] = useState(null);
    const isReplacementExchange = order?.delivery?.flow_type === 'replacement_exchange';
    const hasDelivery = Boolean(order?.delivery) && order?.status !== 'Pending' && (isReplacementExchange || !['Cancelled', 'Rejected'].includes(order?.status));
    
    const handlePhoneAction = useCallback(async (e, phone, type = 'call') => {
        if (!phone) return;
        const isMobile = typeof window !== 'undefined' && (
            /Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent) ||
            (navigator.maxTouchPoints > 0 && window.innerWidth <= 768)
        );
        if (!isMobile) {
            e.preventDefault();
            const ok = await copyToClipboard(phone);
            if (ok) {
                setCopiedPhoneType(type);
                if (addToast) addToast(`Copied ${phone} to clipboard.`, 'success');
                setTimeout(() => setCopiedPhoneType(null), 2500);
            }
        }
    }, [addToast]);

    // Support both controlled and uncontrolled expansion
    const [internalExpanded, setInternalExpanded] = useState(false);
    const isExpanded = controlledExpanded !== undefined ? controlledExpanded : internalExpanded;
    const handleToggle = () => {
        if (onToggle) onToggle();
        else setInternalExpanded(prev => !prev);
    };

    const [isMapVisible, setIsMapVisible] = useState(
        ['ON_GOING', 'PICKED_UP', 'IN_TRANSIT'].includes(String(order?.delivery?.status || '').toUpperCase())
    );

    if (!hasDelivery) return null;

    const delivery = order.delivery;
    const trackingState = buyerCourierTrackingState(order);
    const driverName = delivery.driver_name || 'Studio Courier';
    const vehiclePlate = delivery.vehicle_plate_number;
    const driverPhone = delivery.driver_phone;

    return (
        <div className="rounded-xl border border-stone-200/80 bg-stone-50/70 overflow-hidden shadow-2xs transition-colors hover:border-clay-300">
            {/* Header / Summary Bar */}
            <div className="p-2.5 sm:p-3 flex flex-col md:flex-row md:items-center justify-between gap-2.5">
                <div 
                    onClick={handleToggle}
                    className="flex items-start gap-2.5 min-w-0 flex-1 cursor-pointer select-none"
                >
                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-clay-100 text-clay-700 border border-clay-200/80 mt-0.5 shadow-2xs">
                        {renderVehicleIcon(delivery.vehicle_type || order.recommended_vehicle, 15)}
                    </div>
                    <div className="min-w-0 space-y-0.5">
                        <div className="flex items-center gap-1.5 flex-wrap">
                            <span className="text-[11px] font-extrabold text-stone-900 truncate">
                                {delivery.provider === 'lalamove' ? 'Lalamove Delivery' : driverName}
                            </span>
                            {order.shipping_address_type && (
                                <span className="inline-flex rounded border border-stone-200 bg-white px-1.5 py-0 text-[9px] font-bold uppercase tracking-wide text-stone-600">
                                    {humanizeAddressType(order.shipping_address_type)}
                                </span>
                            )}
                            {vehiclePlate && !(isExpanded && isMapVisible) && (
                                <span className="rounded bg-white border border-stone-200 px-1.5 py-0 text-[9px] font-mono font-bold text-stone-600">
                                    {vehiclePlate}
                                </span>
                            )}
                            <span className={`inline-flex items-center rounded-md border px-1.5 py-0 text-[9px] font-bold shadow-2xs ${trackingState.tone}`}>
                                {trackingState.label}
                            </span>
                            {isReplacementExchange && (
                                <span className="inline-flex rounded-md border border-teal-200 bg-teal-50 px-1.5 py-0 text-[9px] font-bold text-teal-700">
                                    {delivery.flow_label || 'Replacement'}
                                </span>
                            )}
                        </div>

                        {trackingState.detail && <p className="text-[11px] text-stone-700">{trackingState.detail}</p>}
                        {delivery.last_updated_at && (
                            <p className="text-[10px] text-stone-500">Updated {delivery.last_updated_at}</p>
                        )}

                        {/* Address and recipient line */}
                        <p className="text-[10px] text-stone-600 leading-snug truncate sm:max-w-xl">
                            {order.shipping_address}
                            {(order.shipping_recipient_name || order.shipping_contact_phone) && (
                                <span className="text-stone-400">
                                    {' • '}
                                    {order.shipping_recipient_name}
                                    {order.shipping_recipient_name && order.shipping_contact_phone ? ' (' : ''}
                                    {order.shipping_contact_phone}
                                    {order.shipping_recipient_name && order.shipping_contact_phone ? ')' : ''}
                                </span>
                            )}
                        </p>

                        {/* Tracking metadata and proof link */}
                        <div className="flex flex-wrap items-center gap-2 pt-0.5">
                            {order.tracking_number && (
                                <span className="text-[9.5px] text-stone-500 font-medium">
                                    Tracker: <strong className="font-mono text-stone-700">{order.tracking_number}</strong>
                                </span>
                            )}
                            {order.shipping_notes && (
                                <span className="text-[9.5px] text-stone-500">
                                    • Note: <span className="text-stone-700">{order.shipping_notes}</span>
                                </span>
                            )}
                            {order.proof_of_delivery && (
                                <a 
                                    href={order.proof_of_delivery} 
                                    target="_blank" 
                                    rel="noopener noreferrer" 
                                    onClick={(e) => e.stopPropagation()}
                                    className="inline-flex items-center gap-1 rounded-md border border-stone-200 bg-white px-2 py-0.5 text-[9.5px] font-bold text-stone-700 hover:bg-stone-100 transition shadow-2xs"
                                >
                                    <PackageCheck size={10} className="text-clay-600" /> {buyerProofLabel(order)}
                                </a>
                            )}
                        </div>
                    </div>
                </div>

                {/* Header Action Controls */}
                <div className="flex items-center gap-1.5 shrink-0 self-end md:self-center">
                    <button
                        type="button"
                        onClick={() => {
                            if (!isExpanded) {
                                handleToggle();
                                setIsMapVisible(true);
                            } else {
                                setIsMapVisible(!isMapVisible);
                            }
                        }}
                        className={`inline-flex items-center gap-1 rounded-lg border px-2 py-1 text-[10px] font-bold shadow-2xs transition-all cursor-pointer ${
                            isExpanded && isMapVisible
                                ? "border-clay-300 bg-clay-600 text-white shadow-xs"
                                : "border-stone-200 bg-white text-stone-700 hover:bg-stone-100"
                        }`}
                        title={isExpanded && isMapVisible ? "Hide delivery map" : "Show live tracking map"}
                    >
                        <Map size={11} className={isExpanded && isMapVisible ? "text-white" : "text-clay-600"} />
                        <span>{isExpanded && isMapVisible ? 'Hide Map' : 'Live Map'}</span>
                    </button>

                    {delivery.share_link && (
                        <a
                            href={delivery.share_link}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 rounded-lg border border-stone-200 bg-white px-2 py-1 text-[10px] font-bold text-stone-700 hover:bg-stone-100 shadow-2xs transition"
                            title="Open external tracking link"
                        >
                            <ExternalLink size={10} className="text-stone-500" />
                        </a>
                    )}

                    <button
                        type="button"
                        onClick={handleToggle}
                        className="p-1 text-stone-400 hover:text-stone-600 rounded transition cursor-pointer"
                        aria-label="Toggle details"
                    >
                        {isExpanded ? <ChevronDown size={14} /> : <ChevronRight size={14} />}
                    </button>
                </div>
            </div>

            {/* Expanded Content */}
            {isExpanded && (
                <div className="px-2.5 pb-2.5 pt-0 space-y-2">
                    {/* Live Delivery Map */}
                    {isMapVisible ? (
                        <Suspense
                            fallback={
                                <div className="h-[240px] rounded-xl border border-stone-200 bg-stone-50 flex items-center justify-center gap-2 text-xs font-semibold text-stone-500">
                                    <Loader2 size={16} className="animate-spin text-clay-600" />
                                    <span>Loading delivery map...</span>
                                </div>
                            }
                        >
                            <BuyerDeliveryTrackingMap order={order} delivery={delivery} />
                        </Suspense>
                    ) : (
                        /* Compact driver contact strip when map is hidden */
                        driverPhone ? (
                            <div className="flex items-center justify-between gap-2 rounded-xl bg-white border border-stone-200/80 px-3 py-2">
                                <span className="text-[10px] font-semibold text-stone-600">Contact Courier:</span>
                                <div className="flex items-center gap-1.5">
                                    <a
                                        href={`tel:${driverPhone}`}
                                        onClick={(e) => handlePhoneAction(e, driverPhone, 'call')}
                                        className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 sm:px-2.5 py-2 sm:py-1.5 text-[10px] font-bold text-white hover:bg-emerald-700 active:scale-95 transition min-h-[44px] sm:min-h-[32px] cursor-pointer"
                                        title="Call driver or copy phone on desktop"
                                    >
                                        {copiedPhoneType === 'call' ? (
                                            <>
                                                <Check size={11} className="text-white" />
                                                <span>Copied!</span>
                                            </>
                                        ) : (
                                            <>
                                                <Phone size={11} />
                                                <span>Call Driver</span>
                                            </>
                                        )}
                                    </a>
                                    <a
                                        href={`sms:${driverPhone}`}
                                        onClick={(e) => handlePhoneAction(e, driverPhone, 'sms')}
                                        className="inline-flex items-center gap-1.5 rounded-lg border border-stone-200 bg-stone-50 px-3 sm:px-2.5 py-2 sm:py-1.5 text-[10px] font-bold text-stone-700 hover:bg-stone-100 active:scale-95 transition min-h-[44px] sm:min-h-[32px] cursor-pointer"
                                        title="SMS driver or copy phone on desktop"
                                    >
                                        {copiedPhoneType === 'sms' ? (
                                            <>
                                                <Check size={11} className="text-emerald-600" />
                                                <span>Copied!</span>
                                            </>
                                        ) : (
                                            <>
                                                <MessageSquare size={10} />
                                                <span>SMS</span>
                                            </>
                                        )}
                                    </a>
                                </div>
                            </div>
                        ) : null
                    )}

                    {/* Replacement exchange route legs (if any) */}
                    {isReplacementExchange && delivery.route_legs?.length > 0 && (
                        <div className="flex flex-col gap-1 rounded-xl bg-white p-2 border border-stone-200/70">
                            {delivery.route_legs.map((leg, index) => (
                                <div key={index} className="flex items-start gap-1.5">
                                    <div className="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-teal-500" />
                                    <p className="text-[10px] text-stone-700 font-medium">
                                        <span className="font-bold text-teal-800">{leg.label}:</span> {leg.from} <span className="mx-0.5 text-stone-400">→</span> {leg.to}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}

                    {delivery.external_order_id && (
                        <div className="flex items-center gap-1 px-1 text-[9px] text-stone-400">
                            <Hash size={9} />
                            <span>Courier Ref: {delivery.external_order_id}</span>
                        </div>
                    )}

                    {/* Pending auto cancel alert */}
                    {delivery.pending_auto_cancel && (
                        <div className="flex items-start gap-1.5 rounded-xl border border-red-200 bg-red-50 p-2 text-red-700 shadow-2xs">
                            <AlertTriangle size={12} className="shrink-0 mt-0.5" />
                            <div className="text-[10px]">
                                <span className="font-bold">Return-to-sender Hold</span>
                                <p className="mt-0.5">Auto-cancel after {delivery.cancel_hold_ends_at} if unresolved.</p>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
