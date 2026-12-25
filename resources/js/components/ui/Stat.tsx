import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight } from 'lucide-react';
import { cn } from '@/lib/cn';
import type { Tone } from '@/components/ui/Badge';

interface StatProps {
    label: string;
    value: ReactNode;
    /** e.g. "+12%" / "-3"; sign decides the arrow; `deltaGood` decides the colour (fees collected up = good, overdue up = bad). */
    delta?: string;
    deltaGood?: boolean;
    hint?: ReactNode;
    icon?: ReactNode;
    tone?: Tone;
    href?: string;
    loading?: boolean;
}

const iconTone: Record<Tone, string> = {
    neutral: 'bg-active text-ink-2',
    accent: 'bg-accent-soft text-accent',
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
    info: 'bg-info-soft text-info',
};

/** KPI tile for dashboards. Optional link makes the whole tile clickable. */
export function Stat({ label, value, delta, deltaGood, hint, icon, tone = 'accent', href, loading }: StatProps) {
    const up = delta ? !delta.trim().startsWith('-') : false;
    const body = (
        <>
            <div className="flex items-start justify-between gap-3">
                <p className="text-[13px] font-medium text-ink-3">{label}</p>
                {icon ? <span className={cn('grid size-9 shrink-0 place-items-center rounded-xl', iconTone[tone])}>{icon}</span> : null}
            </div>
            {loading ? (
                <span className="skeleton mt-2 block h-8 w-24 rounded-md" aria-hidden />
            ) : (
                <p className="mt-1 text-[22px] leading-tight sm:text-[28px] font-semibold tracking-tight text-ink tabular-nums">{value}</p>
            )}
            {delta || hint ? (
                <p className="mt-1.5 flex flex-wrap items-center gap-1.5 text-[12px] text-ink-3">
                    {delta ? (
                        <span className={cn('inline-flex items-center gap-0.5 font-semibold', (deltaGood ?? up) ? 'text-success' : 'text-danger')}>
                            {up ? <ArrowUpRight className="size-3.5" aria-hidden /> : <ArrowDownRight className="size-3.5" aria-hidden />}
                            <span className="ltr-iso">{delta}</span>
                        </span>
                    ) : null}
                    {hint}
                </p>
            ) : null}
        </>
    );
    const cls = 'block rounded-2xl bg-surface p-5 shadow-[var(--shadow-sm)]';
    return href ? (
        <Link href={href} className={cn(cls, 'transition duration-200 hover:-translate-y-0.5 hover:shadow-[var(--shadow-md)]')}>
            {body}
        </Link>
    ) : (
        <div className={cls}>{body}</div>
    );
}
