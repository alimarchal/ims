import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Banknote, CheckCircle2, ChevronRight, Download, Plus, RefreshCw, Trash2, Undo2, X } from 'lucide-react';
import { PrintMenu } from '@/components/print';
import { DateInput, MoneyInput, today } from '@/components/form';
import {
    DateText, EARNING_KINDS, Money, PayrollNav, Row, SimpleTable, itemLabel, itemName, periodName,
} from '@/components/payroll/parts';
import { HandPayslipModal } from '@/components/payroll/HandPayslip';
import { typeName, type ItemType } from '@/components/payroll/ItemTypes';
import { Badge, Button, Card, IconButton, Input, Modal, SegmentedControl, Select, Sheet, Stat, useDialog } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, formatMoney } from '@/lib/format';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Item { id: string; kind: string; label: string; amount: string; auto_amount: string | null; qty: string | null; rate: string | null; percent: string | null; basis: string | null; is_manual: boolean; reason: string | null; how: string | null }
interface Line {
    id: string; name: string; designation: string | null; earnings: string; deductions: string; retention: string; recovery: string; net: string;
    paid_on: string | null; paid_method: string | null; payment_voucher: string | null; left_out: number; left_on: string | null; carry: string; settle: string; items: Item[];
    by_hand: boolean; hand_reason: string | null; auto_net: string | null; hand_auto_net: string | null; share_auto: string; share: string; advances: { id: string; label: string }[];
}
interface Run {
    id: string; number: string; from: string; to: string; only: string | null; branch: string | null; status: 'draft' | 'posted' | 'paid'; basis: string; share_from: string; computed_at: string | null;
    posted_at: string | null; voucher: string | null; notes: string | null;
    totals: { people: number; earnings: string; deductions: string; retention: string; recovery: string; net: string; paid: number; paid_amount: string };
}
interface Warnings { over_cut: Record<string, string>; early: string | null; left_out: { students: number; amount: string }; unshared: { who: string; why: 'no_record' | 'no_teacher' | 'no_rule'; fee: string }[] }
interface Props { run: Run; warnings: Warnings; lines: Line[]; item_types: ItemType[]; people: { value: string; label: string }[]; can: { manage: boolean; approve: boolean; pay: boolean; rules: boolean; unpost: boolean } }

const cuts = (l: Line) => Number(l.deductions) + Number(l.retention) + Number(l.recovery);

