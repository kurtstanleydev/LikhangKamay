import React, { Suspense, useState, useCallback, useMemo } from 'react';
import { Canvas } from '@react-three/fiber';
import { OrbitControls, Stage, Html, useProgress } from '@react-three/drei';
import GLTFModel from '@/Components/ThreeD/GLTFModel';
import StudioEnvironment from '@/Components/ThreeD/StudioEnvironment';
import { resolveMediaUrl } from '@/lib/media';
import { ThreeDModelBoundary, ThreeDModelUnavailable } from '@/Components/ThreeD/ThreeDModelBoundary';
function Loader() {
    const { progress } = useProgress();
    return (
        <Html center><div className="flex flex-col items-center gap-2"><div className="w-8 h-8 border-3 border-clay-100 border-t-clay-600 rounded-full animate-spin"></div> <span className="text-[10px] font-black uppercase tracking-widest text-stone-500">{progress.toFixed(0)}%</span></div></Html>
    );
}
const DemoPottery = (props) => {
    return (<mesh {...props}><torusKnotGeometry args={[1, 0.3, 100, 16]} /> <meshStandardMaterial color="#c07251" roughness={0.3} metalness={0.1} /></mesh>);
};
export default function ThreeDCanvasViewer({ modelUrl, scale = 1.0, showDemoFallback = true, fallback, resetKey, suspenseFallback = <Loader /> }) {
    const [canvasKey, setCanvasKey] = useState(0);
    const [retryNonce, setRetryNonce] = useState(0);
    const normalizedModelUrl = useMemo(() => resolveMediaUrl(modelUrl), [modelUrl]);
    const effectiveModelUrl = useMemo(() => {
        if (!normalizedModelUrl) return null;
        if (retryNonce === 0 || normalizedModelUrl.startsWith('blob:') || normalizedModelUrl.startsWith('data:')) { return normalizedModelUrl; }
        const sep = normalizedModelUrl.includes('?') ? '&' : '?';
        return `${normalizedModelUrl}${sep}_r=${retryNonce}`;
    }, [normalizedModelUrl, retryNonce]);
    const handleRetry3D = useCallback((boundaryRetry) => {
        GLTFModel.clear(effectiveModelUrl);
        GLTFModel.clear(normalizedModelUrl);
        setRetryNonce((prev) => prev + 1);
        setCanvasKey((prev) => prev + 1);
        boundaryRetry?.();
    }, [effectiveModelUrl, normalizedModelUrl]);
    const handleCanvasCreated = useCallback(({ gl }) => {
        const handleContextLost = (event) => {
            event.preventDefault();
            console.warn('WebGL context lost, recovering canvas instance.');
            setCanvasKey((prev) => prev + 1);
        };
        gl.domElement.addEventListener('webglcontextlost', handleContextLost, false);
    }, []);
    const renderFallback = ({ onRetry, resetKey: rk }) => {
        const wrappedRetry = () => handleRetry3D(onRetry);
        if (typeof fallback === 'function') {
            return fallback({ onRetry: wrappedRetry, resetKey: rk });
        }
        if (fallback) { return fallback; }
        return (<ThreeDModelUnavailable title="Saved 3D asset unavailable" description="This model is missing files or could not be loaded from storage." onRetry={wrappedRetry} className="h-full" />);
    };
    return (
        <ThreeDModelBoundary resetKey={resetKey || effectiveModelUrl || modelUrl || 'empty'} fallback={renderFallback}>
            <Canvas key={canvasKey} onCreated={handleCanvasCreated} shadows dpr={[1, 1.5]} camera={{ position: [0, 0, 4], fov: 50 }} gl={{ antialias: true, powerPreference: 'high-performance' }}>
                <StudioEnvironment />
                <Suspense fallback={suspenseFallback}>
                    <Stage preset="rembrandt" intensity={0.65} environment={null} adjustCamera={1.1}>
                        {effectiveModelUrl ? (
                            <GLTFModel url={effectiveModelUrl} scale={scale} />
                        ) : showDemoFallback ? (
                            <DemoPottery scale={0.65} />
                        ) : null}
                    </Stage>
                    <OrbitControls autoRotate autoRotateSpeed={2} enableZoom={true} minDistance={1.4} maxDistance={8.5} zoomSpeed={0.85} enableDamping={true} dampingFactor={0.08} />
                </Suspense>
            </Canvas>
        </ThreeDModelBoundary>
    );
}