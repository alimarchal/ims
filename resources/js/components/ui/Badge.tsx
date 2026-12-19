import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { t, type MessageKey } from '@/lib/i18n';

export type Tone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger' | 'info';

const tones: Record<Tone, string> = {
    neutral: 'bg-active text-ink-2',
    accent: 'bg-accent-soft text-accent',
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
    info: 'bg-info-soft text-info',
};
const dots: Record<Tone, string> = {
    neutral: 'bg-ink-3',
    accent: 'bg-accent',
    success: 'bg-success',
    warning: 'bg-warning',
    danger: 'bg-danger',
    info: 'bg-info',
};

export function Badge({ tone = 'neutral', icon, children, className }: { tone?: Tone; icon?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <span className={cn('badge inline-flex h-6 max-w-full items-center gap-1 rounded-full px-2.5 text-[12px] font-medium whitespace-nowrap', tones[tone], className)}>
            {icon}
            <span className="truncate">{children}</span>
        </span>
    );
}

/**
 * Status -> tone map shared by all modules (student, enrollment, invoice, payment, certificate, message statuses).
 * Unknown statuses render neutral. Labels come from `status.<code>` keys in core dictionaries; a module can pass `label`.
 */
export const STATUS_TONES: Record<string, Tone> = {
    active: 'success', running: 'accent', paid: 'success', posted: 'success', sent: 'success', completed: 'info', done: 'info', issued: 'accent',
    valid: 'success', applicant: 'info', planned: 'neutral', scheduled: 'neutral', queued: 'neutral', draft: 'neutral', partial: 'warning',
    overdue: 'danger', frozen: 'warning', pending: 'warning', transferred: 'info', skipped: 'neutral', dropped: 'danger', expelled: 'danger',
    void: 'danger', failed: 'danger', revoked: 'danger', inactive: 'warning', paused: 'warning',
};

export function StatusPill({ status, label, tone }: { status: string; label?: string; tone?: Tone }) {
    const tn = tone ?? STATUS_TONES[status] ?? 'neutral';
    const key = `status.${status}` as MessageKey;
    const text = label ?? (t(key) === key ? status.replace(/_/g, ' ') : t(key));
    return (
        <span className={cn('badge inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium whitespace-nowrap capitalize', tones[tn])}>
            <span className={cn('size-1.5 shrink-0 rounded-full', dots[tn])} aria-hidden />
            {text}
        </span>
    );
}
