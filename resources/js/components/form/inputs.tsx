import { forwardRef, useId, useState, type InputHTMLAttributes } from 'react';
import { Field, Input, controlClass, describe, type FieldMeta } from '@/components/ui/Field';
import { cn } from '@/lib/cn';
import { formatCnic, isoDate, toLatinDigits } from '@/lib/format';
import { t } from '@/lib/i18n';

type Native = Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type' | 'prefix'>;

/** `YYYY-MM-DD` via the native picker (works offline, best on phones). Value is the ISO string Laravel expects. */
export const DateInput = forwardRef<HTMLInputElement, Native & FieldMeta & { value: string; onChange: (v: string) => void; fieldClassName?: string }>(function DateInput(
    { value, onChange, ...rest },
    ref,
) {
    return <Input ref={ref} type="date" dir="ltr" value={value} onChange={(e) => onChange(e.target.value)} {...rest} />;
});
/** Alias kept for module authors used to the name DatePicker. */
export const DatePicker = DateInput;

/** `HH:MM`. */
export const TimeInput = forwardRef<HTMLInputElement, Native & FieldMeta & { value: string; onChange: (v: string) => void }>(function TimeInput({ value, onChange, ...rest }, ref) {
    return <Input ref={ref} type="time" dir="ltr" value={value} onChange={(e) => onChange(e.target.value)} {...rest} />;
});

/** Today's date as the default for date fields. */
export const today = (): string => isoDate(new Date());

/** Normalise typing to a decimal string: digits and one dot, max `decimals` decimals (Urdu digits accepted). */
export function sanitizeDecimal(raw: string, decimals = 2): string {
    const cleaned = toLatinDigits(raw).replace(/,/g, '').replace(/[^\d.]/g, '');
    const [int = '', ...rest] = cleaned.split('.');
    const i = int.replace(/^0+(?=\d)/, '');
    return rest.length && decimals > 0 ? `${i}.${rest.join('').slice(0, decimals)}` : i;
}

function group(v: string): string {
    if (v === '') return '';
    const [i = '', d] = v.split('.');
    const g = i.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return d !== undefined ? `${g}.${d}` : g;
}

interface MoneyProps extends Native, FieldMeta {
    /** Plain decimal string, e.g. "12500" or "12500.50" (what the API wants; never a float). */
    value: string;
    onChange: (value: string) => void;
    currency?: string;
    /** 0 = whole rupees (fees), 2 = paisa. */
    decimals?: 0 | 2;
    fieldClassName?: string;
}

/** PKR amount with live thousands grouping (`12,500`). Emits a plain decimal string. */
export const MoneyInput = forwardRef<HTMLInputElement, MoneyProps>(function MoneyInput(
    { label, hint, error, required, hideLabel, labelAside, value, onChange, currency = 'Rs', decimals = 0, id, className, fieldClassName, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required} hideLabel={hideLabel} labelAside={labelAside} className={fieldClassName}>
            <div className="relative" dir="ltr">
                <span className="pointer-events-none absolute start-3.5 top-1/2 -translate-y-1/2 text-[13px] font-medium text-ink-3">{currency}</span>
                <input
                    ref={ref}
                    id={fieldId}
                    inputMode="decimal"
                    autoComplete="off"
                    value={group(value)}
                    required={required}
                    onChange={(e) => onChange(sanitizeDecimal(e.target.value, decimals))}
                    onBlur={() => decimals === 2 && value !== '' && onChange(Number(value).toFixed(2))}
                    {...describe(fieldId, error, hint)}
                    className={cn(controlClass, 'ps-11 text-end font-medium tabular-nums', className)}
                    {...rest}
                />
            </div>
        </Field>
    );
});

/* ---------------- Phone (Pakistan first, +92) ---------------- */

const NETWORKS: Array<[RegExp, string]> = [
    [/^30/, 'Jazz'], [/^32/, 'Jazz'], [/^31/, 'Zong'], [/^33/, 'Ufone'], [/^34/, 'Telenor'], [/^355/, 'SCOM'],
];

/** Guess the mobile network from the national number (`3001234567`). Display hint only: the student record stores the chosen network. */
export function phoneNetwork(national: string): string | null {
    for (const [re, name] of NETWORKS) if (re.test(national)) return name;
    return null;
}

