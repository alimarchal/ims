import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Ban, CalendarX, HandCoins, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { DateInput, MoneyInput, today, PercentInput } from '@/components/form';
import { DateText, Money, PayrollNav, PdfMenu, RunStatus, SimpleTable, monthName, type Option } from '@/components/payroll/parts';
import { AbsenceModal, Footer, ProfileModal, useSubmit } from '@/components/payroll/staff';
import { Badge, Button, Card, DescriptionList, EmptyState, IconButton, Input, Modal, SegmentedControl, Select, Tabs, useDialog } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatCnic, formatMoney, formatPhone } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Rule { id: string; kind: string; amount: string | null; percent: string | null; unit: string | null; cap: string | null; label: string | null; branch: string | null; course: string | null; program: string | null; from: string; to: string | null; reason: string | null; state: 'current' | 'future' | 'ended' }
interface Absence { id: string; date: string; kind: string; is_paid: boolean; classes: number; amount: string | null; reason: string | null }
interface Advance { id: string; kind: string; amount: string; instalment: string; given_on: string; method: string; status: string; reason: string | null; voucher: string | null; recovered: string; outstanding: string }
interface SecEntry { id: string; kind: string; amount: string; entry_on: string; note: string | null; voucher_number: string | null; branch_id: string; branch: string }
interface Slip { run_id: string; line_id: string; number: string; period: string; status: string; branch: string; earnings: string; deductions: string; retention: string; recovery: string; net: string; paid_on: string | null }
interface Profile { id: string; name: string; designation: string | null; phone: string | null; cnic: string | null; bank_account: string | null; joined_on: string; left_on: string | null; is_active: boolean; notes: string | null; branch: string | null; branch_id: string; user: string | null }
interface Props {
    profile: Profile; rules: Rule[]; absences: Absence[]; advances: Advance[];
    security: { entries: SecEntry[]; by_branch: { branch_id: string; branch: string; held: string }[]; held: string };
    payslips: Slip[];
    options: { courses: Option[]; programs: Option[]; branches: Option[] };
    can: { manage: boolean; approve: boolean; pay: boolean; rules: boolean };
}
type Tab = 'pay' | 'absences' | 'advances' | 'security' | 'payslips';

const PERCENT = ['fee_share', 'security_retention'];
const SCOPED = ['fee_share', 'per_class', 'per_hour', 'per_student'];

function ruleValue(r: Rule, t: (k: MessageKey) => string): string {
    const v = r.percent !== null ? `${Number(r.percent)}%` : formatMoney(r.amount);
    return r.unit ? `${v} ${t(`payroll.rule.unit.${r.unit}` as MessageKey)}` : v;
}

