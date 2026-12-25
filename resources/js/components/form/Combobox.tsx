import { useEffect, useId, useLayoutEffect, useMemo, useRef, useState, type CSSProperties, type KeyboardEvent, type ReactNode, type RefObject } from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown, Loader2, Search, X } from 'lucide-react';
import { Field, controlClass, describe } from '@/components/ui/Field';
import { api } from '@/lib/http';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/cn';

export interface ComboOption {
    value: string;
    label: string;
    description?: string;
    disabled?: boolean;
}

/** Backwards-compatible names (ported pages). */
export type AsyncOption = ComboOption;
export type AsyncLoader = (query: string, signal: AbortSignal) => Promise<ComboOption[]>;

/** Loader for any `GET url?q=term&limit=15` endpoint returning `{ data: R[] }`. */
export function endpointLoader<R>(url: string, map: (row: R) => ComboOption, opts: { param?: string; limit?: number; extra?: Record<string, string> } = {}): AsyncLoader {
    return async (q, signal) => {
        const res = await api.get<{ data: R[] }>(url, { [opts.param ?? 'q']: q, limit: opts.limit ?? 15, ...opts.extra }, signal);
        return res.data.map(map);
    };
}

/** Client-side filter over a static list (diacritic/case-insensitive, matches label and description). */
export function staticLoader(options: ReadonlyArray<ComboOption>): AsyncLoader {
    const norm = (s: string) => s.toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '');
    return (q) => {
        const n = norm(q.trim());
        return Promise.resolve(n === '' ? [...options] : options.filter((o) => norm(`${o.label} ${o.description ?? ''}`).includes(n)));
    };
}

/** Shared listbox behaviour: debounced loading, stale-request cancel, keyboard (arrows, Home/End, Enter, Escape). */
function useListbox(loader: AsyncLoader, open: boolean, text: string, minChars: number) {
    const [options, setOptions] = useState<ComboOption[]>([]);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState(0);
    useEffect(() => {
        if (!open || text.trim().length < minChars) {
            setOptions([]);
            setBusy(false);
            return;
        }
        const ac = new AbortController();
        setBusy(true);
        const timer = window.setTimeout(
            () => {
                loader(text.trim(), ac.signal)
                    .then((o) => {
                        setOptions(o);
                        setFailed(false);
                        setActive(0);
                        setBusy(false);
                    })
                    .catch((e: unknown) => {
                        if (e instanceof DOMException && e.name === 'AbortError') return;
                        setFailed(true);
                        setBusy(false);
                    });
            },
            minChars === 0 && text === '' ? 0 : 220,
        );
        return () => {
            window.clearTimeout(timer);
            ac.abort();
        };
    }, [text, open, loader, minChars]);
    return { options, busy, failed, active, setActive };
}

