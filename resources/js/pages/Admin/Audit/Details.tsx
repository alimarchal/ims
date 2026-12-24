import { Link } from '@inertiajs/react';
import { ExternalLink, ShieldAlert } from 'lucide-react';
import { Badge, DescriptionList, Sheet } from '@/components/ui';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { AuditRow } from '@/pages/Admin/Audit/types';

/** One entry in full: who, when, where, the record, and what was changed from and to. */
export function AuditDetails({ row, onClose }: { row: AuditRow | null; onClose: () => void }) {
    const { t, pick } = useT();
    const value = (v: string | null) => (v === null ? '—' : v === 'true' ? t('admin.yes') : v === 'false' ? t('admin.no') : v);
    if (!row) return null;

    return (
        <Sheet open onClose={onClose} size="lg" title={<span dir="auto">{pick(row.sentence)}</span>} description={`${formatDate(row.day)} · ${row.time}`} data-testid="audit-details">
            <div className="flex flex-col gap-6">
                <div className="flex flex-wrap gap-2">
                    <Badge tone={row.action.tone}>{pick(row.action)}</Badge>
                    <Badge>{pick(row.area)}</Badge>
                    {row.sensitive ? <Badge tone="danger" icon={<ShieldAlert className="size-3.5" aria-hidden />}>{t('admin.audit.sensitive')}</Badge> : null}
                </div>

                <DescriptionList
                    items={[
                        { label: t('admin.audit.user'), value: row.who ?? t('admin.audit.system') },
                        { label: t('admin.audit.branch'), value: row.branch ?? t('admin.audit.institute') },
                        {
                            label: row.record ? pick(row.record) : t('admin.audit.record'),
                            value: row.record?.href ? (
                                <Link href={row.record.href} className="inline-flex items-center gap-1.5 font-medium text-accent hover:underline">
                                    <span dir="auto">{row.record.name}</span>
                                    <ExternalLink className="size-3.5" aria-hidden />
                                </Link>
                            ) : (
                                (row.record?.name ?? '—')
                            ),
                        },
                        { label: t('admin.audit.ip'), value: row.ip ? <span className="ltr-iso">{row.ip}</span> : '—' },
                    ]}
                />
                {row.note ? <p className="text-[14px] text-ink-2" dir="auto">{row.note}</p> : null}

                {row.changes.length > 0 ? (
                    <section>
                        <h3 className="mb-2 text-[13px] font-semibold text-ink-2">{t('admin.audit.changes')}</h3>
                        <div className="overflow-x-auto rounded-xl bg-surface shadow-[0_0_0_1px_var(--border)]">
                            <table className="w-full text-[13.5px]">
                                <thead>
                                    <tr className="bg-surface-2 text-[12px] text-ink-3">
                                        <th scope="col" className="px-3.5 py-2 text-start font-medium">{t('admin.audit.field')}</th>
                                        <th scope="col" className="px-3.5 py-2 text-start font-medium">{t('admin.audit.before')}</th>
                                        <th scope="col" className="px-3.5 py-2 text-start font-medium">{t('admin.audit.after')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {row.changes.map((c, i) => (
                                        <tr key={i} className="align-top">
                                            <th scope="row" className="px-3.5 py-2.5 text-start font-medium text-ink-2">{pick(c.field)}</th>
                                            <td className="px-3.5 py-2.5 break-words text-ink-3" dir="auto">{value(c.old)}</td>
                                            <td className="px-3.5 py-2.5 font-medium break-words text-ink" dir="auto">{c.known === false ? t('admin.audit.notRecorded') : value(c.new)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ) : null}

                {row.facts.length > 0 ? (
                    <section>
                        <h3 className="mb-2 text-[13px] font-semibold text-ink-2">{t('admin.audit.facts')}</h3>
                        <dl className="divide-y divide-line rounded-xl bg-surface shadow-[0_0_0_1px_var(--border)]">
                            {row.facts.map((f, i) => (
                                <div key={i} className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 px-3.5 py-2.5 text-[13.5px]">
                                    <dt className="text-ink-3">{pick(f.field)}</dt>
                                    <dd className="break-words text-ink" dir="auto">{value(f.value)}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                ) : null}

                {row.changes.length === 0 && row.facts.length === 0 ? <p className="text-[13px] text-ink-3">{t('admin.audit.noDetails')}</p> : null}
                <p className="text-[12px] text-ink-3">{t('admin.audit.reference')}: <span className="ltr-iso">#{row.id} · {row.event}</span></p>
            </div>
        </Sheet>
    );
}
