import { getLocale, getNumerals } from '@/lib/i18n';

const MONTHS_EN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] as const;
const MONTHS_UR = ['جنوری', 'فروری', 'مارچ', 'اپریل', 'مئی', 'جون', 'جولائی', 'اگست', 'ستمبر', 'اکتوبر', 'نومبر', 'دسمبر'] as const;
const URDU_DIGITS = '۰۱۲۳۴۵۶۷۸۹';

/** Latin digits -> Extended Arabic-Indic (Urdu) digits. */
export function toUrduDigits(s: string): string {
    return s.replace(/\d/g, (d) => URDU_DIGITS[Number(d)] ?? d);
}

/** Urdu/Arabic-Indic digits -> Latin (normalise typed input before sending to the API). */
export function toLatinDigits(s: string): string {
    return s.replace(/[۰-۹]/g, (d) => String(URDU_DIGITS.indexOf(d))).replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
}

/** Apply the user's numeral preference (only while the UI is Urdu). */
export function digits(s: string): string {
    return getLocale() === 'ur' && getNumerals() === 'arab' ? toUrduDigits(s) : s;
}

export function formatNumber(value: number | string | null | undefined, decimals = 0): string {
    if (value === null || value === undefined || value === '') return '';
    const n = typeof value === 'number' ? value : Number(value);
    if (Number.isNaN(n)) return String(value);
    return digits(new Intl.NumberFormat('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).format(n));
}

/**
 * Money: `Rs 12,500` (whole rupees) or `Rs 12,500.50`. Values arrive as decimal strings from the API (numeric(14,2)); never do
 * arithmetic on floats for totals - the server computes them.
 */
export function formatMoney(value: string | number | null | undefined, opts: { currency?: string; decimals?: 0 | 2 | 'auto'; symbol?: boolean } = {}): string {
    if (value === null || value === undefined || value === '') return '';
    const n = typeof value === 'number' ? value : Number(value);
    if (Number.isNaN(n)) return String(value);
    const dec = opts.decimals ?? 'auto';
    const places = dec === 'auto' ? (Number.isInteger(n) ? 0 : 2) : dec;
    const num = formatNumber(Math.abs(n), places);
    const cur = opts.symbol === false ? '' : `${opts.currency ?? 'Rs'} `;
    return `${n < 0 ? '-' : ''}${cur}${num}`;
}

function toDate(value: string | Date): Date | null {
    // plain `YYYY-MM-DD` must not shift across time zones
    const d = typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T00:00:00`) : new Date(value);
    return Number.isNaN(d.getTime()) ? null : d;
}

/** `19-Dec-2026` (the house date style); Urdu: `19-دسمبر-2026`. With time: `19-Dec-2026 14:05`. */
export function formatDate(value: string | Date | null | undefined, withTime = false): string {
    if (!value) return '';
    const d = toDate(value);
    if (!d) return String(value);
    const months = getLocale() === 'ur' ? MONTHS_UR : MONTHS_EN;
    const pad = (n: number) => String(n).padStart(2, '0');
    const base = `${pad(d.getDate())}-${months[d.getMonth()]}-${d.getFullYear()}`;
    return digits(withTime ? `${base} ${pad(d.getHours())}:${pad(d.getMinutes())}` : base);
}

/** Parts of a date in the language of the screen, e.g. the weekday: `formatDay(d, { weekday: 'long' })`. */
export function formatDay(value: string | Date, parts: Intl.DateTimeFormatOptions): string {
    const d = toDate(value);
    return d ? digits(toLatinDigits(d.toLocaleDateString(getLocale() === 'ur' ? 'ur-PK' : 'en-GB', parts))) : '';
}

/** "5 min ago" style via Intl.RelativeTimeFormat. */
export function relativeTime(value: string | Date): string {
    const d = toDate(value);
    if (!d) return '';
    const secs = Math.round((d.getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat(getLocale() === 'ur' ? 'ur' : 'en', { numeric: 'auto' });
    const steps: Array<[Intl.RelativeTimeFormatUnit, number]> = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
    for (const [unit, size] of steps) if (Math.abs(secs) >= size) return digits(rtf.format(Math.round(secs / size), unit));
    return digits(rtf.format(secs, 'second'));
}

/** Local ISO date (YYYY-MM-DD), the format the API and Spatie date filters expect. */
export function isoDate(d: Date = new Date()): string {
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

/** `0300-1234567` display for a stored E.164 `+923001234567`. */
export function formatPhone(e164: string | null | undefined): string {
    if (!e164) return '';
    if (!e164.startsWith('+92')) return e164;
    const local = `0${e164.slice(3).replace(/\D/g, '')}`;
    // mobiles 0300-1234567; landlines by area code: 051-1234567, 05822-123456, 0544-123456
    const area = local.startsWith('03') ? 4 : ['21', '22', '41', '42', '51', '52', '55', '61', '71', '81', '91'].includes(local.slice(1, 3)) ? 3 : local.startsWith('058') ? 5 : 4;
    return `${local.slice(0, area)}-${local.slice(area)}`;
}

/** `12345-1234567-1` CNIC display. */
export function formatCnic(raw: string | null | undefined): string {
    const d = (raw ?? '').replace(/\D/g, '').slice(0, 13);
    if (d.length <= 5) return d;
    if (d.length <= 12) return `${d.slice(0, 5)}-${d.slice(5)}`;
    return `${d.slice(0, 5)}-${d.slice(5, 12)}-${d.slice(12)}`;
}

/** Initials for avatars: "Ali Raza" -> "AR". */
export function initials(name: string): string {
    return name.trim().split(/\s+/).slice(0, 2).map((p) => p[0]?.toUpperCase() ?? '').join('');
}