/** `0300-1234567`, `3001234567`, `+92 300 1234567`, `0092...` -> `{ e164: '+923001234567', national: '3001234567', mobile: true }` or null. */
export function parsePkPhone(raw: string): { e164: string; national: string; mobile: boolean } | null {
    let d = toLatinDigits(raw).replace(/\D/g, '');
    if (d.startsWith('0092')) d = d.slice(4);
    else if (d.startsWith('92') && d.length >= 11) d = d.slice(2);
    else if (d.startsWith('0')) d = d.slice(1);
    const mobile = /^3\d{9}$/.test(d);
    const landline = /^[2-9]\d{8,9}$/.test(d) && !d.startsWith('3');
    if (!mobile && !landline) return null;
    return { e164: `+92${d}`, national: d, mobile };
}

function displayNational(d: string): string {
    if (d.startsWith('3')) return d.length > 3 ? `${d.slice(0, 3)} ${d.slice(3, 10)}` : d;
    return d;
}

interface PhoneProps extends Native, FieldMeta {
    /** E.164 (`+923001234567`) or '' */
    value: string;
    /** Receives E.164 when valid, else the raw national digits (so the field stays editable); `valid` tells which. */
    onChange: (value: string, info: { valid: boolean; mobile: boolean; network: string | null }) => void;
    fieldClassName?: string;
    /** Show the guessed network under the field (default true). */
    showNetwork?: boolean;
}

/** Pakistani phone input: fixed +92 prefix, `300 1234567` grouping, accepts pasted 0300-/+92/0092 forms, emits E.164. */
export const PhoneInput = forwardRef<HTMLInputElement, PhoneProps>(function PhoneInput(
    { label, hint, error, required, hideLabel, labelAside, value, onChange, id, className, fieldClassName, showNetwork = true, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    const national = value.startsWith('+92') ? value.slice(3) : value.replace(/\D/g, '');
    const [touched, setTouched] = useState(false);
    const parsed = national ? parsePkPhone(national) : null;
    const network = parsed?.mobile ? phoneNetwork(parsed.national) : null;
    const invalid = touched && national !== '' && !parsed;
    return (
        <Field
            id={fieldId}
            label={label}
            hint={showNetwork && network ? `${t('phone.network')}: ${network}` : hint}
            error={error ?? (invalid ? t('phone.invalid') : undefined)}
            required={required}
            hideLabel={hideLabel}
            labelAside={labelAside}
            className={fieldClassName}
        >
            <div className="relative" dir="ltr">
                <span className="pointer-events-none absolute start-3.5 top-1/2 -translate-y-1/2 text-[15px] font-medium text-ink-2 lg:text-sm">+92</span>
                <input
                    ref={ref}
                    id={fieldId}
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel-national"
                    placeholder="300 1234567"
                    value={displayNational(national)}
                    required={required}
                    onBlur={() => setTouched(true)}
                    onChange={(e) => {
                        const raw = e.target.value;
                        const p = parsePkPhone(raw);
                        if (p) onChange(p.e164, { valid: true, mobile: p.mobile, network: p.mobile ? phoneNetwork(p.national) : null });
                        else {
                            let d = toLatinDigits(raw).replace(/\D/g, '');
                            if (d.startsWith('0')) d = d.slice(1);
                            onChange(d.slice(0, 10), { valid: false, mobile: false, network: null });
                        }
                    }}
                    {...describe(fieldId, error ?? (invalid ? 'x' : undefined), hint)}
                    className={cn(controlClass, 'ps-13 tabular-nums', className)}
                    {...rest}
                />
            </div>
        </Field>
    );
});

/** CNIC `12345-1234567-1` (auto-dashed). Emits the 13 digits only. */
export const CnicInput = forwardRef<HTMLInputElement, Native & FieldMeta & { value: string; onChange: (digits: string) => void; fieldClassName?: string }>(function CnicInput(
    { value, onChange, ...rest },
    ref,
) {
    return (
        <Input
            ref={ref}
            inputMode="numeric"
            dir="ltr"
            placeholder="12345-1234567-1"
            autoComplete="off"
            value={formatCnic(value)}
            onChange={(e) => onChange(toLatinDigits(e.target.value).replace(/\D/g, '').slice(0, 13))}
            className="tabular-nums"
            {...rest}
        />
    );
});
