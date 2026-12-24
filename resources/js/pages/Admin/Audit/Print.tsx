import { Fragment, useEffect } from 'react';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui';
import { PrintHeader } from '@/components/print/PrintHeader';
import { printPage } from '@/components/print/usePrint';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { I18nLabel } from '@/types/core';
import type { AuditRow } from '@/pages/Admin/Audit/types';

type Row = Omit<AuditRow, 'changes' | 'facts'>;

/** A4 list of the filtered entries (own tab); opens the print dialog by itself. */
export default function AuditPrint({ rows, truncated, filters }: { rows: Row[]; truncated: boolean; filters: { key: string; value: string | I18nLabel }[] }) {
    const { t, pick } = useT();
    useEffect(() => {
        const timer = window.setTimeout(() => printPage({ title: t('core.audit.title') }), 400);
        return () => window.clearTimeout(timer);
        // once, when the page opens
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const label = (key: string) => t((key === 'q' ? 'admin.audit.searchLabel' : key === 'sensitive' ? 'admin.audit.sensitiveOnly' : `admin.audit.${key}`) as MessageKey);

    return (
        <main className="mx-auto max-w-5xl bg-surface p-6 text-ink">
            <Head title={t('core.audit.title')} />
            <div className="no-print mb-5 flex items-center justify-between gap-3">
                <p className="text-[13px] text-ink-3">{t('admin.audit.printCount', { n: rows.length })}</p>
                <Button variant="primary" icon={<Printer className="size-4" aria-hidden />} onClick={() => printPage({ title: t('core.audit.title') })}>{t('print.title')}</Button>
            </div>
            <PrintHeader title={t('core.audit.title')} filters={filters.map((f) => ({ keys: [f.key], label: label(f.key), value: f.key === 'sensitive' ? t('admin.yes') : pick(f.value) }))} />
            {truncated ? <p className="my-2 text-[13px] font-medium">{t('admin.audit.truncated', { n: rows.length })}</p> : null}
            <table className="print-table w-full text-[13px] [&_td]:border [&_td]:border-line [&_td]:px-2 [&_td]:py-1.5 [&_th]:border [&_th]:border-line [&_th]:px-2 [&_th]:py-1.5 [&_th]:text-start">
                <thead>
                    <tr>
                        <th scope="col">{t('admin.audit.time')}</th>
                        <th scope="col">{t('admin.audit.what')}</th>
                        <th scope="col">{t('admin.audit.area')}</th>
                        <th scope="col">{t('admin.audit.branch')}</th>
                        <th scope="col">{t('admin.audit.ip')}</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r, i) => (
                        <Fragment key={r.id}>
                            {rows[i - 1]?.day !== r.day ? <tr><th scope="colgroup" colSpan={5}>{formatDate(r.day)}</th></tr> : null}
                            <tr>
                                <td><span className="ltr-iso">{r.time}</span></td>
                                <td dir="auto">{pick(r.sentence)}</td>
                                <td>{pick(r.area)}</td>
                                <td>{r.branch ?? '—'}</td>
                                <td><span className="ltr-iso">{r.ip ?? '—'}</span></td>
                            </tr>
                        </Fragment>
                    ))}
                </tbody>
            </table>
            {rows.length === 0 ? <p className="py-6 text-center text-[13px] text-ink-3">{t('core.audit.empty')}</p> : null}
        </main>
    );
}
