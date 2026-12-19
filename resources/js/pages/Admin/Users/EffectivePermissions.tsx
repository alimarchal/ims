import { useMemo, useState } from 'react';
import { Ban, Check, KeyRound, Search, ShieldCheck, X } from 'lucide-react';
import { Badge, Input, Sheet, Switch } from '@/components/ui';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import type { UserOptions } from '@/pages/Admin/Users/Index';
import type { Explain } from '@/pages/Admin/Users/Form';

/**
 * "Effective permissions" explainer: every permission the user ends up with, and why (which role, a direct grant, or a per-user
 * grant / deny; a deny always wins). Grouped by module, searchable; not-allowed ones on request.
 */
export function EffectivePermissionsSheet({ open, onClose, rows, options }: { open: boolean; onClose: () => void; rows: Explain[]; options: UserOptions }) {
    const { t, pick } = useT();
    const [query, setQuery] = useState('');
    const [showAll, setShowAll] = useState(false);
    const labels = useMemo(() => new Map(options.permissions.map((p) => [p.name, p.label])), [options.permissions]);
    const roleLabel = (r: string) => pick(options.role_labels?.[r] ?? options.roles.find((o) => o.value === r)?.label) || r;

    const q = query.trim().toLocaleLowerCase();
    const groups = useMemo(() => {
        const out = new Map<string, Explain[]>();
        for (const row of rows) {
            if (!showAll && !row.effective && row.override !== 'deny') continue;
            const label = labels.get(row.permission);
            if (q && !row.permission.includes(q) && !(label && (label.en.toLocaleLowerCase().includes(q) || label.ur.includes(q)))) continue;
            out.set(row.module, [...(out.get(row.module) ?? []), row]);
        }
        return [...out.entries()];
    }, [rows, showAll, q, labels]);

    const allowed = rows.filter((r) => r.effective).length;

    return (
        <Sheet open={open} onClose={onClose} title={t('access.explain.title')} description={t('access.explain.desc')} size="md" data-testid="explain-sheet">
            <div className="flex flex-col gap-4">
                <div className="flex items-center gap-2">
                    <Badge tone="success" icon={<Check className="size-3.5" aria-hidden />}>
                        <span className="ltr-iso">{allowed}</span> {t('access.explain.allowed')}
                    </Badge>
                </div>
                <Input label={t('access.explain.search')} hideLabel placeholder={t('access.explain.search')} leading={<Search className="size-4" aria-hidden />} type="search" value={query} onChange={(e) => setQuery(e.target.value)} />
                <Switch label={t('access.explain.showAll')} checked={showAll} onChange={setShowAll} />
                {groups.map(([module, list]) => (
                    <section key={module}>
                        <h3 className="mb-1.5 text-[12px] font-semibold tracking-wide text-ink-3 uppercase">{pick(options.modules?.[module]) || module}</h3>
                        <ul className="divide-y divide-line overflow-hidden rounded-[14px] bg-surface-2">
                            {list.map((row) => {
                                const label = labels.get(row.permission);
                                const denied = row.override === 'deny';
                                return (
                                    <li key={row.permission} className="flex items-start gap-3 px-3 py-2.5">
                                        <span className={cn('mt-0.5 grid size-6 shrink-0 place-items-center rounded-full', row.effective ? 'bg-success-soft text-success' : denied ? 'bg-danger-soft text-danger' : 'bg-active text-ink-3')}>
                                            {row.effective ? <Check className="size-3.5" aria-hidden /> : denied ? <Ban className="size-3.5" aria-hidden /> : <X className="size-3.5" aria-hidden />}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-[13.5px] text-ink" dir="auto">{label ? pick(label) : row.permission}</span>
                                            <span className="mt-1 flex flex-wrap gap-1">
                                                {row.roles.length ? (
                                                    <Badge icon={<ShieldCheck className="size-3" aria-hidden />}>{t('access.explain.viaRole', { roles: row.roles.map(roleLabel).join(', ') })}</Badge>
                                                ) : null}
                                                {row.direct ? <Badge tone="info">{t('access.explain.direct')}</Badge> : null}
                                                {row.override === 'grant' ? (
                                                    <Badge tone="success" icon={<KeyRound className="size-3" aria-hidden />}>{t('access.explain.grant')}</Badge>
                                                ) : null}
                                                {denied ? <Badge tone="danger">{t('access.explain.deny')}</Badge> : null}
                                                {!row.effective && !denied && !row.roles.length ? <Badge>{t('access.explain.none')}</Badge> : null}
                                            </span>
                                        </span>
                                        <span className="ltr-iso mt-0.5 shrink-0 text-[11px] text-ink-3 max-sm:hidden">{row.permission}</span>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))}
            </div>
        </Sheet>
    );
}
