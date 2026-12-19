import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { Badge, Button, Card, Input, RadioGroup, Select, Stat, Switch, Textarea, Wizard, useDialog, SegmentedControl } from '@/components/ui';
import { AsyncSelect, DateInput, MoneyInput, endpointLoader, type ComboOption , MultiSelect } from '@/components/form';
import { Money } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { HttpError, http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Opt { id: string; name: string; code?: string }
interface Props {
    options: { fee_types: (Opt & { kind: string })[]; programs: Opt[]; courses: Opt[]; branches: Opt[]; rounding: number[]; scopes: string[] };
    can_all_branches: boolean; today: string;
}
interface Row { line_id: string; invoice_id: string; student: string; admission_no: string; invoice: string | null; due_date: string; status: string; description: string; old_amount: string; new_amount: string; difference: string }
interface Preview {
    fingerprint: string; changes: { rate_id: string; label: { fee_type: string; target: string | null; pace: string | null; branch: string | null }; old: string; new: string; override: boolean }[]; skipped: { label: string; reason: string }[];
    totals: { rates: number; lines: number; invoices: number; students: number; old_total: string; new_total: string; difference: string };
    locked_skipped: number; later_rates: number; rows: Row[]; page: number; per_page: number;
}
type Scope = 'all' | 'fee_type' | 'program' | 'course';

const signed = (v: string) => (Number(v) > 0 ? '+' : '') + Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 });

