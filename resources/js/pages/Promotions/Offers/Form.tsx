import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Card, Checkbox, Input, RadioGroup, SegmentedControl, Switch, Textarea, Wizard } from '@/components/ui';
import { DateInput, MoneyInput, PercentInput } from '@/components/form';
import { MultiPick } from '@/components/promotions/MultiPick';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Opt { value: string; label: string }
interface OfferData {
    id: string | null; name: string; type: 'percent' | 'flat'; value: string; fee_kinds: string[]; valid_from: string; valid_to: string; max_redemptions: number | null;
    requires_approval: boolean; one_per_student: boolean; stackable: boolean; branch_ids: string[]; program_ids: string[]; course_ids: string[];
    headline_en: string | null; headline_ur: string | null; terms_en: string | null; terms_ur: string | null; design: string; accent: string;
}
interface Props { offer: OfferData; branches: Opt[]; programs: Opt[]; courses: Opt[]; designs: string[] }

const KINDS = ['registration', 'tuition', 'diploma', 'exam', 'material', 'other'];
const STEP_OF: Record<string, number> = { name: 0, type: 0, value: 0, fee_kinds: 0, valid_from: 0, valid_to: 0, max_redemptions: 1, branch_ids: 1, program_ids: 1, course_ids: 1, design: 2, accent: 2, headline_en: 2, headline_ur: 2, terms_en: 2, terms_ur: 2 };

