import { useId, useRef, type KeyboardEvent, type ReactNode } from 'react';
import { cn } from '@/lib/cn';

export interface TabDef<K extends string = string> {
    key: K;
    label: ReactNode;
    count?: number;
    icon?: ReactNode;
    disabled?: boolean;
}

interface TabsProps<K extends string> {
    tabs: ReadonlyArray<TabDef<K>>;
    value: K;
    onChange: (key: K) => void;
    label: string;
    /** `underline` (page sections) or `pill` (segmented, inside cards). */
    variant?: 'underline' | 'pill';
    className?: string;
}

/** Accessible tablist (arrow keys, Home/End). Scrolls horizontally on phones instead of wrapping. */
export function Tabs<K extends string>({ tabs, value, onChange, label, variant = 'underline', className }: TabsProps<K>) {
    const id = useId();
    const list = useRef<HTMLDivElement>(null);
    const onKey = (e: KeyboardEvent) => {
        const enabled = tabs.filter((t) => !t.disabled);
        const i = enabled.findIndex((t) => t.key === value);
        const rtl = document.documentElement.dir === 'rtl';
        let next: TabDef<K> | undefined;
        if (e.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) next = enabled[(i + 1) % enabled.length];
        else if (e.key === (rtl ? 'ArrowRight' : 'ArrowLeft')) next = enabled[(i - 1 + enabled.length) % enabled.length];
        else if (e.key === 'Home') next = enabled[0];
        else if (e.key === 'End') next = enabled[enabled.length - 1];
        if (!next) return;
        e.preventDefault();
        onChange(next.key);
        list.current?.querySelector<HTMLElement>(`[data-key="${next.key}"]`)?.focus();
    };
    return (
        <div
            ref={list}
            role="tablist"
            aria-label={label}
            onKeyDown={onKey}
            className={cn(
                'scrollbar-none flex max-w-full overflow-x-auto',
                variant === 'underline' ? 'gap-5 border-b border-line' : 'gap-1 rounded-[11px] bg-active p-1',
                className,
            )}
        >
            {tabs.map((tab) => {
                const on = tab.key === value;
                return (
                    <button
                        key={tab.key}
                        id={`${id}-${tab.key}`}
                        data-key={tab.key}
                        type="button"
                        role="tab"
                        aria-selected={on}
                        tabIndex={on ? 0 : -1}
                        disabled={tab.disabled}
                        onClick={() => onChange(tab.key)}
                        className={cn(
                            'inline-flex shrink-0 items-center gap-1.5 font-medium whitespace-nowrap transition disabled:opacity-40',
                            variant === 'underline'
                                ? cn('-mb-px h-11 border-b-2 text-[14px]', on ? 'border-accent-solid text-ink' : 'border-transparent text-ink-3 hover:text-ink')
                                : cn('h-9 rounded-[8px] px-3.5 text-[13px] lg:h-8', on ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.12)] dark:bg-surface-3' : 'text-ink-2 hover:text-ink'),
                        )}
                    >
                        {tab.icon}
                        {tab.label}
                        {tab.count !== undefined ? <span className="rounded-full bg-active px-1.5 text-[11px] text-ink-2 tabular-nums">{tab.count}</span> : null}
                    </button>
                );
            })}
        </div>
    );
}