export default function PayrollRunShow({ run, lines, warnings, item_types: types, people, can }: Props) {
    const { t, locale } = useT();
    const dialog = useDialog();
    const [openId, setOpenId] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const [paying, setPaying] = useState<Line | 'all' | null>(null);
    const open = lines.find((l) => l.id === openId) ?? null;
    const draft = run.status === 'draft';
    const unpaid = lines.filter((l) => !l.paid_on && Number(l.net) > 0);
    const base = `/payroll/runs/${run.id}`;
    const month = periodName(run.from, run.to, locale);

    const below = lines.filter((l) => Number(l.net) < 0 && !warnings.over_cut[l.id]); // a cut that is too large has its own warning
    const notes = [
        ...(warnings.early ? [t('payroll.warn.early', { date: formatDate(warnings.early) })] : []),
        ...(draft && below.length ? [t('payroll.warn.below', { names: below.map((l) => `${l.name} (${formatMoney(l.net)})`).join(', ') })] : []),
        ...(warnings.left_out.students ? [t('payroll.warn.leftOut', { n: warnings.left_out.students, amount: formatMoney(warnings.left_out.amount) })] : []),
        ...lines.filter((l) => draft && l.by_hand && l.auto_net !== l.hand_auto_net).map((l) => t('payroll.hand.changed', { name: l.name, now: formatMoney(l.auto_net ?? '0'), was: formatMoney(l.hand_auto_net ?? '0') })),
        ...lines.filter((l) => draft && l.by_hand && Number(l.share_auto) !== Number(l.share)).map((l) => t('payroll.hand.settles', { name: l.name, auto: formatMoney(l.share_auto), hand: formatMoney(l.share) })),
        ...warnings.unshared.map((u) => t(`payroll.warn.${u.why}`, { name: u.who, amount: formatMoney(u.fee) })),
    ];

    const over = lines.filter((l) => draft && warnings.over_cut[l.id]);
    const approve = async () => {
        const r = await dialog.confirm({ danger: over.length > 0, title: t('payroll.approve.title', { n: month }), description: <>{t('payroll.approve.hint')}{notes.map((n) => <span key={n} className="mt-2 block text-warning">{n}</span>)}{over.map((l) => <span key={l.id} className="mt-2 block font-medium text-danger">{t('payroll.warn.overCut', { name: l.name, amount: formatMoney(warnings.over_cut[l.id]) })}</span>)}</>, confirmLabel: over.length ? t('payroll.approve.anyway') : t('payroll.approve') });
        if (r.confirmed) router.post(`${base}/post`, { cuts_ok: over.map((l) => l.id) }, { preserveScroll: true });
    };
    const undo = async () => {
        const r = await dialog.confirm({ title: t('payroll.undo.title'), description: t('payroll.undo.hint'), confirmLabel: t('payroll.undo'), danger: true, reason: { required: true, minLength: 3 } });
        if (r.confirmed) router.post(`${base}/unpost`, { reason: r.reason }, { preserveScroll: true });
    };
    const remove = async () => {
        const r = await dialog.confirm({ title: t('payroll.delete.title'), description: t('payroll.delete.hint'), confirmLabel: t('payroll.delete'), danger: true });
        if (r.confirmed) router.delete(base);
    };

    const actions = (
        <div className="flex flex-wrap gap-2">
            <PrintMenu title={t('payroll.print')} color={false} docs={[
                { label: t('payroll.payslips'), url: `${base}/payslips.pdf` },
                { label: t('payroll.payslipsUr'), url: `${base}/payslips.pdf?lang=ur` },
                { label: t('payroll.summary'), url: `${base}/summary.pdf`, thermal: false },
            ]} />
            <a href={`${base}/export.csv`} className="inline-flex h-11 items-center gap-2 rounded-[11px] px-3 text-[15px] font-medium text-ink-2 hover:bg-hover lg:h-9 lg:text-sm"><Download className="size-4" aria-hidden />CSV</a>
            {draft && can.manage ? <Button variant="ghost" icon={<Trash2 className="size-4" aria-hidden />} onClick={() => void remove()}>{t('payroll.delete')}</Button> : null}
            {draft && can.manage ? <Button variant="secondary" icon={<RefreshCw className="size-4" aria-hidden />} onClick={() => router.post(`${base}/recalculate`, {}, { preserveScroll: true })}>{t('payroll.recalc')}</Button> : null}
            {draft && can.manage && people.length ? <Button variant="secondary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setAdding(true)}>{t('payroll.hand.new')}</Button> : null}
            {draft && can.approve ? <Button variant="primary" icon={<CheckCircle2 className="size-4" aria-hidden />} onClick={() => void approve()}>{t('payroll.approve')}</Button> : null}
            {run.status === 'posted' && can.unpost && can.approve ? <Button variant="ghost" icon={<Undo2 className="size-4" aria-hidden />} onClick={() => void undo()}>{t('payroll.undo')}</Button> : null}
            {run.status === 'posted' && can.pay && unpaid.length > 0 ? <Button variant="primary" icon={<Banknote className="size-4" aria-hidden />} onClick={() => setPaying('all')}>{t('payroll.payAll')}</Button> : null}
        </div>
    );

    return (
        <AppLayout title={`${t('payroll.title')} · ${month}`} subtitle={<span className="ltr-iso">{run.number}{run.branch ? ` · ${run.branch}` : ''}{run.only ? ` · ${t('payroll.alone.only', { name: run.only })}` : ''}</span>} backHref="/payroll" actions={actions}>
            <PayrollNav active="runs" />
            <div className="flex flex-col gap-4">
                <Steps status={run.status} voucher={run.voucher} />
                {draft ? <p className="rounded-[14px] bg-warning-soft px-4 py-2.5 text-[14px]">{t('payroll.draftNote')}</p> : null}
                {over.length ? <ul className="flex flex-col gap-1 rounded-[14px] bg-danger-soft px-4 py-2.5 text-[13.5px] text-danger" role="alert">{over.map((l) => <li key={l.id}>{t('payroll.warn.overCut', { name: l.name, amount: formatMoney(warnings.over_cut[l.id]) })}</li>)}</ul> : null}
                {notes.length ? <ul className="flex flex-col gap-1 rounded-[14px] bg-warning-soft px-4 py-2.5 text-[13.5px]">{notes.map((n) => <li key={n}>{n}</li>)}</ul> : null}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div className="max-md:hidden"><Stat label={t('payroll.people')} value={run.totals.people} /></div>
                    <div className="max-md:hidden"><Stat label={t('payroll.earnings')} value={formatMoney(run.totals.earnings)} /></div>
                    <Stat label={t('payroll.cuts')} value={formatMoney(Number(run.totals.deductions) + Number(run.totals.retention) + Number(run.totals.recovery))}
                        hint={`${t('payroll.security')} ${formatMoney(run.totals.retention)}`} />
                    <Stat label={t('payroll.net')} value={formatMoney(run.totals.net)} tone="success"
                        hint={run.status === 'draft' ? undefined : t('payroll.paidOf', { paid: run.totals.paid, n: run.totals.people })} />
                </div>
                <Card>
                    <SimpleTable head={
                        <tr><th>{t('payroll.staff.name')}</th><th className="!text-end max-md:hidden">{t('payroll.earnings')}</th><th className="!text-end max-md:hidden">{t('payroll.deductions')}</th>
                            <th className="!text-end max-md:hidden">{t('payroll.security')}</th><th className="!text-end max-md:hidden">{t('payroll.advance')}</th><th className="!text-end">{t('payroll.net')}</th><th className="max-md:hidden">{t('payroll.paid')}</th><th /></tr>
                    } foot={
                        <tr><td>{t('payroll.line.total')}</td><td className="text-end max-md:hidden"><Money value={run.totals.earnings} /></td><td className="text-end max-md:hidden"><Money value={run.totals.deductions} /></td>
                            <td className="text-end max-md:hidden"><Money value={run.totals.retention} /></td><td className="text-end max-md:hidden"><Money value={run.totals.recovery} /></td><td className="text-end"><Money value={run.totals.net} /></td><td className="max-md:hidden" /><td /></tr>
                    }>
                        {lines.map((l) => (
                            <tr key={l.id} className="cursor-pointer hover:bg-hover" onClick={() => setOpenId(l.id)}>
                                <td><span className="block font-medium">{l.name}{l.left_out ? <Badge tone="warning" className="ms-2">{t('payroll.leave.count', { n: l.left_out })}</Badge> : null}{l.by_hand ? <Badge tone="info" className="ms-2">{t('payroll.hand.badge')}</Badge> : null}</span>{l.designation ? <span className="block text-[12px] text-ink-3">{l.designation}</span> : null}</td>
                                <td className="text-end max-md:hidden"><Money value={l.earnings} /></td>
                                <td className="text-end max-md:hidden">{Number(l.deductions) ? <Money value={l.deductions} /> : '—'}</td>
                                <td className="text-end max-md:hidden">{Number(l.retention) ? <Money value={l.retention} /> : '—'}</td>
                                <td className="text-end max-md:hidden">{Number(l.recovery) ? <Money value={l.recovery} /> : '—'}</td>
                                <td className="text-end"><Money value={l.net} strong danger={Number(l.net) < 0} /></td>
                                <td className="max-md:hidden">{l.paid_on ? <Badge tone="success">{formatDate(l.paid_on)}</Badge> : run.status === 'draft' ? '—' : <span className="text-[13px] text-ink-3">{t('payroll.unpaid')}</span>}</td>
                                <td className="w-8 text-ink-3"><ChevronRight className="size-4 rtl:rotate-180" aria-hidden /></td>
                            </tr>
                        ))}
                    </SimpleTable>
                </Card>
                <p className="text-[12.5px] text-ink-3">
                    {t(`payroll.basis.${run.basis}` as MessageKey)} · {t('payroll.shareFrom', { date: formatDate(run.share_from) })}
                    {run.computed_at ? ` · ${t('payroll.computedAt', { at: formatDate(run.computed_at, true) })}` : ''}{run.notes ? ` · ${run.notes}` : ''}
                </p>
            </div>
            {adding ? <AddByHandModal runId={run.id} people={people} onClose={() => setAdding(false)} /> : null}
            <LineSheet types={types} run={run} line={open} overCut={open ? warnings.over_cut[open.id] : undefined} many={lines.length > 1} onClose={() => setOpenId(null)} can={can} onPay={(l) => setPaying(l)} />
            {paying ? <PayModal run={run} target={paying} unpaid={unpaid} onClose={() => setPaying(null)} /> : null}
        </AppLayout>
    );
}

function Steps({ status, voucher }: { status: Run['status']; voucher: string | null }) {
    const { t } = useT();
    const at = status === 'draft' ? 0 : status === 'posted' ? 1 : 2;
    const steps = [t('payroll.step.worked'), t('payroll.step.approved'), t('payroll.step.paid')];
    return (
        <ol className="flex flex-wrap items-center gap-2 text-[13.5px]">
            {steps.map((s, i) => (
                <li key={s} className="flex items-center gap-2">
                    <span className={cn('inline-flex min-h-7 flex-wrap items-center gap-x-1.5 rounded-2xl px-3 py-0.5', i <= at ? 'bg-success-soft font-medium text-success' : 'bg-surface-2 text-ink-3')}>
                        {i <= at ? <CheckCircle2 className="size-4" aria-hidden /> : <span className="ltr-iso tabular-nums">{i + 1}</span>}{s}
                        {i === 1 && voucher && i <= at ? <span className="ltr-iso text-[12px] font-normal">({voucher})</span> : null}
                    </span>
                    {i < steps.length - 1 ? <ChevronRight className="size-4 text-ink-3 rtl:rotate-180" aria-hidden /> : null}
                </li>
            ))}
        </ol>
    );
}

interface BasisRow { date: string; student: string; admission_no: string | null; course: string | null; invoice: string | null; receipt: string | null; fee: string; weight: string; percent: string; share: string; item: string | null; student_id: string; left_out: boolean; left_out_reason: string | null }

function LineSheet({ types, run, line, overCut, many, onClose, can, onPay }: { types: ItemType[]; run: Run; line: Line | null; overCut?: string; many: boolean; onClose: () => void; can: Props['can']; onPay: (l: Line) => void }) {
    const { t, locale } = useT();
    const dialog = useDialog();
    const [basis, setBasis] = useState<BasisRow[] | null>(null);
    const [showBasis, setShowBasis] = useState(false);
    const [adjust, setAdjust] = useState(false);
    const [hand, setHand] = useState(false);
    const [split, setSplit] = useState<string | null>(null);
    const [leaving, setLeaving] = useState(false);
    useEffect(() => { setBasis(null); setShowBasis(false); }, [line?.id]);
    // worked out again (someone left out / put back / split changed): read the students again
    useEffect(() => { if (showBasis) loadBasis(); }, [run.computed_at]); // eslint-disable-line react-hooks/exhaustive-deps
    const loadBasis = () => {
        setShowBasis(true);
        if (line) void api.get<{ data: BasisRow[] }>(`/payroll/runs/${run.id}/lines/${line.id}/basis`).then((r) => setBasis(r.data)).catch((e) => void dialog.error(e));
    };
    const earnings = useMemo(() => line?.items.filter((i) => (EARNING_KINDS as readonly string[]).includes(i.kind)) ?? [], [line]);
    const deductions = useMemo(() => line?.items.filter((i) => !(EARNING_KINDS as readonly string[]).includes(i.kind)) ?? [], [line]);
    const hasShare = (line?.items.some((i) => i.kind === 'share' || i.kind === 'clawback') ?? false) || (line?.left_out ?? 0) > 0;
    const draft = run.status === 'draft';

    const removeItem = async (i: Item) => {
        const r = await dialog.confirm({ title: `${itemLabel(t, i.kind)}: ${formatMoney(i.amount)}`, confirmLabel: t('common.delete'), danger: true });
        if (r.confirmed) router.delete(`/payroll/runs/${run.id}/items/${i.id}`, { preserveScroll: true });
    };
    const leaveOut = async (b: BasisRow) => {
        const r = await dialog.confirm({ title: t('payroll.leave.title', { name: b.student }), description: t('payroll.leave.hint'), confirmLabel: t('payroll.leave.do'), reason: { required: true, minLength: 3 } });
        if (!r.confirmed || !line) return;
        setLeaving(true);
        router.post(`/payroll/runs/${run.id}/lines/${line.id}/leave-out`, { student_id: b.student_id, reason: r.reason ?? '' }, { preserveScroll: true, onFinish: () => setLeaving(false) });
    };
    const putBack = (b: BasisRow) => {
        if (!line) return;
        setLeaving(true);
        router.delete(`/payroll/runs/${run.id}/lines/${line.id}/leave-out/${b.student_id}`, { preserveScroll: true, onFinish: () => setLeaving(false) });
    };
    const settle = () => {
        if (!line) return;
        setLeaving(true);
        router.post(`/payroll/runs/${run.id}/lines/${line.id}/adjust`, { kind: 'release', amount: line.settle, reason: t('payroll.carry.reason') }, { preserveScroll: true, onFinish: () => setLeaving(false) });
    };
    const toAuto = async () => {
        const r = await dialog.confirm({ title: t('payroll.hand.auto'), description: t('payroll.hand.autoHint'), confirmLabel: t('payroll.hand.auto') });
        if (r.confirmed && line) router.delete(`/payroll/runs/${run.id}/lines/${line.id}/hand`, { preserveScroll: true });
    };
    const alone = async () => {
        if (!line) return;
        const r = await dialog.confirm({ title: t('payroll.alone.title', { name: line.name, amount: formatMoney(line.net) }), danger: !!overCut, description: <>{t('payroll.alone.hint')}{overCut ? <span className="mt-2 block font-medium text-danger">{t('payroll.warn.overCut', { name: line.name, amount: formatMoney(overCut) })}</span> : null}</>, confirmLabel: overCut ? t('payroll.approve.anyway') : t('payroll.alone.do') });
        if (r.confirmed) router.post(`/payroll/runs/${run.id}/lines/${line.id}/approve-alone`, { cuts_ok: overCut ? [line.id] : [] });
    };
    const itemRow = (i: Item) => (
        <Row key={i.id} label={
            <span className="flex flex-col">
                <span>{itemName(t, locale, i.kind, i.label)}</span>
                {line?.by_hand && i.auto_amount !== null && Number(i.auto_amount) !== Number(i.amount) ? <span className="text-[12.5px] text-warning">{t('payroll.hand.was', { amount: formatMoney(i.auto_amount) })}</span> : null}
                {i.how && !(line?.by_hand && Number(i.auto_amount) !== Number(i.amount)) ? <span className="text-[12.5px] text-ink-3">{i.how}</span> : null}
                {i.is_manual ? <span className="text-[12px] text-ink-3">{t('payroll.line.manual')}: {i.reason}</span> : null}
            </span>
        }>
            <span className="flex items-center gap-1">
                <Money value={i.amount} />
                {draft && can.manage && i.is_manual && !line?.by_hand ? <IconButton size="sm" label={t('common.delete')} icon={<X className="size-3.5" aria-hidden />} onClick={() => void removeItem(i)} /> : null}
            </span>
        </Row>
    );

    return (
        <>
            <Sheet open={line !== null} onClose={onClose} title={line?.name ?? ''} description={line?.designation ?? undefined} size="lg"
                footer={line ? (
                    <div className="flex w-full flex-wrap justify-end gap-2">
                        <PrintMenu variant="ghost" title={t('payroll.payslip')} label={t('payroll.payslip')} color={false} docs={[
                            { label: 'English', url: `/payroll/runs/${run.id}/payslips.pdf?line=${line.id}` },
                            { label: 'اردو', url: `/payroll/runs/${run.id}/payslips.pdf?line=${line.id}&lang=ur` },
                        ]} />
                        {draft && can.approve && many ? <Button variant="ghost" icon={<CheckCircle2 className="size-4" aria-hidden />} onClick={() => void alone()}>{t('payroll.alone.do')}</Button> : null}
                        {draft && can.manage && !line.by_hand ? <Button variant="secondary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setAdjust(true)}>{t('payroll.line.adjust')}</Button> : null}
                        {run.status === 'posted' && can.pay && !line.paid_on && Number(line.net) > 0 ? <Button variant="primary" icon={<Banknote className="size-4" aria-hidden />} onClick={() => onPay(line)}>{t('payroll.pay')}</Button> : null}
                    </div>
                ) : null}>
                {line ? (
                    <div className="flex flex-col gap-4 text-[14px]">
                        {draft && can.manage ? (
                            <SegmentedControl label={t('payroll.hand.mode')} value={line.by_hand ? 'hand' : 'auto'} onChange={(v) => { if (v === 'hand') setHand(true); else if (line.by_hand) void toAuto(); }}
                                options={[{ value: 'auto', label: t('payroll.hand.automatic') }, { value: 'hand', label: t('payroll.hand.manual') }]} />
                        ) : null}
                        {line.by_hand ? (
                            <div className="flex flex-col gap-2 rounded-[14px] bg-surface-2 px-4 py-3 text-[13.5px]">
                                <p>{t('payroll.hand.by', { reason: line.hand_reason ?? '', auto: formatMoney(line.auto_net ?? '0') })}</p>
                                {draft && can.manage ? <div><Button size="sm" variant="secondary" onClick={() => setHand(true)}>{t('payroll.hand.edit')}</Button></div> : null}
                            </div>
                        ) : null}
                        <section>
                            <h3 className="mb-1 text-[13px] font-semibold text-ink-2">{t('payroll.earnings')}</h3>
                            <div className="divide-y divide-line/60">{earnings.map(itemRow)}</div>
                            <Row label={t('payroll.line.total')} strong><Money value={line.earnings} /></Row>
                        </section>
                        {deductions.length ? (
                            <section>
                                <h3 className="mb-1 text-[13px] font-semibold text-ink-2">{t('payroll.deductions')}</h3>
                                <div className="divide-y divide-line/60">{deductions.map(itemRow)}</div>
                                <Row label={t('payroll.line.total')} strong><Money value={cuts(line)} /></Row>
                            </section>
                        ) : null}
                        <div className="rounded-[14px] bg-surface-2 px-4 py-3">
                            <Row label={t('payroll.line.net')} strong><span className="text-[18px]"><Money value={line.net} danger={Number(line.net) < 0} /></span></Row>
                            {line.paid_on ? <p className="text-[13px] text-success">{t('payroll.paid')} {formatDate(line.paid_on)} · {t(`payroll.method.${line.paid_method === 'bank' ? 'bank' : 'cash'}`)} · <span className="ltr-iso">{line.payment_voucher}</span></p> : null}
                        </div>
                        {Number(line.carry) > 0 ? (
                            <div className="flex flex-col gap-2 rounded-[14px] bg-warning-soft px-4 py-3 text-[13.5px]">
                                <p>{t('payroll.carry.line', { amount: formatMoney(line.carry) })}{Number(line.settle) > 0 ? ` ${t('payroll.carry.left')}` : ''}</p>
                                {draft && can.manage && !line.by_hand && Number(line.settle) > 0 ? <div><Button size="sm" variant="secondary" loading={leaving} onClick={settle}>{t('payroll.carry.settle', { amount: formatMoney(line.settle) })}</Button></div> : null}
                            </div>
                        ) : null}
                        {hasShare ? (
                            <section>
                                {!showBasis ? <Button variant="ghost" size="sm" onClick={loadBasis}>{t('payroll.line.where')}</Button> : (
                                    <>
                                        <h3 className="text-[13px] font-semibold text-ink-2">{t('payroll.line.where')}</h3>
                                        <p className="mb-2 text-[12.5px] text-ink-3">{t('payroll.line.whereHint')}</p>
                                        {basis === null ? <p className="text-ink-3">…</p> : basis.length === 0 ? <p className="text-ink-3">{t('payroll.line.noBasis')}</p> : (
                                            <SimpleTable className="[&>table]:min-w-0" head={<tr><th>{t('payroll.basis.student')}</th><th className="!text-end">{t('payroll.basis.fee')}</th><th className="!text-end">%</th><th className="!text-end">{t('payroll.basis.share')}</th></tr>}>
                                                {basis.map((b, k) => (
                                                    <tr key={k} className={b.left_out ? 'text-ink-3' : undefined}>
                                                        <td>{b.student}<span className="block text-[11.5px] text-ink-3">{b.course}{Number(b.weight) < 1 ? ` · ${t('payroll.basis.part')} ${Math.round(Number(b.weight) * 100)}%` : ''}</span>
                                                            <span className="block text-[11.5px] text-ink-3"><DateText value={b.date} /> · <span className="ltr-iso">{b.receipt ?? b.invoice}</span></span>
                                                            {b.item && can.rules && draft ? <button type="button" className="text-[12px] text-accent hover:underline" onClick={() => setSplit(b.item)}>{t('payroll.line.split')}</button> : null}
                                                            {b.left_out ? <span className="block text-[12px] text-warning">{t('payroll.leave.out')}{b.left_out_reason ? `: ${b.left_out_reason}` : ''}</span> : null}
                                                            {draft && can.manage && Number(b.fee) > 0 ? <button type="button" disabled={leaving} className="block min-h-8 text-[12.5px] text-accent hover:underline disabled:opacity-50" onClick={() => (b.left_out ? putBack(b) : void leaveOut(b))}>{t(b.left_out ? 'payroll.leave.back' : 'payroll.leave.do')}</button> : null}</td>
                                                        <td className="text-end"><Money value={b.fee} danger={Number(b.fee) < 0} /></td>
                                                        <td className="text-end tabular-nums">{Number(b.percent)}</td>
                                                        <td className="text-end">{b.left_out ? <s><Money value={b.share} /></s> : <Money value={b.share} danger={Number(b.share) < 0} />}</td>
                                                    </tr>
                                                ))}
                                            </SimpleTable>
                                        )}
                                    </>
                                )}
                            </section>
                        ) : null}
                    </div>
                ) : null}
            </Sheet>
            {line && hand ? <HandPayslipModal key={line.id} runId={run.id} line={line} types={types} onClose={() => setHand(false)} /> : null}
            {line && adjust ? <AdjustModal types={types} runId={run.id} line={line} onClose={() => setAdjust(false)} /> : null}
            {split ? <SplitModal item={split} onClose={() => setSplit(null)} /> : null}
        </>
    );
}

/** Somebody without a payslip in this payroll gets an empty one to fill in by hand. */
function AddByHandModal({ runId, people, onClose }: { runId: string; people: { value: string; label: string }[]; onClose: () => void }) {
    const { t } = useT();
    const [person, setPerson] = useState(people[0]?.value ?? '');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = () => {
        setBusy(true);
        router.post(`/payroll/runs/${runId}/by-hand`, { profile_id: person, reason }, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open onClose={onClose} title={t('payroll.hand.new')} description={t('payroll.hand.newHint')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 3} onClick={save}>{t('payroll.hand.new')}</Button></>}>
            <div className="flex flex-col gap-3">
                <Select label={t('payroll.absence.person')} value={person} onChange={(e) => setPerson(e.target.value)} options={people} error={errors.profile_id} />
                <Input label={t('payroll.hand.reason')} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} />
            </div>
        </Modal>
    );
}

function AdjustModal({ types, runId, line, onClose }: { types: ItemType[]; runId: string; line: Line; onClose: () => void }) {
    const { t, locale } = useT();
    const [name, setName] = useState('');
    const [kind, setKind] = useState('bonus');
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = () => {
        setBusy(true);
        router.post(`/payroll/runs/${runId}/lines/${line.id}/adjust`, { kind, amount, reason, name: kind === 'release' ? null : name || null }, {
            preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false),
        });
    };
    return (
        <Modal open onClose={onClose} title={t('payroll.adjust.title', { name: line.name })}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={save}>{t('common.save')}</Button></>}>
            <div className="flex flex-col gap-3">
                <Select label={t('payroll.adjust.kind')} value={kind} onChange={(e) => { setKind(e.target.value); setName(''); }} options={['bonus', 'allowance', 'deduction', 'release'].map((k) => ({ value: k, label: itemLabel(t, k) }))} />
                {kind !== 'release' ? <Select label={t('payroll.types.name')} value={name} onChange={(e) => setName(e.target.value)}
                    options={[{ value: '', label: itemLabel(t, kind) }, ...types.filter((x) => x.is_active && x.direction === (kind === 'deduction' ? 'deduction' : 'earning')).map((x) => ({ value: x.name, label: typeName(x, locale) }))]} /> : null}
                <MoneyInput label={t('payroll.adjust.amount')} value={amount} onChange={setAmount} error={errors.amount} autoFocus />
                <Input label={t('payroll.adjust.reason')} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} />
            </div>
        </Modal>
    );
}