export default function OfferForm({ offer, branches, programs, courses, designs }: Props) {
    const { t } = useT();
    const [step, setStep] = useState(0);
    const form = useForm({
        name: offer.name, type: offer.type, value: offer.value, fee_kinds: offer.fee_kinds, valid_from: offer.valid_from, valid_to: offer.valid_to,
        max_redemptions: offer.max_redemptions ? String(offer.max_redemptions) : '', requires_approval: offer.requires_approval, one_per_student: offer.one_per_student, stackable: offer.stackable,
        branch_ids: offer.branch_ids, program_ids: offer.program_ids, course_ids: offer.course_ids,
        headline_en: offer.headline_en ?? '', headline_ur: offer.headline_ur ?? '', terms_en: offer.terms_en ?? '', terms_ur: offer.terms_ur ?? '', design: offer.design, accent: offer.accent,
    });
    const d = form.data;
    const editing = offer.id !== null;

    const finish = () => {
        form.transform((x) => ({ ...x, max_redemptions: x.max_redemptions || null }));
        const opts = {
            preserveScroll: true,
            onError: (errs: Record<string, string>) => {
                const first = Object.keys(errs).map((k) => STEP_OF[k.split('.')[0]!] ?? 0).sort()[0];
                if (first !== undefined) setStep(first);
            },
        };
        if (editing) form.put(`/promotions/offers/${offer.id}`, opts); else form.post('/promotions/offers', opts);
    };
    const toggleKind = (k: string, on: boolean) => form.setData('fee_kinds', on ? [...d.fee_kinds, k] : d.fee_kinds.filter((x) => x !== k));
    const err = (k: string) => (form.errors as Record<string, string | undefined>)[k];

    /** What the first step needs, told on that step; the server checks everything again. */
    const checkOffer = () => {
        const need = t('promotions.form.needed');
        const errs = Object.fromEntries((['name', 'value', 'valid_from', 'valid_to'] as const).filter((k) => !d[k].trim()).map((k) => [k, need]));
        if (d.valid_from && d.valid_to && d.valid_to < d.valid_from) errs.valid_to = t('promotions.form.order');
        form.clearErrors();
        form.setError(errs);
        return Object.keys(errs).length === 0;
    };

    const steps = [
        {
            key: 'offer', title: t('promotions.form.step.offer'), validate: checkOffer,
            render: () => (
                <div className="grid gap-4 xl:grid-cols-2 xl:items-start [&>*]:min-w-0">
                <Card className="flex flex-col gap-4">
                    <Input label={t('promotions.form.name')} required data-autofocus value={d.name} error={err('name')} placeholder={t('promotions.form.namePh')} onChange={(e) => form.setData('name', e.target.value)} data-testid="offer-name" />
                    <div className="flex flex-col gap-1.5">
                        <span className="text-[13px] font-medium text-ink-2">{t('promotions.form.discount')}</span>
                        <div className="flex flex-wrap items-start gap-3">
                            <SegmentedControl label={t('promotions.form.discount')} value={d.type} onChange={(v) => form.setData('type', v)}
                                options={[{ value: 'percent', label: t('promotions.form.percent') }, { value: 'flat', label: t('promotions.form.flat') }]} />
                            <div className="w-40">
                                {d.type === 'percent'
                                    ? <PercentInput label={t('promotions.form.value')} hideLabel value={d.value} error={err('value')} onChange={(v) => form.setData('value', v)} data-testid="offer-value" />
                                    : <MoneyInput label={t('promotions.form.value')} hideLabel value={d.value} error={err('value')} onChange={(v) => form.setData('value', v)} />}
                            </div>
                        </div>
                        <p className="text-[12.5px] text-ink-3">{t('promotions.form.freeHint')}</p>
                    </div>
                </Card>
                <Card className="flex flex-col gap-4">
                    <fieldset>
                        <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('promotions.form.appliesTo')}</legend>
                        <div className="grid grid-cols-2 gap-x-3 sm:grid-cols-3">
                            {KINDS.map((k) => <Checkbox key={k} label={t(`catalog.feeKind.${k}` as MessageKey)} checked={d.fee_kinds.includes(k)} onChange={(e) => toggleKind(k, e.target.checked)} />)}
                        </div>
                        <p className="mt-1 text-[12.5px] text-ink-3">{d.fee_kinds.length === 0 ? t('promotions.form.allFees') : t('promotions.form.kindsHint')}</p>
                        {err('fee_kinds') ? <p className="text-[12px] text-danger" role="alert">{err('fee_kinds')}</p> : null}
                    </fieldset>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <DateInput label={t('promotions.form.from')} required value={d.valid_from} error={err('valid_from')} onChange={(v) => form.setData('valid_from', v)} />
                        <DateInput label={t('promotions.form.to')} required value={d.valid_to} error={err('valid_to')} onChange={(v) => form.setData('valid_to', v)} />
                    </div>
                </Card>
                </div>
            ),
        },
        {
            key: 'rules', title: t('promotions.form.step.rules'),
            render: () => (
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card className="flex flex-col gap-4">
                        <h3 className="text-[15px] font-semibold">{t('promotions.form.where')}</h3>
                        <MultiPick label={t('promotions.form.branches')} hint={t('promotions.form.everywhere')} value={d.branch_ids} onChange={(v: string[]) => form.setData('branch_ids', v)} options={branches} error={err('branch_ids')} />
                        <MultiPick label={t('promotions.form.programs')} hint={t('promotions.form.anyProgram')} value={d.program_ids} onChange={(v: string[]) => form.setData('program_ids', v)} options={programs} error={err('program_ids')} />
                        <MultiPick label={t('promotions.form.courses')} hint={t('promotions.form.anyCourse')} value={d.course_ids} onChange={(v: string[]) => form.setData('course_ids', v)} options={courses} error={err('course_ids')} />
                    </Card>
                    <Card className="flex h-fit flex-col gap-4">
                        <h3 className="text-[15px] font-semibold">{t('promotions.form.limits')}</h3>
                        <Input label={t('promotions.form.cap')} type="number" min={1} value={d.max_redemptions} error={err('max_redemptions')} hint={t('promotions.form.capHint')} onChange={(e) => form.setData('max_redemptions', e.target.value)} />
                        <Switch label={t('promotions.form.onePer')} description={t('promotions.form.onePerHint')} checked={d.one_per_student} onChange={(v) => form.setData('one_per_student', v)} />
                        <Switch label={t('promotions.form.stackable')} description={t('promotions.form.stackableHint')} checked={d.stackable} onChange={(v) => form.setData('stackable', v)} />
                        <Switch label={t('promotions.form.approval')} description={t('promotions.form.approvalHint')} checked={d.requires_approval} onChange={(v) => form.setData('requires_approval', v)} />
                    </Card>
                </div>
            ),
        },
        {
            key: 'look', title: t('promotions.form.step.look'),
            render: () => (
                <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
                    <Card className="flex flex-col gap-4">
                        <RadioGroup label={t('promotions.form.design')} variant="cards" columns={2} value={d.design} onChange={(v) => form.setData('design', v)}
                            options={designs.map((x) => ({ value: x, label: t(`promotions.design.${x}` as MessageKey), description: t(`promotions.design.${x}.hint` as MessageKey) }))} />
                        <label className="flex items-center gap-3 text-[13px] font-medium text-ink-2">
                            {t('promotions.form.accent')}
                            <input type="color" value={d.accent} onChange={(e) => form.setData('accent', e.target.value.toUpperCase())} className="h-9 w-14 cursor-pointer rounded-lg border border-line bg-surface" aria-label={t('promotions.form.accent')} />
                            <span className="ltr-iso font-mono text-[12px] text-ink-3">{d.accent}</span>
                        </label>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Input label={t('promotions.form.headlineEn')} labelAside={t('catalog.optional')} value={d.headline_en} maxLength={80} error={err('headline_en')} hint={t('promotions.form.headlineHint')} onChange={(e) => form.setData('headline_en', e.target.value)} />
                            <Input label={t('promotions.form.headlineUr')} labelAside={t('catalog.optional')} dir="rtl" value={d.headline_ur} maxLength={120} error={err('headline_ur')} onChange={(e) => form.setData('headline_ur', e.target.value)} />
                            <Textarea label={t('promotions.form.termsEn')} labelAside={t('catalog.optional')} rows={3} maxLength={600} value={d.terms_en} error={err('terms_en')} onChange={(e) => form.setData('terms_en', e.target.value)} />
                            <Textarea label={t('promotions.form.termsUr')} labelAside={t('catalog.optional')} rows={3} dir="rtl" maxLength={600} value={d.terms_ur} error={err('terms_ur')} onChange={(e) => form.setData('terms_ur', e.target.value)} />
                        </div>
                    </Card>
                    <div className="flex flex-col gap-2 lg:sticky lg:top-24 lg:h-fit">
                        <p className="text-[13px] font-medium text-ink-2">{t('promotions.form.preview')}</p>
                        <CardMock accent={d.accent} design={d.design} type={d.type} value={d.value} headline={d.headline_en} kinds={d.fee_kinds} to={d.valid_to} />
                        <p className="text-[12.5px] text-ink-3">{t('promotions.form.previewHint')}</p>
                    </div>
                </div>
            ),
        },
    ];

    return (
        <AppLayout title={editing ? t('promotions.form.editTitle') : t('promotions.form.newTitle')} backHref={editing ? `/promotions/offers/${offer.id}` : '/promotions'}>
            <Wizard steps={steps} step={step} onStepChange={setStep} onFinish={finish} busy={form.processing} finishLabel={t('common.save')} onCancel={() => router.visit(editing ? `/promotions/offers/${offer.id}` : '/promotions')} />
        </AppLayout>
    );
}

