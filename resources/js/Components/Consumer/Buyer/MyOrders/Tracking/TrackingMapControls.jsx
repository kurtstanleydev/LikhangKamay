import React from 'react';
import { RefreshCw, Maximize2, Compass, X, Radio, Route as RouteIcon } from 'lucide-react';

export function TrackingFullScreenHeader({
    orderNumber,
    vehicleConfig,
    telemetry,
    lastSyncTime,
    showRadarHud,
    onToggleRadar,
    cameraViewMode,
    onCenterMap,
    onFitFullJourney,
    isRefreshing,
    isTelemetryHalted,
    onManualSync,
    onCloseFullScreen,
}) {
    return (
        <div className="flex items-center justify-between gap-2 border-b border-stone-100 bg-stone-50/95 px-3 sm:px-4 pt-[calc(env(safe-area-inset-top,0px)+0.6rem)] pb-2.5 sm:py-2.5 shrink-0">
            <div className="flex items-center gap-1.5 sm:gap-2 min-w-0">
                <span className="relative flex h-2 w-2 shrink-0">
                    <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75" />
                    <span className="relative inline-flex rounded-full h-2 w-2 bg-emerald-500" />
                </span>
                <span className="text-xs sm:text-sm font-extrabold text-stone-900 truncate">
                    Live Tracking • #{orderNumber || ''}
                </span>
                <span
                    className="rounded px-1.5 py-0.5 text-[9px] font-bold text-white uppercase tracking-wider shrink-0"
                    style={{ backgroundColor: vehicleConfig.color }}
                >
                    {vehicleConfig.type}
                </span>
                {telemetry.speed_kph !== null && telemetry.speed_kph > 0 && (
                    <span className="hidden sm:inline-flex rounded bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 text-[10px] font-extrabold text-emerald-800 shrink-0">
                        {Math.round(telemetry.speed_kph)} km/h
                    </span>
                )}
                {lastSyncTime && (
                    <span className="hidden md:inline text-[10px] text-stone-400 shrink-0">
                        • Synced {lastSyncTime.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                    </span>
                )}
            </div>
            <div className="flex items-center gap-1.5 shrink-0">
                <button
                    type="button"
                    onClick={onToggleRadar}
                    className={`inline-flex items-center justify-center gap-1.5 rounded-xl border h-11 w-11 min-h-[44px] min-w-[44px] sm:w-auto sm:px-3 text-xs font-bold transition cursor-pointer active:scale-95 ${
                        showRadarHud
                            ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                            : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-100'
                    }`}
                    title="Toggle Radar Telemetry"
                    aria-label="Toggle Radar Telemetry"
                >
                    <Radio size={15} className={showRadarHud ? 'animate-pulse' : 'text-emerald-600'} />
                    <span className="hidden sm:inline">Radar</span>
                </button>
                <button
                    type="button"
                    onClick={onCenterMap}
                    className={`inline-flex items-center justify-center gap-1.5 rounded-xl border h-11 w-11 min-h-[44px] min-w-[44px] sm:w-auto sm:px-3 text-xs font-bold transition cursor-pointer active:scale-95 ${
                        cameraViewMode === 'route'
                            ? 'bg-stone-100 text-stone-900 border-stone-300 shadow-2xs font-extrabold'
                            : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-100'
                    }`}
                    title="Fit Active Route (Courier to Destination)"
                    aria-label="Fit Active Route"
                >
                    <Compass size={15} className="text-clay-600" />
                    <span className="hidden sm:inline">Fit Route</span>
                </button>
                <button
                    type="button"
                    onClick={onFitFullJourney}
                    className={`inline-flex items-center justify-center gap-1.5 rounded-xl border h-11 w-11 min-h-[44px] min-w-[44px] sm:w-auto sm:px-3 text-xs font-bold transition cursor-pointer active:scale-95 ${
                        cameraViewMode === 'full'
                            ? 'bg-emerald-50 text-emerald-800 border-emerald-300 shadow-2xs font-extrabold'
                            : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-100'
                    }`}
                    title="Fit Entire Journey (Studio Origin, Courier, Destination)"
                    aria-label="Fit Entire Journey"
                >
                    <RouteIcon size={15} className="text-emerald-600" />
                    <span className="hidden sm:inline">Full Journey</span>
                </button>
                <button
                    type="button"
                    onClick={onManualSync}
                    disabled={isRefreshing}
                    className={`inline-flex items-center justify-center gap-1.5 rounded-xl border h-11 w-11 min-h-[44px] min-w-[44px] sm:w-auto sm:px-3 text-xs font-bold transition cursor-pointer active:scale-95 ${
                        isTelemetryHalted
                            ? 'border-amber-300 bg-amber-50/80 text-amber-800'
                            : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-100'
                    }`}
                    title={isTelemetryHalted ? 'GPS Link paused after retries. Click to resume' : 'Sync GPS'}
                    aria-label="Sync GPS"
                >
                    <RefreshCw size={14} className={`${isRefreshing ? 'animate-spin text-clay-600' : (isTelemetryHalted ? 'text-amber-600' : 'text-stone-500')}`} />
                    <span className="hidden sm:inline">{isRefreshing ? 'Syncing...' : (isTelemetryHalted ? 'Resume GPS' : 'Sync GPS')}</span>
                </button>
                <button
                    type="button"
                    onClick={onCloseFullScreen}
                    className="inline-flex items-center justify-center h-11 w-11 rounded-xl border border-stone-200 bg-white text-stone-600 hover:bg-stone-100 hover:text-stone-900 transition ml-0.5 cursor-pointer min-h-[44px] min-w-[44px] active:scale-95"
                    title="Close full screen"
                    aria-label="Close full screen"
                >
                    <X size={18} />
                </button>
            </div>
        </div>
    );
}

export function TrackingCompactOverlays({
    isRoadRouted,
    vehicleConfig,
    activeDriverLat,
    distanceKm,
    estimatedMinutes,
    telemetry,
    isTelemetryHalted,
    isLoadingRoute,
    showRadarHud,
    onToggleRadar,
    cameraViewMode,
    onCenterMap,
    onFitFullJourney,
    isRefreshing,
    onManualSync,
    onOpenFullScreen,
}) {
    return (
        <>
            <div className="absolute top-2 left-2 z-[500] flex items-center gap-1.5 rounded-lg bg-white/95 px-2 sm:px-2.5 py-1 shadow-xs border border-stone-200/80 backdrop-blur-xs select-none max-w-[calc(100%-175px)] sm:max-w-xs overflow-hidden">
                <span className="relative flex h-2 w-2 shrink-0">
                    <span className={`animate-ping absolute inline-flex h-full w-full rounded-full opacity-75 ${isTelemetryHalted ? 'bg-amber-400' : 'bg-emerald-400'}`} />
                    <span className={`relative inline-flex rounded-full h-2 w-2 ${isTelemetryHalted ? 'bg-amber-500' : 'bg-emerald-500'}`} />
                </span>
                <span className="text-[10px] font-bold text-stone-800 truncate">
                    {isRoadRouted ? `${vehicleConfig.type} Route` : (activeDriverLat ? 'In Transit' : 'Route')}
                </span>
                {distanceKm !== null && (
                    <span className="text-[10px] font-semibold text-stone-500 shrink-0">• {distanceKm} km</span>
                )}
                {estimatedMinutes !== null && (
                    <span className="hidden sm:inline-flex rounded bg-stone-100 border border-stone-200 px-1 py-0.2 text-[9px] font-bold text-stone-700 shrink-0">
                        ~{estimatedMinutes}m
                    </span>
                )}
                {telemetry.speed_kph !== null && telemetry.speed_kph > 0 && !isTelemetryHalted && (
                    <span className="hidden sm:inline-flex rounded bg-emerald-50 border border-emerald-200/80 px-1 py-0.2 text-[9px] font-extrabold text-emerald-800 shrink-0">
                        {Math.round(telemetry.speed_kph)} km/h
                    </span>
                )}
                {isTelemetryHalted && (
                    <span className="text-[9px] font-bold text-amber-600 shrink-0">• Paused</span>
                )}
                {isLoadingRoute && <RefreshCw size={9} className="animate-spin text-stone-400 ml-0.5 shrink-0" />}
            </div>

            <div className="absolute top-2 right-2 z-[1000] flex items-center gap-0.5 sm:gap-1 rounded-xl bg-white/95 p-0.5 sm:p-1 shadow-xs border border-stone-200/80 backdrop-blur-xs select-none">
                <button
                    type="button"
                    onClick={onToggleRadar}
                    className={`inline-flex items-center justify-center h-7.5 w-7.5 min-h-[30px] min-w-[30px] sm:h-7 sm:w-7 rounded-lg transition cursor-pointer ${
                        showRadarHud ? 'bg-emerald-600 text-white shadow-2xs' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900'
                    }`}
                    title="Toggle Radar Telemetry"
                    aria-label="Toggle Radar Telemetry"
                >
                    <Radio size={13} className={showRadarHud ? 'animate-pulse' : ''} />
                </button>
                <button
                    type="button"
                    onClick={onCenterMap}
                    className={`inline-flex items-center justify-center h-7.5 w-7.5 min-h-[30px] min-w-[30px] sm:h-7 sm:w-7 rounded-lg transition cursor-pointer ${
                        cameraViewMode === 'route' ? 'bg-stone-100 text-stone-900 font-bold border border-stone-200/80' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900'
                    }`}
                    title="Fit active route (Courier to Destination)"
                    aria-label="Fit active route"
                >
                    <Compass size={14} className="text-clay-600" />
                </button>
                <button
                    type="button"
                    onClick={onFitFullJourney}
                    className={`inline-flex items-center justify-center h-7.5 w-7.5 min-h-[30px] min-w-[30px] sm:h-7 sm:w-7 rounded-lg transition cursor-pointer ${
                        cameraViewMode === 'full' ? 'bg-emerald-100 text-emerald-800 font-bold border border-emerald-300/80' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900'
                    }`}
                    title="Fit entire journey (origin to destination)"
                    aria-label="Fit entire journey"
                >
                    <RouteIcon size={13} className="text-emerald-600" />
                </button>
                <button
                    type="button"
                    onClick={onManualSync}
                    disabled={isRefreshing}
                    className={`inline-flex items-center justify-center h-7.5 w-7.5 min-h-[30px] min-w-[30px] sm:h-7 sm:w-7 rounded-lg transition cursor-pointer ${
                        isTelemetryHalted ? 'text-amber-600 bg-amber-50 border border-amber-200' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900'
                    }`}
                    title={isTelemetryHalted ? 'GPS link paused. Tap to sync' : 'Sync GPS'}
                    aria-label="Sync GPS"
                >
                    <RefreshCw size={12} className={isRefreshing ? 'animate-spin text-clay-600' : (isTelemetryHalted ? 'text-amber-600' : 'text-stone-500')} />
                </button>
                <button
                    type="button"
                    onClick={onOpenFullScreen}
                    className="inline-flex items-center justify-center h-7.5 w-7.5 min-h-[30px] min-w-[30px] sm:h-7 sm:w-7 rounded-lg text-stone-600 hover:bg-stone-100 hover:text-stone-900 transition cursor-pointer"
                    title="Expand to full screen"
                    aria-label="Expand to full screen"
                >
                    <Maximize2 size={13} />
                </button>
            </div>
        </>
    );
}