export default function RevisionWizard({ options, can_all_branches, today }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [step, setStep] = useState(0);
    const [scope, setScope] = useState<Scope>('all');
    const [feeTypeIds, setFeeTypeIds] = useState<string[]>([]);
    const [programIds, setProgramIds] = useState<string[]>([]);
    const [courseIds, setCourseIds] = useState<string[]>([]);
    const [mode, setMode] = useState<'amount' | 'percent'>('amount');
    const [amount, setAmount] = useState('');
    const [percent, setPercent] = useState('');
    const [roundTo, setRoundTo] = useState('1');
    const [fromAmount, setFromAmount] = useState('');
    const [effective, setEffective] = useState(today);
    const [branch, setBranch] = useState('');
    const [applyTo, setApplyTo] = useState('unissued');
    const [students, setStudents] = useState<ComboOption[]>([]);
    const [honour, setHonour] = useState(true);
    const [title, setTitle] = useState('');
    const [reason, setReason] = useState('');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [busy, setBusy] = useState(false);

    const loader = useMemo(() => endpointLoader<{ id: string; name: string; admission_no: string }>('/fees/revisions/students', (s) => ({ value: s.id, label: s.name, description: s.admission_no })), []);
    const payload = () => ({
        scope, fee_type_ids: scope === 'fee_type' ? feeTypeIds : [], program_ids: scope === 'program' ? programIds : undefined, course_ids: scope === 'course' ? courseIds : undefined,
        from_amount: fromAmount || null, mode, amount: mode === 'amount' ? amount : undefined, percent: mode === 'percent' ? percent : undefined, round_to: mode === 'percent' ? Number(roundTo) : undefined,
        effective_from: effective, branch_id: branch || null, apply_to: applyTo, student_ids: applyTo === 'selected_students' ? students.map((s) => s.value) : undefined, honour_price_lock: honour, title: title || null,
    });

    const fail = async (e: unknown): Promise<false> => {
        if (e instanceof HttpError && e.status === 422 && Object.keys(e.errors).length) await dialog.alert({ title: t('catalog.rev.checkInput'), message: Object.values(e.firstErrors)[0], tone: 'warning' });
        else if (e instanceof HttpError && e.reason) await dialog.rule({ reason: e.reason, message: e.message });
        else await dialog.error(e);
        return false;
    };
    const load = async (page = 1): Promise<boolean> => {
        setBusy(true);
        try {
            setPreview(await http<Preview>('POST', '/fees/revisions/preview', { body: { ...payload(), page } }));
            return true;
        } catch (e) {
            return await fail(e);
        } finally {
            setBusy(false);
        }
    };
    const notice = (msg: MessageKey): false => { void dialog.alert({ title: t('catalog.rev.checkInput'), message: t(msg), tone: 'warning' }); return false; };

    const step1 = (): boolean => {
        if (scope === 'fee_type' && feeTypeIds.length === 0) return notice('catalog.rev.needFeeType');
        if (scope === 'program' && programIds.length === 0) return notice('catalog.rev.needProgram');
        if (scope === 'course' && courseIds.length === 0) return notice('catalog.rev.needCourse');
        if (mode === 'amount' && amount === '') return notice('catalog.rev.needAmount');
        if (mode === 'percent' && (percent === '' || Number(percent) === 0)) return notice('catalog.rev.needPercent');
        if (!effective) return notice('catalog.rev.needDate');
        return true;
    };
    const step2 = async (): Promise<boolean> => {
        if (applyTo === 'selected_students' && students.length === 0) return notice('catalog.rev.needStudents');
        return load(1);
    };
    const finish = async () => {
        if (!preview) return;
        if (reason.trim().length < 3) { void dialog.alert({ title: t('catalog.rev.checkInput'), message: t('catalog.rev.needReason'), tone: 'warning' }); return; }
        setBusy(true);
        try {
            const res = await http<{ url: string }>('POST', '/fees/revisions', { body: { ...payload(), reason, fingerprint: preview.fingerprint } });
            router.visit(res.url);
        } catch (e) {
            if (e instanceof HttpError && e.reason === 'preview_stale') { setStep(2); await load(1); }
            await fail(e);
        } finally {
            setBusy(false);
        }
    };

    const opts = (l: Opt[]) => l.map((o) => ({ value: o.id, label: o.code ? `${o.name} (${o.code})` : o.name }));
    const scopeOpts = (['all', 'fee_type', 'program', 'course'] as const).map((s) => ({ value: s, label: t(`catalog.rev.scope.${s}` as MessageKey), description: t(`catalog.rev.scope.${s}.hint` as MessageKey) }));
    const audience = ['new_admissions', 'unissued', 'issued_unpaid', 'selected_students'].map((a) => ({ value: a, label: t(`catalog.rev.apply.${a}` as MessageKey), description: t(`catalog.rev.apply.${a}.hint` as MessageKey) }));

    const wizardSteps = [
        {
            key: 'what', title: t('catalog.rev.step.what'), description: t('catalog.rev.step.whatHint'), validate: step1,
            render: () => (
                <Card className="flex flex-col gap-5">
                    <RadioGroup label={t('catalog.rev.scopeQ')} variant="cards" value={scope} onChange={(v) => setScope(v as Scope)} options={scopeOpts} />
                    {scope === 'fee_type' ? <MultiSelect label={t('catalog.rate.feeType')} required value={feeTypeIds} onChange={setFeeTypeIds} options={opts(options.fee_types)} bulk /> : null}
                    {scope === 'program' ? <MultiSelect label={t('catalog.programs')} required value={programIds} onChange={setProgramIds} options={opts(options.programs)} bulk /> : null}
                    {scope === 'course' ? <MultiSelect label={t('catalog.courses')} required value={courseIds} onChange={setCourseIds} options={opts(options.courses)} bulk /> : null}
                    <div>
                        <p className="mb-1.5 text-[13px] font-medium text-ink-2">{t('catalog.rev.change')}</p>
                        <SegmentedControl label={t('catalog.rev.change')} value={mode} onChange={setMode} options={[{ value: 'amount', label: t('catalog.rev.newAmount') }, { value: 'percent', label: t('catalog.rev.percentUp') }]} />
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {mode === 'amount'
                            ? <MoneyInput label={t('catalog.rev.newAmount')} required value={amount} onChange={setAmount} hint={t('catalog.rev.newAmountHint')} />
                            : <Input label={t('catalog.rev.percent')} required type="number" step="0.5" min={-99} max={1000} value={percent} onChange={(e) => setPercent(e.target.value)} hint={t('catalog.rev.percentHint')} />}
                        {mode === 'percent' ? <Select label={t('catalog.rev.round')} value={roundTo} options={options.rounding.map((r) => ({ value: String(r), label: t('catalog.rev.roundTo', { n: r }) }))} onChange={(e) => setRoundTo(e.target.value)} /> : <MoneyInput label={t('catalog.rev.fromAmount')} value={fromAmount} onChange={setFromAmount} hint={t('catalog.rev.fromAmountHint')} labelAside={t('catalog.optional')} />}
                    </div>
                    {mode === 'percent' ? <MoneyInput label={t('catalog.rev.fromAmount')} value={fromAmount} onChange={setFromAmount} hint={t('catalog.rev.fromAmountHint')} labelAside={t('catalog.optional')} /> : null}
                    <div className="grid gap-3 sm:grid-cols-2">
                        <DateInput label={t('catalog.rev.effective')} required value={effective} onChange={setEffective} hint={t('catalog.rev.effectiveHint')} />
                        <Select label={t('catalog.rate.branch')} value={branch} placeholder={can_all_branches ? t('catalog.cal.allBranches') : t('catalog.choose')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} onChange={(e) => setBranch(e.target.value)} />
                    </div>
                </Card>
            ),
        },
        {
            key: 'who', title: t('catalog.rev.step.who'), description: t('catalog.rev.step.whoHint'), validate: step2,
            render: () => (
                <Card className="flex flex-col gap-5">
                    <RadioGroup label={t('catalog.rev.whoQ')} variant="cards" value={applyTo} onChange={setApplyTo} options={audience} />
                    {applyTo === 'selected_students' ? (
                        <div className="flex flex-col gap-2">
                            <AsyncSelect label={t('catalog.rev.pickStudents')} value={null} loader={loader} placeholder={t('catalog.rev.searchStudents')} onChange={(o) => o && !students.some((s) => s.value === o.value) && setStudents([...students, o])} />
                            <ul className="flex flex-wrap gap-2">
                                {students.map((s) => (
                                    <li key={s.value}><span className="inline-flex items-center gap-1.5 rounded-full bg-active py-1 ps-3 pe-1 text-[13px]">{s.label}<button type="button" aria-label={t('common.remove')} className="grid size-6 place-items-center rounded-full hover:bg-hover" onClick={() => setStudents(students.filter((x) => x.value !== s.value))}><X className="size-3.5" aria-hidden /></button></span></li>
                                ))}
                            </ul>
                        </div>
                    ) : null}
                    {applyTo !== 'new_admissions' ? <Switch label={t('catalog.rev.honourLock')} description={t('catalog.rev.honourLockHint')} checked={honour} onChange={setHonour} /> : null}
                </Card>
            ),
        },
        {
            key: 'preview', title: t('catalog.rev.step.preview'), description: t('catalog.rev.step.previewHint'),
            validate: () => preview !== null && preview.totals.rates > 0 ? true : notice('catalog.rev.nothing'),
            render: () => (preview ? <PreviewPanel p={preview} applyTo={applyTo} onPage={(n) => void load(n)} busy={busy} /> : null),
        },
        {
            key: 'confirm', title: t('catalog.rev.step.confirm'), description: t('catalog.rev.step.confirmHint'),
            render: () => (
                <Card className="flex flex-col gap-4">
                    {preview ? (
                        <p className="rounded-xl bg-active px-4 py-3 text-[14px] text-ink-2" data-testid="confirm-summary">
                            {t('catalog.rev.summary', { rates: preview.totals.rates, invoices: preview.totals.invoices, students: preview.totals.students, date: formatDate(effective) })}{' '}
                            <strong className="text-ink">{signed(preview.totals.difference)}</strong>
                        </p>
                    ) : null}
                    <Input label={t('catalog.rev.title')} value={title} onChange={(e) => setTitle(e.target.value)} labelAside={t('catalog.optional')} maxLength={120} />
                    <Textarea label={t('catalog.rev.reason')} required value={reason} onChange={(e) => setReason(e.target.value)} hint={t('catalog.rev.reasonHint')} rows={3} maxLength={500} data-testid="revision-reason" />
                    <p className="text-[13px] text-ink-3">{t('catalog.rev.undoNote')}</p>
                </Card>
            ),
        },
    ];

    return (
        <AppLayout title={t('catalog.rev.wizardTitle')} subtitle={t('catalog.rev.wizardHint')} backHref="/fees/revisions" narrow={step < 2}>
            <Wizard steps={wizardSteps} step={step} onStepChange={setStep} onFinish={finish} busy={busy} finishLabel={t('catalog.rev.apply')} onCancel={() => router.visit('/fees/revisions')} />
        </AppLayout>
    );
}

