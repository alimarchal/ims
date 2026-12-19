import { router } from '@inertiajs/react';
import { Building2, Check, ChevronDown, Globe2 } from 'lucide-react';
import { MenuItem, MenuLabel, MenuSeparator, Popover } from '@/components/ui';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';
import type { BranchState } from '@/types/core';

/** Branch switch endpoint (backend contract): POST /branch/switch { branch_id: uuid | null }  (null = all branches, needs can_view_all). */
export const BRANCH_SWITCH_URL = '/branch/switch';

/** Current branch + switcher. Hidden when the user has a single branch and cannot view all. */
export function BranchSwitcher({ branch, compact }: { branch: BranchState; compact?: boolean }) {
    const many = branch.accessible.length > 1 || branch.can_view_all;
    const label = branch.current ? branch.current.name : t('branch.all');
    if (!many) {
        return branch.current ? (
            <span className="hidden items-center gap-1.5 rounded-full bg-active px-3 py-1.5 text-[13px] font-medium text-ink-2 sm:inline-flex">
                <Building2 className="size-3.5" aria-hidden />
                {branch.current.name}
            </span>
        ) : null;
    }
    const go = (id: string | null) => router.post(BRANCH_SWITCH_URL, { branch_id: id }, { preserveScroll: true });
    return (
        <Popover
            label={t('branch.switch')}
            role="menu"
            align="end"
            panelClassName="w-64"
            trigger={(p) => (
                <button
                    {...p}
                    type="button"
                    data-testid="branch-switcher"
                    className={cn('inline-flex h-9 max-w-52 items-center gap-1.5 rounded-full bg-active ps-3 pe-2 text-[13px] font-medium text-ink transition hover:bg-[var(--border-strong)]', compact && 'size-9 justify-center p-0')}
                    aria-label={compact ? `${t('branch.switch')}: ${label}` : undefined}
                >
                    {branch.current ? <Building2 className="size-4 shrink-0 text-ink-2" aria-hidden /> : <Globe2 className="size-4 shrink-0 text-ink-2" aria-hidden />}
                    {compact ? null : (
                        <>
                            <span className="truncate">{label}</span>
                            <ChevronDown className="size-3.5 shrink-0 text-ink-3" aria-hidden />
                        </>
                    )}
                </button>
            )}
        >
            {({ close }) => (
                <>
                    <MenuLabel>{t('branch.switch')}</MenuLabel>
                    {branch.accessible.map((b) => (
                        <MenuItem key={b.id} icon={<Building2 className="size-4" aria-hidden />} hint={branch.current?.id === b.id ? <Check className="size-4 text-accent" aria-hidden /> : <span className="ltr-iso">{b.code}</span>} onClick={() => { close(); go(b.id); }}>
                            {b.name}
                        </MenuItem>
                    ))}
                    {branch.can_view_all ? (
                        <>
                            <MenuSeparator />
                            <MenuItem icon={<Globe2 className="size-4" aria-hidden />} hint={branch.current === null ? <Check className="size-4 text-accent" aria-hidden /> : null} onClick={() => { close(); go(null); }}>
                                {t('branch.all')}
                            </MenuItem>
                        </>
                    ) : null}
                </>
            )}
        </Popover>
    );
}
