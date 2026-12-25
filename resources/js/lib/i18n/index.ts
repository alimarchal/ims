import { useCallback, useMemo, useSyncExternalStore } from 'react';
import type { I18nLabel, Locale } from '@/types/core';
import { readString, writeString } from '@/lib/storage';
import type { MessageKey } from '@/lib/i18n/registry';

export type { MessageKey, Dict, Keys, Messages } from '@/lib/i18n/registry';
export type { Locale };
export type Vars = Record<string, string | number>;

/*
 * Dictionaries are auto-merged from every `lib/i18n/<module>.en.ts` / `<module>.ur.ts` (default export = flat key map).
 * Keys are namespaced by module: `students.title`, `fees.revision.preview` ... Module files are owned by their module.
 */
type Flat = Record<string, string>;
const merge = (mods: Record<string, { default: Flat }>): Flat => Object.assign({}, ...Object.values(mods).map((m) => m.default)) as Flat;
const dictionaries: Record<Locale, Flat> = {
    en: merge(import.meta.glob<{ default: Flat }>('./*.en.ts', { eager: true })),
    ur: merge(import.meta.glob<{ default: Flat }>('./*.ur.ts', { eager: true })),
};

export const RTL_LOCALES: ReadonlyArray<Locale> = ['ur'];
const KEY = 'ims.locale';
const NUM_KEY = 'ims.numerals';

function initial(): Locale {
    const stored = readString(KEY);
    if (stored === 'ur' || stored === 'en') return stored;
    return document.documentElement.lang === 'ur' ? 'ur' : 'en';
}

let current: Locale = typeof document !== 'undefined' ? initial() : 'en';
let numerals: 'latn' | 'arab' = readString(NUM_KEY) === 'arab' ? 'arab' : 'latn';
let version = 0;
const listeners = new Set<() => void>();

function applyToDocument(locale: Locale): void {
    document.documentElement.lang = locale;
    document.documentElement.dir = RTL_LOCALES.includes(locale) ? 'rtl' : 'ltr';
}
if (typeof document !== 'undefined') applyToDocument(current);

function emit(): void {
    version += 1;
    listeners.forEach((l) => l());
}

export function getLocale(): Locale {
    return current;
}

/** Used once at boot: the server locale wins when the browser has no stored choice yet. */
export function adoptServerLocale(locale: Locale | undefined): void {
    if (!locale || readString(KEY) !== null || locale === current) return;
    current = locale;
    applyToDocument(locale);
    emit();
}

export function setLocale(locale: Locale): void {
    current = locale;
    writeString(KEY, locale);
    applyToDocument(locale);
    emit();
    // the backend may persist it on the user (users.locale): listen for this event in a module, never block the UI on it
    window.dispatchEvent(new CustomEvent('ims:locale', { detail: locale }));
}

/** Urdu digits (۰۱۲) on/off. Amounts, CNIC and phone numbers in inputs always stay Latin digits. */
export function getNumerals(): 'latn' | 'arab' {
    return numerals;
}
export function setNumerals(n: 'latn' | 'arab'): void {
    numerals = n;
    writeString(NUM_KEY, n);
    emit();
}

/** English texts are written in the plural ("{n} students"); with exactly one it reads "1 student". In Urdu only "students" changes. */
const PLURAL = /\{(\w+)\} (students|courses|months|seats|days|hours|classes|invoices|payments|receipts|lines|rows|programmes|fees|records|branches|teachers|items|minutes|weeks|years|messages|certificates|enrolments|rooms|files|results|changes|entries|documents)\b/g;
const singular = (w: string) => (w === 'classes' || w === 'branches' ? w.slice(0, -2) : w === 'entries' ? 'entry' : w.slice(0, -1));

/** Translate a key. Falls back to English, then to the key. `{name}` placeholders are replaced from `vars`. */
export function t(key: MessageKey, vars?: Vars): string {
    let raw = dictionaries[current][key] || dictionaries.en[key] || key;
    if (vars && current === 'en') raw = raw.replace(PLURAL, (m, k: string, w: string) => (String(vars[k]) === '1' ? `{${k}} ${singular(w)}` : m));
    if (vars && current === 'ur') raw = raw.replace(/\{(\w+)\} طلبہ/g, (m, k: string) => (String(vars[k]) === '1' ? `{${k}} طالب علم` : m));
    return vars ? raw.replace(/\{(\w+)\}/g, (_, k: string) => String(vars[k] ?? `{${k}}`)) : raw;
}

/** Text of a key in one given language (search over both languages); undefined when that dictionary does not have it. */
export function textIn(key: MessageKey, locale: Locale): string | undefined {
    return dictionaries[locale][key] || undefined;
}

/** Pick the right side of a server `{en, ur}` label. */
export function pick(label: I18nLabel | string | null | undefined, locale: Locale = current): string {
    if (!label) return '';
    if (typeof label === 'string') return label;
    return (locale === 'ur' ? label.ur : label.en) || label.en;
}

export interface I18nApi {
    t: typeof t;
    /** `{en, ur}` label -> string in the current locale */
    pick: (label: I18nLabel | string | null | undefined) => string;
    locale: Locale;
    dir: 'ltr' | 'rtl';
    isRtl: boolean;
    numerals: 'latn' | 'arab';
    setLocale: (l: Locale) => void;
    setNumerals: (n: 'latn' | 'arab') => void;
}

/** Hook: re-renders on locale change. `const { t, pick, dir } = useT()` */
export function useT(): I18nApi {
    const v = useSyncExternalStore(
        (cb) => {
            listeners.add(cb);
            return () => listeners.delete(cb);
        },
        () => version,
        () => 0,
    );
    const locale = current;
    const pickL = useCallback((label: I18nLabel | string | null | undefined) => pick(label, locale), [locale]);
    return useMemo(
        // a new t after a change of language, so that texts kept in useMemo(..., [t]) change too
        () => ({ t: ((...a: Parameters<typeof t>) => t(...a)) as typeof t, pick: pickL, locale, dir: RTL_LOCALES.includes(locale) ? 'rtl' : 'ltr', isRtl: RTL_LOCALES.includes(locale), numerals, setLocale, setNumerals }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [v, locale, pickL],
    );
}

/** Alias kept for code ported from the pathology app. */
export const useI18n = useT;