function PreviewPanel({ p, applyTo, onPage, busy }: { p: Preview; applyTo: string; onPage: (n: number) => void; busy: boolean }) {
    const { t } = useT();
    const lastPage = Math.max(1, Math.ceil(p.totals.lines / p.per_page));
    const noInvoices = applyTo === 'new_admissions';
    return (
        <div className="flex flex-col gap-4" data-testid="preview">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label={t('catalog.rev.pRates')} value={p.totals.rates} tone="accent" />
                <Stat label={t('catalog.rev.pInvoices')} value={p.totals.invoices} hint={t('catalog.rev.pStudents', { n: p.totals.students })} tone="info" />
                <Stat label={t('catalog.rev.pOld')} value={<Money value={p.totals.old_total} />} tone="neutral" />
                <Stat label={t('catalog.rev.pDiff')} value={<span data-testid="preview-diff">{signed(p.totals.difference)}</span>} hint={<span>{t('catalog.rev.pNew')}: <Money value={p.totals.new_total} /></span>} tone={Number(p.totals.difference) >= 0 ? 'success' : 'warning'} />
            </div>

            <Card flush>
                <h3 className="px-4 pt-4 text-[15px] font-semibold text-ink sm:px-5">{t('catalog.rev.pRatesTitle')}</h3>
                <ul className="divide-y divide-line">
                    {p.changes.map((c) => (
                        <li key={c.rate_id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 sm:px-5">
                            <span className="min-w-0 flex-1 basis-48 text-[14px] text-ink">{[c.label.fee_type, c.label.target, c.label.pace, c.label.branch].filter(Boolean).join(' · ')}</span>
                            <span className="text-[14px] tabular-nums text-ink-3 line-through"><Money value={c.old} /></span>
                            <span className="text-[14px] font-semibold tabular-nums text-ink"><Money value={c.new} /></span>
                            {c.override ? <Badge tone="info">{t('catalog.rev.override')}</Badge> : null}
                        </li>
                    ))}
                </ul>
                {p.skipped.length ? <p className="px-4 pb-3 pt-2 text-[12px] text-ink-3 sm:px-5">{t('catalog.rev.skippedN', { n: p.skipped.length })}</p> : null}
            </Card>

            {p.locked_skipped > 0 ? <p className="rounded-xl bg-accent-soft px-4 py-3 text-[14px] text-accent" role="status">{t('catalog.rev.lockedN', { n: p.locked_skipped })}</p> : null}
            {p.later_rates > 0 ? <p className="rounded-xl bg-warning-soft px-4 py-3 text-[14px] text-warning" role="status">{t('catalog.rev.laterN', { n: p.later_rates })}</p> : null}

            <Card flush>
                <h3 className="px-4 pt-4 text-[15px] font-semibold text-ink sm:px-5">{t('catalog.rev.pRowsTitle', { n: p.totals.lines })}</h3>
                {noInvoices || p.rows.length === 0 ? (
                    <p className="px-4 py-6 text-center text-[14px] text-ink-3 sm:px-5">{noInvoices ? t('catalog.rev.noInvoices') : t('catalog.rev.noRows')}</p>
                ) : (
                    <>
                        <div className="hidden overflow-x-auto md:block">
                            <table className="w-full min-w-[640px] text-[14px]">
                                <thead><tr className="text-[12px] uppercase text-ink-3">
                                    <th className="px-4 py-2 text-start font-semibold sm:px-5">{t('catalog.rev.colStudent')}</th><th className="px-3 py-2 text-start font-semibold">{t('catalog.rev.colInvoice')}</th>
                                    <th className="px-3 py-2 text-end font-semibold">{t('catalog.rev.colOld')}</th><th className="px-3 py-2 text-end font-semibold">{t('catalog.rev.colNew')}</th><th className="px-4 py-2 text-end font-semibold sm:px-5">{t('catalog.rev.colDiff')}</th>
                                </tr></thead>
                                <tbody>{p.rows.map((r) => (
                                    <tr key={r.line_id} className="border-t border-line">
                                        <td className="px-4 py-2 sm:px-5"><span className="block font-medium text-ink">{r.student}</span><span className="ltr-iso text-[12px] text-ink-3">{r.admission_no}</span></td>
                                        <td className="px-3 py-2"><span className="ltr-iso block">{r.invoice ?? '—'}</span><span className="text-[12px] text-ink-3">{formatDate(r.due_date)} · {r.description}</span></td>
                                        <td className="px-3 py-2 text-end"><Money value={r.old_amount} /></td><td className="px-3 py-2 text-end font-medium"><Money value={r.new_amount} /></td>
                                        <td className={cn('px-4 py-2 text-end tabular-nums sm:px-5', Number(r.difference) > 0 ? 'text-warning' : 'text-success')}>{signed(r.difference)}</td>
                                    </tr>
                                ))}</tbody>
                                <tfoot><tr className="border-t-2 border-line font-semibold">
                                    <td className="px-4 py-2 sm:px-5" colSpan={2}>{t('catalog.rev.total')}</td><td className="px-3 py-2 text-end"><Money value={p.totals.old_total} /></td><td className="px-3 py-2 text-end"><Money value={p.totals.new_total} /></td><td className="px-4 py-2 text-end tabular-nums sm:px-5">{signed(p.totals.difference)}</td>
                                </tr></tfoot>
                            </table>
                        </div>
                        <ul className="divide-y divide-line md:hidden">
                            {p.rows.map((r) => (
                                <li key={r.line_id} className="px-4 py-3">
                                    <p className="font-medium text-ink">{r.student} <span className="ltr-iso text-[12px] font-normal text-ink-3">{r.admission_no}</span></p>
                                    <p className="text-[12px] text-ink-3"><span className="ltr-iso">{r.invoice ?? '—'}</span> · {formatDate(r.due_date)}</p>
                                    <p className="mt-1 flex items-center gap-2 text-[14px]"><Money value={r.old_amount} className="text-ink-3 line-through" /> <span aria-hidden>→</span> <Money value={r.new_amount} className="font-semibold" /> <span className={cn('ms-auto tabular-nums', Number(r.difference) > 0 ? 'text-warning' : 'text-success')}>{signed(r.difference)}</span></p>
                                </li>
                            ))}
                        </ul>
                        {lastPage > 1 ? (
                            <div className="flex items-center justify-between gap-2 border-t border-line px-4 py-3 sm:px-5">
                                <Button size="sm" variant="ghost" disabled={busy || p.page <= 1} onClick={() => onPage(p.page - 1)}>{t('common.back')}</Button>
                                <span className="text-[13px] text-ink-3">{t('catalog.rev.pageOf', { n: p.page, total: lastPage })}</span>
                                <Button size="sm" variant="ghost" disabled={busy || p.page >= lastPage} onClick={() => onPage(p.page + 1)}>{t('wizard.next')}</Button>
                            </div>
                        ) : null}
                    </>
                )}
            </Card>
        </div>
    );
}
