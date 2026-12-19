import { useEffect, useRef, useState } from 'react';

/** Width of an element in px, kept in sync with a ResizeObserver (charts draw at real size so text stays readable on 360px phones). */
export function useElementWidth<T extends HTMLElement>(initial = 320) {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(initial);
    useEffect(() => {
        const el = ref.current;
        if (!el) return;
        const apply = () => setWidth(Math.max(160, Math.round(el.getBoundingClientRect().width)));
        apply();
        if (typeof ResizeObserver === 'undefined') return;
        const ro = new ResizeObserver(apply);
        ro.observe(el);
        return () => ro.disconnect();
    }, []);
    return [ref, width] as const;
}