function SplitModal({ item, onClose }: { item: string; onClose: () => void }) {
    const { t } = useT();
    const dialog = useDialog();
    const [rows, setRows] = useState<{ teacher_id: number; name: string; weight: number; has_profile: boolean }[] | null>(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => { void api.get<{ data: NonNullable<typeof rows> }>(`/payroll/weights/${item}`).then((r) => setRows(r.data)).catch((e) => void dialog.error(e)); }, [item]); // eslint-disable-line react-hooks/exhaustive-deps
    const save = () => {
        if (!rows) return;
        setBusy(true);
        router.post(`/payroll/weights/${item}`, { weights: Object.fromEntries(rows.map((r) => [r.teacher_id, r.weight])) }, { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    const total = rows?.reduce((s, r) => s + r.weight, 0) ?? 0;
    return (
        <Modal open onClose={onClose} title={t('payroll.split.title')} description={t('payroll.split.hint')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={!rows || total === 0} onClick={save}>{t('common.save')}</Button></>}>
            <div className="flex flex-col gap-2">
                {rows?.map((r, k) => (
                    <div key={r.teacher_id} className="flex items-end gap-3">
                        <div className="min-w-0 flex-1 pb-2"><span className="block font-medium">{r.name}</span>{!r.has_profile ? <span className="text-[12px] text-warning">{t('payroll.split.noProfile')}</span> : null}</div>
                        <Input type="number" dir="ltr" min={0} max={100} label="" hideLabel aria-label={r.name} value={String(r.weight)} fieldClassName="w-24"
                            onChange={(e) => setRows((c) => c!.map((x, i) => (i === k ? { ...x, weight: Math.max(0, Math.min(100, Number(e.target.value) || 0)) } : x)))} />
                        <span className="w-14 pb-2 text-end text-ink-3 tabular-nums">{total ? Math.round((r.weight / total) * 100) : 0}%</span>
                    </div>
                ))}
            </div>
        </Modal>
    );
}

function PayModal({ run, target, unpaid, onClose }: { run: Run; target: Line | 'all'; unpaid: Line[]; onClose: () => void }) {
    const { t } = useT();
    const [method, setMethod] = useState<'cash' | 'bank'>('cash');
    const [date, setDate] = useState(today());
    const [reference, setReference] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const all = target === 'all';
    const amount = all ? unpaid.reduce((s, l) => s + Number(l.net), 0) : Number(target.net);
    const save = () => {
        setBusy(true);
        router.post(all ? `/payroll/runs/${run.id}/pay-all` : `/payroll/runs/${run.id}/lines/${target.id}/pay`, { method, date, reference: reference || null }, {
            preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false),
        });
    };
    return (
        <Modal open onClose={onClose} title={all ? t('payroll.payAll.title') : t('payroll.pay.title', { name: target.name })}
            description={all ? t('payroll.payAll.hint', { n: unpaid.length, amount: formatMoney(amount, { symbol: false }) }) : undefined}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} icon={<Banknote className="size-4" aria-hidden />} onClick={save}>{t('payroll.pay')} {formatMoney(amount)}</Button></>}>
            <div className="flex flex-col gap-3">
                <SegmentedControl label={t('payroll.method')} value={method} onChange={setMethod} options={[{ value: 'cash', label: t('payroll.method.cash') }, { value: 'bank', label: t('payroll.method.bank') }]} />
                <DateInput label={t('payroll.date')} value={date} onChange={setDate} max={today()} error={errors.date} />
                {method === 'bank' ? <Input label={t('payroll.reference')} value={reference} maxLength={60} onChange={(e) => setReference(e.target.value)} error={errors.reference} /> : null}
            </div>
        </Modal>
    );
}