/** Keep the keyboard-highlighted option inside the scrolled panel. */
function useFollowActive(panel: RefObject<HTMLElement | null>, id: string, active: number, open: boolean) {
    useEffect(() => {
        if (open) panel.current?.querySelector(`[id="${id}-o-${active}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [panel, id, active, open]);
}

function useOutside(ref: RefObject<HTMLElement | null>, panel: RefObject<HTMLElement | null>, open: boolean, close: () => void) {
    useEffect(() => {
        if (!open) return;
        const onDown = (e: PointerEvent) => {
            const n = e.target as Node;
            if (ref.current && !ref.current.contains(n) && !panel.current?.contains(n)) close();
        };
        document.addEventListener('pointerdown', onDown, true);
        return () => document.removeEventListener('pointerdown', onDown, true);
    }, [open, close, ref, panel]);
}

const GAP = 6;
const PANEL_MAX = 288;

/**
 * The result panel, like ui/SearchSelect: rendered in <body> with fixed positioning so modals, cards and scrolling tables never clip it;
 * it follows the field while things scroll or the field grows (chips) and flips above it when there is no room below.
 */
function FloatingPanel({ anchor, panel, children, ...rest }: { anchor: RefObject<HTMLElement | null>; panel: RefObject<HTMLDivElement | null>; children: ReactNode; id?: string; role?: string; 'aria-label'?: string; 'aria-multiselectable'?: boolean }) {
    const [box, setBox] = useState<CSSProperties>({ visibility: 'hidden' });
    useLayoutEffect(() => {
        const place = () => {
            const r = anchor.current?.getBoundingClientRect();
            if (!r) return;
            const below = window.innerHeight - r.bottom - GAP * 2;
            const above = r.top - GAP * 2;
            const up = below < 240 && above > below;
            const width = Math.min(Math.max(r.width, 220), window.innerWidth - 16);
            const rtl = document.documentElement.dir === 'rtl';
            const left = Math.max(8, Math.min(rtl ? r.right - width : r.left, window.innerWidth - width - 8));
            setBox({ left, width, maxHeight: Math.min(PANEL_MAX, Math.max(160, up ? above : below)), ...(up ? { bottom: window.innerHeight - r.top + GAP } : { top: r.bottom + GAP }) });
        };
        place();
        const moved = (e: Event) => {
            if (!(e.target instanceof Node && panel.current?.contains(e.target))) place();
        };
        const grown = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(place);
        if (anchor.current) grown?.observe(anchor.current);
        window.addEventListener('scroll', moved, true);
        window.addEventListener('resize', place);
        return () => {
            grown?.disconnect();
            window.removeEventListener('scroll', moved, true);
            window.removeEventListener('resize', place);
        };
    }, [anchor, panel]);
    return createPortal(
        <div ref={panel} style={box} {...rest} className="no-print glass anim-pop fixed z-[90] overflow-auto overscroll-contain rounded-[14px] p-1.5 shadow-[var(--shadow-lg)]">
            {children}
        </div>,
        document.body,
    );
}

function OptionRow({ o, active, selected, id, onPick, onHover }: { o: ComboOption; active: boolean; selected: boolean; id: string; onPick: () => void; onHover: () => void }) {
    return (
        <li
            id={id}
            role="option"
            aria-selected={selected}
            aria-disabled={o.disabled || undefined}
            onMouseMove={onHover}
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => !o.disabled && onPick()}
            className={cn(
                'flex min-h-11 cursor-pointer items-center gap-2.5 rounded-[9px] px-3 py-1.5 text-[15px] lg:min-h-9 lg:text-sm',
                active ? 'bg-accent-solid text-white' : 'text-ink',
                o.disabled && 'cursor-not-allowed opacity-45',
            )}
        >
            <span className="min-w-0 flex-1">
                <span className="block truncate">{o.label}</span>
                {o.description ? <span className={cn('block truncate text-[12px]', active ? 'text-white/80' : 'text-ink-3')}>{o.description}</span> : null}
            </span>
            {selected ? <Check className="size-4 shrink-0" aria-hidden /> : null}
        </li>
    );
}

interface ComboboxProps {
    label: string;
    value: ComboOption | null;
    onChange: (option: ComboOption | null) => void;
    /** Static list (searchable, opens on focus) ... */
    options?: ReadonlyArray<ComboOption>;
    /** ... or a server loader (typeahead). */
    loader?: AsyncLoader;
    placeholder?: string;
    hint?: ReactNode;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    /** Characters before searching (default: 0 for static lists, 2 for loaders). */
    minChars?: number;
    id?: string;
    /** Footer action in the result list, e.g. "Register new student". */
    footerAction?: { label: string; onClick: () => void };
    clearable?: boolean;
}

/**
 * Accessible combobox (ARIA 1.2 pattern) for static lists and async server search. Keyboard: Down opens, arrows move, Enter picks,
 * Escape closes. Use `AsyncSelect` (same component) for typeahead against an endpoint.
 */
export function Combobox({ label, value, onChange, options, loader, placeholder, hint, error, required, disabled, minChars, id, footerAction, clearable = true }: ComboboxProps) {
    const auto = useId();
    const fieldId = id ?? auto;
    const listId = `${fieldId}-list`;
    const [text, setText] = useState('');
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(false);
    const root = useRef<HTMLDivElement>(null);
    const input = useRef<HTMLInputElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const source = useMemo(() => loader ?? staticLoader(options ?? []), [loader, options]);
    const min = minChars ?? (loader ? 2 : 0);
    const lb = useListbox(source, open, text, min);
    useFollowActive(panel, fieldId, lb.active, open);
    useOutside(root, panel, open, () => {
        setOpen(false);
        setEditing(false);
    });

    const choose = (o: ComboOption) => {
        onChange(o);
        setText('');
        setOpen(false);
        setEditing(false);
    };

    const onKey = (e: KeyboardEvent<HTMLInputElement>) => {
        const n = lb.options.length;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!open) setOpen(true);
            else lb.setActive((i) => Math.min(i + 1, n - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            lb.setActive((i) => Math.max(i - 1, 0));
        } else if (e.key === 'Home' && open) {
            lb.setActive(0);
        } else if (e.key === 'End' && open) {
            lb.setActive(n - 1);
        } else if (e.key === 'Enter' && open && lb.options[lb.active]) {
            e.preventDefault();
            const o = lb.options[lb.active];
            if (o && !o.disabled) choose(o);
        } else if (e.key === 'Escape' && open) {
            e.stopPropagation();
            setOpen(false);
            setEditing(false);
        } else if (e.key === 'Tab' && open) {
            // the panel lives in <body>: hand focus to its footer action by hand, otherwise close it
            const action = e.shiftKey ? null : panel.current?.querySelector('button');
            if (action) {
                e.preventDefault();
                action.focus();
            } else setOpen(false);
        }
    };

    const showValue = value && !editing;
    const tooShort = text.trim().length < min;

    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required}>
            <div ref={root} className="relative">
                <Search className="pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
                <input
                    ref={input}
                    id={fieldId}
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={open && lb.options[lb.active] ? `${fieldId}-o-${lb.active}` : undefined}
                    autoComplete="off"
                    disabled={disabled}
                    required={required && !value}
                    placeholder={showValue ? undefined : (placeholder ?? (loader ? t('combo.typeToSearch') : t('combo.choose')))}
                    value={showValue ? value.label : text}
                    onChange={(e) => {
                        setEditing(true);
                        setText(e.target.value);
                        setOpen(true);
                    }}
                    onClick={() => setOpen(true)}
                    onKeyDown={onKey}
                    {...describe(fieldId, error, hint)}
                    className={cn(controlClass, 'ps-10 pe-16', showValue && 'font-medium')}
                />
                <span className="absolute end-2 top-1/2 flex -translate-y-1/2 items-center gap-0.5">
                    {lb.busy ? <Loader2 className="size-4 animate-spin text-ink-3" aria-hidden /> : null}
                    {value && clearable && !disabled ? (
                        <button
                            type="button"
                            onClick={() => {
                                onChange(null);
                                setText('');
                                input.current?.focus();
                            }}
                            aria-label={t('common.clear')}
                            className="grid size-7 place-items-center rounded-full text-ink-3 hover:bg-hover hover:text-ink"
                        >
                            <X className="size-3.5" aria-hidden />
                        </button>
                    ) : null}
                    {!loader ? <ChevronDown className="me-1 size-4 text-ink-3" aria-hidden /> : null}
                </span>
                {open ? (
                    <FloatingPanel anchor={root} panel={panel}>
                        {lb.options.length > 0 ? (
                            <ul id={listId} role="listbox" aria-label={label}>
                                {lb.options.map((o, i) => (
                                    <OptionRow key={o.value} o={o} id={`${fieldId}-o-${i}`} active={i === lb.active} selected={o.value === value?.value} onPick={() => choose(o)} onHover={() => lb.setActive(i)} />
                                ))}
                            </ul>
                        ) : (
                            <p id={listId} role="status" className="px-3 py-2.5 text-[13px] text-ink-3">
                                {tooShort ? t('combo.minChars', { n: min }) : lb.failed ? t('common.loadError') : lb.busy ? t('common.loading') : t('combo.none')}
                            </p>
                        )}
                        {footerAction ? <FooterAction action={footerAction} onDone={() => setOpen(false)} /> : null}
                    </FloatingPanel>
                ) : null}
            </div>
        </Field>
    );
}

function FooterAction({ action, onDone }: { action: { label: string; onClick: () => void }; onDone: () => void }) {
    return (
        <div role="presentation" className="mt-1 border-t border-line pt-1">
            <button
                type="button"
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                    onDone();
                    action.onClick();
                }}
                className="min-h-10 w-full rounded-[9px] px-3 text-start text-[14px] font-medium text-accent hover:bg-hover"
            >
                {action.label}
            </button>
        </div>
    );
}

/** Typeahead against the server. Same component as Combobox with a required loader. */
export function AsyncSelect(props: Omit<ComboboxProps, 'options' | 'loader'> & { loader: AsyncLoader }) {
    return <Combobox {...props} />;
}

interface MultiSelectProps {
    label: string;
    value: ReadonlyArray<string>;
    onChange: (values: string[]) => void;
    options: ReadonlyArray<ComboOption>;
    placeholder?: string;
    hint?: ReactNode;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    id?: string;
    /** Show "Select all / Clear" actions (default true when > 5 options). */
    bulk?: boolean;
    max?: number;
}

/** Multi-select with removable chips and a searchable checklist (keyboard: arrows + Enter/Space toggle, Backspace removes last chip). */
export function MultiSelect({ label, value, onChange, options, placeholder, hint, error, required, disabled, id, bulk, max }: MultiSelectProps) {
    const auto = useId();
    const fieldId = id ?? auto;
    const listId = `${fieldId}-list`;
    const [text, setText] = useState('');
    const [open, setOpen] = useState(false);
    const root = useRef<HTMLDivElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const source = useMemo(() => staticLoader(options), [options]);
    const lb = useListbox(source, open, text, 0);
    useFollowActive(panel, fieldId, lb.active, open);
    useOutside(root, panel, open, () => setOpen(false));
    const chosen = new Set(value);
    const byValue = new Map(options.map((o) => [o.value, o]));
    const full = max !== undefined && value.length >= max;

    const toggle = (v: string) => {
        if (chosen.has(v)) onChange(value.filter((x) => x !== v));
        else if (!full) onChange([...value, v]);
    };

    const onKey = (e: KeyboardEvent<HTMLInputElement>) => {
        const n = lb.options.length;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!open) setOpen(true);
            else lb.setActive((i) => Math.min(i + 1, n - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            lb.setActive((i) => Math.max(i - 1, 0));
        } else if ((e.key === 'Enter' || (e.key === ' ' && text === '')) && open && lb.options[lb.active]) {
            e.preventDefault();
            toggle(lb.options[lb.active]?.value ?? '');
        } else if (e.key === 'Backspace' && text === '' && value.length) {
            onChange(value.slice(0, -1));
        } else if (e.key === 'Escape' && open) {
            e.stopPropagation();
            setOpen(false);
        } else if (e.key === 'Tab') {
            setOpen(false);
        }
    };

    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required} labelAside={value.length ? t('multi.selected', { n: value.length }) : undefined}>
            <div ref={root} className="relative">
                <div
                    className={cn(controlClass, 'flex h-auto min-h-11 flex-wrap items-center gap-1.5 py-1.5 lg:h-auto lg:min-h-10', disabled && 'opacity-50')}
                    onClick={() => !disabled && setOpen(true)}
                >
                    {value.map((v) => (
                        <span key={v} className="inline-flex h-7 max-w-full items-center gap-1 rounded-full bg-accent-soft ps-2.5 pe-1 text-[13px] font-medium text-accent">
                            <span className="truncate">{byValue.get(v)?.label ?? v}</span>
                            <button
                                type="button"
                                disabled={disabled}
                                onClick={(e) => {
                                    e.stopPropagation();
                                    toggle(v);
                                }}
                                aria-label={t('filters.remove', { name: byValue.get(v)?.label ?? v })}
                                className="grid size-5 place-items-center rounded-full hover:bg-accent/15"
                            >
                                <X className="size-3" aria-hidden />
                            </button>
                        </span>
                    ))}
                    <input
                        id={fieldId}
                        role="combobox"
                        aria-expanded={open}
                        aria-controls={listId}
                        aria-autocomplete="list"
                        aria-activedescendant={open && lb.options[lb.active] ? `${fieldId}-o-${lb.active}` : undefined}
                        autoComplete="off"
                        disabled={disabled}
                        placeholder={value.length ? '' : (placeholder ?? t('combo.choose'))}
                        value={text}
                        onChange={(e) => {
                            setText(e.target.value);
                            setOpen(true);
                        }}
                        onKeyDown={onKey}
                        {...describe(fieldId, error, hint)}
                        className="h-7 min-w-20 flex-1 bg-transparent text-ink outline-none placeholder:text-ink-3"
                    />
                </div>
                {open ? (
                    <FloatingPanel anchor={root} panel={panel}>
                        {(bulk ?? options.length > 5) ? (
                            <div className="mb-1 flex items-center justify-between gap-2 border-b border-line px-2 pb-1.5">
                                <button type="button" onMouseDown={(e) => e.preventDefault()} onClick={() => onChange(options.filter((o) => !o.disabled).map((o) => o.value).slice(0, max))} className="rounded-md px-1.5 py-1 text-[12px] font-semibold text-accent hover:bg-hover">
                                    {t('multi.all')}
                                </button>
                                <button type="button" onMouseDown={(e) => e.preventDefault()} onClick={() => onChange([])} className="rounded-md px-1.5 py-1 text-[12px] font-semibold text-ink-2 hover:bg-hover">
                                    {t('common.clear')}
                                </button>
                            </div>
                        ) : null}
                        {lb.options.length ? (
                            <ul id={listId} role="listbox" aria-multiselectable="true" aria-label={label}>
                                {lb.options.map((o, i) => (
                                    <OptionRow
                                        key={o.value}
                                        o={{ ...o, disabled: o.disabled || (full && !chosen.has(o.value)) }}
                                        id={`${fieldId}-o-${i}`}
                                        active={i === lb.active}
                                        selected={chosen.has(o.value)}
                                        onPick={() => toggle(o.value)}
                                        onHover={() => lb.setActive(i)}
                                    />
                                ))}
                            </ul>
                        ) : (
                            <p id={listId} role="status" className="px-3 py-2.5 text-[13px] text-ink-3">
                                {t('combo.none')}
                            </p>
                        )}
                    </FloatingPanel>
                ) : null}
            </div>
        </Field>
    );
}
