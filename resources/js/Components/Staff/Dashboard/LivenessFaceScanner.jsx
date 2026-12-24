import React, { useEffect, useRef, useState, useCallback } from 'react';
import * as faceapi from '@vladmandic/face-api';
import { RefreshCw, AlertCircle, Check, Mail } from 'lucide-react';
import { generateChallengeSequence } from './livenessChallengeConfig';
import LivenessChallengePrompt from './LivenessChallengePrompt';
import { loadCachedFaceModels } from '@/lib/faceModelCache';
export default function LivenessFaceScanner({ onVerified, onError, onRequestOtpFallback, computeDescriptor = false, fallbackLabel = null, onFallbackAction = null, completedSubtitle = 'Live selfie recorded & verified' }) {
    const videoRef = useRef(null);
    const streamRef = useRef(null);
    const isCompletedRef = useRef(false);
    const isModelLoadedRef = useRef(false);
    const isProcessingRef = useRef(false);
    const animFrameRef = useRef(null);
    const transitionTimerRef = useRef(null);
    const challengesRef = useRef(generateChallengeSequence());
    const currentStepIndexRef = useRef(0);
    const isCalibratingStepRef = useRef(false);
    const baselineYawRef = useRef(null);
    const baselinePitchRef = useRef(null);
    const baselineMARRef = useRef(null);
    const consecutivePassFramesRef = useRef(0);
    const onVerifiedRef = useRef(onVerified);
    onVerifiedRef.current = onVerified;
    const onErrorRef = useRef(onError);
    onErrorRef.current = onError;
    const [cameraReady, setCameraReady] = useState(false);
    const [modelLoading, setModelLoading] = useState(true);
    const [cameraError, setCameraError] = useState(null);
    const [showSlowNotice, setShowSlowNotice] = useState(false);
    const [faceDetected, setFaceDetected] = useState(false);
    const [isInsideOval, setIsInsideOval] = useState(false);
    const [currentStep, setCurrentStep] = useState(0); // 0 = Step 1, 1 = Step 2, 2 = Completed
    const [activeChallenges, setActiveChallenges] = useState(challengesRef.current);
    const [scanPhase, setScanPhase] = useState('align'); // 'align' | 'calibrating' | 'challenge' | 'completed'
    const [capturedPhoto, setCapturedPhoto] = useState(null);
    const [step1Passed, setStep1Passed] = useState(false);
    const [radarTelemetry, setRadarTelemetry] = useState({ status: 'searching', label: 'Position face in circle' });
    const lastRadarStatusRef = useRef('searching');
    const stopCamera = useCallback(() => {
        if (animFrameRef.current) {
            cancelAnimationFrame(animFrameRef.current);
            animFrameRef.current = null;
        }
        if (transitionTimerRef.current) {
            clearTimeout(transitionTimerRef.current);
            transitionTimerRef.current = null;
        }
        if (streamRef.current) {
            streamRef.current.getTracks().forEach(track => track.stop());
            streamRef.current = null;
        }
    }, []);
    const executeCapture = useCallback(async () => {
        if (isCompletedRef.current) return;
        isCompletedRef.current = true;
        const video = videoRef.current;
        if (!video || video.readyState < 2) return;
        try {
            const width = video.videoWidth || 640;
            const height = video.videoHeight || 480;
            const cleanCanvas = document.createElement('canvas');
            cleanCanvas.width = width;
            cleanCanvas.height = height;
            const cleanCtx = cleanCanvas.getContext('2d');
            cleanCtx.translate(width, 0);
            cleanCtx.scale(-1, 1);
            cleanCtx.drawImage(video, 0, 0, width, height);
            cleanCtx.setTransform(1, 0, 0, 1, 0, 0);
            const captureCanvas = document.createElement('canvas');
            captureCanvas.width = width;
            captureCanvas.height = height;
            const ctx = captureCanvas.getContext('2d');
            ctx.drawImage(cleanCanvas, 0, 0);
            ctx.fillStyle = 'rgba(0, 0, 0, 0.45)';
            ctx.fillRect(10, height - 35, 260, 25);
            ctx.font = '12px sans-serif';
            ctx.fillStyle = '#FFFFFF';
            const now = new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            ctx.fillText(`LikhangKamay • Face Check Verified • ${now}`, 20, height - 18);
            const photoData = captureCanvas.toDataURL('image/jpeg', 0.88);
            setCapturedPhoto(photoData);
            setCurrentStep(2);
            setScanPhase('completed');
            stopCamera();
            let descriptor = null;
            if (computeDescriptor) {
                try {
                    const detection = await faceapi
                        .detectSingleFace(cleanCanvas, new faceapi.TinyFaceDetectorOptions({ inputSize: 160, scoreThreshold: 0.4 }))
                        .withFaceLandmarks(true)
                        .withFaceDescriptor();
                    if (detection?.descriptor) { descriptor = Array.from(detection.descriptor); }
                } catch (descErr) { console.warn('Face descriptor extraction skipped:', descErr); }
            }
            if (onVerifiedRef.current) {
                onVerifiedRef.current({ photoData, livenessVerified: true, descriptor });
            }
        } catch (err) { console.error('Snapshot capture error:', err); }
    }, [stopCamera, computeDescriptor]);
    useEffect(() => {
        if (cameraReady && !modelLoading) {
            setShowSlowNotice(false);
            return;
        }
        const timer = setTimeout(() => {
            if (modelLoading || !cameraReady) { setShowSlowNotice(true); }
        }, 5000);
        return () => clearTimeout(timer);
    }, [cameraReady, modelLoading]);
    useEffect(() => {
        let isMounted = true;
        const loadModels = async () => {
            try {
                setModelLoading(true);
                await loadCachedFaceModels('/models/face', { loadRecognitionNet: computeDescriptor });
                if (isMounted) {
                    isModelLoadedRef.current = true;
                    setModelLoading(false);
                }
            } catch (err) {
                console.error('Face detector model loading error:', err);
                if (isMounted) { setModelLoading(false); }
            }
        };
        loadModels();
        return () => { isMounted = false; };
    }, [computeDescriptor]);
    const startCamera = useCallback(async () => {
        stopCamera();
        isCompletedRef.current = false;
        challengesRef.current = generateChallengeSequence();
        setActiveChallenges(challengesRef.current);
        currentStepIndexRef.current = 0;
        setCurrentStep(0);
        setStep1Passed(false);
        setScanPhase('align');
        isCalibratingStepRef.current = false;
        baselineYawRef.current = null;
        baselinePitchRef.current = null;
        baselineMARRef.current = null;
        consecutivePassFramesRef.current = 0;
        setCameraError(null);
        setCameraReady(false);
        setCapturedPhoto(null);
        setFaceDetected(false);
        setIsInsideOval(false);
        try {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { throw new Error('Camera access is not supported by your current browser.'); }
            const stream = await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user', }, audio: false });
            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                videoRef.current.onloadedmetadata = () => {
                    videoRef.current.play().catch(() => {});
                    setCameraReady(true);
                };
            }
        } catch (err) {
            const msg = err.name === 'NotAllowedError' ? 'Camera access is blocked. Please click the lock icon in your browser address bar to allow camera access.' : (err.message || 'Unable to access camera. Please check your camera connection.');
            setCameraError(msg);
            if (onErrorRef.current) onErrorRef.current(msg);
        }
    }, [stopCamera]);
    useEffect(() => {
        startCamera();
        return () => { stopCamera(); };
    }, []); // eslint-disable-line react-hooks/exhaustive-deps
    useEffect(() => {
        if (!cameraReady || isCompletedRef.current) return;
        let lastDetectTime = 0;
        const processDetection = async (timestamp) => {
            if (isCompletedRef.current) return;
            const video = videoRef.current;
            if (!video || video.readyState !== 4 || isProcessingRef.current) {
                animFrameRef.current = requestAnimationFrame(processDetection);
                return;
            }
            if (timestamp - lastDetectTime >= 100) {
                lastDetectTime = timestamp;
                isProcessingRef.current = true;
                try {
                    if (isModelLoadedRef.current) {
                        const detectorOptions = new faceapi.TinyFaceDetectorOptions({ inputSize: 160, scoreThreshold: 0.45 });
                        const detection = await faceapi
                            .detectSingleFace(video, detectorOptions)
                            .withFaceLandmarks(true);
                        if (detection) {
                            setFaceDetected(true);
                            const { box } = detection.detection;
                            const videoW = video.videoWidth || 640;
                            const videoH = video.videoHeight || 480;
                            const faceCenterX = box.x + box.width / 2;
                            const faceCenterY = box.y + box.height / 2;
                            const ovalCenterX = videoW / 2;
                            const ovalCenterY = videoH / 2;
                            const ovalRadiusX = videoW * 0.32;
                            const ovalRadiusY = videoH * 0.42;
                            const normalizedX = (faceCenterX - ovalCenterX) / ovalRadiusX;
                            const normalizedY = (faceCenterY - ovalCenterY) / ovalRadiusY;
                            const insideOval = (normalizedX * normalizedX + normalizedY * normalizedY) <= 1.35 && (box.width / videoW >= 0.20);
                            setIsInsideOval(insideOval);
                            const faceRatio = box.width / videoW;
                            let newStatus = 'aligned';
                            let newLabel = 'Face aligned • Hold still';
                            if (!insideOval) {
                                if (faceRatio < 0.20) {
                                    newStatus = 'too_far';
                                    newLabel = 'Step closer to camera';
                                } else if (faceRatio > 0.58) {
                                    newStatus = 'too_close';
                                    newLabel = 'Step back slightly';
                                } else { newStatus = 'off_center'; newLabel = 'Center face in the circle'; }
                            }
                            if (lastRadarStatusRef.current !== newStatus) {
                                lastRadarStatusRef.current = newStatus;
                                setRadarTelemetry({ status: newStatus, label: newLabel });
                            }
                            if (insideOval) {
                                const landmarks = detection.landmarks;
                                const leftEye = landmarks.getLeftEye();
                                const rightEye = landmarks.getRightEye();
                                const nose = landmarks.getNose();
                                const mouth = landmarks.getMouth();
                                const jaw = landmarks.getJawOutline();
                                const noseTip = nose[3] || nose[0];
                                const distLeft = Math.abs(noseTip.x - leftEye[0].x);
                                const distRight = Math.abs(rightEye[3].x - noseTip.x);
                                const currentYaw = distLeft / (distRight || 1);
                                const mouthHeight = Math.hypot(mouth[18].x - mouth[14].x, mouth[18].y - mouth[14].y);
                                const mouthWidth = Math.hypot(mouth[6].x - mouth[0].x, mouth[6].y - mouth[0].y);
                                const currentMAR = mouthHeight / (mouthWidth || 1);
                                const eyeCenterY = (leftEye[0].y + rightEye[3].y) / 2;
                                const chinY = jaw[8]?.y || (box.y + box.height);
                                const distNoseToChin = Math.abs(chinY - noseTip.y);
                                const distNoseToEyes = Math.abs(noseTip.y - eyeCenterY);
                                const currentPitch = distNoseToChin / (distNoseToEyes || 1);
                                if (scanPhase === 'align') {
                                    consecutivePassFramesRef.current++;
                                    if (consecutivePassFramesRef.current >= 4) {
                                        consecutivePassFramesRef.current = 0;
                                        setScanPhase('calibrating');
                                        isCalibratingStepRef.current = true;
                                        transitionTimerRef.current = setTimeout(() => {
                                            baselineYawRef.current = currentYaw;
                                            baselinePitchRef.current = currentPitch;
                                            baselineMARRef.current = currentMAR;
                                            isCalibratingStepRef.current = false;
                                            setScanPhase('challenge');
                                        }, 1000);
                                    }
                                } 
                                else if (scanPhase === 'challenge' && !isCalibratingStepRef.current) {
                                    const currentChallenge = challengesRef.current[currentStepIndexRef.current];
                                    let passedCurrent = false;
                                    if (currentChallenge.id === 'turn_left') {
                                        const baseline = baselineYawRef.current || 1.0;
                                        if (currentYaw >= baseline * 1.38 || currentYaw > 1.60) { passedCurrent = true; }
                                    } else if (currentChallenge.id === 'turn_right') {
                                        const baseline = baselineYawRef.current || 1.0;
                                        if (currentYaw <= baseline * 0.68 || currentYaw < 0.65) { passedCurrent = true; }
                                    } else if (currentChallenge.id === 'smile') {
                                        const baseline = baselineMARRef.current || 0.15;
                                        if (currentMAR >= baseline * 1.40 && currentMAR > 0.24) { passedCurrent = true; }
                                    } else if (currentChallenge.id === 'nod') {
                                        const baseline = baselinePitchRef.current || 1.4;
                                        if (currentPitch >= baseline * 1.30 && currentPitch > 1.70) { passedCurrent = true; }
                                    }
                                    if (passedCurrent) {
                                        consecutivePassFramesRef.current++;
                                        if (consecutivePassFramesRef.current >= 2) {
                                            consecutivePassFramesRef.current = 0;
                                            if (currentStepIndexRef.current === 0) {
                                                setStep1Passed(true);
                                                setCurrentStep(1);
                                                currentStepIndexRef.current = 1;
                                                setScanPhase('calibrating');
                                                isCalibratingStepRef.current = true;
                                                transitionTimerRef.current = setTimeout(() => {
                                                    baselineYawRef.current = currentYaw;
                                                    baselinePitchRef.current = currentPitch;
                                                    baselineMARRef.current = currentMAR;
                                                    isCalibratingStepRef.current = false;
                                                    setScanPhase('challenge');
                                                }, 1000);
                                            } else { executeCapture(); return; }
                                        }
                                    }
                                }
                            }
                        } else {
                            setFaceDetected(false);
                            setIsInsideOval(false);
                            if (lastRadarStatusRef.current !== 'searching') {
                                lastRadarStatusRef.current = 'searching';
                                setRadarTelemetry({ status: 'searching', label: 'Position face in circle' });
                            }
                        }
                    }
                } catch (detectErr) {
                    console.warn('Face detection pass error:', detectErr);
                } finally { isProcessingRef.current = false; }
            }
            if (!isCompletedRef.current) { animFrameRef.current = requestAnimationFrame(processDetection); }
        };
        animFrameRef.current = requestAnimationFrame(processDetection);
        return () => {
            if (animFrameRef.current) {
                cancelAnimationFrame(animFrameRef.current);
                animFrameRef.current = null;
            }
        };
    }, [cameraReady, scanPhase, executeCapture]);
    const handleRestart = () => { startCamera(); };
    const currentChallenge = activeChallenges[currentStep] || activeChallenges[0];
    return (
        <div className="flex flex-col items-center w-full">
            <div className="relative w-full max-w-[310px] aspect-[4/3] rounded-2xl overflow-hidden bg-stone-950 border border-stone-200 shadow-sm flex items-center justify-center">
                <video ref={videoRef} playsInline muted autoPlay className={`w-full h-full object-cover scale-x-[-1] ${ scanPhase === 'completed' ? 'hidden' : 'block' }`} />
                {scanPhase === 'completed' && capturedPhoto && (<img src={capturedPhoto} alt="Captured Attendance Selfie" className="w-full h-full object-cover" onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/placeholder.svg'; }} />)}
                <div className="absolute inset-0 pointer-events-none flex items-center justify-center p-3">
                    <div
                        className={`w-40 h-52 rounded-[50%] border-2 transition-all duration-300 flex items-center justify-center relative ${
                            scanPhase === 'completed'
                                ? 'border-emerald-500 bg-emerald-500/10 shadow-[0_0_20px_rgba(16,185,129,0.3)]'
                                : isInsideOval
                                ? 'border-emerald-400 bg-emerald-400/5 ring-4 ring-emerald-400/20'
                                : faceDetected
                                ? 'border-amber-400 bg-amber-400/5'
                                : 'border-white/50'
                        }`}
                    >
                        {scanPhase !== 'completed' && (<div className={`absolute -inset-3.5 rounded-[50%] border border-dashed transition-colors duration-300 pointer-events-none animate-[spin_12s_linear_infinite] ${ isInsideOval ? 'border-emerald-400/60' : faceDetected ? 'border-amber-400/50' : 'border-white/25' }`} />)}
                        <div className={`absolute -top-1 w-4 h-0.5 rounded-full transition-colors ${isInsideOval ? 'bg-emerald-400' : 'bg-white/70'}`} />
                        <div className={`absolute -bottom-1 w-4 h-0.5 rounded-full transition-colors ${isInsideOval ? 'bg-emerald-400' : 'bg-white/70'}`} />
                        <div className={`absolute -left-1 h-4 w-0.5 rounded-full transition-colors ${isInsideOval ? 'bg-emerald-400' : 'bg-white/70'}`} />
                        <div className={`absolute -right-1 h-4 w-0.5 rounded-full transition-colors ${isInsideOval ? 'bg-emerald-400' : 'bg-white/70'}`} />
                        {scanPhase === 'completed' && (<div className="w-12 h-12 rounded-full bg-emerald-500 text-white flex items-center justify-center shadow-lg animate-scale-in"><Check size={28} strokeWidth={3} /></div>)}
                    </div>
                </div>
                {scanPhase !== 'completed' && (
                    <div className="absolute bottom-2 inset-x-2 flex justify-center pointer-events-none z-10">
                        <span className={`inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] font-bold backdrop-blur-md shadow-xs border transition-all ${
                            radarTelemetry.status === 'aligned'
                                ? 'bg-emerald-950/85 text-emerald-300 border-emerald-500/50 ring-2 ring-emerald-500/20'
                                : radarTelemetry.status === 'searching'
                                ? 'bg-stone-900/85 text-stone-300 border-stone-700'
                                : 'bg-amber-950/85 text-amber-300 border-amber-500/50'
                        }`}>
                            <span className={`w-1.5 h-1.5 rounded-full ${
                                radarTelemetry.status === 'aligned'
                                    ? 'bg-emerald-400 animate-ping'
                                    : radarTelemetry.status === 'searching'
                                    ? 'bg-stone-400'
                                    : 'bg-amber-400'
                            }`} />
                            <span>{radarTelemetry.label}</span>
                        </span>
                    </div>
                )}
                <div className="absolute top-0 inset-x-0 h-1.5 bg-black/40 flex"><div className={`h-full transition-all duration-300 ${ step1Passed ? 'bg-emerald-500 w-1/2' : isInsideOval ? 'bg-amber-400 w-1/4' : 'bg-transparent w-0' }`} /> <div className={`h-full transition-all duration-300 ${ currentStep >= 2 ? 'bg-emerald-500 w-1/2' : 'bg-transparent w-0' }`} /></div>
                {cameraError && (
                    <div className="absolute inset-0 bg-stone-950/95 flex flex-col items-center justify-center p-4 text-center">
                        <AlertCircle size={26} className="text-rose-400 mb-2" />
                        <p className="text-xs text-white leading-relaxed font-medium">{cameraError}</p>
                        <div className="mt-3 flex flex-wrap items-center justify-center gap-2">
                            <button type="button" onClick={handleRestart} className="inline-flex items-center gap-1.5 px-3.5 py-2 min-h-[44px] rounded-xl bg-white text-stone-900 text-xs font-bold shadow-xs hover:bg-stone-100 cursor-pointer"><RefreshCw size={13} /> Try Again</button>
                            {fallbackLabel && onFallbackAction && (<button type="button" onClick={onFallbackAction} className="inline-flex items-center gap-1.5 px-3.5 py-2 min-h-[44px] rounded-xl bg-amber-600 text-white text-xs font-bold shadow-xs hover:bg-amber-700 cursor-pointer">{fallbackLabel}</button>)}
                        </div>
                    </div>
                )}
            </div>
            <LivenessChallengePrompt scanPhase={scanPhase} isInsideOval={isInsideOval} faceDetected={faceDetected} currentStep={currentStep} step1Passed={step1Passed} currentChallenge={currentChallenge} onRestart={handleRestart} completedSubtitle={completedSubtitle} />
            {showSlowNotice && (onRequestOtpFallback || (fallbackLabel && onFallbackAction)) && scanPhase !== 'completed' && (
                <div className="w-full max-w-[310px] mt-2.5 p-2.5 rounded-xl bg-amber-50/95 border border-amber-200/90 shadow-2xs flex items-center justify-between gap-2 text-left">
                    <div className="flex items-center gap-2 min-w-0"><Mail size={15} className="text-amber-600 shrink-0" /> <p className="text-[11px] text-stone-700 leading-tight">Camera taking longer than usual?</p></div>
                    {onRequestOtpFallback ? (
                        <button type="button" onClick={onRequestOtpFallback} className="px-2.5 py-1.5 text-[10px] font-bold text-white bg-amber-600 hover:bg-amber-700 active:scale-95 rounded-lg shrink-0 transition shadow-2xs cursor-pointer">Use Email Code</button>
                    ) : (
                        <button type="button" onClick={onFallbackAction} className="px-2.5 py-1.5 text-[10px] font-bold text-white bg-amber-600 hover:bg-amber-700 active:scale-95 rounded-lg shrink-0 transition shadow-2xs cursor-pointer">{fallbackLabel}</button>
                    )}
                </div>
            )}
        </div>
    );
}