export default function StaffShow({ profile: p, rules, absences, advances, security, payslips, options, can }: Props) {
    const { t, locale } = useT();
    const [tab, setTab] = useState<Tab>('pay');
    const [edit, setEdit] = useState(false);
    const [ruleOpen, setRuleOpen] = useState(false);
    const [absOpen, setAbsOpen] = useState(false);
    const [advOpen, setAdvOpen] = useState(false);
    const [refund, setRefund] = useState(false);
    const dialog = useDialog();
    const current = rules.filter((r) => r.state !== 'ended');
    const ended = rules.filter((r) => r.state === 'ended');

    const endRule = async (r: Rule) => {
        const res = await dialog.confirm({ title: t('payroll.rule.endTitle'), description: `${t(`payroll.rule.${r.kind}` as MessageKey)} · ${ruleValue(r, t)}`, confirmLabel: t('payroll.rule.end'), danger: true });
        if (res.confirmed) router.post(`/payroll/rules/${r.id}/end`, { date: today() }, { preserveScroll: true });
    };
    const delAbsence = async (a: Absence) => {
        const res = await dialog.confirm({ title: `${t('common.delete')}: ${a.date}`, danger: true, confirmLabel: t('common.delete') });
        if (res.confirmed) router.delete(`/payroll/absences/${a.id}`, { preserveScroll: true });
    };
    const voidAdvance = async (a: Advance) => {
        const res = await dialog.confirm({ title: t('payroll.advance.voidTitle'), description: formatMoney(a.amount), danger: true, confirmLabel: t('payroll.advance.void'), reason: { required: true, minLength: 3 } });
        if (res.confirmed) router.post(`/payroll/advances/${a.id}/void`, { reason: res.reason }, { preserveScroll: true });
    };

    const actions = (
        <div className="flex flex-wrap gap-2">
            <PdfMenu label={t('payroll.staff.statement')} items={[
                { label: t('payroll.staff.statement'), url: `/payroll/staff/${p.id}/statement.pdf` },
                { label: t('payroll.staff.statementUr'), url: `/payroll/staff/${p.id}/statement.pdf?lang=ur` },
            ]} />
            {can.rules ? <Button variant="secondary" icon={<Pencil className="size-4" aria-hidden />} onClick={() => setEdit(true)}>{t('common.edit')}</Button> : null}
        </div>
    );

    return (
        <AppLayout title={p.name} subtitle={[p.designation, p.branch].filter(Boolean).join(' · ')} backHref="/payroll/staff" actions={actions}>
            <PayrollNav active="staff" />
            <div className="flex flex-col gap-4">
                <Card>
                    <DescriptionList columns={3} items={[
                        { label: t('payroll.staff.joined'), value: <DateText value={p.joined_on} /> },
                        { label: t('payroll.staff.phone'), value: <span className="ltr-iso">{p.phone ? formatPhone(p.phone) : '—'}</span> },
                        ...(p.cnic ? [{ label: t('payroll.staff.cnic'), value: <span className="ltr-iso">{formatCnic(p.cnic)}</span> }] : []),
                        { label: t('payroll.security.held'), value: <Money value={security.held} strong /> },
                        ...(p.left_on ? [{ label: t('payroll.staff.left'), value: <DateText value={p.left_on} /> }] : []),
                        ...(p.user ? [{ label: t('payroll.staff.user'), value: p.user }] : []),
                        ...(p.bank_account ? [{ label: t('payroll.staff.bank'), value: <span className="ltr-iso">{p.bank_account}</span> }] : []),
                    ]} />
                </Card>
                <Tabs<Tab> value={tab} onChange={setTab} label={p.name} tabs={[
                    { key: 'pay', label: t('payroll.tab.pay'), count: current.length },
                    { key: 'absences', label: t('payroll.tab.absences.person'), count: absences.length },
                    { key: 'advances', label: t('payroll.tab.advances'), count: advances.filter((a) => a.status === 'active').length },
                    { key: 'security', label: t('payroll.tab.security') },
                    { key: 'payslips', label: t('payroll.tab.payslips'), count: payslips.length },
                ]} />

                {tab === 'pay' ? (
                    <Card>
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <p className="text-[13px] text-ink-3">{t('payroll.rule.hint')}</p>
                            {can.rules ? <Button variant="primary" size="sm" icon={<Plus className="size-4" aria-hidden />} onClick={() => setRuleOpen(true)}>{t('payroll.rule.add')}</Button> : null}
                        </div>
                        {current.length === 0 ? <p className="py-6 text-center text-ink-3">{t('payroll.rule.none')}</p> : (
                            <ul className="divide-y divide-line/60">
                                {current.map((r) => (
                                    <li key={r.id} className="flex items-center gap-3 py-2.5">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">{r.label ?? t(`payroll.rule.${r.kind}` as MessageKey)} <span className="ltr-iso font-semibold">{ruleValue(r, t)}</span></p>
                                            <p className="text-[12.5px] text-ink-3">
                                                {SCOPED.includes(r.kind) ? `${[r.course, r.program, r.branch].filter(Boolean).join(' · ') || t('payroll.rule.everywhere')} · ` : ''}
                                                {t('payroll.rule.from')} <DateText value={r.from} />{r.to ? <> → <DateText value={r.to} /></> : null}{r.cap ? ` · max ${formatMoney(r.cap)}` : ''}
                                            </p>
                                        </div>
                                        {r.state === 'future' ? <Badge tone="info">{t('payroll.rule.future')}</Badge> : <Badge tone="success">{t('payroll.rule.current')}</Badge>}
                                        {can.rules && !r.to ? <Button variant="ghost" size="sm" onClick={() => void endRule(r)}>{t('payroll.rule.end')}</Button> : null}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {ended.length ? (
                            <details className="mt-3 text-[13px]">
                                <summary className="cursor-pointer text-ink-3">{t('payroll.rule.history')} ({ended.length})</summary>
                                <ul className="mt-2 flex flex-col gap-1 text-ink-2">
                                    {ended.map((r) => <li key={r.id}>{t(`payroll.rule.${r.kind}` as MessageKey)} <span className="ltr-iso">{ruleValue(r, t)}</span> · <DateText value={r.from} /> → <DateText value={r.to} />{r.reason ? ` · ${r.reason}` : ''}</li>)}
                                </ul>
                            </details>
                        ) : null}
                    </Card>
                ) : null}

                {tab === 'absences' ? (
                    <Card>
                        <div className="mb-3 flex justify-end">{can.manage ? <Button variant="primary" size="sm" icon={<CalendarX className="size-4" aria-hidden />} onClick={() => setAbsOpen(true)}>{t('payroll.absence.add')}</Button> : null}</div>
                        {absences.length === 0 ? <p className="py-6 text-center text-ink-3">{t('payroll.absence.none')}</p> : (
                            <SimpleTable head={<tr><th>{t('payroll.date')}</th><th>{t('payroll.absence.kind')}</th><th>{t('payroll.absence.reason')}</th><th className="!text-end">{t('payroll.absence.cut')}</th><th /></tr>}>
                                {absences.map((a) => (
                                    <tr key={a.id}>
                                        <td><DateText value={a.date} /></td>
                                        <td>{t(`payroll.absence.${a.kind}` as MessageKey)}{a.classes ? ` · ${a.classes}` : ''}{a.is_paid ? <Badge tone="success" className="ms-2">{t('payroll.absence.paidOnly')}</Badge> : null}</td>
                                        <td className="text-ink-2">{a.reason ?? ''}</td>
                                        <td className="text-end">{a.is_paid ? '—' : a.amount !== null ? <Money value={a.amount} /> : <span className="text-ink-3">{t('payroll.absence.byRule')}</span>}</td>
                                        <td className="w-10">{can.manage ? <IconButton size="sm" label={t('common.delete')} icon={<Trash2 className="size-4" aria-hidden />} onClick={() => void delAbsence(a)} /> : null}</td>
                                    </tr>
                                ))}
                            </SimpleTable>
                        )}
                    </Card>
                ) : null}

                {tab === 'advances' ? (
                    <Card>
                        <div className="mb-3 flex justify-end">{can.pay ? <Button variant="primary" size="sm" icon={<HandCoins className="size-4" aria-hidden />} onClick={() => setAdvOpen(true)}>{t('payroll.advance.add')}</Button> : null}</div>
                        {advances.length === 0 ? <p className="py-6 text-center text-ink-3">{t('payroll.advance.none')}</p> : (
                            <SimpleTable head={<tr><th>{t('payroll.advance.given')}</th><th>{t('payroll.advance.kind')}</th><th className="!text-end">{t('payroll.advance.amount')}</th><th className="!text-end">{t('payroll.advance.instalment')}</th><th className="!text-end">{t('payroll.advance.recovered')}</th><th className="!text-end">{t('payroll.advance.outstanding')}</th><th /></tr>}>
                                {advances.map((a) => (
                                    <tr key={a.id} className={a.status === 'void' ? 'opacity-50 line-through' : undefined}>
                                        <td><DateText value={a.given_on} /><div className="ltr-iso text-[11.5px] text-ink-3">{a.voucher}</div></td>
                                        <td>{t(`payroll.advance.${a.kind}` as MessageKey)}{a.reason ? <span className="block text-[12px] text-ink-3">{a.reason}</span> : null}</td>
                                        <td className="text-end"><Money value={a.amount} /></td>
                                        <td className="text-end"><Money value={a.instalment} /></td>
                                        <td className="text-end"><Money value={a.recovered} /></td>
                                        <td className="text-end"><Money value={a.outstanding} strong /></td>
                                        <td className="w-10">{can.pay && a.status === 'active' && Number(a.recovered) === 0 ? <IconButton size="sm" label={t('payroll.advance.void')} icon={<Ban className="size-4" aria-hidden />} onClick={() => void voidAdvance(a)} /> : null}</td>
                                    </tr>
                                ))}
                            </SimpleTable>
                        )}
                    </Card>
                ) : null}

                {tab === 'security' ? (
                    <Card>
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <p className="text-[15px]">{t('payroll.security.held')}: <Money value={security.held} strong /></p>
                            {can.pay && Number(security.held) > 0 ? <Button variant="secondary" size="sm" icon={<ShieldCheck className="size-4" aria-hidden />} onClick={() => setRefund(true)}>{t('payroll.security.refund')}</Button> : null}
                        </div>
                        {security.entries.length === 0 ? <p className="py-6 text-center text-ink-3">{t('payroll.security.none')}</p> : (
                            <SimpleTable head={<tr><th>{t('payroll.date')}</th><th>{t('payroll.absence.kind')}</th><th>{t('payroll.security.note')}</th><th className="!text-end">{t('payroll.advance.amount')}</th></tr>}>
                                {security.entries.map((e) => (
                                    <tr key={e.id}>
                                        <td><DateText value={e.entry_on} /></td>
                                        <td>{t(e.kind === 'retain' ? 'payroll.security.retain' : e.kind === 'release' ? 'payroll.security.release' : 'payroll.security.refunded')}</td>
                                        <td className="text-ink-2">{e.note}<div className="ltr-iso text-[11.5px] text-ink-3">{e.voucher_number}</div></td>
                                        <td className="text-end"><Money value={e.kind === 'retain' ? e.amount : `-${e.amount}`} className={e.kind === 'retain' ? undefined : 'text-success'} /></td>
                                    </tr>
                                ))}
                            </SimpleTable>
                        )}
                    </Card>
                ) : null}

                {tab === 'payslips' ? (
                    <Card>
                        {payslips.length === 0 ? <EmptyState compact title={t('payroll.my.none')} /> : (
                            <SimpleTable head={<tr><th>{t('payroll.month')}</th><th>{t('payroll.status')}</th><th className="!text-end">{t('payroll.earnings')}</th><th className="!text-end">{t('payroll.cuts')}</th><th className="!text-end">{t('payroll.net')}</th><th>{t('payroll.paid')}</th></tr>}>
                                {payslips.map((s) => (
                                    <tr key={s.line_id}>
                                        <td><Link href={`/payroll/runs/${s.run_id}`} className="font-medium hover:underline">{monthName(s.period, locale)}</Link><div className="ltr-iso text-[11.5px] text-ink-3">{s.number}</div></td>
                                        <td><RunStatus status={s.status} /></td>
                                        <td className="text-end"><Money value={s.earnings} /></td>
                                        <td className="text-end"><Money value={Number(s.deductions) + Number(s.retention) + Number(s.recovery)} /></td>
                                        <td className="text-end"><Money value={s.net} strong /></td>
                                        <td><DateText value={s.paid_on} /></td>
                                    </tr>
                                ))}
                            </SimpleTable>
                        )}
                    </Card>
                ) : null}
            </div>

            {can.rules && edit ? <ProfileModal open onClose={() => setEdit(false)} branches={[]} users={[]} profile={{
                id: p.id, name: p.name, designation: p.designation ?? '', phone: p.phone ?? '', cnic: p.cnic ?? '', bank_account: p.bank_account ?? '',
                joined_on: p.joined_on, left_on: p.left_on ?? '', is_active: p.is_active, notes: p.notes ?? '',
            }} /> : null}
            {ruleOpen ? <RuleModal profileId={p.id} options={options} onClose={() => setRuleOpen(false)} /> : null}
            {absOpen ? <AbsenceModal url={`/payroll/staff/${p.id}/absences`} onClose={() => setAbsOpen(false)} /> : null}
            {advOpen ? <AdvanceModal profileId={p.id} onClose={() => setAdvOpen(false)} /> : null}
            {refund ? <RefundModal profileId={p.id} byBranch={security.by_branch} onClose={() => setRefund(false)} /> : null}
        </AppLayout>
    );
}

function RuleModal({ profileId, options, onClose }: { profileId: string; options: Props['options']; onClose: () => void }) {
    const { t } = useT();
    const { busy, errors, post } = useSubmit(onClose);
    const [kind, setKind] = useState('base_salary');
    const [value, setValue] = useState('');
    const [unit, setUnit] = useState('per_day');
    const [cap, setCap] = useState('');
    const [label, setLabel] = useState('');
    const [course, setCourse] = useState('');
    const [program, setProgram] = useState('');
    const [branch, setBranch] = useState('');
    const [from, setFrom] = useState(today().slice(0, 8) + '01');
    const [reason, setReason] = useState('');
    const pct = PERCENT.includes(kind);
    const kinds = ['base_salary', 'fee_share', 'per_class', 'per_hour', 'per_student', 'allowance', 'absence_deduction', 'monthly_fine', 'security_retention'];
    const save = () => post(`/payroll/staff/${profileId}/rules`, {
        kind, amount: pct ? null : value, percent: pct ? value : null, unit: kind === 'absence_deduction' || kind === 'security_retention' ? unit : null,
        cap: kind === 'security_retention' ? cap || null : null, label: label || null, course_id: course || null, program_id: program || null, branch_id: branch || null,
        effective_from: from, reason: reason || null,
    });
    const pickKind = (k: string) => { setKind(k); setUnit(k === 'security_retention' ? 'share' : 'per_day'); };
    return (
        <Modal open onClose={onClose} size="lg" title={t('payroll.rule.addTitle')} description={t('payroll.rule.hint')} footer={<Footer onClose={onClose} onSave={save} busy={busy} />}>
            <div className="grid gap-3 sm:grid-cols-2">
                <Select label={t('payroll.rule.kind')} value={kind} onChange={(e) => pickKind(e.target.value)} options={kinds.map((k) => ({ value: k, label: t(`payroll.rule.${k}` as MessageKey) }))} fieldClassName="sm:col-span-2" />
                {pct ? <PercentInput label={t('payroll.rule.percent')} value={value} onChange={setValue} error={errors.percent} />
                    : <MoneyInput label={t('payroll.rule.amount')} value={value} onChange={setValue} error={errors.amount} />}
                {kind === 'absence_deduction' ? <Select label={t('payroll.rule.unit')} value={unit} onChange={(e) => setUnit(e.target.value)} options={['per_day', 'per_class'].map((u) => ({ value: u, label: t(`payroll.rule.unit.${u}` as MessageKey) }))} error={errors.unit} /> : null}
                {kind === 'security_retention' ? <Select label={t('payroll.rule.unit')} value={unit} onChange={(e) => setUnit(e.target.value)} options={['share', 'pay'].map((u) => ({ value: u, label: t(`payroll.rule.unit.${u}` as MessageKey) }))} error={errors.unit} /> : null}
                {kind === 'security_retention' ? <MoneyInput label={t('payroll.rule.cap')} value={cap} onChange={setCap} error={errors.cap} /> : null}
                {kind === 'allowance' || kind === 'monthly_fine' ? <Input label={t('payroll.rule.label')} value={label} maxLength={80} onChange={(e) => setLabel(e.target.value)} error={errors.label} /> : null}
                <DateInput label={t('payroll.rule.from')} value={from} onChange={setFrom} error={errors.effective_from} />
                {SCOPED.includes(kind) ? (
                    <fieldset className="grid gap-3 rounded-[14px] bg-surface-2 p-3 sm:col-span-2 sm:grid-cols-3">
                        <legend className="sr-only">{t('payroll.rule.scope')}</legend>
                        <Select label={t('payroll.rule.course')} value={course} onChange={(e) => { setCourse(e.target.value); if (e.target.value) setProgram(''); }} options={[{ value: '', label: t('payroll.rule.anyCourse') }, ...options.courses]} error={errors.course_id} />
                        <Select label={t('payroll.rule.program')} value={program} disabled={!!course} onChange={(e) => setProgram(e.target.value)} options={[{ value: '', label: t('payroll.rule.anyProgram') }, ...options.programs]} error={errors.program_id} />
                        <Select label={t('payroll.branch')} value={branch} onChange={(e) => setBranch(e.target.value)} options={[{ value: '', label: t('payroll.rule.anyBranch') }, ...options.branches]} error={errors.branch_id} />
                    </fieldset>
                ) : null}
                <Input label={t('payroll.rule.reason')} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} fieldClassName="sm:col-span-2" error={errors.reason} />
            </div>
        </Modal>
    );
}

function AdvanceModal({ profileId, onClose }: { profileId: string; onClose: () => void }) {
    const { t } = useT();
    const { busy, errors, post } = useSubmit(onClose);
    const [kind, setKind] = useState<'advance' | 'loan'>('advance');
    const [amount, setAmount] = useState('');
    const [instalment, setInstalment] = useState('');
    const [date, setDate] = useState(today());
    const [method, setMethod] = useState<'cash' | 'bank'>('cash');
    const [reason, setReason] = useState('');
    const save = () => post(`/payroll/staff/${profileId}/advances`, { kind, amount, instalment: instalment || amount, given_on: date, method, reason: reason || null });
    return (
        <Modal open onClose={onClose} title={t('payroll.advance.title')} footer={<Footer onClose={onClose} onSave={save} busy={busy} label={t('payroll.pay')} />}>
            <div className="flex flex-col gap-3">
                <SegmentedControl label={t('payroll.advance.kind')} value={kind} onChange={setKind} options={[{ value: 'advance', label: t('payroll.advance.advance') }, { value: 'loan', label: t('payroll.advance.loan') }]} />
                <div className="grid grid-cols-2 gap-3">
                    <MoneyInput label={t('payroll.advance.amount')} value={amount} onChange={setAmount} error={errors.amount} />
                    <MoneyInput label={t('payroll.advance.instalment')} value={instalment} placeholder={amount} onChange={setInstalment} error={errors.instalment} />
                    <DateInput label={t('payroll.advance.given')} value={date} max={today()} onChange={setDate} error={errors.given_on} />
                    <Select label={t('payroll.method')} value={method} onChange={(e) => setMethod(e.target.value as 'cash' | 'bank')} options={[{ value: 'cash', label: t('payroll.method.cash') }, { value: 'bank', label: t('payroll.method.bank') }]} />
                </div>
                <Input label={t('payroll.advance.reason')} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} />
            </div>
        </Modal>
    );
}

function RefundModal({ profileId, byBranch, onClose }: { profileId: string; byBranch: { branch_id: string; branch: string; held: string }[]; onClose: () => void }) {
    const { t } = useT();
    const { busy, errors, post } = useSubmit(onClose);
    const held = byBranch.filter((b) => Number(b.held) > 0);
    const [branch, setBranch] = useState(held[0]?.branch_id ?? '');
    const [amount, setAmount] = useState(held[0]?.held ?? '');
    const [method, setMethod] = useState<'cash' | 'bank'>('cash');
    const [date, setDate] = useState(today());
    const [note, setNote] = useState('');
    const save = () => post(`/payroll/staff/${profileId}/security-refund`, { branch_id: branch, amount, method, date, note: note || null });
    return (
        <Modal open onClose={onClose} title={t('payroll.security.refundTitle')} description={t('payroll.security.refundHint')} footer={<Footer onClose={onClose} onSave={save} busy={busy} label={t('payroll.security.refund')} />}>
            <div className="grid grid-cols-2 gap-3">
                {held.length > 1 ? <Select label={t('payroll.branch')} value={branch} onChange={(e) => { setBranch(e.target.value); setAmount(held.find((b) => b.branch_id === e.target.value)?.held ?? ''); }}
                    options={held.map((b) => ({ value: b.branch_id, label: `${b.branch} (${formatMoney(b.held)})` }))} fieldClassName="col-span-2" /> : null}
                <MoneyInput label={t('payroll.advance.amount')} value={amount} decimals={2} onChange={setAmount} error={errors.amount} />
                <Select label={t('payroll.method')} value={method} onChange={(e) => setMethod(e.target.value as 'cash' | 'bank')} options={[{ value: 'cash', label: t('payroll.method.cash') }, { value: 'bank', label: t('payroll.method.bank') }]} />
                <DateInput label={t('payroll.date')} value={date} max={today()} onChange={setDate} error={errors.date} />
                <Input label={t('payroll.security.note')} value={note} maxLength={255} onChange={(e) => setNote(e.target.value)} />
                {errors.branch_id ? <p className="col-span-2 text-[13px] text-danger">{errors.branch_id}</p> : null}
            </div>
        </Modal>
    );
}
