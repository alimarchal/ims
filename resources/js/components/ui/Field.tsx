import { forwardRef, useId, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { ChevronDown } from 'lucide-react';
import { cn } from '@/lib/cn';

/** Base look of every text-like control (inputs, selects, comboboxes). 44 px on phones, 40 px on desktop. */
export const controlClass =
    'h-11 w-full rounded-[11px] bg-surface px-3.5 text-[16px] text-ink placeholder:text-ink-3 shadow-[0_0_0_1px_var(--border-strong)] transition duration-150 outline-none focus:shadow-[0_0_0_1px_var(--accent-solid),var(--ring)] disabled:cursor-not-allowed disabled:opacity-50 aria-[invalid=true]:shadow-[0_0_0_1px_var(--danger)] lg:h-10 lg:rounded-[10px] lg:text-sm lg:pointer-coarse:h-11';

export interface FieldMeta {
    label: string;
    hint?: ReactNode;
    /** Validation message (Laravel 422 / Inertia errors). */
    error?: string;
    required?: boolean;
    /** Visually hide the label (still announced). */
    hideLabel?: boolean;
    /** Text after the label, e.g. "(optional)". */
    labelAside?: ReactNode;
}

interface FieldProps extends FieldMeta {
    /** id of the control; the label points at it. */
    id: string;
    children: ReactNode;
    className?: string;
}

/** Label + control slot + hint/error. Every form control in the kit is built on this. */
export function Field({ label, hint, error, required, hideLabel, labelAside, id, children, className }: FieldProps) {
    return (
        <div className={cn('flex min-w-0 flex-col gap-1.5', className)}>
            <label htmlFor={id} className={cn('flex items-baseline gap-1 text-[13px] font-medium text-ink-2', hideLabel && 'sr-only')}>
                <span>{label}</span>
                {required ? (
                    <span className="text-danger" aria-hidden>
                        *
                    </span>
                ) : null}
                {labelAside ? <span className="ms-auto text-[12px] font-normal text-ink-3">{labelAside}</span> : null}
            </label>
            {children}
            {error ? (
                <p id={`${id}-error`} role="alert" className="text-[12px] text-danger">
                    {error}
                </p>
            ) : hint ? (
                <p id={`${id}-hint`} className="text-[12px] text-ink-3">
                    {hint}
                </p>
            ) : null}
        </div>
    );
}

/** aria props wiring a control to its Field message. */
export function describe(id: string, error?: string, hint?: ReactNode): { 'aria-invalid'?: true; 'aria-describedby'?: string } {
    return {
        'aria-invalid': error ? true : undefined,
        'aria-describedby': error ? `${id}-error` : hint ? `${id}-hint` : undefined,
    };
}

export interface InputProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'prefix'>, FieldMeta {
    /** Icon or text inside the start edge. */
    leading?: ReactNode;
    /** Icon, unit or button inside the end edge. */
    trailing?: ReactNode;
    fieldClassName?: string;
}

export const Input = forwardRef<HTMLInputElement, InputProps>(function Input(
    { label, hint, error, className, fieldClassName, id, required, hideLabel, labelAside, leading, trailing, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required} hideLabel={hideLabel} labelAside={labelAside} className={fieldClassName}>
            <div className="relative">
                {leading ? <span className="pointer-events-none absolute start-3 top-1/2 flex -translate-y-1/2 items-center text-ink-3">{leading}</span> : null}
                <input
                    ref={ref}
                    id={fieldId}
                    required={required}
                    {...describe(fieldId, error, hint)}
                    className={cn(controlClass, leading ? 'ps-10' : null, trailing ? 'pe-11' : null, className)}
                    {...rest}
                />
                {trailing ? <span className="absolute end-2 top-1/2 flex -translate-y-1/2 items-center text-ink-3">{trailing}</span> : null}
            </div>
        </Field>
    );
});

export interface SelectOption {
    value: string;
    label: string;
    disabled?: boolean;
}

export interface SelectProps extends SelectHTMLAttributes<HTMLSelectElement>, FieldMeta {
    options: ReadonlyArray<SelectOption>;
    /** Adds an empty first option ("Choose..."). */
    placeholder?: string;
    fieldClassName?: string;
}

