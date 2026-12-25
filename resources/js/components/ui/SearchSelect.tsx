import { forwardRef, useCallback, useEffect, useId, useLayoutEffect, useMemo, useRef, useState, type ChangeEvent, type CSSProperties, type KeyboardEvent, type ReactNode, type SelectHTMLAttributes } from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown, Search } from 'lucide-react';
import { Field, controlClass, describe, type FieldMeta } from '@/components/ui/Field';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';

export interface SelectOption {
    value: string;
    label: string;
    disabled?: boolean;
}

const normalise = (s: string) => s.toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '');

interface PickerProps {
    id: string;
    /** Accessible name of the list. */
    label: string;
    value: string;
    options: ReadonlyArray<SelectOption>;
    onPick: (value: string) => void;
    /** Text shown while nothing is chosen. */
    placeholder?: string;
    disabled?: boolean;
    required?: boolean;
    name?: string;
    className?: string;
    /** Extra attributes for the trigger (aria-*, data-*, title, autoFocus). */
    triggerProps?: Record<string, unknown>;
}

const GAP = 6;
const PANEL_MAX = 340;

/**
 * The searchable dropdown ("Select2" behaviour): a button that opens a list with a search box on top. The list is rendered in <body>
 * with fixed positioning, so modals, cards and scrolling tables never clip it; it flips above the field when there is no room below.
 * Keyboard: Enter / Space / Down (or just typing) opens; arrows, Home / End move; Enter picks; Escape closes.
 */
export const SelectPicker = forwardRef<HTMLButtonElement, PickerProps>(function SelectPicker(
    { id, label, value, options, onPick, placeholder, disabled, required, name, className, triggerProps },
    ref,
) {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [active, setActive] = useState(0);
    const [box, setBox] = useState<CSSProperties>({});
    const trigger = useRef<HTMLButtonElement | null>(null);
    const panel = useRef<HTMLDivElement>(null);
    const list = useRef<HTMLUListElement>(null);
    const listId = `${id}-list`;
    const current = options.find((o) => o.value === value);
    const shown = useMemo(() => {
        const q = normalise(text.trim());
        return q === '' ? options : options.filter((o) => normalise(o.label).includes(q));
    }, [options, text]);

    const place = useCallback(() => {
        const r = trigger.current?.getBoundingClientRect();
        if (!r) return;
        const below = window.innerHeight - r.bottom - GAP * 2;
        const above = r.top - GAP * 2;
        const up = below < 240 && above > below;
        const width = Math.min(Math.max(r.width, 220), window.innerWidth - 16);
        // line up with the start edge of the field, but never leave the screen
        const rtl = document.documentElement.dir === 'rtl';
        const left = Math.max(8, Math.min(rtl ? r.right - width : r.left, window.innerWidth - width - 8));
        setBox({ left, width, maxHeight: Math.min(PANEL_MAX, Math.max(160, up ? above : below)), ...(up ? { bottom: window.innerHeight - r.top + GAP } : { top: r.bottom + GAP }) });
    }, []);

    const show = (initial = '') => {
        if (disabled) return;
        setText(initial);
        setActive(initial ? 0 : Math.max(0, options.findIndex((o) => o.value === value)));
        place();
        setOpen(true);
    };
    const close = useCallback((refocus = true) => {
        setOpen(false);
        setText('');
        if (refocus) trigger.current?.focus({ preventScroll: true });
    }, []);
    const pick = (o: SelectOption | undefined) => {
        if (!o || o.disabled) return;
        if (o.value !== value) onPick(o.value);
        close();
    };

    useEffect(() => {
        if (!open) return;
        const outside = (e: PointerEvent) => {
            const n = e.target as Node;
            if (!panel.current?.contains(n) && !trigger.current?.contains(n)) close(false);
        };
        // follow the field while an ancestor scrolls; scrolling inside the list itself changes nothing
        const moved = (e: Event) => {
            if (!(e.target instanceof Node && panel.current?.contains(e.target))) place();
        };
        document.addEventListener('pointerdown', outside, true);
        window.addEventListener('scroll', moved, true);
        window.addEventListener('resize', place);
        return () => {
            document.removeEventListener('pointerdown', outside, true);
            window.removeEventListener('scroll', moved, true);
            window.removeEventListener('resize', place);
        };
    }, [open, close, place]);

    useLayoutEffect(() => {
        if (open) list.current?.querySelector('[data-active=true]')?.scrollIntoView({ block: 'nearest' });
    }, [open, active, shown]);

    const onTriggerKey = (e: KeyboardEvent<HTMLButtonElement>) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            show();
        } else if (e.key.length === 1 && e.key !== ' ' && !e.ctrlKey && !e.metaKey && !e.altKey) {
            e.preventDefault();
            show(e.key);
        }
    };
    const onSearchKey = (e: KeyboardEvent<HTMLInputElement>) => {
        const last = shown.length - 1;
        if (e.key === 'ArrowDown') { e.preventDefault(); setActive((i) => Math.min(i + 1, last)); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive((i) => Math.max(i - 1, 0)); }
        else if (e.key === 'Home') { e.preventDefault(); setActive(0); }
        else if (e.key === 'End') { e.preventDefault(); setActive(Math.max(0, last)); }
        else if (e.key === 'Enter') { e.preventDefault(); pick(shown[active]); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
        else if (e.key === 'Tab') { e.preventDefault(); close(); }
    };

    return (
        <div className="relative">
            <button
                {...triggerProps}
                ref={(el) => {
                    trigger.current = el;
                    if (typeof ref === 'function') ref(el);
                    else if (ref) ref.current = el;
                }}
                id={id}
                type="button"
                role="combobox"
                aria-haspopup="listbox"
                aria-expanded={open}
                aria-controls={open ? listId : undefined}
                aria-required={required || undefined}
                data-value={value}
                disabled={disabled}
                onClick={() => (open ? close() : show())}
                onKeyDown={onTriggerKey}
                className={cn(controlClass, 'block truncate pe-10 text-start', !current?.label && 'text-ink-3', className)}
            >
                {current?.label || placeholder || t('combo.choose')}
            </button>
            <ChevronDown className={cn('pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-ink-3 transition-transform', open && 'rotate-180')} aria-hidden />
            {name ? <input type="hidden" name={name} value={value} /> : null}
            {open ? createPortal(
                <div ref={panel} style={box} className="no-print glass anim-pop fixed z-[90] flex flex-col overflow-hidden rounded-[14px] shadow-[var(--shadow-lg)]">
                    <div className="relative shrink-0 border-b border-line p-1.5">
                        <Search className="pointer-events-none absolute start-4 top-1/2 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
                        <input
                            autoFocus
                            role="searchbox"
                            aria-label={`${t('combo.search')}: ${label}`}
                            aria-controls={listId}
                            aria-activedescendant={shown[active] ? `${id}-o-${active}` : undefined}
                            autoComplete="off"
                            value={text}
                            placeholder={t('combo.search')}
                            onChange={(e) => { setText(e.target.value); setActive(0); }}
                            onKeyDown={onSearchKey}
                            className="h-10 w-full rounded-[9px] bg-transparent ps-9 pe-3 text-[16px] text-ink outline-none placeholder:text-ink-3 lg:h-9 lg:text-sm"
                        />
                    </div>
                    <ul ref={list} id={listId} role="listbox" aria-label={label} className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-1.5">
                        {shown.map((o, i) => (
                            <li
                                key={o.value}
                                id={`${id}-o-${i}`}
                                role="option"
                                aria-selected={o.value === value}
                                aria-disabled={o.disabled || undefined}
                                data-active={i === active}
                                data-value={o.value}
                                onMouseMove={() => setActive(i)}
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => pick(o)}
                                className={cn(
                                    'flex min-h-11 cursor-pointer items-center gap-2.5 rounded-[9px] px-3 py-1.5 text-[15px] lg:min-h-9 lg:text-sm',
                                    i === active ? 'bg-accent-solid text-white' : 'text-ink',
                                    o.disabled && 'cursor-not-allowed opacity-45',
                                )}
                            >
                                <span className="min-w-0 flex-1 break-words">{o.label}</span>
                                {o.value === value ? <Check className="size-4 shrink-0" aria-hidden /> : null}
                            </li>
                        ))}
                        {shown.length === 0 ? <li role="presentation" className="px-3 py-2.5 text-[13px] text-ink-3">{t('combo.none')}</li> : null}
                    </ul>
                </div>,
                document.body,
            ) : null}
        </div>
    );
});

