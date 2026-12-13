import React, { useMemo } from 'react';
import { Truck, Phone, MessageSquare, ShieldCheck, Bike, Car, Motorbike, Check } from 'lucide-react';

export default function TrackingDriverFooter({
    isFullScreen,
    vehicleConfig,
    telemetry,
    distanceKm,
    estimatedMinutes,
    copiedPhoneType,
    onPhoneAction,
}) {
    const VehicleBadgeIcon = useMemo(() => {
        const v = vehicleConfig.type.toLowerCase();
        if (v.includes('bike') || v.includes('bicycle')) return Bike;
        if (v.includes('motor') || v.includes('scooter')) return Motorbike;
        if (v.includes('sedan') || v.includes('car')) return Car;
        return Truck;
    }, [vehicleConfig.type]);

    return (
        <div className={`flex items-center justify-between gap-2 border-t border-stone-100 bg-white px-3 sm:px-4 shrink-0 ${
            isFullScreen
                ? 'py-3 pb-[calc(env(safe-area-inset-bottom,0px)+0.75rem)] sm:pb-3 shadow-lg'
                : 'py-2'
        }`}>
            <div className="flex items-center gap-2.5 min-w-0">
                <div
                    className={`shrink-0 flex items-center justify-center rounded-xl border text-white shadow-2xs ${
                        isFullScreen ? 'h-9 w-9' : 'h-7 w-7'
                    }`}
                    style={{ backgroundColor: vehicleConfig.color, borderColor: vehicleConfig.color }}
                >
                    <VehicleBadgeIcon size={isFullScreen ? 16 : 13} />
                </div>
                <div className="min-w-0">
                    <div className="flex items-center gap-1.5 truncate">
                        <p className={`font-extrabold text-stone-900 truncate ${isFullScreen ? 'text-xs sm:text-sm' : 'text-[11px]'}`}>
                            {telemetry.driver_name}
                        </p>
                        <span
                            className="rounded px-1.5 py-0.2 text-[9px] font-bold text-white uppercase tracking-wider"
                            style={{ backgroundColor: vehicleConfig.color }}
                        >
                            {vehicleConfig.type}
                        </span>
                        {telemetry.vehicle_plate_number && (
                            <span className="rounded bg-stone-100 px-1 py-0.2 text-[9px] font-mono font-bold text-stone-600">
                                {telemetry.vehicle_plate_number}
                            </span>
                        )}
                    </div>
                    <p className={`text-stone-500 truncate ${isFullScreen ? 'text-[11px]' : 'text-[10px]'}`}>
                        {distanceKm !== null ? `~${distanceKm} km away` : 'Calculating road route...'}
                        {estimatedMinutes !== null ? ` • ~${estimatedMinutes} mins away` : ''}
                    </p>
                </div>
            </div>

            <div className="flex items-center gap-1.5 shrink-0">
                {telemetry.driver_phone ? (
                    <>
                        <a
                            href={`tel:${telemetry.driver_phone}`}
                            onClick={(e) => onPhoneAction(e, telemetry.driver_phone, 'call')}
                            className={`inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 text-white font-extrabold shadow-2xs hover:bg-emerald-700 active:scale-95 transition cursor-pointer ${
                                isFullScreen ? 'min-h-[44px] px-3.5 sm:px-4 py-2 text-xs' : 'min-h-[36px] sm:min-h-[32px] px-2.5 sm:px-3 py-1.5 text-[10px]'
                            }`}
                            title="Call driver or copy phone number on desktop"
                        >
                            {copiedPhoneType === 'call' ? (
                                <>
                                    <Check size={isFullScreen ? 14 : 11} className="text-white" />
                                    <span>Copied!</span>
                                </>
                            ) : (
                                <>
                                    <Phone size={isFullScreen ? 14 : 11} />
                                    <span>Call</span>
                                    <span className="hidden sm:inline"> Driver</span>
                                </>
                            )}
                        </a>
                        <a
                            href={`sms:${telemetry.driver_phone}`}
                            onClick={(e) => onPhoneAction(e, telemetry.driver_phone, 'sms')}
                            className={`inline-flex items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-stone-50 text-stone-700 font-extrabold hover:bg-stone-100 active:scale-95 transition cursor-pointer ${
                                isFullScreen ? 'min-h-[44px] px-3.5 sm:px-4 py-2 text-xs' : 'min-h-[36px] sm:min-h-[32px] px-2.5 sm:px-3 py-1.5 text-[10px]'
                            }`}
                            title="SMS driver or copy phone number on desktop"
                        >
                            {copiedPhoneType === 'sms' ? (
                                <>
                                    <Check size={isFullScreen ? 14 : 11} className="text-emerald-600" />
                                    <span>Copied!</span>
                                </>
                            ) : (
                                <>
                                    <MessageSquare size={isFullScreen ? 14 : 11} />
                                    <span>SMS</span>
                                </>
                            )}
                        </a>
                    </>
                ) : (
                    <span className="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200/70 px-2 py-0.5 rounded-md">
                        <ShieldCheck size={11} className="text-emerald-600" />
                        <span>Verified</span>
                    </span>
                )}
            </div>
        </div>
    );
}
