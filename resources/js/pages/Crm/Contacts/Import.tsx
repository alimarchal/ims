import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, FileSpreadsheet, Loader2, ShieldCheck, Upload } from 'lucide-react';
import { Badge, Button, Card, CardHeader, Checkbox, Input, LinkButton, Select, StatusPill, Wizard, useDialog, type WizardStep } from '@/components/ui';
import { ChannelPicker, Phone, type Channel } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { HttpError, http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface ImportState {
    id: string; filename: string; format: string; status: string; total: number; processed: number; new: number; duplicate: number; invalid: number; error: string | null;
    mapping: Record<string, number | null>; options: { tags?: string[]; source?: string; consent_channels?: string[] }; consent_confirmed_at: string | null; created_at: string; finished_at: string | null; by: string | null;
}
type Full = ImportState & { header?: string[]; sample?: string[][] };
interface Scan { total: number; new: number; duplicate: number; invalid: number; sample: Row[]; errors: Row[] }
interface Row { row: number; status: 'new' | 'duplicate' | 'invalid'; reason: string | null; name: string; phone: string | null; email: string | null; tags: string[] }

interface Props {
    import: Full | null;
    history: ImportState[];
    options: { sources: string[]; max_rows: number };
    fields: string[];
    xlsx: boolean;
}

const RUNNING = ['queued', 'running'];

export default function ContactsImport({ import: initial, history, options, fields, xlsx }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [imp, setImp] = useState<Full | null>(initial);
    const [step, setStep] = useState(0);
    const [busy, setBusy] = useState(false);
    const [mapping, setMapping] = useState<Record<string, number | null>>(initial?.mapping ?? {});
    const [scan, setScan] = useState<Scan | null>(null);
    const [tags, setTags] = useState((initial?.options.tags ?? []).join(', '));
    const [source, setSource] = useState(initial?.options.source ?? 'import');
    const [channels, setChannels] = useState<Channel[]>((initial?.options.consent_channels ?? []) as Channel[]);
    const [confirm, setConfirm] = useState(false);
    const fileRef = useRef<HTMLInputElement>(null);

    const opts = () => ({ tags: tags.split(',').map((x) => x.trim()).filter(Boolean), source, consent_channels: channels });

    // progress polling
    useEffect(() => {
        if (!imp || !RUNNING.includes(imp.status)) return;
        const id = window.setInterval(() => {
            http<ImportState>('GET', `/crm/contacts/import/${imp.id}/progress`).then((s) => setImp((cur) => (cur ? { ...cur, ...s } : cur))).catch(() => undefined);
        }, 1200);
        return () => window.clearInterval(id);
    }, [imp?.id, imp?.status]);

    const upload = useCallback(async (file: File) => {
        const fd = new FormData();
        fd.append('file', file);
        setBusy(true);
        try {
            const res = await http<Full>('POST', '/crm/contacts/import', { body: fd });
            setImp(res);
            setMapping(res.mapping);
            setScan(null);
            setStep(1);
        } catch (e) {
            if (e instanceof HttpError && e.reason) void dialog.rule({ reason: e.reason, message: e.message });
            else if (e instanceof HttpError && e.status === 422) void dialog.alert({ title: t('crm.import.badFile'), message: Object.values(e.firstErrors)[0] ?? e.message, tone: 'warning' });
            else void dialog.error(e);
        } finally {
            setBusy(false);
        }
    }, [dialog, t]);

    const check = async (): Promise<boolean> => {
        if (!imp) return false;
        if (mapping.phone == null && mapping.email == null) {
            void dialog.alert({ title: t('crm.import.needColumn'), message: t('crm.import.needColumnBody'), tone: 'warning' });
            return false;
        }
        try {
            const res = await http<{ import: ImportState; scan: Scan }>('POST', `/crm/contacts/import/${imp.id}/preview`, { body: { mapping, options: { ...opts(), consent_channels: [] } } });
            setScan(res.scan);
            return true;
        } catch (e) {
            if (e instanceof HttpError && e.reason) void dialog.rule({ reason: e.reason, message: e.message });
            else void dialog.error(e);
            return false;
        }
    };

    const start = async () => {
        if (!imp) return;
        if (channels.length > 0 && !confirm) {
            void dialog.rule({ reason: 'import_consent_required', message: t('crm.import.confirmNeeded') });
            return;
        }
        setBusy(true);
        try {
            const s = await http<ImportState>('POST', `/crm/contacts/import/${imp.id}/start`, { body: { mapping, options: opts(), confirm_consent: confirm } });
            setImp((cur) => (cur ? { ...cur, ...s } : cur));
        } catch (e) {
            if (e instanceof HttpError && e.reason) void dialog.rule({ reason: e.reason, message: e.message });
            else void dialog.error(e);
        } finally {
            setBusy(false);
        }
    };

    const label = (f: string) => t(`crm.import.field.${f}` as MessageKey);
    const header = imp?.header ?? [];

    const steps: WizardStep[] = [
        {
            key: 'file', title: t('crm.import.step.file'),
            render: () => (
                <Card>
                    <CardHeader icon={<FileSpreadsheet className="size-4" />} title={t('crm.import.pick')} description={t('crm.import.pickHint', { max: options.max_rows })} />
                    <div
                        className="flex flex-col items-center gap-3 rounded-[16px] border-2 border-dashed border-line-strong bg-surface-2 px-6 py-10 text-center"
                        onDragOver={(e) => e.preventDefault()} onDrop={(e) => { e.preventDefault(); const f = e.dataTransfer.files[0]; if (f) void upload(f); }}
                    >
                        <Upload className="size-8 text-ink-3" aria-hidden />
                        <p className="text-[14px] text-ink-2">{t('crm.import.drop')}</p>
                        <input ref={fileRef} type="file" accept={xlsx ? '.csv,.xlsx,.txt' : '.csv,.txt'} className="sr-only" data-testid="import-file" onChange={(e) => { const f = e.target.files?.[0]; if (f) void upload(f); }} />
                        <Button variant="primary" loading={busy} onClick={() => fileRef.current?.click()}>{t('crm.import.choose')}</Button>
                        {!xlsx ? <p className="text-[12px] text-warning">{t('crm.import.noXlsx')}</p> : null}
                    </div>
                    <div className="mt-4 flex flex-wrap items-center gap-3 text-[13px] text-ink-3">
                        <LinkButton href="/crm/contacts/import/template.csv" variant="ghost" size="sm" icon={<Download className="size-4" />}>{t('crm.import.template')}</LinkButton>
                        <span>{t('crm.import.templateHint')}</span>
                    </div>
                    {imp ? <p className="mt-3 text-[13px] text-ink-2">{t('crm.import.loaded', { name: imp.filename, n: imp.total })}</p> : null}
                </Card>
            ),
            validate: () => {
                if (!imp) void dialog.alert({ title: t('crm.import.pick'), message: t('crm.import.pickFirst'), tone: 'warning' });
                return imp !== null;
            },
        },
        {
            key: 'columns', title: t('crm.import.step.columns'),
            render: () => (
                <Card>
                    <CardHeader title={t('crm.import.mapTitle')} description={t('crm.import.mapHint')} />
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                        {fields.map((f) => (
                            <Select key={f} label={label(f)} value={mapping[f] == null ? '' : String(mapping[f])} required={f === 'phone'} placeholder={t('crm.import.skip')}
                                onChange={(e) => setMapping((m) => ({ ...m, [f]: e.target.value === '' ? null : Number(e.target.value) }))}
                                options={header.map((h, i) => ({ value: String(i), label: `${i + 1}. ${h || t('crm.import.noHeader')}` }))} />
                        ))}
                    </div>
                    {imp?.sample?.length ? (
                        <div className="mt-5 overflow-x-auto rounded-[12px] ring-1 ring-line">
                            <table className="w-full min-w-[32rem] text-[13px]">
                                <thead className="bg-surface-2 text-ink-3"><tr>{header.map((h, i) => <th key={i} className="px-3 py-2 text-start font-medium whitespace-nowrap">{h || `#${i + 1}`}</th>)}</tr></thead>
                                <tbody>{imp.sample.map((r, ri) => <tr key={ri} className="border-t border-line">{header.map((_, i) => <td key={i} className="px-3 py-1.5 whitespace-nowrap" dir="auto">{r[i] ?? ''}</td>)}</tr>)}</tbody>
                            </table>
                        </div>
                    ) : null}
                </Card>
            ),
            validate: check,
        },
        {
            key: 'check', title: t('crm.import.step.check'),
            render: () => (
                <Card>
                    <CardHeader title={t('crm.import.checkTitle')} description={t('crm.import.checkHint')} />
                    {scan ? (
                        <>
                            <div className="grid grid-cols-3 gap-3">
                                <Stat tone="text-success" label={t('crm.import.new')} value={scan.new} />
                                <Stat tone="text-warning" label={t('crm.import.duplicate')} value={scan.duplicate} />
                                <Stat tone="text-danger" label={t('crm.import.invalid')} value={scan.invalid} />
                            </div>
                            {scan.sample.length ? (
                                <div className="mt-4 overflow-x-auto rounded-[12px] ring-1 ring-line">
                                    <table className="w-full min-w-[32rem] text-[13px]">
                                        <thead className="bg-surface-2 text-ink-3"><tr><th className="px-3 py-2 text-start font-medium">#</th><th className="px-3 py-2 text-start font-medium">{t('crm.lead.name')}</th><th className="px-3 py-2 text-start font-medium">{t('crm.lead.phone')}</th><th className="px-3 py-2 text-start font-medium">{t('crm.lead.email')}</th><th className="px-3 py-2 text-start font-medium">{t('crm.col.status')}</th></tr></thead>
                                        <tbody>{scan.sample.map((r) => <tr key={r.row} className="border-t border-line"><td className="px-3 py-1.5 tabular-nums text-ink-3">{r.row}</td><td className="px-3 py-1.5" dir="auto">{r.name}</td><td className="px-3 py-1.5"><Phone value={r.phone} /></td><td className="px-3 py-1.5" dir="ltr">{r.email}</td><td className="px-3 py-1.5"><RowBadge row={r} /></td></tr>)}</tbody>
                                    </table>
                                </div>
                            ) : null}
                            {scan.errors.length ? (
                                <div className="mt-4">
                                    <p className="mb-1 flex items-center gap-1.5 text-[13px] font-medium"><AlertTriangle className="size-4 text-warning" aria-hidden />{t('crm.import.problems', { n: scan.duplicate + scan.invalid })}</p>
                                    <ul className="max-h-40 overflow-auto text-[12px] text-ink-2">{scan.errors.slice(0, 8).map((r) => <li key={r.row}>#{r.row} {r.name}: <RowBadge row={r} /></li>)}</ul>
                                    {imp ? <LinkButton href={`/crm/contacts/import/${imp.id}/errors.csv`} variant="tinted" size="sm" className="mt-2" icon={<Download className="size-4" />}>{t('crm.import.downloadProblems')}</LinkButton> : null}
                                </div>
                            ) : null}
                        </>
                    ) : <Loader2 className="size-5 animate-spin text-ink-3" aria-hidden />}
                </Card>
            ),
            validate: () => {
                if ((scan?.new ?? 0) === 0) {
                    void dialog.alert({ title: t('crm.import.nothingNew'), message: t('crm.import.nothingNewBody'), tone: 'warning' });
                    return false;
                }
                return true;
            },
        },
        {
            key: 'consent', title: t('crm.import.step.consent'),
            render: () => (
                <div className="grid gap-4 xl:grid-cols-2 xl:items-start">
                    <Card>
                        <CardHeader icon={<ShieldCheck className="size-4" />} title={t('crm.import.consentTitle')} description={t('crm.import.consentHint')} />
                        <ChannelPicker label={t('crm.import.consentChannels')} value={channels} onChange={(v) => { setChannels(v); if (v.length === 0) setConfirm(false); }} />
                        {channels.length === 0 ? <p className="mt-3 rounded-[12px] bg-info-soft p-3 text-[13px] text-ink-2">{t('crm.import.noConsentNote')}</p> : (
                            <div className="mt-3 rounded-[12px] bg-warning-soft p-3.5">
                                <Checkbox checked={confirm} onChange={(e) => setConfirm(e.target.checked)} label={<span className="font-medium">{t('crm.import.confirm')}</span>} hint={t('crm.import.confirmHint')} data-testid="consent-confirm" />
                            </div>
                        )}
                        {mapping.consent != null ? <p className="mt-3 text-[12px] text-ink-3">{t('crm.import.consentColumn')}</p> : null}
                    </Card>
                    <Card>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input label={t('crm.import.tag')} value={tags} onChange={(e) => setTags(e.target.value)} hint={t('crm.import.tagHint')} placeholder="old-students-2024" />
                            <Select label={t('crm.lead.source')} value={source} onChange={(e) => setSource(e.target.value)} options={options.sources.map((s) => ({ value: s, label: t(`crm.csource.${s}` as MessageKey) }))} />
                        </div>
                    </Card>
                </div>
            ),
        },
    ];

    // after the start: progress and summary
    if (imp && imp.status !== 'uploaded') return <Progress imp={imp} />;

    // list of previous imports when nothing is open
    return (
        <AppLayout title={t('crm.import.title')} subtitle={t('crm.import.subtitle')} backHref="/crm/contacts" crumbs={[{ label: t('crm.contacts.title'), href: '/crm/contacts' }, { label: t('crm.import.title') }]}>
            <div className="flex flex-col gap-6">
                <Wizard steps={steps} step={step} onStepChange={setStep} onFinish={start} busy={busy} finishLabel={t('crm.import.start')} onCancel={() => router.visit('/crm/contacts')} />
                {history.length ? (
                    <Card>
                        <CardHeader title={t('crm.import.history')} />
                        <ul className="divide-y divide-line">
                            {history.map((h) => (
                                <li key={h.id} className="flex items-center gap-3 py-2.5">
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/crm/contacts/import/${h.id}`} className="block truncate text-[14px] font-medium hover:underline">{h.filename}</Link>
                                        <p className="text-[12px] text-ink-3">{formatDate(h.created_at, true)}{h.by ? ` · ${h.by}` : ''} · {t('crm.import.counts', { n: h.new, d: h.duplicate, i: h.invalid })}</p>
                                    </div>
                                    <StatusPill status={h.status} label={t(`crm.import.status.${h.status}` as MessageKey)} tone={h.status === 'done' ? 'success' : h.status === 'failed' ? 'danger' : 'neutral'} />
                                </li>
                            ))}
                        </ul>
                    </Card>
                ) : null}
            </div>
        </AppLayout>
    );
}

function Stat({ label, value, tone }: { label: string; value: number; tone: string }) {
    return <div className="rounded-[14px] bg-surface-2 p-3.5"><p className="text-[12px] text-ink-3">{label}</p><p className={cn('text-[26px] leading-tight font-bold tabular-nums', tone)}>{value}</p></div>;
}

function RowBadge({ row }: { row: Row }) {
    const { t } = useT();
    return <Badge tone={row.status === 'new' ? 'success' : row.status === 'duplicate' ? 'warning' : 'danger'}>{row.status === 'new' ? t('crm.import.new') : t(`crm.import.reason.${row.reason}` as MessageKey)}</Badge>;
}

function Progress({ imp }: { imp: Full }) {
    const { t } = useT();
    const running = RUNNING.includes(imp.status);
    const pct = imp.total > 0 ? Math.min(100, Math.round((imp.processed / imp.total) * 100)) : 0;
    return (
        <AppLayout title={t('crm.import.title')} subtitle={imp.filename} backHref="/crm/contacts" crumbs={[{ label: t('crm.contacts.title'), href: '/crm/contacts' }, { label: t('crm.import.title'), href: '/crm/contacts/import' }, { label: imp.filename }]}
            actions={<LinkButton href="/crm/contacts/import" variant="secondary" icon={<Upload className="size-4" />}>{t('crm.import.another')}</LinkButton>}>
            <Card>
                <div className="grid gap-5 xl:grid-cols-2 xl:items-start [&>*]:min-w-0">
                <div>
                <div className="flex items-center gap-3">
                    {running ? <Loader2 className="size-6 animate-spin text-accent" aria-hidden /> : imp.status === 'done' ? <CheckCircle2 className="size-6 text-success" aria-hidden /> : <AlertTriangle className="size-6 text-danger" aria-hidden />}
                    <div className="min-w-0">
                        <h2 className="text-[17px] font-semibold">{running ? t('crm.import.running') : imp.status === 'done' ? t('crm.import.done') : t('crm.import.failed')}</h2>
                        <p className="text-[13px] text-ink-3">{t('crm.import.processed', { done: imp.processed, total: imp.total })}</p>
                    </div>
                </div>
                <div className="mt-4 h-2.5 overflow-hidden rounded-full bg-active" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100}>
                    <div className={cn('h-full rounded-full transition-[width] duration-500', imp.status === 'failed' ? 'bg-danger-solid' : 'bg-accent-solid')} style={{ width: `${pct}%` }} />
                </div>
                </div>
                <div>
                <div className="grid grid-cols-3 gap-3">
                    <Stat tone="text-success" label={t('crm.import.new')} value={imp.new} />
                    <Stat tone="text-warning" label={t('crm.import.duplicate')} value={imp.duplicate} />
                    <Stat tone="text-danger" label={t('crm.import.invalid')} value={imp.invalid} />
                </div>
                {imp.error ? <p className="mt-4 rounded-[12px] bg-danger-soft p-3 text-[13px] text-danger">{imp.error}</p> : null}
                <p className="mt-4 text-[12px] text-ink-3">{imp.consent_confirmed_at ? t('crm.import.consentLog', { date: formatDate(imp.consent_confirmed_at, true), channels: (imp.options.consent_channels ?? []).map((c) => t(`crm.channel.${c}` as MessageKey)).join(', ') }) : t('crm.import.noConsentLog')}</p>
                {!running ? (
                    <div className="mt-5 flex flex-wrap gap-2">
                        <LinkButton href={`/crm/contacts?filter[import_id]=${imp.id}`} variant="primary">{t('crm.import.viewContacts')}</LinkButton>
                        {imp.duplicate + imp.invalid > 0 ? <LinkButton href={`/crm/contacts/import/${imp.id}/errors.csv`} variant="tinted" icon={<Download className="size-4" />}>{t('crm.import.downloadProblems')}</LinkButton> : null}
                    </div>
                ) : null}
                </div>
                </div>
            </Card>
        </AppLayout>
    );
}
