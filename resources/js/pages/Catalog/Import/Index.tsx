import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Download, FileSpreadsheet, FileUp } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, Select, buttonClass } from '@/components/ui';
import { FileDrop } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Sheet { key: string; title: string; columns: string[]; required: string[]; lists: Record<string, string[]> }
interface Recent { at: string | null; by: string | null; file: string | null; created: number; updated: number; skipped: number }
interface Props { sheets: Sheet[]; recent: Recent[]; can: { fees: boolean } }

export default function ImportIndex({ sheets, recent, can }: Props) {
    const { t } = useT();
    const [files, setFiles] = useState<File[]>([]);
    const [type, setType] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const visible = sheets.filter((s) => s.key !== 'fee_rates' || can.fees);
    const isCsv = files[0]?.name.toLowerCase().endsWith('.csv') ?? false;

    const upload = () => {
        if (!files[0]) return;
        setBusy(true);
        setError(undefined);
        router.post('/academics/import/preview', { file: files[0], ...(isCsv && type ? { type } : {}) }, {
            forceFormData: true,
            onError: (e) => setError(e.file ?? Object.values(e)[0]),
            onFinish: () => setBusy(false),
        });
    };

    return (
        <AppLayout title={t('catalog.import.title')} subtitle={t('catalog.import.subtitle')}>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <div className="grid gap-5">
                    <div className="grid gap-5 lg:grid-cols-2">
                        <Card className="flex flex-col">
                            <CardHeader title={t('catalog.import.step1')} description={t('catalog.import.step1.hint')} icon={<FileSpreadsheet className="size-4.5" aria-hidden />} />
                            <div className="flex flex-wrap gap-2">
                                <a className={buttonClass('primary', 'md')} href="/academics/import/template" data-testid="template"><FileSpreadsheet className="size-4" aria-hidden />{t('catalog.import.template')}</a>
                                <a className={buttonClass('secondary', 'md')} href="/academics/export" data-testid="export"><Download className="size-4" aria-hidden />{t('catalog.import.export')}</a>
                            </div>
                            <p className="mt-5 mb-2 text-[13px] font-medium text-ink-2">{t('catalog.import.csv')}</p>
                            <ul className="flex flex-wrap gap-2">
                                {visible.map((s) => (
                                    <li key={s.key}><a className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-active px-3 text-[13px] font-medium text-ink hover:bg-hover max-lg:min-h-11" href={`/academics/export?format=csv&sheet=${s.key}`}><Download className="size-3.5 text-ink-3" aria-hidden />{t(`catalog.import.sheet.${s.key}` as MessageKey)}</a></li>
                                ))}
                            </ul>
                        </Card>
                        <Card className="flex flex-col">
                            <CardHeader title={t('catalog.import.step3')} description={t('catalog.import.step3.hint')} icon={<FileUp className="size-4.5" aria-hidden />} />
                            <FileDrop label={t('catalog.import.file')} files={files} onChange={setFiles} accept=".xlsx,.csv" maxSizeMb={5} hint={t('catalog.import.fileHint')} error={error} />
                            {isCsv ? (
                                <Select label={t('catalog.import.csvType')} fieldClassName="mt-3" value={type} onChange={(e) => setType(e.target.value)}
                                    options={[{ value: '', label: t('catalog.import.csvAuto') }, ...visible.map((s) => ({ value: s.key, label: t(`catalog.import.sheet.${s.key}` as MessageKey) }))]} />
                            ) : null}
                            <div className="mt-4 flex justify-end">
                                <Button variant="primary" icon={<FileUp className="size-4" aria-hidden />} disabled={!files[0] || busy} loading={busy} onClick={upload} data-testid="check-file">{t('catalog.import.check')}</Button>
                            </div>
                        </Card>
                    </div>
                    <Card>
                        <CardHeader title={t('catalog.import.step2')} description={t('catalog.import.step2.hint')} />
                        <div className="grid items-start gap-3 md:grid-cols-2">
                            {visible.map((s) => (
                                <details key={s.key} className="rounded-xl border border-line px-4 py-3">
                                    <summary className="cursor-pointer text-[14px] font-medium text-ink">{t(`catalog.import.sheet.${s.key}` as MessageKey)}</summary>
                                    <ul className="mt-3 flex flex-wrap gap-1.5">
                                        {s.columns.map((c) => <li key={c}><Badge tone={s.required.includes(c) ? 'accent' : 'neutral'}><span className="ltr-iso">{c}</span>{s.required.includes(c) ? ` · ${t('catalog.import.required')}` : ''}</Badge></li>)}
                                    </ul>
                                    {Object.keys(s.lists).length ? (
                                        <dl className="mt-3 space-y-1 text-[12px] text-ink-3">
                                            {Object.entries(s.lists).map(([col, vals]) => <div key={col}><dt className="inline font-medium text-ink-2"><span className="ltr-iso">{col}</span>: </dt><dd className="ltr-iso inline">{vals.join(', ')}</dd></div>)}
                                        </dl>
                                    ) : null}
                                </details>
                            ))}
                        </div>
                        <ul className="mt-4 list-disc space-y-1 ps-5 text-[13.5px] text-ink-2">
                            <li>{t('catalog.import.rule1')}</li><li>{t('catalog.import.rule2')}</li><li>{t('catalog.import.rule3')}</li>
                        </ul>
                    </Card>
                </div>
                <Card flush className="xl:sticky xl:top-20">
                    <div className="p-5 pb-0"><CardHeader title={t('catalog.import.recent')} className="mb-3" /></div>
                    {recent.length === 0 ? <EmptyState compact title={t('catalog.import.recentEmpty')} /> : (
                        <ul className="divide-y divide-line">
                            {recent.map((r, i) => (
                                <li key={i} className="px-5 py-3 text-[13px]">
                                    <span className="ltr-iso block truncate font-medium text-ink">{r.file}</span>
                                    <span className="block text-ink-3">{r.by} · {formatDate(r.at, true)}</span>
                                    <span className="block text-ink-2">{t('catalog.import.recentLine', { created: r.created, updated: r.updated, skipped: r.skipped })}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
