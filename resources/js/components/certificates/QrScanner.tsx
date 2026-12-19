import { useEffect, useRef, useState } from 'react';
import { Camera } from 'lucide-react';
import { Button, Modal } from '@/components/ui';
import { useT } from '@/lib/i18n';

interface Detector {
    detect: (source: CanvasImageSource) => Promise<{ rawValue: string }[]>;
}
declare global {
    interface Window {
        BarcodeDetector?: new (opts?: { formats: string[] }) => Detector;
    }
}

/** Camera QR scan with the browser's built-in BarcodeDetector (no library, works offline). Hidden when the browser lacks it. */
export function QrScanner({ onResult }: { onResult: (text: string) => void }) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const video = useRef<HTMLVideoElement>(null);
    const supported = typeof window !== 'undefined' && 'BarcodeDetector' in window && !!navigator.mediaDevices?.getUserMedia;

    useEffect(() => {
        if (!open || !supported) return;
        let stop = false;
        let stream: MediaStream | null = null;
        const detector = new window.BarcodeDetector!({ formats: ['qr_code'] });

        void (async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                if (!video.current) return;
                video.current.srcObject = stream;
                await video.current.play();
                const tick = async () => {
                    if (stop || !video.current) return;
                    try {
                        const found = await detector.detect(video.current);
                        if (found[0]?.rawValue) {
                            setOpen(false);
                            onResult(found[0].rawValue);
                            return;
                        }
                    } catch {
                        /* frame not ready */
                    }
                    window.setTimeout(() => void tick(), 250);
                };
                void tick();
            } catch {
                setOpen(false);
            }
        })();

        return () => {
            stop = true;
            stream?.getTracks().forEach((tr) => tr.stop());
        };
    }, [open, supported, onResult]);

    if (!supported) return null;

    return (
        <>
            <Button type="button" variant="tinted" icon={<Camera className="size-4" aria-hidden />} onClick={() => setOpen(true)}>{t('cert.verify.scan')}</Button>
            <Modal open={open} onClose={() => setOpen(false)} title={t('cert.verify.scan')} size="md">
                <video ref={video} muted playsInline className="aspect-square w-full rounded-xl bg-black object-cover" />
            </Modal>
        </>
    );
}
