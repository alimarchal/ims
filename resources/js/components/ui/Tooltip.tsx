import { useId, type ReactElement, type ReactNode, cloneElement } from 'react';
import { cn } from '@/lib/cn';

interface Props {
    content: ReactNode;
    /** One focusable element (button, link). */
    children: ReactElement<{ 'aria-describedby'?: string }>;
    side?: 'top' | 'bottom';
    className?: string;
}

/** CSS-only tooltip on hover and keyboard focus (no positioning library). Keep the text short; never put essential info only here. */
export function Tooltip({ content, children, side = 'top', className }: Props) {
    const id = useId();
    return (
        <span className={cn('group/tt relative inline-flex', className)}>
            {cloneElement(children, { 'aria-describedby': id })}
            <span
                id={id}
                role="tooltip"
                className={cn(
                    'glass pointer-events-none absolute start-1/2 z-50 w-max max-w-60 -translate-x-1/2 rounded-lg px-2.5 py-1.5 text-[12px] font-medium text-ink opacity-0 shadow-[var(--shadow-md)] transition duration-150 rtl:translate-x-1/2',
                    'group-hover/tt:opacity-100 group-has-[:focus-visible]/tt:opacity-100',
                    side === 'top' ? 'bottom-full mb-2' : 'top-full mt-2',
                )}
            >
                {content}
            </span>
        </span>
    );
}
