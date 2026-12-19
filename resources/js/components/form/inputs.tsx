import { forwardRef, useId, useLayoutEffect, useRef, useState, type ChangeEvent, type InputHTMLAttributes, type Ref } from 'react';
import { Field, Input, controlClass, describe, type FieldMeta, type InputProps } from '@/components/ui/Field';
import { cn } from '@/lib/cn';
import { formatCnic, isoDate, toLatinDigits } from '@/lib/format';
import { t } from '@/lib/i18n';

type Native = Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type' | 'prefix'>;

/* ---------------- Mask plumbing ---------------- */

const DIGIT = /\d/;

function countSig(s: string, sig: RegExp): number {
    let n = 0;
    for (const ch of s) if (sig.test(ch)) n++;
    return n;
}

function posAfter(display: string, n: number, sig: RegExp): number {
    if (n <= 0) return 0;
    let seen = 0;
    for (let i = 0; i < display.length; i++) if (sig.test(display[i]!) && ++seen === n) return i + 1;
    return display.length;
}

function setRefs<T>(value: T, ...refs: Array<Ref<T> | undefined>): void {
    for (const r of refs) {
        if (typeof r === 'function') r(value);
        else if (r) (r as { current: T }).current = value;
    }
}

/**
 * Masked inputs re-format on every keystroke (`0300-1234567`, `12,500`), which would throw the caret to the end. This keeps it
 * after the same number of significant characters (digits, or letters for codes) the user had before it.
 */
export function useMaskCaret(display: string, sig: RegExp = DIGIT) {
    const el = useRef<HTMLInputElement | null>(null);
    const pending = useRef<number | null>(null);
    useLayoutEffect(() => {
        const input = el.current;
        const n = pending.current;
        pending.current = null;
        if (!input || n === null || document.activeElement !== input) return;
        const p = posAfter(display, n, sig);
        try {
            input.setSelectionRange(p, p);
        } catch {
            /* input types without selection (email, number) */
        }
    });
    /** Call from onChange; `shift` = significant characters the mask added (+) or removed (-) before the caret. */
    const remember = (e: ChangeEvent<HTMLInputElement>, shift = 0) => {
        const at = e.target.selectionStart ?? e.target.value.length;
        pending.current = Math.max(0, countSig(toLatinDigits(e.target.value.slice(0, at)), sig) + shift);
    };
    return { el, remember };
}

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

