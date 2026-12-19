import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useHotkey } from '@/hooks/useHotkey';
import { useViewport, type Viewport } from '@/hooks/useMediaQuery';
import { readString, writeString } from '@/lib/storage';

/**
 * Sidebar state, ported from the Laravel React starter kit's `SidebarProvider` (no Radix):
 *  - desktop (>= 1024): expanded (16rem) or collapsed to icons (4rem); the choice persists in localStorage `ims.sidebar`;
 *  - tablet (768-1023): icons by default, expanding floats over the page (not saved);
 *  - phone (< 768): no sidebar; the same navigation opens in a sheet (`openMobile`).
 * Ctrl/Cmd+B toggles, like the starter kit.
 */
export type SidebarState = 'expanded' | 'collapsed';

interface SidebarApi {
    viewport: Viewport;
    state: SidebarState;
    /** Tablet: expanded panel floats over the content. */
    floating: boolean;
    openMobile: boolean;
    setOpenMobile: (open: boolean) => void;
    toggle: () => void;
    setState: (s: SidebarState) => void;
}

const KEY = 'ims.sidebar';
const Ctx = createContext<SidebarApi | null>(null);

function stored(): SidebarState {
    return readString(KEY) === 'collapsed' ? 'collapsed' : 'expanded';
}

export function SidebarProvider({ children }: { children: ReactNode }) {
    const viewport = useViewport();
    const [desktop, setDesktop] = useState<SidebarState>(stored);
    const [tablet, setTablet] = useState<SidebarState>('collapsed');
    const [openMobile, setOpenMobile] = useState(false);

    useEffect(() => {
        if (viewport !== 'phone') setOpenMobile(false);
        if (viewport !== 'tablet') setTablet('collapsed');
    }, [viewport]);

    const setState = useCallback(
        (s: SidebarState) => {
            if (viewport === 'tablet') {
                setTablet(s);
                return;
            }
            setDesktop(s);
            writeString(KEY, s);
        },
        [viewport],
    );

    const state: SidebarState = viewport === 'tablet' ? tablet : desktop;
    const toggle = useCallback(() => {
        if (viewport === 'phone') setOpenMobile((o) => !o);
        else setState(state === 'expanded' ? 'collapsed' : 'expanded');
    }, [viewport, state, setState]);

    useHotkey('mod+b', toggle);

    const api = useMemo<SidebarApi>(
        () => ({ viewport, state, floating: viewport === 'tablet' && tablet === 'expanded', openMobile, setOpenMobile, toggle, setState }),
        [viewport, state, tablet, openMobile, toggle, setState],
    );
    return <Ctx.Provider value={api}>{children}</Ctx.Provider>;
}

export function useSidebar(): SidebarApi {
    const ctx = useContext(Ctx);
    if (!ctx) throw new Error('useSidebar must be used inside <SidebarProvider>');
    return ctx;
}
