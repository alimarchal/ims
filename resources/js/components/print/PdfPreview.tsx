import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Download, Loader2, Printer } from 'lucide-react';
import { Button, Modal } from '@/components/ui';
import { t } from '@/lib/i18n';

interface Props {
    open: boolean;
    onClose: () => void;
    title: string;
    /** Same-origin PDF URL (signed route from the backend, e.g. /certificates/{uuid}/pdf). Never a third-party viewer. */
    src: string | null;
    downloadName?: string;
    /** Optional choices above the preview (e.g. card design); changing `src` reloads the frame. */
    toolbar?: ReactNode;
}

/** Large frosted modal with the browser's built-in PDF viewer in an iframe, plus Print and Download. Offline-safe. */
export function PdfPreview({ open, onClose, title, src, downloadName, toolbar }: Props) {
    const frame = useRef<HTMLIFrameElement>(null);
    const [loading, setLoading] = useState(true);
    useEffect(() => setLoading(true), [src]);
    return (
        <Modal
            open={open}
            onClose={onClose}
            title={title}
            size="xl"
            footer={
                <>
                    {src ? (
                        <a href={src} download={downloadName ?? true} className="inline-flex h-11 items-center justify-center gap-2 rounded-[11px] bg-surface px-4 text-[15px] font-medium text-ink shadow-[var(--shadow-sm)] hover:bg-hover lg:h-9 lg:text-sm">
                            <Download className="size-4" aria-hidden />
                            {t('print.download')}
                        </a>
                    ) : null}
                    <Button variant="primary" icon={<Printer className="size-4" aria-hidden />} onClick={() => frame.current?.contentWindow?.print()} disabled={!src || loading}>
                        {t('print.title')}
                    </Button>
                </>
            }
        >
            {toolbar ? <div className="mb-3">{toolbar}</div> : null}
            <div className="relative h-[70dvh] overflow-hidden rounded-xl bg-surface-3">
                {loading ? (
                    <div className="absolute inset-0 grid place-items-center text-ink-3">
                        <Loader2 className="size-6 animate-spin" aria-hidden />
                    </div>
                ) : null}
                {src ? <iframe key={src} ref={frame} src={src} title={title} onLoad={() => setLoading(false)} className="size-full border-0" /> : null}
            </div>
        </Modal>
    );
}
