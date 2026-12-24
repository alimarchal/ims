import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { Armchair, Lock } from 'lucide-react';
import { DateInput, MoneyInput } from '@/components/form';
import { Badge, Button, Card, Checkbox, EmptyState, Input, RadioGroup, Select, Skeleton, Switch, Wizard, useDialog } from '@/components/ui';
import { AttachmentField, uploadAttachment } from '@/components/billing/Attachment';
import { hasManual, ManualDiscount, NO_DISCOUNT, type ManualDiscountValue } from '@/components/billing/ManualDiscount';
import { Money, StudentPicker, type Option, type StudentRef } from '@/components/billing/parts';
import { PlanView, type Plan, type Suggestion } from '@/components/billing/plan';
import { hoursFrom, revalidate, SeatMap, tapHour, type Seat, type Seats } from '@/components/billing/SeatMap';
import { CouponBox } from '@/components/promotions/CouponBox';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatPhone } from '@/lib/format';
import { api, HttpError } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';
import type { I18nLabel } from '@/types/core';

interface ElectiveGroup { id: string; name: string; min: number; max: number; courses: { id: string; name: string }[] }
interface ProgramOpt { id: string; code: string; name: string; name_ur: string | null; kind: string; months: number | null; courses: number; electives?: ElectiveGroup[] }
interface PaceOpt { id: string; code: string; name: string; name_ur: string | null; hours_per_day: string }
interface Scheme { id: string; name: string; type: string; value: string; requires_approval: boolean; kinds: string[] }

interface Props {
    student: StudentRef | null;
    branch_ready: boolean;
    programs: ProgramOpt[];
    paces: PaceOpt[];
    teachers: { id: string; name: string }[];
    schemes: Scheme[];
    reasons: { value: string; label: I18nLabel }[];
    methods: Option[];
    today: string;
    manual_discount: { enabled: boolean; max_percent: string };
    prefill?: { coupon: string | null; program: string | null; joining?: string | null; room?: string | null; slot?: string | null };
    can: { approve_discount: boolean; collect: boolean };
}

type Scope = 'none' | 'first' | 'all' | 'custom';

