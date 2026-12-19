import { useEffect, useRef, useState } from 'react';
import { Camera, CheckCircle2, ScanLine, XCircle } from 'lucide-react';
import { Button, Input, Modal } from '@/components/ui';
import { api, HttpError } from '@/lib/http';
import { useT } from '@/lib/i18n';

interface Check { ok: boolean; message?: string; title?: string; value?: string; applies?: string; until?: string | null }
interface Props {
    value: string;
    onChange: (code: string) => void;
    studentId?: string | null;
    programId?: string;
    joining?: string;
    /** Message of the last enrolment preview when it refused the coupon. */
    error?: string;
}

/** Accepts a typed code, a lower-case code, or a whole `.../o/CODE` link (hand scanners type the QR text like a keyboard). */
export function cleanCoupon(raw: string): string {
    const m = /\/o\/([A-Za-z0-9-]{3,30})\/?(?:[?#].*)?$/.exec(raw.trim());
    return (m ? m[1]! : raw).toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 30);
}

/**
 * "Have a coupon? Scan or type the code": a visible field with a Check button (what it gives, until when, or why not) and, where the
 * browser can read QR codes from the camera (tablet / phone), a Scan button. The enrolment preview still decides; this is the friendly front.
 */
export function CouponBox({ value, onChange, studentId, programId, joining, error }: Props) {
    const { t } = useT();
    const [res, setRes] = useState<Check | null>(null);
    const [busy, setBusy] = useState(false);
    const [scan, setScan] = useState(false);
    const canScan = typeof window !== 'undefined' && !!window.BarcodeDetector && !!navigator.mediaDevices?.getUserMedia;

    useEffect(() => setRes(null), [value]);

    const check = async (code = value) => {
        if (!code) return;
        setBusy(true);
        try {
            setRes(await api.get<Check>('/promotions/coupons/check', { code, student_id: studentId ?? undefined, program_id: programId || undefined, joining_date: joining || undefined }));
        } catch (e) {
            setRes({ ok: false, message: e instanceof HttpError ? e.message : t('promotions.coupon.checkFailed') });
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex flex-col gap-2 rounded-xl border border-dashed border-line-strong p-3" data-testid="coupon-box">
            <div>
                <p className="text-[14px] font-semibold text-ink">{t('promotions.coupon.have')}</p>
                <p className="text-[12.5px] text-ink-3">{t('promotions.coupon.hint')}</p>
            </div>
            <div className="flex items-end gap-2">
                <div className="min-w-0 flex-1">
                    <Input label={t('billing.coupon')} hideLabel dir="ltr" value={value} maxLength={80} placeholder="XXXX-XXXX" autoComplete="off" spellCheck={false} data-testid="coupon-input"
                        leading={<ScanLine className="size-4" aria-hidden />}
                        onChange={(e) => onChange(cleanCoupon(e.target.value))}
                        onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void check(); } }}
                        error={res && !res.ok ? res.message : error} />
                </div>
                <Button variant="tinted" onClick={() => void check()} loading={busy} disabled={!value} data-testid="coupon-check">{t('promotions.coupon.check')}</Button>
                {canScan ? <Button variant="ghost" icon={<Camera className="size-4" aria-hidden />} onClick={() => setScan(true)} aria-label={t('promotions.coupon.scan')}>{t('promotions.coupon.scan')}</Button> : null}
            </div>
            {res?.ok ? (
                <p className="flex items-start gap-2 rounded-lg bg-success-soft px-3 py-2 text-[13px] text-success" role="status" data-testid="coupon-ok">
                    <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden />
                    <span><b>{res.value}</b> {res.title ? `· ${res.title}` : ''}{res.until ? ` · ${t('promotions.coupon.until', { date: res.until })}` : ''}</span>
                </p>
            ) : null}
            {res && !res.ok ? <p className="flex items-center gap-2 text-[13px] text-danger" role="alert"><XCircle className="size-4 shrink-0" aria-hidden />{res.message}</p> : null}
            {scan ? <Scanner onClose={() => setScan(false)} onCode={(c) => { setScan(false); const v = cleanCoupon(c); onChange(v); void check(v); }} /> : null}
        </div>
    );
}

function Scanner({ onClose, onCode }: { onClose: () => void; onCode: (raw: string) => void }) {
    const { t } = useT();
    const video = useRef<HTMLVideoElement>(null);
    const [err, setErr] = useState<string | null>(null);

    useEffect(() => {
        let stop = false;
        let stream: MediaStream | null = null;
        void (async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                if (!video.current) return;
                video.current.srcObject = stream;
                await video.current.play();
                const det = new window.BarcodeDetector!({ formats: ['qr_code'] });
                const tick = async () => {
                    if (stop || !video.current) return;
                    try {
                        const found = await det.detect(video.current);
                        if (found[0]) { onCode(found[0].rawValue); return; }
                    } catch { /* keep trying */ }
                    setTimeout(() => void tick(), 250);
                };
                void tick();
            } catch {
                setErr(t('promotions.coupon.noCamera'));
            }
        })();
        return () => { stop = true; stream?.getTracks().forEach((x) => x.stop()); };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <Modal open onClose={onClose} title={t('promotions.coupon.scan')} description={t('promotions.coupon.scanHint')} size="sm" footer={<Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button>}>
            {err ? <p className="text-[13px] text-danger" role="alert">{err}</p> : <video ref={video} className="aspect-square w-full rounded-xl bg-black object-cover" muted playsInline />}
        </Modal>
    );
}
