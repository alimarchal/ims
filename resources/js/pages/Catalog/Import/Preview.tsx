import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Badge, Button, Card, Tabs, useConfirm, type Tone } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Change { field: string; old: string; new: string }
interface Row { row: number; label: string; action: 'create' | 'update' | 'unchanged' | 'error'; changes: Change[]; errors: string[] }
interface Sheet { key: string; title: string; rows: Row[]; counts: Record<string, number> }
interface Props { token: string; file: string; warnings: string[]; sheets: Sheet[]; totals: { create: number; update: number; unchanged: number; error: number }; expires_minutes: number }

const TONE: Record<Row['action'], Tone> = { create: 'success', update: 'info', unchanged: 'neutral', error: 'danger' };

export default function ImportPreview({ token, file, warnings, sheets, totals, expires_minutes }: Props) {
    const { t } = useT();
    const confirm = useConfirm();
    const [tab, setTab] = useState(sheets[0]?.key ?? '');
    const [onlyProblems, setOnlyProblems] = useState(true);
    const [busy, setBusy] = useState(false);
    const sheet = sheets.find((s) => s.key === tab) ?? sheets[0];
    const rows = (sheet?.rows ?? []).filter((r) => !onlyProblems || r.action !== 'unchanged');
    const apply = totals.create + totals.update;

    const save = async () => {
        const ok = await confirm({ title: t('catalog.preview.applyConfirm'), description: t('catalog.preview.applyBody', { n: apply, e: totals.error }), confirmLabel: t('catalog.preview.apply', { n: apply }) });
        if (!ok.confirmed) return;
        setBusy(true);
        router.post(`/academics/import/${token}/apply`, {}, { onFinish: () => setBusy(false) });
    };

    return (
        <AppLayout title={t('catalog.preview.title')} subtitle={t('catalog.preview.file', { file })} backHref="/academics/import"
            actions={<>
                <Button variant="secondary" onClick={() => router.delete(`/academics/import/${token}`)}>{t('catalog.preview.cancel')}</Button>
                <Button variant="primary" disabled={apply === 0 || busy} loading={busy} onClick={() => void save()} data-testid="apply">{apply ? t('catalog.preview.apply', { n: apply }) : t('catalog.preview.nothing')}</Button>
            </>}>
            <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {(['create', 'update', 'unchanged', 'error'] as const).map((k) => (
                    <Card key={k}><p className="text-[12px] text-ink-3">{t(`catalog.preview.${k}` as MessageKey)}</p><p className="text-[26px] font-semibold tabular-nums text-ink">{totals[k]}</p></Card>
                ))}
            </div>
            <p className="mb-3 text-[12px] text-ink-3">{t('catalog.preview.expires', { n: expires_minutes })}</p>
            {warnings.length ? (
                <Card className="mb-4"><h2 className="text-[14px] font-semibold text-ink">{t('catalog.preview.warnings')}</h2>
                    <ul className="mt-1 list-disc ps-5 text-[13px] text-ink-2">{warnings.map((w) => <li key={w}>{w}</li>)}</ul></Card>
            ) : null}

            <Tabs label={t('catalog.preview.title')} value={tab} onChange={setTab} className="mb-3"
                tabs={sheets.map((s) => ({ key: s.key, label: t(`catalog.import.sheet.${s.key}` as MessageKey), count: s.rows.length }))} />
            <label className="mb-3 flex items-center gap-2 text-[13px] text-ink-2">
                <input type="checkbox" className="size-4 accent-[var(--color-accent)]" checked={onlyProblems} onChange={(e) => setOnlyProblems(e.target.checked)} />{t('catalog.preview.onlyProblems')}
            </label>
            <Card flush className="overflow-hidden">
                {rows.length === 0 ? <p className="p-5 text-[14px] text-ink-3">{sheet?.rows.length ? t('catalog.preview.empty') : t('catalog.preview.noRows')}</p> : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[560px] text-[14px]">
                            <thead><tr className="border-b border-line text-start text-[12px] uppercase tracking-wide text-ink-3">
                                <th className="px-3 py-2 text-start font-semibold">{t('catalog.preview.row')}</th>
                                <th className="px-3 py-2 text-start font-semibold">{t('catalog.preview.item')}</th>
                                <th className="px-3 py-2 text-start font-semibold">{t('catalog.status')}</th>
                                <th className="px-3 py-2 text-start font-semibold">{t('catalog.preview.what')}</th>
                            </tr></thead>
                            <tbody>
                                {rows.slice(0, 500).map((r) => (
                                    <tr key={`${r.row}-${r.label}`} className="border-b border-line align-top">
                                        <td className="px-3 py-2 tabular-nums text-ink-3">{r.row}</td>
                                        <td className="ltr-iso px-3 py-2 font-medium text-ink">{r.label}</td>
                                        <td className="px-3 py-2"><Badge tone={TONE[r.action]}>{t(`catalog.preview.action.${r.action}` as MessageKey)}</Badge></td>
                                        <td className="px-3 py-2 text-[13px]">
                                            {r.errors.map((e) => <p key={e} className="text-danger">{e}</p>)}
                                            {r.changes.map((c) => <p key={c.field} className="text-ink-2"><span className="ltr-iso font-medium">{c.field}</span>: <span className="ltr-iso text-ink-3 line-through">{c.old || '—'}</span> <span aria-hidden>→</span> <span className="ltr-iso font-medium text-ink">{c.new || '—'}</span></p>)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </AppLayout>
    );
}
