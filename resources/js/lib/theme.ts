import { useCallback, useSyncExternalStore } from 'react';
import { readString, writeString } from '@/lib/storage';

export type ThemePref = 'light' | 'dark' | 'system';
const KEY = 'ims.theme';
const listeners = new Set<() => void>();
const mq = () => window.matchMedia('(prefers-color-scheme: dark)');

function pref(): ThemePref {
    const v = readString(KEY);
    return v === 'light' || v === 'dark' ? v : 'system';
}

/** Apply the preference to <html class="dark"> (the blade bootstrap script does the same before first paint). */
export function applyTheme(p: ThemePref = pref()): void {
    const dark = p === 'dark' || (p === 'system' && mq().matches);
    document.documentElement.classList.toggle('dark', dark);
}

export function setTheme(p: ThemePref): void {
    writeString(KEY, p);
    applyTheme(p);
    listeners.forEach((l) => l());
    window.dispatchEvent(new CustomEvent('ims:theme', { detail: p }));
}

if (typeof window !== 'undefined') {
    mq().addEventListener('change', () => {
        if (pref() === 'system') {
            applyTheme('system');
            listeners.forEach((l) => l());
        }
    });
}

/** `{ preference, resolved, set, toggle }`: toggle flips light/dark based on what is visible now. */
export function useTheme(): { preference: ThemePref; resolved: 'light' | 'dark'; set: (p: ThemePref) => void; toggle: () => void } {
    const snapshot = useSyncExternalStore(
        (cb) => {
            listeners.add(cb);
            return () => listeners.delete(cb);
        },
        () => `${pref()}|${document.documentElement.classList.contains('dark') ? 'dark' : 'light'}`,
        () => 'system|light',
    );
    const [preference, resolved] = snapshot.split('|') as [ThemePref, 'light' | 'dark'];
    const toggle = useCallback(() => setTheme(document.documentElement.classList.contains('dark') ? 'light' : 'dark'), []);
    return { preference, resolved, set: setTheme, toggle };
}
