import type { ReactNode } from 'react';
import { AlertTriangle, ExternalLink, Mail, MessageCircle, MessageSquare } from 'lucide-react';
import { Badge, Checkbox, StatusPill, type Tone } from '@/components/ui';
import { Link } from '@inertiajs/react';
import { cn } from '@/lib/cn';
import { formatPhone } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

export const LEAD_TONE: Record<string, Tone> = { new: 'info', contacted: 'accent', appointment: 'warning', visited: 'accent', admitted: 'success', lost: 'danger' };
export const APPT_TONE: Record<string, Tone> = { scheduled: 'accent', done: 'success', no_show: 'danger', cancelled: 'neutral' };
export const CHANNELS = ['whatsapp', 'sms', 'email'] as const;
export type Channel = (typeof CHANNELS)[number];

export interface ProgramOpt { id: string; name: string; name_ur: string | null }

/** Lead pipeline status as a coloured pill. */
export function LeadStatus({ status }: { status: string }) {
    const { t } = useT();
    return <StatusPill status={status} tone={LEAD_TONE[status]} label={t(`crm.status.${status}` as MessageKey)} />;
}

export function ApptStatus({ status }: { status: string }) {
    const { t } = useT();
    return <StatusPill status={status} tone={APPT_TONE[status]} label={t(`crm.appt.status.${status}` as MessageKey)} />;
}

export function useProgramName() {
    const { pick } = useT();
    return (p: ProgramOpt) => pick({ en: p.name, ur: p.name_ur ?? p.name });
}

export function Phone({ value, className }: { value: string | null | undefined; className?: string }) {
    if (!value) return <span className="text-ink-3">-</span>;
    return <span dir="ltr" className={cn('ltr-iso tabular-nums', className)}>{formatPhone(value)}</span>;
}

const ICON: Record<Channel, ReactNode> = { whatsapp: <MessageCircle className="size-3.5" aria-hidden />, sms: <MessageSquare className="size-3.5" aria-hidden />, email: <Mail className="size-3.5" aria-hidden /> };

export function ChannelBadge({ channel }: { channel: string }) {
    const { t } = useT();
    return <Badge tone="neutral" icon={ICON[channel as Channel]}>{t(`crm.channel.${channel}` as MessageKey)}</Badge>;
}

/** Consent flags of a contact / inquiry as small badges (nothing shown = none given). */
export function ConsentBadges({ sms, whatsapp, email, optedOut }: { sms: boolean; whatsapp: boolean; email: boolean; optedOut?: boolean }) {
    const { t } = useT();
    if (optedOut) return <Badge tone="danger">{t('crm.consent.optedOut')}</Badge>;
    const on = CHANNELS.filter((c) => ({ sms, whatsapp, email })[c]);
    if (on.length === 0) return <Badge tone="neutral">{t('crm.consent.none')}</Badge>;
    return <span className="flex flex-wrap gap-1">{on.map((c) => <Badge key={c} tone="success" icon={ICON[c]}>{t(`crm.channel.${c}` as MessageKey)}</Badge>)}</span>;
}

/** Channel tick-boxes (WhatsApp / SMS / E-mail). */
export function ChannelPicker({ value, onChange, label }: { value: Channel[]; onChange: (v: Channel[]) => void; label: string }) {
    const { t } = useT();
    return (
        <fieldset className="flex flex-col gap-1.5">
            <legend className="mb-1 text-[13px] font-medium text-ink-2">{label}</legend>
            <div className="flex flex-wrap gap-x-5 gap-y-1">
                {CHANNELS.map((c) => (
                    <Checkbox key={c} label={t(`crm.channel.${c}` as MessageKey)} checked={value.includes(c)} onChange={(e) => onChange(e.target.checked ? [...value, c] : value.filter((x) => x !== c))} />
                ))}
            </div>
        </fieldset>
    );
}

export interface DupMatch { type: string; id: string; name: string; match: string; status: string | null; branch: string | null; url: string | null }

/** "This number already exists" panel shown while typing (duplicate detection against students, inquiries and contacts). */
export function DuplicateWarning({ matches }: { matches: DupMatch[] }) {
    const { t } = useT();
    if (matches.length === 0) return null;
    return (
        <div role="alert" className="flex items-start gap-3 rounded-[14px] bg-warning-soft p-3.5 text-[13px] text-ink">
            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden />
            <div className="min-w-0">
                <p className="font-medium">{t('crm.dup.title')}</p>
                <ul className="mt-1 flex flex-col gap-0.5">
                    {matches.map((m) => (
                        <li key={m.type + m.id + m.match} className="flex flex-wrap items-center gap-1.5">
                            <Badge tone={m.type === 'student' ? 'info' : 'neutral'}>{t(`crm.dup.${m.type}` as MessageKey)}</Badge>
                            {m.url ? <Link href={m.url} className="font-medium text-accent hover:underline">{m.name}<ExternalLink className="ms-1 inline size-3" aria-hidden /></Link> : <span className="font-medium">{m.name}</span>}
                            <span className="text-ink-3">({t(`crm.dup.by.${m.match}` as MessageKey)}{m.status === 'guardian' ? `, ${t('crm.dup.guardian')}` : m.branch ? `, ${m.branch}` : ''})</span>
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );
}

/** Small stat tile. */
export function Tile({ label, value, tone, active, onClick }: { label: string; value: ReactNode; tone?: string; active?: boolean; onClick?: () => void }) {
    const body = (
        <>
            <p className="text-[12px] text-ink-3">{label}</p>
            <p className={cn('mt-0.5 text-[24px] leading-none font-bold tabular-nums', tone)}>{value}</p>
        </>
    );
    const cls = cn('rounded-[16px] border border-line bg-surface p-3.5 text-start shadow-[var(--shadow-xs)]', active && 'ring-2 ring-accent', onClick && 'transition hover:bg-hover');
    return onClick ? <button type="button" onClick={onClick} aria-pressed={active} className={cls}>{body}</button> : <div className={cls}>{body}</div>;
}
