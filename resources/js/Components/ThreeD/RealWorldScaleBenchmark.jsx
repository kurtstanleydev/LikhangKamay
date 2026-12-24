/* eslint-disable react/no-unknown-property */
import React from 'react';
export const BENCHMARKS = [
    { id: 'human', label: 'Adult', name: 'Adult Human', heightCm: 170, desc: 'Average Adult (170 cm / 5′ 7″)' },
    { id: 'desk', label: 'Desk', name: 'Work Desk', heightCm: 75, desc: 'Standard Tabletop (75 cm / 2′ 5″)' },
    { id: 'phone', label: 'iPhone', name: 'iPhone 15', heightCm: 14.7, desc: 'iPhone 15 (14.7 cm / 5.8″)' },
    { id: 'mug', label: 'Mug', name: 'Coffee Mug', heightCm: 9.5, desc: 'Standard 300ml Coffee Mug' },
];
/**
 * Auto-selects the most spatially relevant benchmark based on craft height.
 */
export function getRecommendedBenchmarkId(craftHeightCm) {
    const h = Number(craftHeightCm) || 22;
    if (h < 12) return 'mug';         // Tiny items (<12 cm) -> Mug (9.5 cm)
    if (h < 45) return 'phone';       // Small tabletop (12–45 cm) -> iPhone 15 (14.7 cm)
    if (h < 100) return 'desk';       // Medium furniture/accent (45–100 cm) -> Desk (75 cm)
    return 'human';                   // Floor statement (100+ cm) -> Adult Human (170 cm)
}
function HumanFigureMesh({ scaleHeight, positionX }) {
    const height = scaleHeight;
    const width = height * (42 / 170);
    const headRadius = height * 0.056;
    const skinColor = '#64748b';
    const jointColor = '#475569';
    const clothingColor = '#334155';
    return (
        <group position={[positionX, -1.0, 0]}>
            <mesh position={[0, 0.001, 0]} rotation={[-Math.PI / 2, 0, 0]}><circleGeometry args={[width * 0.95, 32]} /> <meshBasicMaterial color="#000000" opacity={0.28} transparent depthWrite={false} /></mesh>
            <mesh position={[0, height - headRadius * 1.05, 0]} scale={[1, 1.18, 0.95]} castShadow receiveShadow><sphereGeometry args={[headRadius, 24, 24]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
            <mesh position={[0, height * 0.845, 0]} castShadow receiveShadow><cylinderGeometry args={[width * 0.09, width * 0.11, height * 0.045, 16]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
            <mesh position={[0, height * 0.745, 0]} scale={[1, 1, 0.65]} castShadow receiveShadow><cylinderGeometry args={[width * 0.44, width * 0.35, height * 0.15, 16]} /> <meshStandardMaterial color={clothingColor} roughness={0.5} metalness={0.05} /></mesh>
            <mesh position={[0, height * 0.625, 0]} scale={[1, 1, 0.65]} castShadow receiveShadow><cylinderGeometry args={[width * 0.34, width * 0.36, height * 0.10, 16]} /> <meshStandardMaterial color={clothingColor} roughness={0.5} metalness={0.05} /></mesh>
            <mesh position={[0, height * 0.53, 0]} scale={[1, 1, 0.68]} castShadow receiveShadow><cylinderGeometry args={[width * 0.36, width * 0.32, height * 0.09, 16]} /> <meshStandardMaterial color={clothingColor} roughness={0.5} metalness={0.05} /></mesh>
            <group position={[-width * 0.42, height * 0.77, 0]}>
                <mesh castShadow receiveShadow><sphereGeometry args={[width * 0.08, 16, 16]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
                <mesh position={[-width * 0.02, -height * 0.08, 0]} rotation={[0, 0, 0.06]} castShadow receiveShadow><cylinderGeometry args={[width * 0.065, width * 0.055, height * 0.16, 12]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
                <mesh position={[-width * 0.03, -height * 0.165, 0]} castShadow receiveShadow><sphereGeometry args={[width * 0.055, 16, 16]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
                <mesh position={[-width * 0.025, -height * 0.245, 0.01]} rotation={[0.04, 0, 0.04]} castShadow receiveShadow><cylinderGeometry args={[width * 0.052, width * 0.042, height * 0.15, 12]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
                <mesh position={[-width * 0.02, -height * 0.33, 0.015]} scale={[0.6, 1.2, 0.8]} castShadow receiveShadow><sphereGeometry args={[width * 0.042, 12, 12]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
            </group>
            <group position={[width * 0.42, height * 0.77, 0]}>
                <mesh castShadow receiveShadow><sphereGeometry args={[width * 0.08, 16, 16]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
                <mesh position={[width * 0.02, -height * 0.08, 0]} rotation={[0, 0, -0.06]} castShadow receiveShadow><cylinderGeometry args={[width * 0.065, width * 0.055, height * 0.16, 12]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
                <mesh position={[width * 0.03, -height * 0.165, 0]} castShadow receiveShadow><sphereGeometry args={[width * 0.055, 16, 16]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
                <mesh position={[width * 0.025, -height * 0.245, 0.01]} rotation={[0.04, 0, -0.04]} castShadow receiveShadow><cylinderGeometry args={[width * 0.052, width * 0.042, height * 0.15, 12]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
                <mesh position={[width * 0.02, -height * 0.33, 0.015]} scale={[0.6, 1.2, 0.8]} castShadow receiveShadow><sphereGeometry args={[width * 0.042, 12, 12]} /> <meshStandardMaterial color={skinColor} roughness={0.4} metalness={0.1} /></mesh>
            </group>
            <group position={[-width * 0.18, 0, 0]}>
                <mesh position={[0, height * 0.385, 0]} castShadow receiveShadow><cylinderGeometry args={[width * 0.11, width * 0.085, height * 0.21, 14]} /> <meshStandardMaterial color={clothingColor} roughness={0.5} metalness={0.05} /></mesh>
                <mesh position={[0, height * 0.27, 0]} castShadow receiveShadow><sphereGeometry args={[width * 0.082, 16, 16]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
                <mesh position={[0, height * 0.155, 0]} castShadow receiveShadow><cylinderGeometry args={[width * 0.08, width * 0.06, height * 0.21, 14]} /> <meshStandardMaterial color={clothingColor} roughness={0.5} metalness={0.05} /></mesh>
                <mesh position={[0, height * 0.022, height * 0.025]} castShadow receiveShadow><boxGeometry args={[width * 0.12, height * 0.04, height * 0.09]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
            </group>
            <group position={[width * 0.18, 0, 0]}>
                <mesh position={[0, height * 0.385, 0]} castShadow receiveShadow><cylinderGeometry args={[width * 0.11, width * 0.085, height * 0.21, 14]} /> <meshStandardMaterial color={clothingColor} roughness={0.5} metalness={0.05} /></mesh>
                <mesh position={[0, height * 0.27, 0]} castShadow receiveShadow><sphereGeometry args={[width * 0.082, 16, 16]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
                <mesh position={[0, height * 0.155, 0]} castShadow receiveShadow><cylinderGeometry args={[width * 0.08, width * 0.06, height * 0.21, 14]} /> <meshStandardMaterial color={clothingColor} roughness={0.5} metalness={0.05} /></mesh>
                <mesh position={[0, height * 0.022, height * 0.025]} castShadow receiveShadow><boxGeometry args={[width * 0.12, height * 0.04, height * 0.09]} /> <meshStandardMaterial color={jointColor} roughness={0.35} metalness={0.15} /></mesh>
            </group>
        </group>
    );
}
function DeskMesh({ scaleHeight, positionX }) {
    const height = scaleHeight;
    const width = height * (115 / 75);
    const depth = height * (55 / 75);
    const legRadius = Math.max(height * 0.025, 0.018);
    return (
        <group position={[positionX, -1.0, 0]}>
            <mesh position={[0, 0.001, 0]} rotation={[-Math.PI / 2, 0, 0]}><planeGeometry args={[width * 1.08, depth * 1.08]} /> <meshBasicMaterial color="#000000" opacity={0.22} transparent depthWrite={false} /></mesh>
            <mesh position={[0, height - (height * 0.025), 0]} castShadow receiveShadow><boxGeometry args={[width, height * 0.05, depth]} /> <meshStandardMaterial color="#78716c" roughness={0.5} /></mesh>
            <mesh position={[-width * 0.45, height * 0.48, -depth * 0.42]} castShadow receiveShadow><cylinderGeometry args={[legRadius, legRadius, height * 0.95, 8]} /> <meshStandardMaterial color="#292524" roughness={0.8} /></mesh>
            <mesh position={[width * 0.45, height * 0.48, -depth * 0.42]} castShadow receiveShadow><cylinderGeometry args={[legRadius, legRadius, height * 0.95, 8]} /> <meshStandardMaterial color="#292524" roughness={0.8} /></mesh>
            <mesh position={[-width * 0.45, height * 0.48, depth * 0.42]} castShadow receiveShadow><cylinderGeometry args={[legRadius, legRadius, height * 0.95, 8]} /> <meshStandardMaterial color="#292524" roughness={0.8} /></mesh>
            <mesh position={[width * 0.45, height * 0.48, depth * 0.42]} castShadow receiveShadow><cylinderGeometry args={[legRadius, legRadius, height * 0.95, 8]} /> <meshStandardMaterial color="#292524" roughness={0.8} /></mesh>
        </group>
    );
}
function SmartphoneMesh({ scaleHeight, positionX }) {
    const height = scaleHeight;
    const width = height * (7.15 / 14.7);
    const depth = Math.max(height * (0.8 / 14.7), 0.035);
    return (
        <group position={[positionX, -1.0 + height / 2, 0]}>
            <mesh position={[0, -height / 2 + 0.001, 0]} rotation={[-Math.PI / 2, 0, 0]}><planeGeometry args={[width * 1.35, depth * 2.8]} /> <meshBasicMaterial color="#000000" opacity={0.25} transparent depthWrite={false} /></mesh>
            <mesh castShadow receiveShadow><boxGeometry args={[width, height, depth]} /> <meshStandardMaterial color="#334155" roughness={0.35} metalness={0.7} /></mesh>
            <mesh position={[0, 0, depth / 2 + 0.002]}><planeGeometry args={[width * 0.92, height * 0.94]} /> <meshStandardMaterial color="#090d16" roughness={0.15} metalness={0.85} /></mesh>
        </group>
    );
}
function CoffeeMugMesh({ scaleHeight, positionX }) {
    const height = scaleHeight;
    const radius = Math.max(height * (8.2 / 9.5) / 2, 0.12);
    const handleRadius = height * 0.23;
    const handleTube = height * 0.055;
    return (
        <group position={[positionX, -1.0 + height / 2, 0]}>
            <mesh position={[0, -height / 2 + 0.001, 0]} rotation={[-Math.PI / 2, 0, 0]}><circleGeometry args={[radius * 1.35, 32]} /> <meshBasicMaterial color="#000000" opacity={0.25} transparent depthWrite={false} /></mesh>
            <mesh castShadow receiveShadow><cylinderGeometry args={[radius, radius * 0.92, height, 32]} /> <meshStandardMaterial color="#f5f5f4" roughness={0.35} metalness={0.05} /></mesh>
            <mesh position={[0, height / 2 - (height * 0.03), 0]} rotation={[-Math.PI / 2, 0, 0]}><circleGeometry args={[radius * 0.82, 32]} /> <meshStandardMaterial color="#2d1e17" roughness={0.2} metalness={0.1} /></mesh>
            <mesh position={[0, height / 2 + 0.001, 0]} rotation={[-Math.PI / 2, 0, 0]}><ringGeometry args={[radius * 0.82, radius, 32]} /> <meshStandardMaterial color="#f5f5f4" roughness={0.35} metalness={0.05} /></mesh>
            <mesh position={[radius * 0.82, 0, 0]} rotation={[0, 0, -Math.PI / 2]} castShadow receiveShadow><torusGeometry args={[handleRadius, handleTube, 16, 32, Math.PI]} /> <meshStandardMaterial color="#f5f5f4" roughness={0.35} metalness={0.05} /></mesh>
        </group>
    );
}
/**
 * Calculates dynamic spatial framing, mesh scaling, and comfortable camera targets
 * for side-by-side benchmark comparison without crowding or extreme fisheye zoom.
 */
export function getBenchmarkFraming(benchmarkId, craftHeightCm) {
    const resolvedCraftHeight = Math.max(Number(craftHeightCm) || 22, 1);
    const selected = BENCHMARKS.find((b) => b.id === benchmarkId) || BENCHMARKS[0];
    const craftHeightUnits = 2.0;
    const scaleHeight = craftHeightUnits * (selected.heightCm / resolvedCraftHeight);
    let benchmarkWidth = scaleHeight * 0.45;
    if (selected.id === 'human') benchmarkWidth = scaleHeight * (42 / 170);
    else if (selected.id === 'desk') benchmarkWidth = scaleHeight * (115 / 75);
    else if (selected.id === 'mug') benchmarkWidth = Math.max(scaleHeight * (8.2 / 9.5), 0.35);
    else if (selected.id === 'phone') benchmarkWidth = Math.max(scaleHeight * (7.15 / 14.7), 0.45);
    const craftHalfWidth = 0.6;
    const gap = Math.max(0.35, scaleHeight * 0.06);
    const positionX = Math.max(1.15, craftHalfWidth + gap + (benchmarkWidth / 2));
    const groundY = -1.0;
    const maxTopY = Math.max(1.0, groundY + scaleHeight);
    const totalHeight = maxTopY - groundY;
    const centerY = (groundY + maxTopY) / 2;
    const minLeftX = -0.7;
    const maxRightX = positionX + (benchmarkWidth / 2);
    const totalWidth = maxRightX - minLeftX;
    const centerX = (minLeftX + maxRightX) / 2;
    const distForHeight = totalHeight / (2 * 0.38386 * 0.48); // ~2.7 * totalHeight
    const distForWidth = totalWidth / (2 * 0.38386 * 0.95 * 0.72); // ~1.9 * totalWidth
    const optimalDistance = Math.max(5.8, Math.max(distForHeight, distForWidth));
    const targetY = centerY - (totalHeight * 0.08) - 0.15;
    const targetX = centerX;
    return { scaleHeight, benchmarkWidth, positionX, targetX, targetY, optimalDistance, cameraX: targetX + (optimalDistance * 0.04), cameraY: targetY + (optimalDistance * 0.07), cameraZ: optimalDistance, optimalZoom: 1.0 };
}
export default function RealWorldScaleBenchmark({ benchmarkId = 'human', craftHeightCm = 22 }) {
    const { scaleHeight, positionX } = getBenchmarkFraming(benchmarkId, craftHeightCm);
    if (benchmarkId === 'human') {
        return <HumanFigureMesh scaleHeight={scaleHeight} positionX={positionX} />;
    }
    if (benchmarkId === 'desk') {
        return <DeskMesh scaleHeight={scaleHeight} positionX={positionX} />;
    }
    if (benchmarkId === 'mug') {
        return <CoffeeMugMesh scaleHeight={scaleHeight} positionX={positionX} />;
    }
    return <SmartphoneMesh scaleHeight={scaleHeight} positionX={positionX} />;
}