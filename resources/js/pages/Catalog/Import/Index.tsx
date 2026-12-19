import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Download, FileSpreadsheet, FileUp } from 'lucide-react';
import { Badge, Button, Card, buttonClass } from '@/components/ui';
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
        <AppLayout title={t('catalog.import.title')} subtitle={t('catalog.import.subtitle')} narrow>
            <Card className="mb-4">
                <h2 className="text-[16px] font-semibold text-ink">{t('catalog.import.step1')}</h2>
                <p className="mt-1 text-[13px] text-ink-3">{t('catalog.import.step1.hint')}</p>
                <div className="mt-3 flex flex-wrap gap-2">
                    <a className={buttonClass('primary', 'md')} href="/academics/import/template" data-testid="template"><FileSpreadsheet className="me-2 size-4" aria-hidden />{t('catalog.import.template')}</a>
                    <a className={buttonClass('secondary', 'md')} href="/academics/export" data-testid="export"><Download className="me-2 size-4" aria-hidden />{t('catalog.import.export')}</a>
                </div>
                <p className="mt-3 text-[12px] text-ink-3">{t('catalog.import.csv')}:{' '}
                    {visible.map((s, i) => (
                        <span key={s.key}>{i ? ' · ' : ''}<a className="text-accent underline" href={`/academics/export?format=csv&sheet=${s.key}`}>{t(`catalog.import.sheet.${s.key}` as MessageKey)}</a></span>
                    ))}
                </p>
            </Card>

            <Card className="mb-4">
                <h2 className="text-[16px] font-semibold text-ink">{t('catalog.import.step2')}</h2>
                <p className="mt-1 text-[13px] text-ink-3">{t('catalog.import.step2.hint')}</p>
                <div className="mt-3 space-y-3">
                    {visible.map((s) => (
                        <details key={s.key} className="rounded-xl border border-line px-3 py-2">
                            <summary className="cursor-pointer text-[14px] font-medium text-ink">{t(`catalog.import.sheet.${s.key}` as MessageKey)}</summary>
                            <ul className="mt-2 flex flex-wrap gap-1.5">
                                {s.columns.map((c) => <li key={c}><Badge tone={s.required.includes(c) ? 'accent' : 'neutral'}><span className="ltr-iso">{c}</span>{s.required.includes(c) ? ` · ${t('catalog.import.required')}` : ''}</Badge></li>)}
                            </ul>
                            {Object.keys(s.lists).length ? (
                                <dl className="mt-2 space-y-1 text-[12px] text-ink-3">
                                    {Object.entries(s.lists).map(([col, vals]) => <div key={col}><dt className="inline font-medium text-ink-2"><span className="ltr-iso">{col}</span>: </dt><dd className="ltr-iso inline">{vals.join(', ')}</dd></div>)}
                                </dl>
                            ) : null}
                        </details>
                    ))}
                </div>
                <ul className="mt-3 list-disc space-y-1 ps-5 text-[13px] text-ink-2">
                    <li>{t('catalog.import.rule1')}</li><li>{t('catalog.import.rule2')}</li><li>{t('catalog.import.rule3')}</li>
                </ul>
            </Card>

            <Card className="mb-4">
                <h2 className="text-[16px] font-semibold text-ink">{t('catalog.import.step3')}</h2>
                <p className="mt-1 mb-3 text-[13px] text-ink-3">{t('catalog.import.step3.hint')}</p>
                <FileDrop label={t('catalog.import.file')} files={files} onChange={setFiles} accept=".xlsx,.csv" maxSizeMb={5} hint={t('catalog.import.fileHint')} error={error} />
                {isCsv ? (
                    <label className="mt-3 block text-[13px] text-ink-2">{t('catalog.import.csvType')}
                        <select className="mt-1 block w-full rounded-xl border border-line bg-surface px-3 py-2 text-[14px]" value={type} onChange={(e) => setType(e.target.value)}>
                            <option value="">{t('catalog.import.csvAuto')}</option>
                            {visible.map((s) => <option key={s.key} value={s.key}>{t(`catalog.import.sheet.${s.key}` as MessageKey)}</option>)}
                        </select>
                    </label>
                ) : null}
                <div className="mt-4 flex justify-end">
                    <Button variant="primary" icon={<FileUp className="size-4" aria-hidden />} disabled={!files[0] || busy} loading={busy} onClick={upload} data-testid="check-file">{t('catalog.import.check')}</Button>
                </div>
            </Card>

            <Card>
                <h2 className="text-[16px] font-semibold text-ink">{t('catalog.import.recent')}</h2>
                {recent.length === 0 ? <p className="mt-2 text-[13px] text-ink-3">{t('catalog.import.recentEmpty')}</p> : (
                    <ul className="mt-2 divide-y divide-line">
                        {recent.map((r, i) => (
                            <li key={i} className="flex flex-wrap items-center justify-between gap-2 py-2 text-[13px]">
                                <span className="text-ink"><span className="ltr-iso">{r.file}</span> <span className="text-ink-3">{r.by} · {formatDate(r.at, true)}</span></span>
                                <span className="text-ink-2">{t('catalog.import.recentLine', { created: r.created, updated: r.updated, skipped: r.skipped })}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AppLayout>
    );
}
