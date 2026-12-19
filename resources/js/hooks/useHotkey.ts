import { useEffect, useRef } from 'react';

/** True while the user is typing in a field or a dialog is focused (single-key shortcuts must not fire then). */
export function isTyping(target: EventTarget | null): boolean {
    const el = target as HTMLElement | null;
    return el !== null && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
}

/**
 * Global keyboard shortcut. `combo`: "mod+k" (Ctrl or Cmd), "/", "shift+n" ... Single keys are ignored while typing.
 */
export function useHotkey(combo: string, handler: (e: KeyboardEvent) => void, enabled = true): void {
    const ref = useRef(handler);
    ref.current = handler;
    useEffect(() => {
        if (!enabled) return;
        const parts = combo.toLowerCase().split('+');
        const key = parts[parts.length - 1];
        const mod = parts.includes('mod');
        const shift = parts.includes('shift');
        const onKey = (e: KeyboardEvent) => {
            if (e.key.toLowerCase() !== key) return;
            if (mod !== (e.metaKey || e.ctrlKey)) return;
            if (shift !== e.shiftKey) return;
            if (!mod && isTyping(e.target)) return;
            e.preventDefault();
            ref.current(e);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [combo, enabled]);
}
