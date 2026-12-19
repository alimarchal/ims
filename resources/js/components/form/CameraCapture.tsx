import { useCallback, useEffect, useRef, useState } from 'react';
import { Camera, ImageUp, RefreshCcw, SwitchCamera, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';

/** Resize + compress any image to a JPEG whose longest edge is `max` px (default ~800 px, quality 0.82). */
export async function compressImage(source: Blob | HTMLVideoElement, max = 800, quality = 0.82): Promise<File> {
    let width: number;
    let height: number;
    let draw: CanvasImageSource;
    if (source instanceof HTMLVideoElement) {
        width = source.videoWidth;
        height = source.videoHeight;
        draw = source;
    } else {
        const bmp = await createImageBitmap(source);
        width = bmp.width;
        height = bmp.height;
        draw = bmp;
    }
    const scale = Math.min(1, max / Math.max(width, height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);
    const ctx = canvas.getContext('2d');
    if (!ctx) throw new Error('Canvas unavailable');
    ctx.drawImage(draw, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise<Blob>((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Encode failed'))), 'image/jpeg', quality));
    return new File([blob], `photo-${Date.now()}.jpg`, { type: 'image/jpeg' });
}

interface Props {
    label: string;
    /** Current photo: a File chosen now, or the URL of the stored one. */
    value: File | string | null;
    onChange: (file: File | null) => void;
    /** Longest edge after compression. */
    maxPx?: number;
    /** Round avatar frame (student photo) or 4:3 document frame (CNIC). */
    shape?: 'portrait' | 'document';
    error?: string;
    hint?: string;
}

/**
 * Photo capture for the front desk: live camera (getUserMedia) with capture / retake / use, front/back switch, and a file-upload fallback
 * (also used when the browser blocks the camera or the page is not HTTPS/localhost). Output is a compressed JPEG File (~800 px).
 */
export function CameraCapture({ label, value, onChange, maxPx = 800, shape = 'portrait', error, hint }: Props) {
    const [open, setOpen] = useState(false);
    const [stream, setStream] = useState<MediaStream | null>(null);
    const [facing, setFacing] = useState<'user' | 'environment'>(shape === 'portrait' ? 'user' : 'environment');
    const [shot, setShot] = useState<File | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const video = useRef<HTMLVideoElement>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [shotUrl, setShotUrl] = useState<string | null>(null);

    // object URLs for the stored/chosen photo and for the fresh capture
    useEffect(() => {
        if (!value) return setPreview(null);
        if (typeof value === 'string') return setPreview(value);
        const url = URL.createObjectURL(value);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [value]);
    useEffect(() => {
        if (!shot) return setShotUrl(null);
        const url = URL.createObjectURL(shot);
        setShotUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [shot]);

    const stop = useCallback(() => {
        setStream((s) => {
            s?.getTracks().forEach((tr) => tr.stop());
            return null;
        });
    }, []);

    const start = useCallback(async (mode: 'user' | 'environment') => {
        setFailure(null);
        if (!navigator.mediaDevices?.getUserMedia) {
            setFailure(t('camera.unsupported'));
            return;
        }
        try {
            const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: mode, width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false });
            setStream(s);
        } catch (e) {
            setFailure(e instanceof DOMException && e.name === 'NotAllowedError' ? t('camera.denied') : t('camera.unavailable'));
        }
    }, []);

    useEffect(() => {
        if (video.current && stream) {
            video.current.srcObject = stream;
            void video.current.play().catch(() => undefined);
        }
    }, [stream]);

    useEffect(() => {
        if (open && !shot) void start(facing);
        return stop;
    }, [open, facing, shot, start, stop]);

    const close = () => {
        stop();
        setShot(null);
        setOpen(false);
    };

    const capture = async () => {
        if (!video.current) return;
        setBusy(true);
        try {
            setShot(await compressImage(video.current, maxPx));
            stop();
        } finally {
            setBusy(false);
        }
    };

    const fromFile = async (f: File | undefined) => {
        if (!f) return;
        setBusy(true);
        try {
            const out = await compressImage(f, maxPx);
            onChange(out);
            close();
        } catch {
            setFailure(t('camera.badFile'));
        } finally {
            setBusy(false);
        }
    };

    const frame = shape === 'portrait' ? 'aspect-[3/4] max-w-[320px]' : 'aspect-[4/3] max-w-[480px]';

    return (
        <div className="flex flex-col gap-1.5">
            <span className="text-[13px] font-medium text-ink-2">{label}</span>
            <div className="flex items-center gap-4">
                <div className={cn('grid shrink-0 place-items-center overflow-hidden bg-active text-ink-3', shape === 'portrait' ? 'size-24 rounded-full' : 'h-24 w-32 rounded-xl', error && 'ring-2 ring-danger')}>
                    {preview ? <img src={preview} alt={label} className="size-full object-cover" /> : <Camera className="size-7" aria-hidden />}
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button icon={<Camera className="size-4" aria-hidden />} onClick={() => setOpen(true)} variant="tinted">
                        {preview ? t('camera.retake') : t('camera.take')}
                    </Button>
                    {preview ? (
                        <Button variant="danger-ghost" icon={<Trash2 className="size-4" aria-hidden />} onClick={() => onChange(null)}>
                            {t('common.remove')}
                        </Button>
                    ) : null}
                </div>
            </div>
            {error ? <p role="alert" className="text-[12px] text-danger">{error}</p> : hint ? <p className="text-[12px] text-ink-3">{hint}</p> : null}

            <Modal
                open={open}
                onClose={close}
                title={t('camera.title')}
                description={failure ?? t('camera.help')}
                size="lg"
                footer={
                    shot ? (
                        <>
                            <Button icon={<RefreshCcw className="size-4" aria-hidden />} onClick={() => setShot(null)}>{t('camera.retake')}</Button>
                            <Button variant="primary" data-autofocus onClick={() => { onChange(shot); close(); }}>{t('camera.use')}</Button>
                        </>
                    ) : (
                        <>
                            <Button icon={<ImageUp className="size-4" aria-hidden />} onClick={() => fileInput.current?.click()} loading={busy && !stream}>{t('camera.upload')}</Button>
                            <Button variant="primary" icon={<Camera className="size-4" aria-hidden />} onClick={() => void capture()} disabled={!stream} loading={busy && Boolean(stream)} data-autofocus>
                                {t('camera.capture')}
                            </Button>
                        </>
                    )
                }
            >
                <div className={cn('relative mx-auto w-full overflow-hidden rounded-2xl bg-black', frame)}>
                    {shotUrl ? (
                        <img src={shotUrl} alt={t('camera.preview')} className="size-full object-cover" />
                    ) : stream ? (
                        <video ref={video} playsInline muted className={cn('size-full object-cover', facing === 'user' && '-scale-x-100')} />
                    ) : (
                        <div className="grid size-full place-items-center p-6 text-center text-[13px] text-white/80">{failure ?? t('common.loading')}</div>
                    )}
                    {stream && !shot ? (
                        <button
                            type="button"
                            onClick={() => setFacing((f) => (f === 'user' ? 'environment' : 'user'))}
                            aria-label={t('camera.switch')}
                            className="glass absolute end-3 bottom-3 grid size-10 place-items-center rounded-full text-ink"
                        >
                            <SwitchCamera className="size-5" aria-hidden />
                        </button>
                    ) : null}
                </div>
                <input ref={fileInput} type="file" accept="image/*" capture={facing} className="sr-only" tabIndex={-1} aria-hidden="true" onChange={(e) => void fromFile(e.target.files?.[0])} />
            </Modal>
        </div>
    );
}
