import type { ReactNode } from 'react';
import { Card } from '@/components/ui';
import { cn } from '@/lib/cn';

interface GroupProps {
    title?: ReactNode;
    description?: ReactNode;
    /** End of the heading line (a small button or badge). */
    actions?: ReactNode;
    footer?: ReactNode;
    children: ReactNode;
    className?: string;
    id?: string;
}

/** A group of settings as in Apple's System Settings: heading above, one rounded card with divided rows, explanation below. */
export function SettingsGroup({ title, description, actions, footer, children, className, id }: GroupProps) {
    return (
        <section id={id} className={cn('flex min-w-0 scroll-mt-24 flex-col gap-2', className)}>
            {title ? (
                <header className="flex items-end gap-3 px-1">
                    <div className="min-w-0 flex-1">
                        <h2 className="text-[15px] font-semibold text-ink">{title}</h2>
                        {description ? <p className="mt-0.5 text-[13px] text-ink-3">{description}</p> : null}
                    </div>
                    {actions}
                </header>
            ) : null}
            <Card flush className="divide-y divide-line">{children}</Card>
            {footer ? <p className="px-1 text-[12px] text-ink-3">{footer}</p> : null}
        </section>
    );
}

interface RowProps {
    label: ReactNode;
    help?: ReactNode;
    /** Short note after the label, e.g. "Own value of this branch". */
    note?: ReactNode;
    error?: string;
    /** The control; give it `hideLabel` (its label stays for screen readers). */
    children: ReactNode;
    /** Control below the text over the full width (long texts, day pickers). */
    stacked?: boolean;
    /** Small control (switch): stays beside the text on phones too. */
    inline?: boolean;
}

/** One setting: label and help at the start, control at the end. */
export function SettingRow({ label, help, note, error, children, stacked, inline }: RowProps) {
    return (
        <div
            className={cn(
                'grid gap-x-6 gap-y-2.5 px-4 py-3.5 sm:px-5',
                inline ? 'grid-cols-[minmax(0,1fr)_auto] items-center' : !stacked && 'sm:grid-cols-[minmax(0,1fr)_minmax(9rem,15rem)] sm:items-center',
            )}
        >
            <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-x-2 text-[14px] font-medium text-ink">
                    {label}
                    {note ? <span className="text-[12px] font-normal text-accent">{note}</span> : null}
                </p>
                {help ? <p className="mt-0.5 text-[12.5px] text-ink-3">{help}</p> : null}
            </div>
            <div className="min-w-0">{children}</div>
            {error ? <p role="alert" className="col-span-full text-[12px] text-danger">{error}</p> : null}
        </div>
    );
}

/** Quiet explanation card beside a form: what the screen does, tips. */
export function SideHelp({ title, children, className }: { title: ReactNode; children: ReactNode; className?: string }) {
    return (
        <aside className={cn('rounded-2xl bg-surface-2 p-5 text-[13px] leading-relaxed text-ink-2', className)}>
            <h2 className="mb-2 text-[14px] font-semibold text-ink">{title}</h2>
            <div className="flex flex-col gap-2">{children}</div>
        </aside>
    );
}
