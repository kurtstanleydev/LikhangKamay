import L from 'leaflet';

export const VEHICLE_THEMES = {
    motorcycle: {
        type: 'Motorcycle',
        label: 'Motorcycle Express',
        color: '#89432d',
        profile: 'driving',
        avgSpeedKph: 25,
        iconSvg: `<svg style="width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 2.2;" viewBox="0 0 24 24"><path d="m18 14-1-3"></path><path d="m3 9 6 2a2 2 0 0 1 2-2h2a2 2 0 0 1 1.99 1.81"></path><path d="M8 17h3a1 1 0 0 0 1-1 6 6 0 0 1 6-6 1 1 0 0 0 1-1v-.75A5 5 0 0 0 17 5"></path><circle cx="19" cy="17" r="3"></circle><circle cx="5" cy="17" r="3"></circle></svg>`,
    },
    bicycle: {
        type: 'Bicycle',
        label: 'Bicycle Eco Courier',
        color: '#059669',
        profile: 'bike',
        avgSpeedKph: 15,
        iconSvg: `<svg style="width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 2.2;" viewBox="0 0 24 24"><circle cx="18.5" cy="17.5" r="3.5"></circle><circle cx="5.5" cy="17.5" r="3.5"></circle><circle cx="15" cy="5" r="1"></circle><path d="M12 17.5V14l-3-3 4-3 2 3h2"></path></svg>`,
    },
    sedan: {
        type: 'Sedan',
        label: 'Car / Sedan Delivery',
        color: '#2563eb',
        profile: 'driving',
        avgSpeedKph: 28,
        iconSvg: `<svg style="width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 2.2;" viewBox="0 0 24 24"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"></path><circle cx="7" cy="17" r="2"></circle><path d="M9 17h6"></path><circle cx="17" cy="17" r="2"></circle></svg>`,
    },
    truck: {
        type: 'Truck',
        label: 'Truck / Van Transport',
        color: '#4f46e5',
        profile: 'driving',
        avgSpeedKph: 22,
        iconSvg: `<svg style="width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 2.2;" viewBox="0 0 24 24"><path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"></path><path d="M15 18H9"></path><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"></path><circle cx="17" cy="18" r="2"></circle><circle cx="7" cy="18" r="2"></circle></svg>`,
    },
};

export function getVehicleConfig(type) {
    const raw = String(type || '').toLowerCase();
    if (raw.includes('bike') || raw.includes('bicycle')) return VEHICLE_THEMES.bicycle;
    if (raw.includes('motor') || raw.includes('scooter')) return VEHICLE_THEMES.motorcycle;
    if (raw.includes('truck') || raw.includes('van')) return VEHICLE_THEMES.truck;
    if (raw.includes('sedan') || raw.includes('car')) return VEHICLE_THEMES.sedan;
    return VEHICLE_THEMES.motorcycle;
}

