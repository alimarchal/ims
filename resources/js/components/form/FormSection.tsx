import type { FormEvent, ReactNode } from 'react';
import { cn } from '@/lib/cn';

/** A titled group of fields inside a form card. Two columns from `sm` unless `columns={1}`. */
export function FormSection({ title, description, children, columns = 2, className }: { title?: string; description?: ReactNode; children: ReactNode; columns?: 1 | 2 | 3; className?: string }) {
    return (
        <section className={cn('flex flex-col gap-4', className)}>
            {title ? (
                <header>
                    <h3 className="text-[15px] font-semibold text-ink">{title}</h3>
                    {description ? <p className="mt-0.5 text-[13px] text-ink-3">{description}</p> : null}
                </header>
            ) : null}
            <div className={cn('grid gap-x-4 gap-y-4', columns >= 2 && 'sm:grid-cols-2', columns === 3 && 'lg:grid-cols-3')}>{children}</div>
        </section>
    );
}

/** Spans both grid columns (address, notes). */
export function FullRow({ children }: { children: ReactNode }) {
    return <div className="sm:col-span-full">{children}</div>;
}

/**
 * Sticky action bar at the bottom of a form page: primary action at the end (thumb reach), secondary before it.
 * On phones it floats above the bottom tab bar.
 */
export function FormActions({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <div className={cn('glass sticky bottom-[calc(env(safe-area-inset-bottom)+4.5rem)] z-10 -mx-4 mt-2 flex flex-col-reverse gap-2 border-t border-line px-4 py-3 sm:mx-0 sm:flex-row sm:justify-end sm:rounded-2xl sm:border sm:shadow-[var(--shadow-md)] md:bottom-4', className)}>
            {children}
        </div>
    );
}

/** `<Form onSubmit>` with preventDefault built in. */
export function Form({ onSubmit, children, className }: { onSubmit: () => void; children: ReactNode; className?: string }) {
    return (
        <form
            noValidate
            className={cn('flex flex-col gap-6', className)}
            onSubmit={(e: FormEvent) => {
                e.preventDefault();
                onSubmit();
            }}
        >
            {children}
        </form>
    );
}