/** Native select (best on phones, works offline, accessible), styled. */
export const Select = forwardRef<HTMLSelectElement, SelectProps>(function Select(
    { label, hint, error, options, placeholder, className, fieldClassName, id, required, hideLabel, labelAside, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required} hideLabel={hideLabel} labelAside={labelAside} className={fieldClassName}>
            <div className="relative">
                <select ref={ref} id={fieldId} required={required} {...describe(fieldId, error, hint)} className={cn(controlClass, 'appearance-none pe-10', className)} {...rest}>
                    {placeholder !== undefined ? <option value="">{placeholder}</option> : null}
                    {options.map((o) => (
                        <option key={o.value} value={o.value} disabled={o.disabled}>
                            {o.label}
                        </option>
                    ))}
                </select>
                <ChevronDown className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
            </div>
        </Field>
    );
});

export interface TextareaProps extends TextareaHTMLAttributes<HTMLTextAreaElement>, FieldMeta {
    fieldClassName?: string;
}

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaProps>(function Textarea(
    { label, hint, error, className, fieldClassName, id, required, hideLabel, labelAside, rows = 3, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required} hideLabel={hideLabel} labelAside={labelAside} className={fieldClassName}>
            <textarea ref={ref} id={fieldId} rows={rows} required={required} {...describe(fieldId, error, hint)} className={cn(controlClass, 'h-auto min-h-24 py-2.5 leading-snug lg:h-auto', className)} {...rest} />
        </Field>
    );
});

export interface CheckboxProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> {
    label: ReactNode;
    hint?: ReactNode;
    error?: string;
}

export const Checkbox = forwardRef<HTMLInputElement, CheckboxProps>(function Checkbox({ label, hint, error, className, id, ...rest }, ref) {
    const auto = useId();
    const fieldId = id ?? auto;
    return (
        <div className={cn('flex flex-col gap-0.5', className)}>
            <label htmlFor={fieldId} className="inline-flex min-h-11 cursor-pointer items-center gap-3 text-[15px] text-ink lg:min-h-7 lg:text-sm lg:pointer-coarse:min-h-11">
                <input
                    ref={ref}
                    id={fieldId}
                    type="checkbox"
                    {...describe(fieldId, error, hint)}
                    className="size-5 shrink-0 cursor-pointer rounded-[6px] accent-[var(--accent-solid)] lg:size-[18px]"
                    {...rest}
                />
                <span className="min-w-0">{label}</span>
            </label>
            {error ? (
                <p id={`${fieldId}-error`} role="alert" className="ms-8 text-[12px] text-danger">
                    {error}
                </p>
            ) : hint ? (
                <p id={`${fieldId}-hint`} className="ms-8 text-[12px] text-ink-3">
                    {hint}
                </p>
            ) : null}
        </div>
    );
});

interface SwitchProps {
    checked: boolean;
    onChange: (v: boolean) => void;
    /** Accessible name; rendered as visible text unless `hideLabel`. */
    label: string;
    description?: string;
    hideLabel?: boolean;
    disabled?: boolean;
    id?: string;
}

/** iOS-style switch. With a visible label it renders as a full settings row. */
export function Switch({ checked, onChange, label, description, hideLabel, disabled, id }: SwitchProps) {
    const auto = useId();
    const sid = id ?? auto;
    const control = (
        <button
            id={sid}
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={hideLabel ? label : undefined}
            aria-labelledby={hideLabel ? undefined : `${sid}-l`}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className={cn(
                'relative inline-flex h-[31px] w-[51px] shrink-0 items-center rounded-full transition-colors duration-200 disabled:opacity-45',
                checked ? 'bg-success-solid' : 'bg-[var(--border-strong)]',
            )}
        >
            <span
                className={cn(
                    'inline-block size-[27px] rounded-full bg-white shadow-[0_2px_6px_rgb(0_0_0/0.2)] transition-transform duration-200 [transition-timing-function:var(--ease-spring)]',
                    checked ? 'translate-x-[22px] rtl:-translate-x-[22px]' : 'translate-x-[2px] rtl:-translate-x-[2px]',
                )}
            />
        </button>
    );
    if (hideLabel) return control;
    return (
        <div className="flex items-center justify-between gap-4">
            <div className="min-w-0">
                <p id={`${sid}-l`} className="text-[15px] text-ink lg:text-sm">
                    {label}
                </p>
                {description ? <p className="text-[12px] text-ink-3">{description}</p> : null}
            </div>
            {control}
        </div>
    );
}

export interface ChoiceOption {
    value: string;
    label: ReactNode;
    description?: ReactNode;
    icon?: ReactNode;
    disabled?: boolean;
}

