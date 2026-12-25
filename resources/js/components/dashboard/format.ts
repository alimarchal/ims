import { digits, formatNumber } from '@/lib/format';
import { getLocale } from '@/lib/i18n';

/** Rupee amounts in the Pakistani way for tiles and axes: Rs 12.5 L (lakh), Rs 1.2 Cr (crore), Rs 45,000 below one lakh. */
export function compactMoney(value: string | number | null | undefined): string {
    const n = Number(value ?? 0);
    if (!Number.isFinite(n)) return '';
    const abs = Math.abs(n);
    const ur = getLocale() === 'ur';
    const unit = (v: number, en: string, urdu: string) => `Rs ${digits(String(Math.round(v * 10) / 10))} ${ur ? urdu : en}`;
    if (abs >= 1e7) return `${n < 0 ? '-' : ''}${unit(abs / 1e7, 'Cr', 'کروڑ')}`;
    if (abs >= 1e5) return `${n < 0 ? '-' : ''}${unit(abs / 1e5, 'L', 'لاکھ')}`;
    return `${n < 0 ? '-' : ''}Rs ${formatNumber(abs)}`;
}

/** Axis ticks: small numbers stay plain, money-like values use the compact form without the currency. */
export function compactNumber(n: number): string {
    const abs = Math.abs(n);
    if (abs >= 1e7) return digits(`${Math.round((n / 1e7) * 10) / 10}Cr`);
    if (abs >= 1e5) return digits(`${Math.round((n / 1e5) * 10) / 10}L`);
    if (abs >= 1e3) return digits(`${Math.round((n / 1e3) * 10) / 10}k`);
    return formatNumber(n);
}

export function monthShort(iso: string): string {
    const d = new Date(`${iso}T00:00:00`);
    return new Intl.DateTimeFormat(getLocale() === 'ur' ? 'ur-PK-u-nu-latn' : 'en-GB', { month: 'short' }).format(d);
}

export function dayShort(iso: string): string {
    const d = new Date(`${iso}T00:00:00`);
    return digits(String(d.getDate()));
}

export function pct(part: number, whole: number): number {
    return whole > 0 ? Math.round((part / whole) * 100) : 0;
}

/** A "nice" axis maximum (1, 2, 2.5, 5 x 10^k) so ticks land on round numbers. Small counts end on a multiple of 4, so the four steps are whole numbers. */
export function niceMax(max: number): number {
    if (max <= 40) return Math.max(4, Math.ceil(max / 4) * 4);
    const exp = Math.pow(10, Math.floor(Math.log10(max)));
    const f = max / exp;
    const nice = f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10;
    return nice * exp;
}
