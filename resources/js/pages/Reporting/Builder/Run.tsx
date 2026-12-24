import { Link, router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { Badge, Button, Card, buttonClass } from '@/components/ui';
import { ResultTable, type Definition, type Field, type OutColumn, type Result } from '@/components/reporting/builder';
import { PrintMenu } from '@/components/print';
import { CsvLink } from '@/components/reporting/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    report: { id: string; name: string; source_label: { en: string; ur: string }; shared: boolean; editable: boolean; definition: Definition };
    fields: Field[]; columns: OutColumn[]; result: Result; can_export: boolean;
}

export default function BuilderRun({ report, fields, columns, result, can_export }: Props) {
    const { t, pick } = useT();
    const pages = Math.max(1, Math.ceil(result.total / result.per_page));
    const label = (k: string) => { const f = fields.find((x) => x.key === k); return f ? pick(f.label) : k; };
    const filterText = report.definition.filters.map((f) => {
        const v = Array.isArray(f.value) ? (f.value as string[]).join(f.op === 'between' ? ' – ' : ', ') : String(f.value ?? '');
        return `${label(f.field)} ${t(`reporting.builder.op.${f.op}` as MessageKey)}${v ? ` ${v}` : ''}`;
    });
    const go = (page: number) => router.get(`/reporting/builder/run/${report.id}`, { page }, { preserveScroll: true });

    return (
        <AppLayout title={report.name} backHref="/reporting/builder"
            subtitle={<span className="flex flex-wrap items-center gap-1.5"><Badge>{pick(report.source_label)}</Badge>{report.shared ? <Badge tone="accent">{t('reporting.builder.shared')}</Badge> : null}<span>{t('reporting.builder.rows', { n: result.total })}</span></span>}
            actions={
                <div className="flex gap-2">
                    {report.editable ? <Link href={`/reporting/builder/${report.id}/edit`} className={buttonClass('secondary')}><Pencil className="size-4" aria-hidden />{t('reporting.rem.edit')}</Link> : null}
                    {can_export ? <><PrintMenu url={`/reporting/builder/run/${report.id}/pdf`} title={report.name} orient variant="primary" /><CsvLink href={`/reporting/builder/run/${report.id}/csv`} /></> : null}
                </div>
            }>
            {filterText.length ? <p className="mb-3 flex flex-wrap gap-1.5 text-[12px] text-ink-3">{filterText.map((x) => <span key={x} className="rounded-full bg-active px-2.5 py-1">{x}</span>)}</p> : null}
            <Card flush>
                <ResultTable columns={columns} result={result} />
                {pages > 1 ? (
                    <div className="flex items-center justify-between border-t border-line px-4 py-2 text-[13px] text-ink-3">
                        <span>{t('reporting.builder.page', { page: result.page, pages })}</span>
                        <div className="flex gap-2">
                            <Button variant="ghost" size="sm" disabled={result.page <= 1} onClick={() => go(result.page - 1)}>{t('reporting.builder.prev')}</Button>
                            <Button variant="ghost" size="sm" disabled={result.page >= pages} onClick={() => go(result.page + 1)}>{t('reporting.builder.next')}</Button>
                        </div>
                    </div>
                ) : null}
            </Card>
        </AppLayout>
    );
}