interface RadioGroupProps {
    label: string;
    value: string;
    onChange: (v: string) => void;
    options: ReadonlyArray<ChoiceOption>;
    /** `list` = classic radios; `cards` = big tappable tiles (best for non-technical users: pace plan, payment method). */
    variant?: 'list' | 'cards';
    columns?: 1 | 2 | 3 | 4;
    error?: string;
    hint?: ReactNode;
    required?: boolean;
    name?: string;
}

export function RadioGroup({ label, value, onChange, options, variant = 'list', columns = 2, error, hint, required, name }: RadioGroupProps) {
    const auto = useId();
    const group = name ?? auto;
    return (
        <fieldset className="flex min-w-0 flex-col gap-2" aria-invalid={error ? true : undefined}>
            <legend className="mb-1.5 text-[13px] font-medium text-ink-2">
                {label}
                {required ? <span className="ms-1 text-danger" aria-hidden>*</span> : null}
            </legend>
            <div
                className={cn(
                    variant === 'cards' ? 'grid gap-2.5' : 'flex flex-col gap-1',
                    variant === 'cards' && columns >= 2 && 'sm:grid-cols-2',
                    variant === 'cards' && columns >= 3 && 'lg:grid-cols-3',
                    variant === 'cards' && columns >= 4 && 'xl:grid-cols-4',
                )}
            >
                {options.map((o) => {
                    const checked = o.value === value;
                    return (
                        <label
                            key={o.value}
                            className={cn(
                                'relative flex cursor-pointer items-start gap-3 transition',
                                variant === 'cards'
                                    ? cn('rounded-xl p-3.5 shadow-[0_0_0_1px_var(--border-strong)]', checked ? 'bg-accent-soft shadow-[0_0_0_2px_var(--accent-solid)]' : 'bg-surface hover:bg-hover')
                                    : 'min-h-9 items-center py-0.5',
                                o.disabled && 'pointer-events-none opacity-45',
                            )}
                        >
                            <input
                                type="radio"
                                name={group}
                                value={o.value}
                                checked={checked}
                                disabled={o.disabled}
                                onChange={() => onChange(o.value)}
                                className={cn('size-5 shrink-0 cursor-pointer accent-[var(--accent-solid)] lg:size-[18px]', variant === 'cards' && 'mt-0.5')}
                            />
                            {o.icon ? <span className="mt-0.5 shrink-0 text-ink-2">{o.icon}</span> : null}
                            <span className="min-w-0">
                                <span className="block text-[15px] font-medium text-ink lg:text-sm">{o.label}</span>
                                {o.description ? <span className="block text-[12px] text-ink-3">{o.description}</span> : null}
                            </span>
                        </label>
                    );
                })}
            </div>
            {error ? (
                <p role="alert" className="text-[12px] text-danger">
                    {error}
                </p>
            ) : hint ? (
                <p className="text-[12px] text-ink-3">{hint}</p>
            ) : null}
        </fieldset>
    );
}

interface SegmentedProps<V extends string> {
    label: string;
    value: V;
    onChange: (v: V) => void;
    options: ReadonlyArray<{ value: V; label: ReactNode; icon?: ReactNode }>;
    size?: 'sm' | 'md';
    className?: string;
}

/** Apple segmented control (2-5 short choices: view mode, period, theme). */
export function SegmentedControl<V extends string>({ label, value, onChange, options, size = 'md', className }: SegmentedProps<V>) {
    return (
        <div role="radiogroup" aria-label={label} className={cn('inline-flex rounded-[10px] bg-active p-0.5', className)}>
            {options.map((o) => {
                const on = o.value === value;
                return (
                    <button
                        key={o.value}
                        type="button"
                        role="radio"
                        aria-checked={on}
                        onClick={() => onChange(o.value)}
                        className={cn(
                            'inline-flex flex-1 items-center justify-center gap-1.5 rounded-[8px] px-3 font-medium whitespace-nowrap transition duration-150',
                            size === 'sm' ? 'h-7 text-[12px]' : 'h-9 text-[13px] lg:h-8',
                            on ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.12),0_0_0_0.5px_rgb(0_0_0/0.04)] dark:bg-surface-3' : 'text-ink-2 hover:text-ink',
                        )}
                    >
                        {o.icon}
                        {o.label}
                    </button>
                );
            })}
        </div>
    );
}
