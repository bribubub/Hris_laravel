import { Camera, RefreshCw, Upload, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface SelfieCameraModalProps {
    open: boolean;
    actionLabel: string;
    distanceLabel: string | null;
    onCapture: (file: File) => void;
    onClose: () => void;
}

export default function SelfieCameraModal({
    open,
    actionLabel,
    distanceLabel,
    onCapture,
    onClose,
}: SelfieCameraModalProps) {
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const manualInputRef = useRef<HTMLInputElement | null>(null);

    const [cameraError, setCameraError] = useState<string | null>(null);
    const [isReady, setIsReady] = useState(false);
    const [capturing, setCapturing] = useState(false);

    const stopCamera = useCallback(() => {
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }
        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }
        setIsReady(false);
    }, []);

    const startCamera = useCallback(async () => {
        setCameraError(null);
        setIsReady(false);

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setCameraError(
                'Browser tidak mendukung akses kamera langsung (atau butuh HTTPS/localhost). Gunakan tombol Upload Manual di bawah.'
            );
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: 'user',
                    width: { ideal: 720 },
                    height: { ideal: 960 },
                },
                audio: false,
            });
            streamRef.current = stream;

            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
                setIsReady(true);
            }
        } catch {
            setCameraError(
                'Izin kamera ditolak atau perangkat tidak memiliki kamera aktif. Anda tetap dapat mengunggah foto swafoto secara manual.'
            );
        }
    }, []);

    useEffect(() => {
        if (open) {
            void startCamera();
        } else {
            stopCamera();
        }
        return () => {
            stopCamera();
        };
    }, [open, startCamera, stopCamera]);

    if (!open) {
        return null;
    }

    const handleTakePhoto = () => {
        const video = videoRef.current;
        const canvas = canvasRef.current;
        if (!video || !canvas || !isReady) {
            return;
        }

        setCapturing(true);
        const width = video.videoWidth || 640;
        const height = video.videoHeight || 480;
        canvas.width = width;
        canvas.height = height;

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            setCapturing(false);
            return;
        }

        // Mirror horizontally to match front-camera preview
        ctx.translate(width, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(video, 0, 0, width, height);

        canvas.toBlob(
            (blob) => {
                setCapturing(false);
                if (!blob) {
                    setCameraError('Gagal mengambil gambar dari kamera. Coba lagi atau gunakan Manual.');
                    return;
                }
                const file = new File([blob], `selfie-${Date.now()}.jpg`, {
                    type: 'image/jpeg',
                });
                stopCamera();
                onCapture(file);
            },
            'image/jpeg',
            0.75
        );
    };

    const handleManualFile = (file: File | null) => {
        if (!file) {
            return;
        }
        stopCamera();
        onCapture(file);
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/85 p-4 backdrop-blur-xs">
            <div className="relative flex w-full max-w-md flex-col overflow-hidden rounded-2xl border border-slate-800 bg-slate-900 text-white shadow-2xl">
                {/* Top Header */}
                <div className="flex items-center justify-between border-b border-slate-800 px-4 py-3">
                    <div>
                        <p className="flex items-center gap-1.5 text-sm font-semibold">
                            <Camera className="h-4 w-4 text-orange-400" />
                            Swafoto {actionLabel}
                        </p>
                        <p className="text-[11px] text-slate-400">
                            {distanceLabel
                                ? `Di luar radius kantor (${distanceLabel}) — wajib swafoto`
                                : 'Verifikasi kehadiran di luar radius geofence kantor'}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => {
                            stopCamera();
                            onClose();
                        }}
                        className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white"
                        aria-label="Tutup kamera"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                {/* Live Camera Viewfinder */}
                <div className="relative flex aspect-[3/4] max-h-[60vh] w-full items-center justify-center bg-black">
                    <video
                        ref={videoRef}
                        autoPlay
                        playsInline
                        muted
                        className={`h-full w-full scale-x-[-1] object-cover ${
                            cameraError ? 'hidden' : 'block'
                        }`}
                    />
                    <canvas ref={canvasRef} className="hidden" />

                    {!isReady && !cameraError && (
                        <div className="absolute inset-0 flex flex-col items-center justify-center gap-2 text-xs text-slate-300">
                            <RefreshCw className="h-6 w-6 animate-spin text-orange-400" />
                            <span>Membuka kamera depan...</span>
                        </div>
                    )}

                    {cameraError && (
                        <div className="flex flex-col items-center justify-center gap-3 p-6 text-center">
                            <div className="flex h-12 w-12 items-center justify-center rounded-full bg-amber-500/15 text-amber-400">
                                <Camera className="h-6 w-6" />
                            </div>
                            <p className="text-xs leading-relaxed text-slate-300">{cameraError}</p>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    onClick={() => void startCamera()}
                                    className="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs font-medium text-white hover:bg-slate-700"
                                >
                                    Coba Kamera Lagi
                                </button>
                                <button
                                    type="button"
                                    onClick={() => manualInputRef.current?.click()}
                                    className="inline-flex items-center gap-1.5 rounded-lg bg-orange-500 px-3.5 py-2 text-xs font-semibold text-white hover:bg-orange-600"
                                >
                                    <Upload className="h-3.5 w-3.5" />
                                    Pilih Foto Manual
                                </button>
                            </div>
                        </div>
                    )}
                </div>

                {/* Camera Controls (Cancel / Shutter / Manual Upload) */}
                <div className="flex items-center justify-around bg-slate-950 px-6 py-4">
                    <button
                        type="button"
                        onClick={() => {
                            stopCamera();
                            onClose();
                        }}
                        className="rounded-lg bg-slate-800 px-4 py-2 text-xs font-medium text-slate-200 transition hover:bg-slate-700"
                    >
                        Batal
                    </button>

                    <button
                        type="button"
                        disabled={!isReady || capturing}
                        onClick={handleTakePhoto}
                        aria-label="Ambil foto swafoto"
                        className="flex h-16 w-16 items-center justify-center rounded-full border-4 border-slate-300 bg-white transition hover:scale-105 active:scale-95 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        <span className="h-12 w-12 rounded-full border-2 border-slate-900 bg-white" />
                    </button>

                    <button
                        type="button"
                        onClick={() => manualInputRef.current?.click()}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 px-3.5 py-2 text-xs font-medium text-slate-200 transition hover:bg-slate-700"
                    >
                        <Upload className="h-3.5 w-3.5" />
                        Manual
                    </button>

                    <input
                        ref={manualInputRef}
                        type="file"
                        accept="image/*"
                        capture="user"
                        className="hidden"
                        onChange={(e) => {
                            const f = e.target.files?.[0] ?? null;
                            e.target.value = '';
                            handleManualFile(f);
                        }}
                    />
                </div>
            </div>
        </div>
    );
}
