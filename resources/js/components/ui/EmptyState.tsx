import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/cn';

interface Props {
    icon?: LucideIcon;
    title: string;
    description?: ReactNode;
    action?: ReactNode;
    className?: string;
    compact?: boolean;
}

/** Friendly empty/zero state: icon, one sentence, one clear action. */
export function EmptyState({ icon: Icon, title, description, action, className, compact }: Props) {
    return (
        <div className={cn('flex flex-col items-center text-center', compact ? 'gap-2 px-4 py-8' : 'gap-3 px-6 py-14', className)}>
            {Icon ? (
                <div className="grid size-14 place-items-center rounded-2xl bg-active text-ink-3">
                    <Icon className="size-7" strokeWidth={1.6} aria-hidden />
                </div>
            ) : null}
            <p className="text-[17px] font-semibold text-ink">{title}</p>
            {description ? <p className="max-w-sm text-[14px] text-ink-3">{description}</p> : null}
            {action ? <div className="mt-2 flex flex-wrap justify-center gap-2">{action}</div> : null}
        </div>
    );
}
