import { Link, router } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown, Globe2 } from 'lucide-react';
import { MenuItem, MenuLabel, MenuSeparator, Popover } from '@/components/ui';
import { BRANCH_SWITCH_URL } from '@/components/shell/BranchSwitcher';
import { BrandMark } from '@/components/shell/Sidebar';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import type { BranchState, Company } from '@/types/core';

/**
 * Sidebar header (starter kit `AppLogo` + shadcn "team switcher"): institute logo and name with the current branch underneath.
 * When the user can work in more than one branch the whole block is the branch switcher.
 */
export function SidebarBrand({ company, appName, branch, collapsed, home }: { company: Company | null; appName: string; branch: BranchState; collapsed?: boolean; home: string }) {
    const { t } = useT();
    const many = branch.accessible.length > 1 || branch.can_view_all;
    const title = company?.short_name || company?.name || appName;
    const sub = branch.current ? branch.current.name : branch.can_view_all ? t('branch.all') : company?.name ?? appName;

    const body = (
        <>
            <BrandMark company={company} />
            {collapsed ? null : (
                <span className="grid min-w-0 flex-1 text-start leading-tight">
                    <span dir="auto" className="truncate text-[14px] font-semibold text-ink">{title}</span>
                    <span dir="auto" className="truncate text-[12px] text-ink-3">{sub}</span>
                </span>
            )}
        </>
    );

    if (!many) {
        return (
            <Link href={home} className={cn('flex items-center gap-2.5 rounded-[12px] outline-none focus-visible:shadow-[var(--ring)]', collapsed ? 'justify-center' : 'h-12 px-1.5')} aria-label={title}>
                {body}
            </Link>
        );
    }

    const go = (id: string | null) => router.post(BRANCH_SWITCH_URL, { branch_id: id }, { preserveScroll: true });
    return (
        <Popover
            label={t('branch.switch')}
            role="menu"
            align="start"
            className="block w-full"
            panelClassName="w-64"
            trigger={(p, s) => (
                <button
                    {...p}
                    type="button"
                    data-testid="branch-switcher"
                    aria-label={`${t('branch.switch')}: ${sub}`}
                    className={cn(
                        'flex w-full items-center gap-2.5 rounded-[12px] transition outline-none hover:bg-hover focus-visible:shadow-[var(--ring)]',
                        collapsed ? 'size-10 justify-center' : 'h-12 px-1.5',
                        s.open && 'bg-active',
                    )}
                >
                    {body}
                    {collapsed ? null : <ChevronsUpDown className="size-4 shrink-0 text-ink-3" aria-hidden />}
                </button>
            )}
        >
            {({ close }) => (
                <>
                    <MenuLabel>{t('branch.switch')}</MenuLabel>
                    {branch.accessible.map((b) => (
                        <MenuItem
                            key={b.id}
                            icon={<Building2 className="size-4" aria-hidden />}
                            hint={branch.current?.id === b.id ? <Check className="size-4 text-accent" aria-hidden /> : <span className="ltr-iso">{b.code}</span>}
                            onClick={() => {
                                close();
                                go(b.id);
                            }}
                        >
                            {b.name}
                        </MenuItem>
                    ))}
                    {branch.can_view_all ? (
                        <>
                            <MenuSeparator />
                            <MenuItem
                                icon={<Globe2 className="size-4" aria-hidden />}
                                hint={branch.current === null ? <Check className="size-4 text-accent" aria-hidden /> : null}
                                onClick={() => {
                                    close();
                                    go(null);
                                }}
                            >
                                {t('branch.all')}
                            </MenuItem>
                        </>
                    ) : null}
                </>
            )}
        </Popover>
    );
}