export interface SelectProps extends Omit<SelectHTMLAttributes<HTMLSelectElement>, 'value' | 'defaultValue' | 'multiple' | 'size'>, FieldMeta {
    value?: string | number | null;
    options: ReadonlyArray<SelectOption>;
    /** Adds an empty first option ("Choose..."). */
    placeholder?: string;
    fieldClassName?: string;
    hint?: ReactNode;
}

/** Labelled searchable dropdown. Keeps the native select contract: `value` + `onChange(e)` with `e.target.value`. */
export const Select = forwardRef<HTMLButtonElement, SelectProps>(function Select(
    { label, hint, error, options, placeholder, className, fieldClassName, id, required, hideLabel, labelAside, value, onChange, disabled, name, children: _children, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    const all = useMemo(() => (placeholder !== undefined ? [{ value: '', label: placeholder }, ...options] : options), [options, placeholder]);
    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required} hideLabel={hideLabel} labelAside={labelAside} className={fieldClassName}>
            <SelectPicker
                ref={ref}
                id={fieldId}
                label={label}
                value={value === null || value === undefined ? '' : String(value)}
                options={all}
                placeholder={placeholder}
                disabled={disabled}
                required={required}
                name={name}
                className={className}
                triggerProps={{ ...rest, ...describe(fieldId, error, hint) }}
                onPick={(v) => onChange?.({ target: { value: v, name, id: fieldId }, currentTarget: { value: v, name, id: fieldId } } as unknown as ChangeEvent<HTMLSelectElement>)}
            />
        </Field>
    );
});
