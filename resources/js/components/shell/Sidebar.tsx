import { Link, usePage } from '@inertiajs/react';
import { GraduationCap } from 'lucide-react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { iconFor } from '@/lib/icons';
import { activeItem } from '@/lib/nav';
import type { Company, NavGroup } from '@/types/core';

interface Props {
    nav: ReadonlyArray<NavGroup>;
    company: Company | null;
    appName: string;
    /** Icon rail (tablet): icons only, labels as tooltips. */
    rail?: boolean;
    onNavigate?: () => void;
}

/** Brand mark: institute logo (same-origin URL) or a neutral icon tile. */
/** `dense` (phone header): short name only, one line. */
export function Brand({ company, appName, compact, dense }: { company: Company | null; appName: string; compact?: boolean; dense?: boolean }) {
    return (
        <div className={cn('flex min-w-0 items-center gap-2.5', compact && 'justify-center')}>
            {company?.logo_url ? (
                <img src={company.logo_url} alt="" className="size-9 shrink-0 rounded-[10px] object-contain" />
            ) : (
                <span className="grid size-9 shrink-0 place-items-center rounded-[10px] bg-gradient-to-br from-[#0a84ff] to-[#5e5ce6] text-white shadow-[0_2px_8px_rgb(10_132_255/0.35)]">
                    <GraduationCap className="size-5" aria-hidden />
                </span>
            )}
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

/** Sidebar body: grouped nav from the server (`nav` prop). Full labels on desktop, icon rail on tablet, inside the drawer on phones. */
export function SidebarNav({ nav, company, appName, rail, onNavigate }: Props) {
    const { url } = usePage();
    const { pick } = useT();
    const current = activeItem(nav, url);
    return (
        <div className="flex h-full min-h-0 flex-col">
            <div className={cn('mb-4 shrink-0', rail ? 'px-0' : 'px-2')}>
                <Brand company={company} appName={appName} compact={rail} />
            </div>
            <nav aria-label={pick({ en: 'Main', ur: 'مرکزی' })} className="scrollbar-none -mx-1 min-h-0 flex-1 overflow-y-auto px-1 pb-4">
                {nav.map((g) => (
                    <div key={g.key} className="mb-4">
                        {rail ? <div className="mx-auto mb-2 h-px w-6 bg-line" aria-hidden /> : <p className="mb-1 px-2.5 text-[11px] font-semibold tracking-wide text-ink-3 uppercase">{pick(g.label)}</p>}
                        <ul className="flex flex-col gap-0.5">
                            {g.items.map((item) => {
                                const Icon = iconFor(item.icon);
                                const on = current?.key === item.key;
                                const label = pick(item.label);
                                return (
                                    <li key={item.key}>
                                        <Link
                                            href={item.href}
                                            onClick={onNavigate}
                                            aria-current={on ? 'page' : undefined}
                                            title={rail ? label : undefined}
                                            className={cn(
                                                'group relative flex items-center gap-3 rounded-[10px] font-medium transition duration-150',
                                                rail ? 'mx-auto size-11 justify-center' : 'h-10 px-2.5 text-[14px] lg:h-9 lg:text-[13.5px]',
                                                on ? 'bg-accent-solid text-white shadow-[0_1px_3px_rgb(0_113_227/0.35)]' : 'text-ink-2 hover:bg-hover hover:text-ink',
                                            )}
                                        >
                                            <Icon className={cn('size-[18px] shrink-0', !on && 'text-ink-3 group-hover:text-ink-2')} aria-hidden />
                                            {rail ? <span className="sr-only">{label}</span> : <span className="min-w-0 flex-1 truncate">{label}</span>}
                                            {item.badge !== null && item.badge !== 0 ? (
                                                <span
                                                    className={cn(
                                                        'grid h-5 min-w-5 place-items-center rounded-full px-1.5 text-[11px] leading-none font-semibold',
                                                        on ? 'bg-white/25 text-white' : 'bg-danger-solid text-white',
                                                        rail && 'absolute -end-0.5 -top-0.5 h-4 min-w-4 px-1 text-[10px]',
                                                    )}
                                                >
                                                    {item.badge}
                                                </span>
                                            ) : null}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                ))}
            </nav>
        </div>
    );
}