export function calculateHaversineKm(lat1, lon1, lat2, lon2) {
    if (!lat1 || !lon1 || !lat2 || !lon2) return null;
    const R = 6371;
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLon = ((lon2 - lon1) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((lat1 * Math.PI) / 180) *
        Math.cos((lat2 * Math.PI) / 180) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return Math.round(R * c * 10) / 10;
}

export function buildDriverPopupHtml(t, vConfig, provider, role) {
    const titleBadge = provider === 'lalamove' ? 'Lalamove Courier' : (role === 'seller' ? 'Studio Courier' : 'Studio Courier Driver');
    return `
        <div style="font-size: 11px; font-family: sans-serif; line-height: 1.4;">
            <b style="color: ${vConfig.color}; text-transform: uppercase; font-size: 9px; letter-spacing: 0.05em;">${titleBadge}</b><br/>
            <strong>${t.driver_name || 'Studio Courier'}</strong><br/>
            <span style="color: #78716c;">${t.vehicle_plate_number ? 'Plate: ' + t.vehicle_plate_number : (t.vehicle_type || 'Courier')}</span><br/>
            ${t.speed_kph ? `<span style="display: inline-block; margin-top: 2px; background: #ecfdf5; color: #047857; font-weight: bold; padding: 1px 5px; border-radius: 4px;">Speed: ${Math.round(t.speed_kph)} km/h</span>` : ''}
        </div>
    `;
}

export function buildDriverIcon(vConfig, heading) {
    const rotationStyle = heading !== null && heading !== undefined ? `transform: rotate(${heading}deg);` : '';
    return L.divIcon({
        className: 'custom-driver-pin',
        html: `
            <div style="position: relative; width: 42px; height: 42px; display: flex; align-items: center; justify-content: center;">
                <div style="position: absolute; inset: -4px; border-radius: 50%; border: 1.5px dashed ${vConfig.color}; opacity: 0.7; animation: spin 8s linear infinite;"></div>
                <div style="position: absolute; inset: 0; border-radius: 50%; background-color: ${vConfig.color}; opacity: 0.25; animation: ping 2s cubic-bezier(0, 0, 0.2, 1) infinite;"></div>
                <div style="position: relative; width: 34px; height: 34px; border-radius: 50%; background-color: #0f172a; color: white; display: flex; align-items: center; justify-content: center; border: 2.5px solid ${vConfig.color}; box-shadow: 0 4px 10px rgba(0,0,0,0.35); z-index: 2;">
                    <div style="${rotationStyle} display: flex; align-items: center; justify-content: center;">
                        ${vConfig.iconSvg}
                    </div>
                </div>
            </div>
        `,
        iconSize: [42, 42],
        iconAnchor: [21, 21],
        popupAnchor: [0, -22],
    });
}

export function buildVehicleWaypointIcon(vConfig) {
    return L.divIcon({
        className: 'custom-vehicle-waypoint',
        html: `
            <div style="position: relative; display: flex; align-items: center; justify-content: center; width: 32px; height: 32px;">
                <div style="position: absolute; inset: -3px; border-radius: 50%; border: 1.5px dashed ${vConfig.color}; opacity: 0.7; animation: spin 8s linear infinite;"></div>
                <div style="position: relative; width: 26px; height: 26px; border-radius: 50%; background-color: #0f172a; color: white; display: flex; align-items: center; justify-content: center; border: 2px solid white; box-shadow: 0 3px 8px rgba(0,0,0,0.3); z-index: 2;">
                    ${vConfig.iconSvg}
                </div>
            </div>
        `,
        iconSize: [32, 32],
        iconAnchor: [16, 16],
        popupAnchor: [0, -16],
    });
}

export function buildPickupMarkerIcon(role) {
    return L.divIcon({
        className: 'custom-studio-marker',
        html: `
            <div style="position: relative; display: flex; flex-direction: column; align-items: center; cursor: pointer; width: 120px; overflow: visible;">
                <div style="position: relative; width: 34px; height: 34px; display: flex; align-items: center; justify-content: center;">
                    <div style="position: absolute; inset: -3px; border-radius: 50%; background: rgba(137, 67, 45, 0.25); animation: ping 2.5s cubic-bezier(0, 0, 0.2, 1) infinite;"></div>
                    <div style="position: relative; width: 30px; height: 30px; border-radius: 10px; background: #89432d; color: white; display: flex; align-items: center; justify-content: center; border: 2.5px solid white; box-shadow: 0 4px 10px rgba(0,0,0,0.35); transform: rotate(-45deg);">
                        <div style="transform: rotate(45deg); display: flex; align-items: center; justify-content: center;">
                            <svg style="width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 2.2;" viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                        </div>
                    </div>
                    <div style="position: absolute; -bottom: 5px; width: 7px; height: 7px; background: #89432d; border-radius: 50%; border: 1.5px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.3);"></div>
                </div>
                <div style="margin-top: 5px; background: #89432d; color: white; font-weight: 800; font-size: 9px; padding: 1.5px 6px; border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.25); white-space: nowrap; border: 1px solid rgba(255,255,255,0.4); text-transform: uppercase; letter-spacing: 0.04em;">
                    ${role === 'seller' ? 'Your Origin' : 'Studio Origin'}
                </div>
            </div>
        `,
        iconSize: [120, 54],
        iconAnchor: [60, 18],
        popupAnchor: [0, -20],
    });
}

export function buildDropoffMarkerIcon(role) {
    return L.divIcon({
        className: 'custom-dropoff-marker',
        html: `
            <div style="position: relative; display: flex; flex-direction: column; align-items: center; cursor: pointer; width: 120px; overflow: visible;">
                <div style="position: relative; width: 34px; height: 34px; display: flex; align-items: center; justify-content: center;">
                    <div style="position: absolute; inset: -3px; border-radius: 50%; background: rgba(5, 150, 105, 0.25); animation: ping 2.5s cubic-bezier(0, 0, 0.2, 1) infinite;"></div>
                    <div style="position: relative; width: 30px; height: 30px; border-radius: 10px; background: #059669; color: white; display: flex; align-items: center; justify-content: center; border: 2.5px solid white; box-shadow: 0 4px 10px rgba(0,0,0,0.35); transform: rotate(-45deg);">
                        <div style="transform: rotate(45deg); display: flex; align-items: center; justify-content: center;">
                            <svg style="width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 2.2;" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        </div>
                    </div>
                    <div style="position: absolute; -bottom: 5px; width: 7px; height: 7px; background: #059669; border-radius: 50%; border: 1.5px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.3);"></div>
                </div>
                <div style="margin-top: 5px; background: #059669; color: white; font-weight: 800; font-size: 9px; padding: 1.5px 6px; border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.25); white-space: nowrap; border: 1px solid rgba(255,255,255,0.4); text-transform: uppercase; letter-spacing: 0.04em;">
                    ${role === 'seller' ? 'Buyer Drop-off' : 'Destination'}
                </div>
            </div>
        `,
        iconSize: [120, 54],
        iconAnchor: [60, 18],
        popupAnchor: [0, -20],
    });
}
