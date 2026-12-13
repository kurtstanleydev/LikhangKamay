/* global route */
import React, { useEffect, useRef, useState, useCallback, useMemo } from 'react';
import axios from 'axios';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';
import LiveCourierRadarOverlay from './LiveCourierRadarOverlay';
import { TrackingFullScreenHeader, TrackingCompactOverlays } from './Tracking/TrackingMapControls';
import TrackingDriverFooter from './Tracking/TrackingDriverFooter';
import {
    getVehicleConfig,
    calculateHaversineKm,
    buildDriverPopupHtml,
    buildDriverIcon,
    buildVehicleWaypointIcon,
    buildPickupMarkerIcon,
    buildDropoffMarkerIcon,
} from './Tracking/trackingMapHelpers';
import usePhoneAction from '@/hooks/usePhoneAction';

delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({
    iconUrl: markerIcon,
    iconRetinaUrl: markerIcon2x,
    shadowUrl: markerShadow,
});

const MAX_TELEMETRY_FAILURES = 3;

export default function BuyerDeliveryTrackingMap({ order, delivery, role = 'buyer' }) {
    const { copiedPhoneType, handlePhoneAction } = usePhoneAction(
        (phone) => `Copied driver number ${phone} to clipboard.`
    );
    const mapContainerRef = useRef(null);
    const mapInstanceRef = useRef(null);
    const driverMarkerRef = useRef(null);
    const waypointMarkerRef = useRef(null);
    const completedPolylineRef = useRef(null);
    const outerPolylineRef = useRef(null);
    const polylineRef = useRef(null);
    const telemetryFailuresRef = useRef(0);
    const hasInitialFitDoneRef = useRef(false);

    const [isTelemetryHalted, setIsTelemetryHalted] = useState(false);
    const [cameraViewMode, setCameraViewMode] = useState('route');
    const [isFullScreen, setIsFullScreen] = useState(false);
    const [isRefreshing, setIsRefreshing] = useState(false);
    const [lastSyncTime, setLastSyncTime] = useState(null);
    const [showRadarHud, setShowRadarHud] = useState(false);
    const [routeData, setRouteData] = useState(null);
    const [isLoadingRoute, setIsLoadingRoute] = useState(false);

    const [telemetry, setTelemetry] = useState({
        latitude: delivery?.current_latitude !== null && delivery?.current_latitude !== undefined ? Number(delivery.current_latitude) : null,
        longitude: delivery?.current_longitude !== null && delivery?.current_longitude !== undefined ? Number(delivery.current_longitude) : null,
        heading: delivery?.heading !== null && delivery?.heading !== undefined ? Number(delivery.heading) : null,
        speed_kph: delivery?.speed_kph !== null && delivery?.speed_kph !== undefined ? Number(delivery.speed_kph) : null,
        updated_at: delivery?.location_updated_at ?? null,
        driver_name: delivery?.driver_name || 'Studio Courier',
        driver_phone: delivery?.driver_phone ?? null,
        vehicle_type: delivery?.vehicle_type || 'Motorcycle',
        vehicle_plate_number: delivery?.vehicle_plate_number ?? null,
    });

    useEffect(() => {
        if (!delivery) return;
        telemetryFailuresRef.current = 0;
        setIsTelemetryHalted(false);
        setTelemetry((prev) => ({
            latitude: delivery.current_latitude !== null && delivery.current_latitude !== undefined ? Number(delivery.current_latitude) : prev.latitude,
            longitude: delivery.current_longitude !== null && delivery.current_longitude !== undefined ? Number(delivery.current_longitude) : prev.longitude,
            heading: delivery.heading !== null && delivery.heading !== undefined ? Number(delivery.heading) : prev.heading,
            speed_kph: delivery.speed_kph !== null && delivery.speed_kph !== undefined ? Number(delivery.speed_kph) : prev.speed_kph,
            updated_at: delivery.location_updated_at || prev.updated_at,
            driver_name: delivery.driver_name || prev.driver_name || 'Studio Courier',
            driver_phone: delivery.driver_phone !== undefined ? delivery.driver_phone : prev.driver_phone,
            vehicle_type: delivery.vehicle_type || prev.vehicle_type || 'Motorcycle',
            vehicle_plate_number: delivery.vehicle_plate_number !== undefined ? delivery.vehicle_plate_number : prev.vehicle_plate_number,
        }));
    }, [delivery]);

    const pickupLat = routeData?.pickup?.lat || Number(delivery?.pickup_latitude) || Number(order?.artisan?.latitude) || 14.3294;
    const pickupLng = routeData?.pickup?.lng || Number(delivery?.pickup_longitude) || Number(order?.artisan?.longitude) || 120.9367;
    const dropoffLat = routeData?.dropoff?.lat || Number(delivery?.dropoff_latitude || order?.shipping_latitude) || (pickupLat + 0.018);
    const dropoffLng = routeData?.dropoff?.lng || Number(delivery?.dropoff_longitude || order?.shipping_longitude) || (pickupLng + 0.018);

    const activeDriverLat = telemetry.latitude ? Number(telemetry.latitude) : null;
    const activeDriverLng = telemetry.longitude ? Number(telemetry.longitude) : null;

    const isDelivering = ['ON_GOING', 'PICKED_UP', 'IN_TRANSIT'].includes(String(delivery?.status || '').toUpperCase())
        || Boolean(activeDriverLat && activeDriverLng);

    const startLat = isDelivering && activeDriverLat ? activeDriverLat : pickupLat;
    const startLng = isDelivering && activeDriverLng ? activeDriverLng : pickupLng;

    const vehicleConfig = useMemo(
        () => getVehicleConfig(telemetry.vehicle_type || routeData?.vehicle?.type || order?.recommended_vehicle || 'Motorcycle'),
        [telemetry.vehicle_type, routeData?.vehicle?.type, order?.recommended_vehicle]
    );

    const routeInfo = routeData?.route || null;
    const isRoadRouted = Boolean(routeInfo?.is_road_routed);

    const routeCoordinates = useMemo(() => {
        if (routeInfo?.coordinates && routeInfo.coordinates.length > 0) {
            return routeInfo.coordinates;
        }
        return [[startLat, startLng], [dropoffLat, dropoffLng]];
    }, [routeInfo?.coordinates, startLat, startLng, dropoffLat, dropoffLng]);

    const distanceKm = routeInfo?.distance_km ?? routeData?.distance_km ?? calculateHaversineKm(startLat, startLng, dropoffLat, dropoffLng);
    const estimatedMinutes = routeInfo?.duration_mins ?? routeData?.duration_mins ?? (
        distanceKm ? Math.max(1, Math.round((distanceKm / vehicleConfig.avgSpeedKph) * 60)) : null
    );

    const orderId = order?.order_number || order?.id || order?.db_id || null;

    useEffect(() => {
        if (!startLat || !startLng || !dropoffLat || !dropoffLng) return;

        let isMounted = true;
        setIsLoadingRoute(true);

        const vConfig = getVehicleConfig(telemetry.vehicle_type || order?.recommended_vehicle);
        const cacheKey = `lk_osrm_${vConfig.profile}_${startLat.toFixed(4)}_${startLng.toFixed(4)}_${dropoffLat.toFixed(4)}_${dropoffLng.toFixed(4)}`;

        const resolveRoute = async () => {
            try {
                const targetId = orderId || 'preview';
                const endpoint = role === 'seller'
                    ? (typeof route === 'function' ? route('orders.route-preview', targetId) : `/seller/orders/${targetId}/route-preview`)
                    : (typeof route === 'function' ? route('my-orders.route-preview', targetId) : `/my-orders/${targetId}/route-preview`);

                if (endpoint) {
                    const res = await axios.get(endpoint, {
                        params: {
                            pickup_lat: pickupLat,
                            pickup_lng: pickupLng,
                            dropoff_lat: dropoffLat,
                            dropoff_lng: dropoffLng,
                            driver_lat: activeDriverLat,
                            driver_lng: activeDriverLng,
                            is_delivering: isDelivering ? 1 : 0,
                            vehicle_type: vConfig.type,
                        },
                        timeout: 5000,
                    });
                    if (isMounted && res.data?.success && res.data?.route?.coordinates?.length > 2) {
                        setRouteData(res.data);
                        if (res.data.driver) {
                            setTelemetry((prev) => ({
                                ...prev,
                                latitude: res.data.driver.lat !== null && res.data.driver.lat !== undefined ? Number(res.data.driver.lat) : prev.latitude,
                                longitude: res.data.driver.lng !== null && res.data.driver.lng !== undefined ? Number(res.data.driver.lng) : prev.longitude,
                                driver_name: res.data.driver.driver_name || prev.driver_name,
                                driver_phone: res.data.driver.driver_phone || prev.driver_phone,
                                vehicle_type: res.data.driver.vehicle_type || prev.vehicle_type,
                                vehicle_plate_number: res.data.driver.vehicle_plate_number || prev.vehicle_plate_number,
                                heading: res.data.driver.heading !== null && res.data.driver.heading !== undefined ? Number(res.data.driver.heading) : prev.heading,
                                speed_kph: res.data.driver.speed_kph !== null && res.data.driver.speed_kph !== undefined ? Number(res.data.driver.speed_kph) : prev.speed_kph,
                            }));
                        }
                        setIsLoadingRoute(false);
                        return;
                    }
                }
            } catch {
                // Fallback to cached/OSRM route
            }

            try {
                const cached = localStorage.getItem(cacheKey);
                if (cached) {
                    const parsed = JSON.parse(cached);
                    if (parsed?.is_road_routed && parsed?.coordinates?.length > 2 && isMounted) {
                        setRouteData({
                            success: true,
                            distance_km: parsed.distance_km,
                            duration_mins: parsed.duration_mins,
                            route: parsed,
                            vehicle: { type: vConfig.type, label: vConfig.label },
                        });
                        setIsLoadingRoute(false);
                        return;
                    }
                }
            } catch {
                // Ignore localStorage errors
            }

            try {
                const osrmUrl = `https://router.project-osrm.org/route/v1/${vConfig.profile}/${startLng},${startLat};${dropoffLng},${dropoffLat}?overview=full&geometries=geojson`;
                const signal = typeof window !== 'undefined' && window.AbortSignal && typeof window.AbortSignal.timeout === 'function'
                    ? window.AbortSignal.timeout(4500)
                    : undefined;
                const osrmRes = await fetch(osrmUrl, { signal });
                if (osrmRes.ok) {
                    const data = await osrmRes.json();
                    if (data?.code === 'Ok' && data?.routes?.[0]?.geometry?.coordinates?.length > 0) {
                        const roadCoords = data.routes[0].geometry.coordinates.map((c) => [Number(c[1]), Number(c[0])]);
                        const routeDistKm = Math.round((Number(data.routes[0].distance) / 1000) * 10) / 10;
                        const durationMins = Math.max(1, Math.round(Number(data.routes[0].duration) / 60));
                        const routePayload = {
                            coordinates: roadCoords,
                            distance_km: routeDistKm,
                            duration_mins: durationMins,
                            is_road_routed: true,
                        };
                        try {
                            localStorage.setItem(cacheKey, JSON.stringify(routePayload));
                        } catch {
                            // Ignore quota errors
                        }
                        if (isMounted) {
                            setRouteData({
                                success: true,
                                distance_km: routeDistKm,
                                duration_mins: durationMins,
                                route: routePayload,
                                vehicle: { type: vConfig.type, label: vConfig.label },
                            });
                            setIsLoadingRoute(false);
                            return;
                        }
                    }
                }
            } catch {
                // OSRM offline fallback
            }

            if (isMounted) {
                const haversineDist = calculateHaversineKm(startLat, startLng, dropoffLat, dropoffLng);
                const haversineMins = haversineDist ? Math.max(1, Math.round((haversineDist / vConfig.avgSpeedKph) * 60)) : null;
                setRouteData({
                    success: false,
                    distance_km: haversineDist,
                    duration_mins: haversineMins,
                    route: {
                        coordinates: [[startLat, startLng], [dropoffLat, dropoffLng]],
                        distance_km: haversineDist,
                        duration_mins: haversineMins,
                        is_road_routed: false,
                    },
                    vehicle: { type: vConfig.type, label: vConfig.label },
                });
                setIsLoadingRoute(false);
            }
        };

        resolveRoute();

        return () => {
            isMounted = false;
        };
    }, [startLat, startLng, dropoffLat, dropoffLng, orderId, role, telemetry.vehicle_type, order?.recommended_vehicle, isDelivering, pickupLat, pickupLng, activeDriverLat, activeDriverLng]);

    const fetchLatestTelemetry = useCallback(async (isManual = false) => {
        if (!delivery?.id) return;
        if (isTelemetryHalted && !isManual) return;

        if (isManual) {
            telemetryFailuresRef.current = 0;
            setIsTelemetryHalted(false);
        }

        const ControllerClass = typeof window !== 'undefined' ? window.AbortController : null;
        const controller = ControllerClass ? new ControllerClass() : null;
        const timeoutId = setTimeout(() => controller?.abort(), 6000);

        try {
            setIsRefreshing(true);
            const response = await fetch(`/deliveries/${delivery.id}/telemetry`, {
                signal: controller?.signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            clearTimeout(timeoutId);

            if (response.ok) {
                const data = await response.json();
                telemetryFailuresRef.current = 0;
                setIsTelemetryHalted(false);

                if (data?.telemetry?.latitude && data?.telemetry?.longitude) {
                    setTelemetry((prev) => ({
                        ...prev,
                        latitude: Number(data.telemetry.latitude),
                        longitude: Number(data.telemetry.longitude),
                        heading: data.telemetry.heading !== null && data.telemetry.heading !== undefined ? Number(data.telemetry.heading) : prev.heading,
                        speed_kph: data.telemetry.speed_kph !== null && data.telemetry.speed_kph !== undefined ? Number(data.telemetry.speed_kph) : prev.speed_kph,
                        updated_at: data.telemetry.updated_at || new Date().toISOString(),
                        driver_name: data.driver_name || prev.driver_name,
                        driver_phone: data.driver_phone || prev.driver_phone,
                        vehicle_type: data.vehicle_type || prev.vehicle_type,
                        vehicle_plate_number: data.vehicle_plate_number || prev.vehicle_plate_number,
                    }));
                    setLastSyncTime(new Date());
                }
            } else if (response.status === 404) {
                setIsTelemetryHalted(true);
                telemetryFailuresRef.current = MAX_TELEMETRY_FAILURES;
            } else {
                telemetryFailuresRef.current += 1;
                if (telemetryFailuresRef.current >= MAX_TELEMETRY_FAILURES) setIsTelemetryHalted(true);
            }
        } catch {
            telemetryFailuresRef.current += 1;
            if (telemetryFailuresRef.current >= MAX_TELEMETRY_FAILURES) setIsTelemetryHalted(true);
        } finally {
            clearTimeout(timeoutId);
            setIsRefreshing(false);
        }
    }, [delivery?.id, isTelemetryHalted]);

    useEffect(() => {
        const isTransit = ['ON_GOING', 'PICKED_UP', 'IN_TRANSIT'].includes(String(delivery?.status || '').toUpperCase());
        if (!isTransit || !delivery?.id || isTelemetryHalted) return;

        const interval = setInterval(() => {
            if (!document.hidden && !isTelemetryHalted) {
                fetchLatestTelemetry(false);
            }
        }, 12000);

        return () => clearInterval(interval);
    }, [delivery?.status, delivery?.id, fetchLatestTelemetry, isTelemetryHalted]);

    const getDriverPopupHtml = useCallback(
        (t, vConfig) => buildDriverPopupHtml(t, vConfig, delivery?.provider, role),
        [delivery?.provider, role]
    );

    const getFitPadding = useCallback(() => {
        if (!isFullScreen) {
            return { paddingTopLeft: [24, 48], paddingBottomRight: [24, showRadarHud ? 68 : 22], maxZoom: 15 };
        }
        return { paddingTopLeft: [showRadarHud ? 330 : 40, 60], paddingBottomRight: [40, 40], maxZoom: 15 };
    }, [isFullScreen, showRadarHud]);

    useEffect(() => {
        if (!mapContainerRef.current) return;

        if (mapInstanceRef.current) {
            mapInstanceRef.current.remove();
            mapInstanceRef.current = null;
            driverMarkerRef.current = null;
            waypointMarkerRef.current = null;
            outerPolylineRef.current = null;
            polylineRef.current = null;
        }

        const map = L.map(mapContainerRef.current, {
            center: activeDriverLat && activeDriverLng ? [activeDriverLat, activeDriverLng] : [pickupLat, pickupLng],
            zoom: 13,
            attributionControl: false,
            zoomControl: false,
            scrollWheelZoom: false,
            zoomSnap: 0.25,
            zoomDelta: 0.5,
            wheelPxPerZoomLevel: 120,
            minZoom: 9,
            maxZoom: 18,
        });

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);

        const pickupMarker = L.marker([pickupLat, pickupLng], { icon: buildPickupMarkerIcon(role) }).addTo(map);
        pickupMarker.bindPopup(`
            <div style="font-size: 11px; font-family: sans-serif; line-height: 1.4;">
                <b style="color: #89432d; text-transform: uppercase; font-size: 9px; letter-spacing: 0.05em;">${role === 'seller' ? 'Your Workshop Origin' : 'Artisan Studio Origin'}</b><br/>
                <strong>${order.seller_name || order.artisan?.shop_name || 'Artisan Workshop'}</strong><br/>
                <span style="color: #78716c;">${order.seller_address || order.artisan?.address || 'Studio Origin'}</span>
            </div>
        `);

        const dropoffMarker = L.marker([dropoffLat, dropoffLng], { icon: buildDropoffMarkerIcon(role) }).addTo(map);
        dropoffMarker.bindPopup(`
            <div style="font-size: 11px; font-family: sans-serif; line-height: 1.4;">
                <b style="color: #059669; text-transform: uppercase; font-size: 9px; letter-spacing: 0.05em;">${role === 'seller' ? 'Customer Destination' : 'Your Delivery Destination'}</b><br/>
                <strong>${order.shipping_recipient_name || order.customer || 'Delivery Destination'}</strong><br/>
                <span style="color: #78716c;">${order.shipping_address || 'Shipping Address'}</span>
            </div>
        `);

        if (isDelivering && activeDriverLat && activeDriverLng && (Math.abs(pickupLat - activeDriverLat) > 0.001 || Math.abs(pickupLng - activeDriverLng) > 0.001)) {
            completedPolylineRef.current = L.polyline([[pickupLat, pickupLng], [activeDriverLat, activeDriverLng]], {
                color: '#a8a29e',
                weight: 2.5,
                dashArray: '5, 8',
                opacity: 0.65,
                lineCap: 'round',
            }).addTo(map);
        }

        outerPolylineRef.current = L.polyline(routeCoordinates, {
            color: '#ffffff',
            weight: 6,
            opacity: 0.85,
            smoothFactor: 0.1,
            lineCap: 'round',
            lineJoin: 'round',
        }).addTo(map);

        const polyline = L.polyline(routeCoordinates, {
            color: vehicleConfig.color,
            weight: 4.5,
            smoothFactor: 0.1,
            dashArray: isRoadRouted ? null : '6, 8',
            opacity: 0.95,
            lineCap: 'round',
            lineJoin: 'round',
        }).addTo(map);
        polylineRef.current = polyline;

        if (activeDriverLat && activeDriverLng) {
            const driverMarker = L.marker([activeDriverLat, activeDriverLng], {
                icon: buildDriverIcon(vehicleConfig, telemetry.heading),
            }).addTo(map);
            driverMarker.bindPopup(getDriverPopupHtml(telemetry, vehicleConfig));
            driverMarkerRef.current = driverMarker;
        } else if (routeCoordinates.length >= 2) {
            const midCoord = routeCoordinates[Math.floor(routeCoordinates.length / 2)];
            if (midCoord && midCoord[0] && midCoord[1]) {
                const waypointMarker = L.marker([midCoord[0], midCoord[1]], {
                    icon: buildVehicleWaypointIcon(vehicleConfig),
                }).addTo(map);
                waypointMarker.bindPopup(`
                    <div style="font-size: 11px; font-family: sans-serif; line-height: 1.4;">
                        <b style="color: ${vehicleConfig.color}; text-transform: uppercase; font-size: 9px; letter-spacing: 0.05em;">Transport Mode</b><br/>
                        <strong>${vehicleConfig.label}</strong><br/>
                        <span style="color: #78716c;">Est. Route Duration: ~${estimatedMinutes || 25} mins (${distanceKm || '...'} km)</span>
                    </div>
                `);
                waypointMarkerRef.current = waypointMarker;
            }
        }

        if (polyline.getBounds().isValid()) {
            map.fitBounds(polyline.getBounds(), { ...getFitPadding(), animate: false });
        }

        mapInstanceRef.current = map;
        const timer = setTimeout(() => mapInstanceRef.current?.invalidateSize(), 200);

        return () => {
            clearTimeout(timer);
            if (mapInstanceRef.current) {
                mapInstanceRef.current.remove();
                mapInstanceRef.current = null;
                driverMarkerRef.current = null;
                waypointMarkerRef.current = null;
                completedPolylineRef.current = null;
                outerPolylineRef.current = null;
                polylineRef.current = null;
            }
        };
    }, [pickupLat, pickupLng, dropoffLat, dropoffLng, isDelivering, order?.seller_name, order?.artisan?.shop_name, order?.seller_address, order?.artisan?.address, order?.shipping_recipient_name, order?.customer, order?.shipping_address, role]);

    useEffect(() => {
        if (!mapInstanceRef.current) return;

        if (polylineRef.current && outerPolylineRef.current) {
            polylineRef.current.setLatLngs(routeCoordinates);
            polylineRef.current.setStyle({
                color: vehicleConfig.color,
                dashArray: isRoadRouted ? null : '6, 8',
                smoothFactor: 0.1,
            });
            outerPolylineRef.current.setLatLngs(routeCoordinates);
            outerPolylineRef.current.setStyle({ smoothFactor: 0.1 });

            if (isRoadRouted && !hasInitialFitDoneRef.current && polylineRef.current.getBounds().isValid()) {
                hasInitialFitDoneRef.current = true;
                mapInstanceRef.current.fitBounds(polylineRef.current.getBounds(), { ...getFitPadding(), animate: false });
            }
        }

        if (completedPolylineRef.current && isDelivering && activeDriverLat && activeDriverLng) {
            completedPolylineRef.current.setLatLngs([[pickupLat, pickupLng], [activeDriverLat, activeDriverLng]]);
        }

        if (activeDriverLat && activeDriverLng) {
            const popupContent = getDriverPopupHtml(telemetry, vehicleConfig);
            if (driverMarkerRef.current) {
                driverMarkerRef.current.setLatLng([activeDriverLat, activeDriverLng]);
                driverMarkerRef.current.setIcon(buildDriverIcon(vehicleConfig, telemetry.heading));
                driverMarkerRef.current.setPopupContent(popupContent);
            } else {
                const driverMarker = L.marker([activeDriverLat, activeDriverLng], {
                    icon: buildDriverIcon(vehicleConfig, telemetry.heading),
                }).addTo(mapInstanceRef.current);
                driverMarker.bindPopup(popupContent);
                driverMarkerRef.current = driverMarker;
            }
            if (waypointMarkerRef.current) {
                waypointMarkerRef.current.remove();
                waypointMarkerRef.current = null;
            }
        } else if (routeCoordinates.length >= 2 && !driverMarkerRef.current) {
            const midCoord = routeCoordinates[Math.floor(routeCoordinates.length / 2)];
            if (midCoord && midCoord[0] && midCoord[1]) {
                if (waypointMarkerRef.current) {
                    waypointMarkerRef.current.setLatLng([midCoord[0], midCoord[1]]);
                    waypointMarkerRef.current.setIcon(buildVehicleWaypointIcon(vehicleConfig));
                } else {
                    waypointMarkerRef.current = L.marker([midCoord[0], midCoord[1]], {
                        icon: buildVehicleWaypointIcon(vehicleConfig),
                    }).addTo(mapInstanceRef.current);
                }
            }
        }
    }, [routeCoordinates, activeDriverLat, activeDriverLng, telemetry, vehicleConfig, isRoadRouted, getDriverPopupHtml, getFitPadding, isDelivering, pickupLat, pickupLng]);

    const getFullJourneyBounds = useCallback(() => {
        const points = [];
        if (pickupLat && pickupLng) points.push([pickupLat, pickupLng]);
        if (dropoffLat && dropoffLng) points.push([dropoffLat, dropoffLng]);
        if (activeDriverLat && activeDriverLng) points.push([activeDriverLat, activeDriverLng]);
        if (Array.isArray(routeCoordinates)) {
            routeCoordinates.forEach((pt) => {
                if (Array.isArray(pt) && pt.length >= 2 && !isNaN(pt[0]) && !isNaN(pt[1])) {
                    points.push([Number(pt[0]), Number(pt[1])]);
                }
            });
        }
        return points.length >= 2 ? L.latLngBounds(points) : null;
    }, [pickupLat, pickupLng, dropoffLat, dropoffLng, activeDriverLat, activeDriverLng, routeCoordinates]);

    const handleCenterMap = useCallback(() => {
        setCameraViewMode('route');
        if (mapInstanceRef.current && polylineRef.current?.getBounds().isValid()) {
            mapInstanceRef.current.fitBounds(polylineRef.current.getBounds(), { ...getFitPadding(), animate: true });
        }
    }, [getFitPadding]);

    const handleFitFullJourney = useCallback(() => {
        setCameraViewMode('full');
        if (!mapInstanceRef.current) return;
        const fullBounds = getFullJourneyBounds();
        if (fullBounds && fullBounds.isValid()) {
            mapInstanceRef.current.fitBounds(fullBounds, { ...getFitPadding(), animate: true });
        }
    }, [getFullJourneyBounds, getFitPadding]);

    useEffect(() => {
        if (!mapInstanceRef.current) return;
        if (cameraViewMode === 'full') {
            const fullBounds = getFullJourneyBounds();
            if (fullBounds && fullBounds.isValid()) {
                mapInstanceRef.current.fitBounds(fullBounds, { ...getFitPadding(), animate: true });
            }
        } else if (polylineRef.current?.getBounds().isValid()) {
            mapInstanceRef.current.fitBounds(polylineRef.current.getBounds(), { ...getFitPadding(), animate: true });
        }
    }, [showRadarHud, cameraViewMode, getFullJourneyBounds, getFitPadding]);

    useEffect(() => {
        if (!mapInstanceRef.current) return;
        const timer = setTimeout(() => {
            mapInstanceRef.current?.invalidateSize();
            if (cameraViewMode === 'full') {
                const fullBounds = getFullJourneyBounds();
                if (fullBounds && fullBounds.isValid()) {
                    mapInstanceRef.current.fitBounds(fullBounds, { ...getFitPadding(), animate: false });
                }
            } else if (polylineRef.current?.getBounds().isValid()) {
                mapInstanceRef.current.fitBounds(polylineRef.current.getBounds(), { ...getFitPadding(), animate: false });
            }
        }, 180);
        return () => clearTimeout(timer);
    }, [isFullScreen, cameraViewMode, getFullJourneyBounds, getFitPadding]);

    const mapContent = (
        <div className={`flex flex-col bg-white overflow-hidden transition-all ${
            isFullScreen
                ? 'w-full h-full sm:h-[88vh] sm:max-w-4xl sm:rounded-2xl sm:shadow-2xl sm:border border-stone-200'
                : 'w-full rounded-xl border border-stone-200/90 shadow-2xs'
        }`}>
            {isFullScreen && (
                <TrackingFullScreenHeader
                    orderNumber={order.order_number}
                    vehicleConfig={vehicleConfig}
                    telemetry={telemetry}
                    lastSyncTime={lastSyncTime}
                    showRadarHud={showRadarHud}
                    onToggleRadar={() => setShowRadarHud((v) => !v)}
                    cameraViewMode={cameraViewMode}
                    onCenterMap={handleCenterMap}
                    onFitFullJourney={handleFitFullJourney}
                    isRefreshing={isRefreshing}
                    isTelemetryHalted={isTelemetryHalted}
                    onManualSync={() => fetchLatestTelemetry(true)}
                    onCloseFullScreen={() => setIsFullScreen(false)}
                />
            )}

            <div className={`relative w-full bg-stone-100 ${isFullScreen ? 'flex-1 min-h-0' : 'h-60 sm:h-72'}`}>
                <div ref={mapContainerRef} className="w-full h-full" />

                {!isFullScreen && (
                    <TrackingCompactOverlays
                        isRoadRouted={isRoadRouted}
                        vehicleConfig={vehicleConfig}
                        activeDriverLat={activeDriverLat}
                        distanceKm={distanceKm}
                        estimatedMinutes={estimatedMinutes}
                        telemetry={telemetry}
                        isTelemetryHalted={isTelemetryHalted}
                        isLoadingRoute={isLoadingRoute}
                        showRadarHud={showRadarHud}
                        onToggleRadar={() => setShowRadarHud((v) => !v)}
                        cameraViewMode={cameraViewMode}
                        onCenterMap={handleCenterMap}
                        onFitFullJourney={handleFitFullJourney}
                        isRefreshing={isRefreshing}
                        onManualSync={() => fetchLatestTelemetry(true)}
                        onOpenFullScreen={() => setIsFullScreen(true)}
                    />
                )}

                <LiveCourierRadarOverlay
                    isOpen={showRadarHud}
                    onClose={() => setShowRadarHud(false)}
                    telemetry={telemetry}
                    remainingKm={distanceKm}
                    estimatedMinutes={estimatedMinutes}
                    isFullScreen={isFullScreen}
                />
            </div>

            <TrackingDriverFooter
                isFullScreen={isFullScreen}
                vehicleConfig={vehicleConfig}
                telemetry={telemetry}
                distanceKm={distanceKm}
                estimatedMinutes={estimatedMinutes}
                copiedPhoneType={copiedPhoneType}
                onPhoneAction={handlePhoneAction}
            />
        </div>
    );

    if (isFullScreen) {
        return (
            <div className="fixed inset-0 z-[99999] bg-stone-900/60 sm:backdrop-blur-xs flex sm:items-center sm:justify-center sm:p-4 animate-in fade-in duration-200">
                {mapContent}
            </div>
        );
    }

    return <div className="mt-2 relative">{mapContent}</div>;
}