export default function EnrollmentCreate(props: Props) {
    const { student: initial, branch_ready, programs, paces, teachers, schemes, reasons, methods, today, can } = props;
    const { t, pick, locale } = useT();
    const dialog = useDialog();
    const [step, setStep] = useState(0);
    const [student, setStudent] = useState<StudentRef | null>(initial);
    const [programId, setProgramId] = useState(programs.find((p) => p.id === props.prefill?.program)?.id ?? (programs.length === 1 ? programs[0]!.id : ''));
    const [paceId, setPaceId] = useState(paces.find((p) => p.code === 'regular')?.id ?? paces[0]?.id ?? '');
    const [joining, setJoining] = useState(props.prefill?.joining ?? today);
    const [seat, setSeat] = useState<Seat | null>(props.prefill?.room && props.prefill.slot ? { room_id: props.prefill.room, slot_ids: [props.prefill.slot] } : null);
    // one hour came from a link or a suggestion: tick the rest of the day's hours as soon as the map is known
    const expand = useRef(seat !== null);
    const [noSeat, setNoSeat] = useState(false);
    const [teacher, setTeacher] = useState('');
    const [electives, setElectives] = useState<string[]>([]);
    const [schemeIds, setSchemeIds] = useState<string[]>([]);
    const [coupon, setCoupon] = useState(props.prefill?.coupon ?? '');
    const [extras, setExtras] = useState<string[]>([]);
    const [priceLock, setPriceLock] = useState(false);
    const [reason, setReason] = useState('');
    const [note, setNote] = useState('');
    const [manual, setManual] = useState<ManualDiscountValue>(NO_DISCOUNT);
    const [scope, setScope] = useState<Scope>('first');
    const [amount, setAmount] = useState('');
    const [method, setMethod] = useState('cash');
    const [reference, setReference] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);

    // ---- live seat map
    const [seats, setSeats] = useState<Seats | null>(null);
    const [seatsLoading, setSeatsLoading] = useState(false);
    const groups = programs.find((p) => p.id === programId)?.electives ?? [];
    const electivesReady = groups.every((g) => { const n = g.courses.filter((c) => electives.includes(c.id)).length; return n >= g.min && n <= g.max; });
    const electiveKey = groups.length > 0 && electivesReady ? electives.join(',') : '';
    useEffect(() => {
        if (!programId || !paceId || !joining || !branch_ready) return;
        const ac = new AbortController();
        setSeatsLoading(true);
        const id = window.setTimeout(() => {
            api.get<Seats>('/enrollments/seats', { program_id: programId, pace_plan_id: paceId, joining_date: joining, electives: electiveKey }, ac.signal)
                .then((s) => {
                    setSeats(s);
                    setSeatsLoading(false);
                    const grow = expand.current;
                    expand.current = false;
                    setSeat((cur) => {
                        const kept = revalidate(s, cur);
                        const room = grow && kept ? s.rooms.find((r) => r.room_id === kept.room_id) : undefined;
                        return kept && room ? { ...kept, slot_ids: hoursFrom(room, kept.slot_ids[0]!, s.slot_count) } : kept;
                    });
                })
                .catch((e: unknown) => { if (!ac.signal.aborted) { setSeats(null); setSeatsLoading(false); if (e instanceof HttpError && e.isRule) void dialog.error(e); } });
        }, 250);
        return () => { window.clearTimeout(id); ac.abort(); };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [programId, paceId, joining, electiveKey, branch_ready]);
    const need = seats?.slot_count ?? 1;
    // an unfinished choice (2 of 3 hours) is not sent: the preview shows the plan without a seat until it is complete
    const ready = !noSeat && seats !== null && seat !== null && seat.slot_ids.length === need ? seat : null;

    // ---- live preview (nothing written)
    const body = useMemo(() => ({
        student_id: student?.id ?? null, program_id: programId, pace_plan_id: paceId, joining_date: joining,
        room_id: ready?.room_id ?? null, slot_id: ready?.slot_ids[0] ?? null, slot_ids: ready?.slot_ids ?? null, teacher_id: teacher || null,
        discount_scheme_ids: schemeIds, coupon_code: coupon.trim() || null, extra_fee_type_ids: extras, price_lock: priceLock,
        concession_reason_id: reason || null, discount_note: note.trim() || null,
        manual_discount: props.manual_discount.enabled && can.approve_discount && hasManual(manual) ? { ...manual, note: note.trim() || null } : null,
        ...(programs.find((p) => p.id === programId)?.electives?.length ? { elective_course_ids: electives } : {}),
    }), [student, programId, paceId, joining, ready, teacher, schemeIds, coupon, extras, priceLock, reason, note, manual, electives, programs, props.manual_discount.enabled, can.approve_discount]);
    const [plan, setPlan] = useState<Plan | null>(null);
    const [planError, setPlanError] = useState<HttpError | null>(null);
    const [planning, setPlanning] = useState(false);
    const seq = useRef(0);
    const bodyKey = JSON.stringify(body);
    useEffect(() => {
        if (!programId || !paceId || !joining || !branch_ready) return;
        const ac = new AbortController();
        const mine = ++seq.current;
        setPlanning(true);
        const id = window.setTimeout(() => {
            api.post<{ plan: Plan }>('/enrollments/preview', body, ac.signal)
                .then((r) => { if (mine === seq.current) { setPlan(r.plan); setPlanError(null); setPlanning(false); } })
                .catch((e: unknown) => { if (!ac.signal.aborted && mine === seq.current) { setPlanError(e instanceof HttpError ? e : new HttpError(0, String(e))); setPlanning(false); } });
        }, 350);
        return () => { window.clearTimeout(id); ac.abort(); };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [bodyKey, branch_ready]);

    const first = plan?.invoices.find((i) => Number(i.total) > 0)?.total ?? '0.00'; // a coupon can make the admission free
    const all = plan?.totals.net ?? '0.00';
    useEffect(() => {
        if (scope === 'first') setAmount(String(Math.round(Number(first))));
        if (scope === 'all') setAmount(String(Math.round(Number(all))));
        if (scope === 'none') setAmount('');
    }, [scope, first, all]);

    const program = programs.find((p) => p.id === programId);
    const pace = paces.find((p) => p.id === paceId);
    const name = (o: { name: string; name_ur: string | null }) => (locale === 'ur' && o.name_ur ? o.name_ur : o.name);
    const chosenSchemes = schemes.filter((s) => schemeIds.includes(s.id));
    const maxPercent = Number(props.manual_discount.max_percent);
    const needsApproval = chosenSchemes.some((s) => s.requires_approval) && !can.approve_discount;

    const useSuggestion = (s: Suggestion) => {
        // another time = new hours from there; another room or date keeps the chosen hours
        const room = seats?.rooms.find((r) => r.room_id === s.room_id);
        const slot_ids = s.kind === 'slot' && room ? hoursFrom(room, s.slot_id, need) : seat?.slot_ids ?? [s.slot_id];
        setSeat({ room_id: s.room_id, slot_ids });
        setNoSeat(false);
        if (s.kind === 'date') setJoining(s.starts_on);
    };
    const explainFull = async () => {
        const s = plan?.suggestion;
        const r = await dialog.confirm({
            title: t('billing.seats.fullTitle'),
            description: s ? t(`billing.seats.suggest.${s.kind}` as MessageKey, { room: s.room, slot: s.slot, date: formatDate(s.starts_on), n: s.free }) : t('billing.seats.noSuggestion'),
            confirmLabel: s ? t('billing.seats.useSuggestion') : t('common.ok'),
        });
        if (r.confirmed && s) useSuggestion(s);
    };

    const finish = async () => {
        if (!student) return;
        const pay = can.collect && scope !== 'none' && Number(amount) > 0 ? { amount, method, reference: reference.trim() || null, scope: scope === 'first' ? 'first' : 'all' } : null;
        setBusy(true);
        try {
            const r = await api.post<{ enrollment_id: string; payment_id: string | null; redirect: string }>('/enrollments', { ...body, student_id: student.id, payment: pay });
            // the enrolment is safe from here on: a file that cannot be stored is reported, never undone
            if (file && r.payment_id) {
                try { await uploadAttachment(r.payment_id, file); }
                catch (e) { await dialog.alert({ title: t('billing.attach.failedTitle'), message: `${t('billing.attach.failedEnrol')} ${e instanceof Error ? e.message : ''}`, tone: 'warning' }); }
            }
            router.visit(r.redirect);
        } catch (e) {
            setBusy(false);
            await dialog.error(e, t('billing.enrol.failed'));
        }
    };

    if (!branch_ready) {
        return (
            <AppLayout title={t('billing.enrol.title')} backHref="/enrollments">
                <EmptyState title={t('billing.branchRequired')} description={t('billing.branchRequiredHint')} />
            </AppLayout>
        );
    }

    const steps = [
        {
            key: 'program', title: t('billing.enrol.step.program'),
            validate: async () => {
                if (!student) { await dialog.alert({ title: t('billing.enrol.needStudent') }); return false; }
                if (!programId) { await dialog.alert({ title: t('billing.enrol.needProgram') }); return false; }
                for (const g of programs.find((p) => p.id === programId)?.electives ?? []) {
                    const n = g.courses.filter((c) => electives.includes(c.id)).length;
                    if (n < g.min || n > g.max) { await dialog.alert({ title: t('billing.electives'), message: `${g.name}: ${t('billing.electives.pick', { min: g.min, max: g.max })}` }); return false; }
                }
                return true;
            },
            render: () => (
                <div className="flex flex-col gap-4">
                    <Card className="flex flex-col gap-3">
                        <StudentPicker value={student} onChange={setStudent} />
                        {student ? <p className="text-[13px] text-ink-3">{student.admission_no}{student.phone ? ` · ${formatPhone(student.phone)}` : ''}</p> : null}
                    </Card>
                    <Card>
                        <RadioGroup label={t('billing.col.program')} variant="cards" columns={2} value={programId} onChange={(v) => { setProgramId(v); setElectives([]); }}
                            options={programs.map((p) => ({ value: p.id, label: name(p), description: `${p.code} · ${t('billing.enrol.courses', { n: p.courses })}${p.months ? ` · ${t('billing.enrol.months', { n: p.months })}` : ''}` }))} />
                    </Card>
                    {(programs.find((p) => p.id === programId)?.electives ?? []).length ? (
                        <Card className="flex flex-col gap-3" data-testid="electives">
                            <div><h3 className="font-semibold text-ink">{t('billing.electives')}</h3><p className="text-[13px] text-ink-3">{t('billing.electives.hint')}</p></div>
                            {programs.find((p) => p.id === programId)!.electives!.map((g) => (
                                <fieldset key={g.id} className="flex flex-col gap-1">
                                    <legend className="text-[13px] font-medium text-ink-2">{g.name} · {t('billing.electives.pick', { min: g.min, max: g.max })}</legend>
                                    {g.courses.map((c) => (
                                        <Checkbox key={c.id} label={c.name} checked={electives.includes(c.id)}
                                            onChange={(e) => setElectives((cur) => (e.target.checked ? [...cur, c.id] : cur.filter((x) => x !== c.id)))} />
                                    ))}
                                </fieldset>
                            ))}
                        </Card>
                    ) : null}
                </div>
            ),
        },
        {
            key: 'schedule', title: t('billing.enrol.step.schedule'),
            validate: async () => {
                if (noSeat) return true;
                if (seatsLoading) return false;
                if (!seat) { await dialog.alert({ title: t('billing.enrol.needSeat'), message: t('billing.enrol.needSeatHint') }); return false; }
                if (!ready) { await dialog.alert({ title: t('billing.seats.needHours', { n: need }), message: t('billing.seats.needHoursHint', { got: seat.slot_ids.length, n: need, left: need - seat.slot_ids.length }) }); return false; }
                return true;
            },
            render: () => (
                <div className="grid gap-4 lg:grid-cols-[20rem_minmax(0,1fr)]">
                    <Card className="flex h-fit flex-col gap-4">
                        <RadioGroup label={t('billing.pace')} variant="cards" columns={1} value={paceId} onChange={(v) => { setPaceId(v); setSeat(null); }}
                            options={paces.map((p) => ({ value: p.id, label: name(p), description: t('billing.enrol.hoursPerDay', { n: Number(p.hours_per_day) }) }))} />
                        <DateInput label={t('billing.enrol.joining')} value={joining} min={today} onChange={(v) => { setJoining(v); }} hint={t('billing.enrol.joiningHint')} />
                        <Select label={t('billing.teacher')} value={teacher} onChange={(e) => setTeacher(e.target.value)}
                            options={[{ value: '', label: t('billing.enrol.anyTeacher') }, ...teachers.map((x) => ({ value: x.id, label: x.name }))]} />
                    </Card>
                    <Card className="min-w-0">
                        <div className="mb-3 flex flex-wrap items-center gap-2">
                            <h3 className="flex items-center gap-2 text-[15px] font-semibold"><Armchair className="size-4 text-accent" aria-hidden />{t('billing.seats.title')}</h3>
                            {seats ? <span className="text-[12.5px] text-ink-3">{t('billing.seats.period', { from: formatDate(seats.from), to: formatDate(seats.to ?? seats.from) })}{seats.slot_count > 1 ? ` · ${t('billing.seats.perDay', { n: seats.slot_count })}` : ''}</span> : null}
                            {seats && !noSeat ? <Badge tone={ready ? 'success' : seat ? 'warning' : 'neutral'}><span data-testid="hours-counter" aria-live="polite">{t('billing.seats.counter', { got: seat?.slot_ids.length ?? 0, n: need })}</span></Badge> : null}
                            <div className="flex-1" />
                            <Switch label={t('billing.seats.later')} checked={noSeat} onChange={(v) => { setNoSeat(v); if (v) setSeat(null); }} />
                        </div>
                        {seatsLoading && !seats ? <Skeleton className="h-40 w-full" /> : seats && seats.rooms.length > 0 ? (
                            <SeatMap seats={seats} value={noSeat ? null : seat} onTap={(room, slot) => { setSeat(tapHour(seats, noSeat ? null : seat, room, slot)); setNoSeat(false); }} />
                        ) : <EmptyState title={t('billing.seats.none')} description={t('billing.seats.noneHint')} />}
                        <p className="mt-3 text-[12.5px] text-ink-3">{t('billing.seats.legend')}</p>
                    </Card>
                </div>
            ),
        },
        {
            key: 'discounts', title: t('billing.enrol.step.discounts'),
            validate: async () => {
                if (planError) { await dialog.error(planError); return false; }
                if (body.manual_discount && Number(manual.value) > maxPercent && manual.type === 'percent') { await dialog.alert({ title: t('billing.manual.max', { n: maxPercent }) }); return false; }
                if (body.manual_discount && !reason && !note.trim()) { await dialog.alert({ title: t('billing.manual.needReason'), message: t('billing.manual.needReasonHint') }); return false; }
                if (needsApproval) { await dialog.alert({ title: t('billing.enrol.needApproval'), tone: 'warning' }); return false; }
                return true;
            },
            render: () => (
                <div className={props.manual_discount.enabled ? 'grid gap-4 lg:grid-cols-2 xl:grid-cols-3' : 'grid gap-4 lg:grid-cols-2'}>
                    <Card className="flex h-fit flex-col gap-3">
                        <h3 className="text-[15px] font-semibold">{t('billing.discounts')}</h3>
                        {schemes.length === 0 ? <p className="text-[13px] text-ink-3">{t('billing.discounts.none')}</p> : schemes.map((s) => (
                            <Checkbox key={s.id} checked={schemeIds.includes(s.id)} onChange={(e) => setSchemeIds((c) => (e.target.checked ? [...c, s.id] : c.filter((x) => x !== s.id)))}
                                label={<span>{s.name} <span className="text-ink-3">({s.type === 'percent' ? `${Number(s.value)}%` : `Rs ${Number(s.value).toLocaleString()}`})</span>{s.requires_approval ? <Badge tone="warning" className="ms-2">{t('billing.discounts.approval')}</Badge> : null}</span>} />
                        ))}
                        <p className="text-[12.5px] text-ink-3">{t('billing.discounts.rule')}</p>
                        <CouponBox value={coupon} onChange={setCoupon} studentId={student?.id} programId={programId} joining={joining}
                            error={planError?.reason?.startsWith('coupon') || planError?.reason?.startsWith('discount') ? planError.message : undefined} />
                        {schemeIds.length > 0 || coupon || body.manual_discount ? (
                            <div className="grid gap-3 border-t border-line pt-3 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-2">
                                <Select label={t('billing.discounts.reason')} value={reason} onChange={(e) => setReason(e.target.value)} options={[{ value: '', label: '—' }, ...reasons.map((r) => ({ value: r.value, label: pick(r.label) }))]} />
                                <Input label={t('billing.discounts.note')} value={note} maxLength={255} onChange={(e) => setNote(e.target.value)} />
                            </div>
                        ) : null}
                    </Card>
                    {props.manual_discount.enabled ? (
                        <ManualDiscount value={manual} onChange={setManual} maxPercent={maxPercent} allowed={can.approve_discount}
                            given={planning ? null : plan?.discounts.find((d) => d.manual)?.total ?? null} error={planError?.reason?.startsWith('manual_discount') ? planError.message : undefined} />
                    ) : null}
                    <Card className="flex h-fit flex-col gap-3">
                        <Switch label={t('billing.priceLock')} description={t('billing.priceLockHint')} checked={priceLock} onChange={setPriceLock} />
                        {plan && plan.optional_fees.length > 0 ? (
                            <div className="flex flex-col gap-2 border-t border-line pt-3">
                                <h3 className="text-[14px] font-semibold">{t('billing.extras')}</h3>
                                {plan.optional_fees.map((f) => (
                                    <Checkbox key={f.fee_type_id} checked={extras.includes(f.fee_type_id)} onChange={(e) => setExtras((c) => (e.target.checked ? [...c, f.fee_type_id] : c.filter((x) => x !== f.fee_type_id)))}
                                        label={<span>{name(f)} <Money value={f.amount} className="text-ink-3" /></span>} />
                                ))}
                            </div>
                        ) : null}
                        {plan ? (
                            <div className="flex items-center justify-between rounded-[12px] bg-surface-2 px-3 py-2 text-[14px]">
                                <span>{t('billing.plan.net')}</span>
                                <span className="flex items-center gap-2">{plan.totals.discount !== '0.00' ? <Badge tone="success">−{Number(plan.totals.discount).toLocaleString()}</Badge> : null}<Money value={plan.totals.net} strong /></span>
                            </div>
                        ) : null}
                    </Card>
                </div>
            ),
        },
        {
            key: 'preview', title: t('billing.enrol.step.preview'),
            validate: async () => {
                if (planning) return false;
                if (planError) { await dialog.error(planError); return false; }
                if (plan?.full) { await explainFull(); return false; }
                return plan !== null;
            },
            render: () => (planError ? (
                <Card><EmptyState title={t('billing.enrol.previewFailed')} description={planError.message} /></Card>
            ) : plan && !planning ? (
                <div className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2 text-[14px]">
                        <span className="font-semibold">{student?.name}</span>
                        <span className="text-ink-3">· {program ? name(program) : ''} · {pace ? name(pace) : ''}</span>
                        {plan.price_locked_as_of ? <Badge tone="info" icon={<Lock className="size-3" aria-hidden />}>{t('billing.locked')}</Badge> : null}
                        {plan.full ? <Button size="sm" variant="tinted" onClick={() => void explainFull()}>{t('billing.seats.why')}</Button> : null}
                    </div>
                    <PlanView plan={plan} />
                </div>
            ) : <Skeleton className="h-64 w-full" />),
        },
        ...(can.collect ? [{
            key: 'payment', title: t('billing.enrol.step.payment'),
            validate: async () => {
                if (scope !== 'none' && Number(amount) > Number(all)) { await dialog.alert({ title: t('billing.pay.tooMuch'), message: t('billing.pay.tooMuchHint') }); return false; }
                if ((method === 'cheque' || method === 'bank') && scope !== 'none' && !reference.trim()) { await dialog.alert({ title: t('billing.pay.needReference') }); return false; }
                return true;
            },
            render: () => (
                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <Card className="flex flex-col gap-4">
                        <RadioGroup label={t('billing.pay.now')} variant="cards" columns={2} value={scope} onChange={(v) => setScope(v as Scope)} options={[
                            { value: 'first', label: t('billing.pay.first'), description: <Money value={first} /> },
                            { value: 'all', label: t('billing.pay.all'), description: <Money value={all} /> },
                            { value: 'custom', label: t('billing.pay.custom'), description: t('billing.pay.customHint') },
                            { value: 'none', label: t('billing.pay.none'), description: t('billing.pay.noneHint') },
                        ]} />
                        {scope !== 'none' ? (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <MoneyInput label={t('billing.amount')} value={amount} onChange={(v) => { setAmount(v); if (scope !== 'custom') setScope('custom'); }} />
                                <Select label={t('billing.method')} value={method} onChange={(e) => setMethod(e.target.value)} options={methods} />
                                {method !== 'cash' ? <Input label={t('billing.reference')} value={reference} maxLength={60} onChange={(e) => setReference(e.target.value)} /> : null}
                                <div className="sm:col-span-2 xl:max-w-xl"><AttachmentField file={file} onChange={setFile} /></div>
                            </div>
                        ) : null}
                    </Card>
                    <Card className="flex h-fit flex-col gap-2 text-[14px]">
                        <Row label={t('billing.plan.net')} value={<Money value={all} />} />
                        <Row label={t('billing.pay.paying')} value={<Money value={scope === 'none' ? 0 : amount || 0} strong />} />
                        <Row label={t('billing.pay.left')} value={<Money value={Math.max(0, Number(all) - (scope === 'none' ? 0 : Number(amount || 0)))} />} />
                        <p className="mt-1 text-[12.5px] text-ink-3">{t('billing.pay.oldestFirst')}</p>
                    </Card>
                </div>
            ),
        }] : []),
    ];

    return (
        <AppLayout title={t('billing.enrol.title')} subtitle={student ? `${student.name} · ${student.admission_no}` : t('billing.enrol.subtitle')} backHref="/enrollments">
            <Wizard steps={steps} step={step} onStepChange={(i) => setStep((c) => (i <= c + 1 ? i : c))} busy={busy}
                finishLabel={t('billing.enrol.confirm')} onFinish={finish} onCancel={() => router.visit(student ? `/students/${student.id}` : '/enrollments')} />
        </AppLayout>
    );
}

function Row({ label, value }: { label: string; value: ReactNode }) {
    return <div className="flex items-center justify-between gap-3"><span className="text-ink-2">{label}</span>{value}</div>;
}
