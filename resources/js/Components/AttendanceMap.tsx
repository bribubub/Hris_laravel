import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useRef } from 'react';

export interface MapOfficeLocation {
    id: number;
    branch_id: number;
    branch_name: string | null;
    name: string;
    address: string | null;
    latitude: number;
    longitude: number;
    radius_meters: number;
}

interface AttendanceMapProps {
    offices: MapOfficeLocation[];
    userLocation: { latitude: number; longitude: number; accuracy?: number | null } | null;
    isWithinRadius: boolean | null;
    nearestDistanceMeters: number | null;
}

const DEFAULT_CENTER: [number, number] = [-6.2088, 106.8456]; // Jakarta fallback

function createOfficeIcon(): L.DivIcon {
    return L.divIcon({
        className: 'hris-office-marker',
        html: `<div style="display:flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:9999px;background:#0f172a;color:#ffffff;border:3px solid #ffffff;box-shadow:0 4px 12px rgba(15,23,42,0.35);font-size:14px;font-weight:700;">🏢</div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 16],
        popupAnchor: [0, -16],
    });
}

function createUserIcon(isWithinRadius: boolean | null): L.DivIcon {
    const bg = isWithinRadius === true ? '#10b981' : isWithinRadius === false ? '#f59e0b' : '#0284c7';
    const ring =
        isWithinRadius === true
            ? 'rgba(16,185,129,0.28)'
            : isWithinRadius === false
              ? 'rgba(245,158,11,0.28)'
              : 'rgba(2,132,199,0.28)';

    return L.divIcon({
        className: 'hris-user-marker',
        html: `<div style="position:relative;display:flex;align-items:center;justify-content:center;width:28px;height:28px;">
            <span style="position:absolute;inset:0;border-radius:9999px;background:${ring};"></span>
            <span style="position:relative;width:14px;height:14px;border-radius:9999px;background:${bg};border:2.5px solid #ffffff;box-shadow:0 2px 8px rgba(0,0,0,0.3);"></span>
        </div>`,
        iconSize: [28, 28],
        iconAnchor: [14, 14],
        popupAnchor: [0, -14],
    });
}

function escapeHtml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export default function AttendanceMap({
    offices,
    userLocation,
    isWithinRadius,
    nearestDistanceMeters,
}: AttendanceMapProps) {
    const containerRef = useRef<HTMLDivElement | null>(null);
    const mapRef = useRef<L.Map | null>(null);
    const layerGroupRef = useRef<L.LayerGroup | null>(null);

    // Initialize Leaflet map once
    useEffect(() => {
        if (!containerRef.current || mapRef.current) {
            return;
        }

        const initialCenter: [number, number] = userLocation
            ? [userLocation.latitude, userLocation.longitude]
            : offices[0]
              ? [offices[0].latitude, offices[0].longitude]
              : DEFAULT_CENTER;

        const map = L.map(containerRef.current, {
            center: initialCenter,
            zoom: 16,
            zoomControl: true,
        });

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19,
        }).addTo(map);

        const group = L.layerGroup().addTo(map);
        mapRef.current = map;
        layerGroupRef.current = group;

        // Ensure tiles align cleanly after layout paint
        const timer = window.setTimeout(() => {
            map.invalidateSize();
        }, 150);

        return () => {
            window.clearTimeout(timer);
            map.remove();
            mapRef.current = null;
            layerGroupRef.current = null;
        };
    }, []);

    // Update office markers, geofence circles, and user GPS marker reactively
    useEffect(() => {
        const map = mapRef.current;
        const group = layerGroupRef.current;
        if (!map || !group) {
            return;
        }

        group.clearLayers();

        const boundsPoints: L.LatLngExpression[] = [];
        const officeIcon = createOfficeIcon();
        const circleColor = isWithinRadius === true ? '#10b981' : '#f97316';

        offices.forEach((office) => {
            const pos: [number, number] = [office.latitude, office.longitude];
            boundsPoints.push(pos);

            L.circle(pos, {
                radius: Math.max(office.radius_meters, 10),
                color: circleColor,
                weight: 2,
                fillColor: circleColor,
                fillOpacity: 0.14,
            }).addTo(group);

            const safeName = escapeHtml(office.name);
            const safeBranch = office.branch_name ? ` (${escapeHtml(office.branch_name)})` : '';
            L.marker(pos, { icon: officeIcon })
                .bindPopup(
                    `<div style="font-size:12px;line-height:1.4;">
                        <strong>${safeName}</strong>${safeBranch}<br/>
                        Radius Geofence: <strong>${office.radius_meters} m</strong>
                    </div>`
                )
                .addTo(group);
        });

        if (userLocation) {
            const userPos: [number, number] = [userLocation.latitude, userLocation.longitude];
            boundsPoints.push(userPos);

            if (userLocation.accuracy && userLocation.accuracy > 0 && userLocation.accuracy <= 1000) {
                L.circle(userPos, {
                    radius: userLocation.accuracy,
                    color: '#0284c7',
                    weight: 1,
                    dashArray: '4 4',
                    fillColor: '#0284c7',
                    fillOpacity: 0.08,
                }).addTo(group);
            }

            const distLabel =
                nearestDistanceMeters !== null
                    ? nearestDistanceMeters >= 1000
                        ? `${(nearestDistanceMeters / 1000).toFixed(2)} km dari kantor`
                        : `${nearestDistanceMeters} m dari kantor`
                    : 'Koordinat perangkat';

            L.marker(userPos, { icon: createUserIcon(isWithinRadius) })
                .bindPopup(
                    `<div style="font-size:12px;line-height:1.4;">
                        <strong>Lokasi Anda Saat Ini</strong><br/>
                        ${escapeHtml(distLabel)}<br/>
                        <span style="font-family:monospace;font-size:11px;">${userLocation.latitude.toFixed(6)}, ${userLocation.longitude.toFixed(6)}</span>
                    </div>`
                )
                .addTo(group);
        }

        if (boundsPoints.length === 1) {
            map.setView(boundsPoints[0], 17, { animate: true });
        } else if (boundsPoints.length > 1) {
            const bounds = L.latLngBounds(boundsPoints);
            map.fitBounds(bounds, { padding: [48, 48], maxZoom: 17, animate: true });
        }
    }, [offices, userLocation, isWithinRadius, nearestDistanceMeters]);

    return (
        <div
            ref={containerRef}
            className="h-full w-full min-h-[340px] rounded-xl z-0"
            style={{ zIndex: 0 }}
        />
    );
}
