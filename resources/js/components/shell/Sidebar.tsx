import { useEffect, useRef, useState } from 'react';
import { GraduationCap } from 'lucide-react';
import { Modal } from '@/components/ui';
import { NavMain } from '@/components/shell/NavMain';
import { NavUser } from '@/components/shell/NavUser';
import { SidebarBrand } from '@/components/shell/SidebarBrand';
import { useSidebar } from '@/components/shell/SidebarContext';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import type { AuthUser, BranchState, Company, NavGroup } from '@/types/core';

/** Institute logo (same-origin URL) or a neutral icon tile. */
export function BrandMark({ company, size = 'md' }: { company: Company | null; size?: 'md' | 'lg' }) {
    const box = size === 'lg' ? 'size-11 rounded-[13px]' : 'size-9 rounded-[10px]';
    const [missing, setMissing] = useState<string | null>(null); // the file is gone: the tile instead of a broken picture
    return company?.logo_url && company.logo_url !== missing ? (
        <img src={company.logo_url} alt="" onError={() => setMissing(company.logo_url)} className={cn(box, 'shrink-0 bg-white object-contain')} />
    ) : (
        <span className={cn(box, 'grid shrink-0 place-items-center bg-gradient-to-br from-[#0a84ff] to-[#5e5ce6] text-white shadow-[0_2px_8px_rgb(10_132_255/0.35)]')}>
            <GraduationCap className={size === 'lg' ? 'size-6' : 'size-5'} aria-hidden />
        </span>
    );
}

/** Brand mark + name. `dense` (phone header): short name only, one line. `compact`: mark only. */
export function Brand({ company, appName, compact, dense }: { company: Company | null; appName: string; compact?: boolean; dense?: boolean }) {
    return (
        <div className={cn('flex min-w-0 items-center gap-2.5', compact && 'justify-center')}>
            <BrandMark company={company} />
            {compact ? null : (
                <span className="min-w-0">
                    <span dir="auto" className="block truncate text-[14px] leading-tight font-semibold text-ink">{company?.short_name || company?.name || appName}</span>
                    {dense ? null : (
                        <span dir="auto" className="block truncate text-[11px] leading-tight text-ink-3">
                            {company ? company.name : appName}
                        </span>
                    )}
                </span>
            )}
        </div>
    );
}

interface SidebarProps {
    nav: ReadonlyArray<NavGroup>;
    company: Company | null;
    branch: BranchState;
    user: AuthUser | null;
    appName: string;
    home: string;
}

const SCROLL_KEY = 'ims.sidebar.scroll';

/** Header (brand + branch switcher) / scrollable groups / footer (account). Shared by the desktop sidebar and the phone sheet. */
function SidebarBody({ nav, company, branch, user, appName, home, collapsed, onNavigate }: SidebarProps & { collapsed?: boolean; onNavigate?: () => void }) {
    const scroller = useRef<HTMLDivElement>(null);

    // pages re-mount the layout: keep the menu where the user left it
    useEffect(() => {
        const el = scroller.current;
        if (!el) return;
        try {
            el.scrollTop = Number(sessionStorage.getItem(SCROLL_KEY) ?? 0);
        } catch {
            /* storage unavailable */
        }
        const active = el.querySelector<HTMLElement>('[aria-current="page"]');
        if (active && (active.offsetTop < el.scrollTop || active.offsetTop > el.scrollTop + el.clientHeight - 40)) active.scrollIntoView({ block: 'center' });
        const save = () => {
            try {
                sessionStorage.setItem(SCROLL_KEY, String(el.scrollTop));
            } catch {
                /* storage unavailable */
            }
        };
        el.addEventListener('scroll', save, { passive: true });
        return () => el.removeEventListener('scroll', save);
    }, [collapsed]);

    return (
        <div className="flex h-full min-h-0 flex-col">
            <div className={cn('shrink-0 pb-2', collapsed ? 'flex justify-center px-0' : 'px-2')}>
                <SidebarBrand company={company} appName={appName} branch={branch} collapsed={collapsed} home={home} />
            </div>
            <div ref={scroller} className={cn('scrollbar-none min-h-0 flex-1 overflow-y-auto py-2', collapsed ? 'px-0' : 'px-2')} data-testid="sidebar-content">
                <NavMain nav={nav} collapsed={collapsed} onNavigate={onNavigate} />
            </div>
            <div className={cn('shrink-0 border-t border-line pt-2', collapsed ? 'flex justify-center' : 'px-2')}>
                <NavUser user={user} collapsed={collapsed} />
            </div>
        </div>
    );
}

/**
 * App sidebar (starter kit `AppSidebar`, collapsible="icon", variant="inset"): transparent panel beside the inset content card.
 * Phone: the same body inside a start-edge sheet.
 */
export function AppSidebar(props: SidebarProps) {
    const sidebar = useSidebar();
    const { t } = useT();

    if (sidebar.viewport === 'phone') {
        return (
            <Modal open={sidebar.openMobile} onClose={() => sidebar.setOpenMobile(false)} placement="start" title={t('shell.menu')} hideClose={false} className="!p-3" data-testid="sidebar-sheet">
                <div className="h-[calc(100dvh-6rem)]">
                    <SidebarBody {...props} onNavigate={() => sidebar.setOpenMobile(false)} />
                </div>
            </Modal>
        );
    }

    const collapsed = sidebar.state === 'collapsed';
    return (
        <>
            {sidebar.floating ? <button type="button" aria-label={t('access.sidebar.collapse')} className="no-print fixed inset-0 z-30 cursor-default bg-transparent" onClick={() => sidebar.setState('collapsed')} /> : null}
            <aside
                className={cn(
                    'no-print fixed inset-y-0 start-0 z-40 flex flex-col py-3 transition-[width] duration-200 ease-[var(--ease-out)]',
                    collapsed ? 'w-16 px-2' : 'w-64 px-1',
                    sidebar.floating && 'glass rounded-e-[20px] shadow-[var(--shadow-lg)]',
                )}
                data-testid="sidebar"
                data-state={sidebar.state}
                data-mode={collapsed ? 'rail' : 'full'}
            >
                <SidebarBody {...props} collapsed={collapsed} />
            </aside>
        </>
    );
}
