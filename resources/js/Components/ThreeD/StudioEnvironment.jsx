/* eslint-disable react/no-unknown-property */
import React from 'react';
import { Environment, Lightformer } from '@react-three/drei';
/**
 * StudioEnvironment
 * Self-contained, GPU-baked procedural studio lighting (zero external HDRI/CDN fetches).
 * Prevents 3D viewer crashes when raw.githubusercontent.com is blocked, slow, or offline,
 * while preserving soft PBR reflections on glazed ceramics and stoneware.
 */
export default function StudioEnvironment({ intensity = 0.85 }) {
    return (
        <>
            <hemisphereLight args={['#fffaf4', '#d6cfc7', 0.55]} />
            <Environment resolution={256} frames={1} environmentIntensity={intensity}>
                <group rotation={[-Math.PI / 3, 0, 1]}>
                    <Lightformer form="rect" intensity={2.4} color="#fff7ed" position={[0, 5, -2]} rotation={[Math.PI / 2, 0, 0]} scale={[10, 6, 1]} />
                    <Lightformer form="circle" intensity={1.6} color="#ffffff" position={[-6, 2, 4]} rotation={[0, Math.PI / 3, 0]} scale={5} />
                    <Lightformer form="rect" intensity={1.2} color="#f5ece3" position={[6, 1.5, 2]} rotation={[0, -Math.PI / 2.5, 0]} scale={[6, 4, 1]} />
                    <Lightformer form="ring" intensity={0.9} color="#fde8d7" position={[0, -4, 0]} rotation={[-Math.PI / 2, 0, 0]} scale={8} />
                </group>
            </Environment>
        </>
    );
}