/** PKR amount with live thousands grouping (`12,500`), never negative, numeric keypad on phones. Emits a plain decimal string. */
export const MoneyInput = forwardRef<HTMLInputElement, MoneyProps>(function MoneyInput(
    { label, hint, error, required, hideLabel, labelAside, value, onChange, currency = 'Rs', decimals = 0, id, className, fieldClassName, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    const shown = group(value);
    const caret = useMaskCaret(shown, /[\d.]/);
    return (
        <Field id={fieldId} label={label} hint={hint} error={error} required={required} hideLabel={hideLabel} labelAside={labelAside} className={fieldClassName}>
            <div className="relative" dir="ltr">
                <span className="pointer-events-none absolute start-3.5 top-1/2 -translate-y-1/2 text-[13px] font-medium text-ink-3">{currency}</span>
                <input
                    ref={(node) => setRefs(node, ref, caret.el)}
                    id={fieldId}
                    inputMode="decimal"
                    autoComplete="off"
                    value={shown}
                    required={required}
                    onChange={(e) => {
                        caret.remember(e);
                        onChange(sanitizeDecimal(e.target.value, decimals));
                    }}
                    onBlur={() => decimals === 2 && value !== '' && onChange(Number(value).toFixed(2))}
                    {...describe(fieldId, error, hint)}
                    className={cn(controlClass, 'ps-11 text-end font-medium tabular-nums', className)}
                    {...rest}
                />
            </div>
        </Field>
    );
});

/* ---------------- Phone (Pakistan first: 0300-1234567, stored as E.164 +923001234567) ---------------- */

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

/** What the user typed or pasted -> local digits with the trunk 0 (`03001234567`, `0518...`), or `+<digits>` for a foreign number. */
export function toLocalPhone(raw: string, international = false): string {
    const latin = toLatinDigits(raw).trim();
    let d = latin.replace(/\D/g, '');
    const plus = latin.startsWith('+');
    if (d.startsWith('0092')) d = `0${d.slice(4)}`;
    else if (plus && d.startsWith('92')) d = `0${d.slice(2)}`;
    else if (plus && international) return `+${d.slice(0, 15)}`;
    else if (d.startsWith('92') && d.length >= 12) d = `0${d.slice(2)}`;
    else if (/^[1-9]/.test(d)) d = `0${d}`;
    return d.slice(0, 11);
}

/** Pakistani 2-digit area codes (Karachi 021, Lahore 042, Islamabad 051 ...); AJK / GB codes (058xx) have 4 digits, the rest 3. */
const AREA2 = ['21', '22', '41', '42', '51', '52', '55', '61', '71', '81', '91'];

/** Local digits -> `0300-1234567` / `051-1234567` / `05822-123456` while typing. */
export function formatLocalPhone(local: string): string {
    if (local.startsWith('+') || !local.startsWith('0') || local.length < 2) return local;
    const area = local.startsWith('03') ? 4 : AREA2.includes(local.slice(1, 3)) ? 3 : local.startsWith('058') ? 5 : 4;
    return local.length > area ? `${local.slice(0, area)}-${local.slice(area)}` : local;
}

function localFromValue(value: string): string {
    if (value.startsWith('+92')) return `0${value.slice(3)}`;
    if (value.startsWith('+')) return value;
    return toLocalPhone(value);
}

export type PhoneKind = 'mobile' | 'landline' | 'any';

interface PhoneProps extends Native, FieldMeta {
    /** E.164 (`+923001234567`), a partial local number while typing, or '' */
    value: string;
    /** Receives E.164 when valid for `kind`, else the local digits typed so far (so the field stays editable); `valid` tells which. */
    onChange: (value: string, info: { valid: boolean; mobile: boolean; network: string | null }) => void;
    /** `mobile` (default for people), `landline`, or `any`. */
    kind?: PhoneKind;
    /** Also accept foreign numbers written with their `+` country code (CRM inquiries). */
    international?: boolean;
    fieldClassName?: string;
    /** Show the guessed network under the field (default true). */
    showNetwork?: boolean;
}

/**
 * Pakistani phone: shows `0300-1234567` as you type (numeric keypad on phones), accepts pasted `+92 300 1234567`, `0092...`,
 * `923001234567` and Urdu digits, emits E.164. The field is always left-to-right, also inside Urdu pages.
 */
export const PhoneInput = forwardRef<HTMLInputElement, PhoneProps>(function PhoneInput(
    { label, hint, error, required, hideLabel, labelAside, value, onChange, kind = 'any', international = false, id, className, fieldClassName, showNetwork = true, onBlur, placeholder, ...rest },
    ref,
) {
    const auto = useId();
    const fieldId = id ?? auto;
    const local = localFromValue(value ?? '');
    const shown = formatLocalPhone(local);
    const caret = useMaskCaret(shown);
    const [touched, setTouched] = useState(false);
    const parsed = local.startsWith('+') ? null : parsePkPhone(local);
    const foreign = international && /^\+[1-9]\d{9,14}$/.test(local) && !local.startsWith('+92');
    const fits = (p: typeof parsed) => !!p && (kind === 'any' || (kind === 'mobile') === p.mobile);
    const valid = fits(parsed) || foreign;
    const network = parsed?.mobile ? phoneNetwork(parsed.national) : null;
    const invalid = touched && local !== '' && !valid;
    const localError = kind === 'mobile' ? t('phone.invalidMobile') : kind === 'landline' ? t('phone.invalidLandline') : t('phone.invalid');
    return (
        <Field
            id={fieldId}
            label={label}
            hint={showNetwork && network && !error && !invalid ? `${t('phone.network')}: ${network}` : hint}
            error={error ?? (invalid ? localError : undefined)}
            required={required}
            hideLabel={hideLabel}
            labelAside={labelAside}
            className={fieldClassName}
        >
            <input
                ref={(node) => setRefs(node, ref, caret.el)}
                id={fieldId}
                type="tel"
                inputMode="tel"
                dir="ltr"
                autoComplete="tel-national"
                placeholder={placeholder ?? (kind === 'landline' ? '051-1234567' : '0300-1234567')}
                value={shown}
                required={required}
                onBlur={(e) => {
                    setTouched(true);
                    onBlur?.(e);
                }}
                onChange={(e) => {
                    const raw = e.target.value;
                    const next = toLocalPhone(raw, international);
                    caret.remember(e, next.replace(/\D/g, '').length - toLatinDigits(raw).replace(/\D/g, '').length);
                    const p = next.startsWith('+') ? null : parsePkPhone(next);
                    if (fits(p) && p) onChange(p.e164, { valid: true, mobile: p.mobile, network: p.mobile ? phoneNetwork(p.national) : null });
                    else if (international && /^\+[1-9]\d{9,14}$/.test(next) && !next.startsWith('+92')) onChange(next, { valid: true, mobile: false, network: null });
                    else onChange(next, { valid: false, mobile: false, network: null });
                }}
                {...describe(fieldId, error ?? (invalid ? localError : undefined), hint)}
                className={cn(controlClass, 'text-start tabular-nums', className)}
                {...rest}
            />
        </Field>
    );
});

/** Mobile only (`03xx-xxxxxxx`). */
export const MobileInput = forwardRef<HTMLInputElement, Omit<PhoneProps, 'kind'>>(function MobileInput(props, ref) {
    return <PhoneInput ref={ref} kind="mobile" {...props} />;
});

/** Landline only (`051-1234567`, `05822-123456`). */
export const LandlineInput = forwardRef<HTMLInputElement, Omit<PhoneProps, 'kind' | 'showNetwork'>>(function LandlineInput(props, ref) {
    return <PhoneInput ref={ref} kind="landline" showNetwork={false} {...props} />;
});

/* ---------------- CNIC / B-Form ---------------- */

/** Same sanity check as the server (App\Support\Validation\Pk::cnicPlausible): province digit 1-9, not a placeholder number. */
export function isPlausibleCnic(digits: string): boolean {
    if (!/^[1-9]\d{12}$/.test(digits)) return false;
    if (new Set(digits).size === 1) return false;
    return !['1234567890123', '1234567891234', '9876543210987'].includes(digits);
}

type DigitsProps = Native & FieldMeta & { value: string; onChange: (digits: string) => void; fieldClassName?: string };

/**
 * CNIC `12345-1234567-1` (dashes added while typing, numeric keypad, paste of any form). Emits the 13 digits only.
 * `bForm` changes the placeholder / message wording for children (B-Form has the same format).
 */
export const CnicInput = forwardRef<HTMLInputElement, DigitsProps & { bForm?: boolean }>(function CnicInput(
    { value, onChange, error, onBlur, bForm, className, ...rest },
    ref,
) {
    const digits = toLatinDigits(value ?? '').replace(/\D/g, '').slice(0, 13);
    const shown = formatCnic(digits);
    const caret = useMaskCaret(shown);
    const [touched, setTouched] = useState(false);
    const local = !touched || digits === '' ? undefined : digits.length < 13 ? t(bForm ? 'cnic.incompleteBform' : 'cnic.incomplete') : !isPlausibleCnic(digits) ? t('cnic.implausible') : undefined;
    return (
        <Input
            ref={(node) => setRefs(node, ref, caret.el)}
            inputMode="numeric"
            dir="ltr"
            placeholder="12345-1234567-1"
            autoComplete="off"
            maxLength={15}
            value={shown}
            error={error ?? local}
            onBlur={(e) => {
                setTouched(true);
                onBlur?.(e);
            }}
            onChange={(e) => {
                caret.remember(e);
                onChange(toLatinDigits(e.target.value).replace(/\D/g, '').slice(0, 13));
            }}
            className={cn('tabular-nums', className)}
            {...rest}
        />
    );
});

/** Pakistani postal code (5 digits). */
export const PostalCodeInput = forwardRef<HTMLInputElement, DigitsProps>(function PostalCodeInput({ value, onChange, className, ...rest }, ref) {
    return (
        <Input
            ref={ref}
            inputMode="numeric"
            dir="ltr"
            autoComplete="postal-code"
            placeholder="13100"
            maxLength={5}
            value={value}
            onChange={(e) => onChange(toLatinDigits(e.target.value).replace(/\D/g, '').slice(0, 5))}
            className={cn('tabular-nums', className)}
            {...rest}
        />
    );
});

/* ---------------- E-mail, percentage, codes ---------------- */

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** E-mail: e-mail keyboard on phones, no auto-capitalise, trimmed and lower-cased, checked when the field is left. */
export const EmailInput = forwardRef<HTMLInputElement, Omit<InputProps, 'value' | 'onChange' | 'type'> & { value: string; onChange: (v: string) => void }>(function EmailInput(
    { value, onChange, error, onBlur, maxLength = 190, ...rest },
    ref,
) {
    const [touched, setTouched] = useState(false);
    const local = touched && value !== '' && !EMAIL_RE.test(value) ? t('email.invalid') : undefined;
    return (
        <Input
            ref={ref}
            type="email"
            inputMode="email"
            dir="ltr"
            autoCapitalize="none"
            autoCorrect="off"
            spellCheck={false}
            maxLength={maxLength}
            value={value}
            error={error ?? local}
            onBlur={(e) => {
                setTouched(true);
                onBlur?.(e);
            }}
            onChange={(e) => onChange(e.target.value.replace(/\s+/g, '').toLowerCase())}
            {...rest}
        />
    );
});

/** 0-100 with up to `decimals` decimals (default 2); typing above 100 is capped. Emits a plain decimal string. */
export const PercentInput = forwardRef<HTMLInputElement, Native & FieldMeta & { value: string; onChange: (v: string) => void; decimals?: 0 | 1 | 2; max?: number; fieldClassName?: string }>(
    function PercentInput({ value, onChange, decimals = 2, max = 100, className, ...rest }, ref) {
        return (
            <Input
                ref={ref}
                inputMode="decimal"
                dir="ltr"
                autoComplete="off"
                value={value}
                trailing={<span className="pe-1.5 text-[13px] font-medium">%</span>}
                onChange={(e) => {
                    const v = sanitizeDecimal(e.target.value.replace(/%/g, ''), decimals);
                    onChange(v !== '' && Number(v) > max ? String(max) : v);
                }}
                className={cn('text-end tabular-nums', className)}
                {...rest}
            />
        );
    },
);

/**
 * Roll, receipt, voucher, admission and coupon numbers: upper-case letters, digits, `-` and `/` (or digits only with `numeric`).
 * Pasted spaces are dropped; the caret stays where it was.
 */
export const CodeInput = forwardRef<HTMLInputElement, Native & FieldMeta & { value: string; onChange: (v: string) => void; numeric?: boolean; fieldClassName?: string }>(function CodeInput(
    { value, onChange, numeric, maxLength = 30, className, ...rest },
    ref,
) {
    const sig = numeric ? DIGIT : /[A-Z0-9/-]/i;
    const caret = useMaskCaret(value, sig);
    return (
        <Input
            ref={(node) => setRefs(node, ref, caret.el)}
            inputMode={numeric ? 'numeric' : 'text'}
            dir="ltr"
            autoCapitalize="characters"
            autoCorrect="off"
            autoComplete="off"
            spellCheck={false}
            maxLength={maxLength}
            value={value}
            onChange={(e) => {
                caret.remember(e);
                const latin = toLatinDigits(e.target.value);
                onChange((numeric ? latin.replace(/\D/g, '') : latin.toUpperCase().replace(/[^A-Z0-9/-]/g, '')).slice(0, maxLength));
            }}
            className={cn('font-mono tabular-nums uppercase', className)}
            {...rest}
        />
    );
});
