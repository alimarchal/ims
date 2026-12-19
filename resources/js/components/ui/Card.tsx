import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/cn';

interface CardProps extends HTMLAttributes<HTMLDivElement> {
    /** Remove inner padding (lists, tables). */
    flush?: boolean;
    /** Hover lift for clickable cards. */
    interactive?: boolean;
}

export function Card({ className, flush, interactive, ...rest }: CardProps) {
    return (
        <div
            className={cn(
                'rounded-2xl bg-surface shadow-[var(--shadow-sm)]',
                !flush && 'p-5 sm:p-6',
                interactive && 'transition duration-200 hover:-translate-y-0.5 hover:shadow-[var(--shadow-md)]',
                className,
            )}
            {...rest}
        />
    );
}

interface CardHeaderProps {
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    icon?: ReactNode;
    className?: string;
}

export function CardHeader({ title, description, actions, icon, className }: CardHeaderProps) {
    return (
        <div className={cn('mb-4 flex items-start gap-3', className)}>
            {icon ? <div className="grid size-9 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent">{icon}</div> : null}
            <div className="min-w-0 flex-1">
                <h2 className="text-[17px] font-semibold tracking-tight text-ink">{title}</h2>
                {description ? <p className="mt-0.5 text-[13px] text-ink-3">{description}</p> : null}
            </div>
            {actions ? <div className="flex shrink-0 items-center gap-2">{actions}</div> : null}
        </div>
    );
}

/** Label/value list inside a card (detail pages). */
export function DescriptionList({ items, columns = 2 }: { items: ReadonlyArray<{ label: ReactNode; value: ReactNode }>; columns?: 1 | 2 | 3 }) {
    return (
        <dl className={cn('grid gap-x-6 gap-y-4', columns === 2 && 'sm:grid-cols-2', columns === 3 && 'sm:grid-cols-2 lg:grid-cols-3')}>
            {items.map((it, i) => (
                <div key={i} className="min-w-0">
                    <dt className="text-[12px] font-medium text-ink-3">{it.label}</dt>
                    <dd className="mt-0.5 text-[15px] text-ink lg:text-sm">{it.value ?? '—'}</dd>
                </div>
            ))}
        </dl>
    );
}
