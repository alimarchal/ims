import { useState } from 'react';
import { Badge, type Tone } from '@/components/ui';
import { useT, type MessageKey } from '@/lib/i18n';

export interface OfferStats { coupons: number; people: number; messages: number; delivered: number; skipped: number; redeemed: number; discount: string; billed: string }
export interface OfferCard {
    id: string; name: string; design: string; accent: string; type: 'percent' | 'flat'; value: string; kinds: string[];
    valid_from: string | null; valid_to: string | null; max_redemptions: number | null; one_per_student: boolean; stackable: boolean; requires_approval: boolean;
    status: 'active' | 'upcoming' | 'ended' | 'paused'; stats: OfferStats;
}

const TONES: Record<string, Tone> = { active: 'success', upcoming: 'info', ended: 'neutral', paused: 'warning', new: 'neutral', sent: 'info', redeemed: 'success', in_use: 'success', expired: 'danger', void: 'neutral' };

/** Status chip for an offer (active / upcoming / ended / paused) or a coupon (new / sent / redeemed / in use / expired / cancelled). */
export function StatusBadge({ status }: { status: string }) {
    const { t } = useT();
    return <Badge tone={TONES[status] ?? 'neutral'}>{t(`promotions.status.${status}` as MessageKey)}</Badge>;
}

/** "20% off" / "Rs 1,000 off" in the current language style (numbers stay Latin). */
export function ValueLabel({ type, value }: { type: string; value: string }) {
    const n = Number(value);
    return <span className="ltr-iso tabular-nums">{type === 'percent' ? `${n}%` : `Rs ${n.toLocaleString('en-US')}`}</span>;
}

/** Card image rendered by the server (PDF -> PNG). Falls back to a quiet box when the server cannot make images. */
export function CardImage({ src, alt, className }: { src: string; alt: string; className?: string }) {
    const [failed, setFailed] = useState(false);
    if (failed) return <div className={`grid place-items-center rounded-xl bg-active text-[12px] text-ink-3 ${className ?? ''}`} style={{ aspectRatio: '90 / 54' }}>{alt}</div>;
    return <img src={src} alt={alt} loading="lazy" onError={() => setFailed(true)} className={`w-full rounded-xl border border-line bg-white ${className ?? ''}`} style={{ aspectRatio: '90 / 54' }} />;
}