/** Light-weight stand-in for the printed card while the offer is being made (the real card is rendered by the server). */
function CardMock({ accent, design, type, value, headline, kinds, to }: { accent: string; design: string; type: string; value: string; headline: string; kinds: string[]; to: string }) {
    const { t } = useT();
    const n = Number(value) || 0;
    const big = type === 'percent' ? (n >= 100 ? 'FREE' : `${n}% OFF`) : `Rs ${n.toLocaleString('en-US')} OFF`;
    const what = kinds.length ? kinds.map((k) => t(`catalog.feeKind.${k}` as MessageKey)).join(' + ') : t('promotions.allFees');
    const solid = design === 'bold';
    return (
        <div className={cn('overflow-hidden rounded-2xl border bg-white shadow-[var(--shadow-sm)]', design === 'ticket' && 'border-double border-4')} style={{ borderColor: accent, aspectRatio: '90 / 54' }} aria-hidden>
            {design === 'classic' ? <div className="px-4 py-2 text-[12px] font-semibold text-white" style={{ background: accent }}>{t('promotions.mock.institute')} <span className="float-end tracking-widest opacity-80">COUPON</span></div> : null}
            <div className={cn('flex h-full gap-3 p-4', solid && 'p-0')}>
                {solid ? <div className="grid w-1/3 place-items-center text-center text-white" style={{ background: accent }}><span className="px-1 text-[22px] leading-none font-extrabold">{big}</span></div> : null}
                <div className={cn('min-w-0 flex-1', solid && 'p-4')}>
                    {!solid ? <p className="text-[26px] leading-tight font-extrabold" style={{ color: accent }}>{big}</p> : null}
                    <p className="truncate text-[13px] font-medium text-ink">{headline || what}</p>
                    <p className="mt-1 inline-block rounded border-2 border-dashed px-2 py-0.5 font-mono text-[14px] font-bold tracking-widest" style={{ borderColor: accent, color: accent }}>XXXX-XXXX</p>
                    <p className="mt-1 text-[11px] text-ink-3">{to ? t('promotions.coupon.until', { date: formatDate(to) }) : ''}</p>
                </div>
                <div className="grid size-16 shrink-0 place-items-center self-center rounded bg-ink/90 text-[9px] text-white">QR</div>
            </div>
        </div>
    );
}
