import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { BadgeCheck, Camera, Lock, TicketPercent, X } from 'lucide-react';
import { Button, Checkbox, Field, Input, SegmentedControl, Select } from '@/components/ui';
import { CnicInput, PhoneInput } from '@/components/form';
import { BranchPicker, ChoiceTile, Group, PublicLayout, type Institute, type PublicBranch } from '@/components/online/PublicLayout';
import { http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

type Label = { en: string; ur: string };
interface Props {
    code: string;
    institute: Institute;
    branches: PublicBranch[];
    pages: string[];
    lang: 'en' | 'ur' | null;
    fields: Record<'father_name' | 'cnic' | 'email' | 'city' | 'program' | 'slot' | 'coupon' | 'photo', boolean>;
    programs: { id: string; name: Label }[];
    slots: { id: string; branch_id: string; label: string; from: string; to: string }[];
    coupon: string | null;
    form_token: string;
    question: string | null;
    utm: Record<string, string>;
}

interface CouponState { status: 'idle' | 'checking' | 'valid' | 'expired' | 'upcoming' | 'inactive' | 'invalid' | 'busy'; text?: string }

export default function Register({ code, institute, branches, pages, lang, fields, programs, slots, coupon, form_token, question, utm }: Props) {
    const { t, pick, locale } = useT();
    const form = useForm({
        branch_id: branches.length === 1 ? (branches[0]?.id ?? '') : '',
        name: '', father_name: '', gender: '' as '' | 'male' | 'female', mobile: '', whatsapp_opt_in: false as boolean,
        cnic: '', email: '', city: '', program_id: '', slot_id: '', coupon_code: coupon ?? '',
        photo: null as File | null, answer: '', consent: false as boolean, website: '', form_token, locale: locale as string, utm,
    });
    // every page load (also the reload after a validation error) brings a fresh token, and with it a fresh sum: keep the form in step
    useEffect(() => { form.setData('form_token', form_token); }, [form_token]); // eslint-disable-line react-hooks/exhaustive-deps
    const [couponState, setCouponState] = useState<CouponState>({ status: 'idle' });
    const [preview, setPreview] = useState<string | null>(null);
    const fileRef = useRef<HTMLInputElement>(null);
    const branch = branches.find((b) => b.id === form.data.branch_id) ?? (branches.length === 1 ? branches[0] : undefined);
    const branchSlots = useMemo(() => slots.filter((s) => s.branch_id === form.data.branch_id), [slots, form.data.branch_id]);
    const e = form.errors as Record<string, string | undefined>;
    const opt = <span className="text-ink-3">({t('online.pub.optional')})</span>;

    const checkCoupon = async () => {
        const value = form.data.coupon_code.trim();
        if (!value) return;
        setCouponState({ status: 'checking' });
        try {
            const r = await http<{ status: CouponState['status']; headline?: string; headline_ur?: string }>('POST', `/j/${code}/coupon`, { body: { coupon: value } });
            setCouponState({ status: r.status, text: locale === 'ur' ? r.headline_ur || r.headline : r.headline });
        } catch {
            setCouponState({ status: 'busy' });
        }
    };

    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        form.transform((d) => ({ ...d, locale }));
        form.post(`/j/${code}/register`, { preserveScroll: true, forceFormData: !!form.data.photo });
    };

    const pickPhoto = (file: File | undefined) => {
        form.setData('photo', file ?? null);
        setPreview(file ? URL.createObjectURL(file) : null);
    };

    return (
        <PublicLayout institute={institute} title={t('online.pub.registerTitle')} lead={t('online.pub.registerLead')} code={code} pages={pages} current="register" lang={lang} phone={branch?.phone}>
            <form onSubmit={submit} noValidate className="space-y-6" data-testid="public-register">
                {e.form ? <p role="alert" className="rounded-[14px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{e.form}</p> : null}

                <BranchPicker branches={branches} value={form.data.branch_id} onChange={(id) => form.setData((d) => ({ ...d, branch_id: id, slot_id: '' }))} error={e.branch_id} />

                <Group title={t('online.pub.you')}>
                    <Input label={t('online.pub.name')} required autoComplete="name" maxLength={120} placeholder={t('online.pub.namePh')} value={form.data.name}
                        onChange={(ev) => form.setData('name', ev.target.value)} error={e.name} />
                    {fields.father_name ? (
                        <Input label={t('online.pub.father')} labelAside={opt} autoComplete="off" maxLength={120} value={form.data.father_name}
                            onChange={(ev) => form.setData('father_name', ev.target.value)} error={e.father_name} />
                    ) : null}
                    <Field id="reg-gender" label={t('online.pub.gender')} required error={e.gender}>
                        <SegmentedControl label={t('online.pub.gender')} className="w-full" value={form.data.gender || ('' as never)} onChange={(v) => form.setData('gender', v)}
                            options={[{ value: 'male', label: t('online.pub.male') }, { value: 'female', label: t('online.pub.female') }]} />
                    </Field>
                </Group>

                <Group title={t('online.pub.contact')}>
                    <PhoneInput kind="mobile" label={t('online.pub.mobile')} required value={form.data.mobile} onChange={(v) => form.setData('mobile', v)} error={e.mobile} />
                    <Checkbox label={t('online.pub.whatsapp')} hint={t('online.pub.whatsappHint')} checked={form.data.whatsapp_opt_in} onChange={(ev) => form.setData('whatsapp_opt_in', ev.target.checked)} />
                    {fields.email ? (
                        <Input label={t('online.pub.email')} labelAside={opt} type="email" inputMode="email" autoComplete="email" maxLength={190} dir="ltr" value={form.data.email}
                            onChange={(ev) => form.setData('email', ev.target.value)} error={e.email} />
                    ) : null}
                    {fields.city ? (
                        <Input label={t('online.pub.city')} labelAside={opt} autoComplete="address-level2" maxLength={80} value={form.data.city} onChange={(ev) => form.setData('city', ev.target.value)} error={e.city} />
                    ) : null}
                    {fields.cnic ? (
                        <CnicInput label={t('online.pub.cnic')} labelAside={opt} bForm value={form.data.cnic} onChange={(v) => form.setData('cnic', v)} error={e.cnic} />
                    ) : null}
                </Group>

                {fields.program || (fields.slot && branchSlots.length > 0) || fields.coupon ? (
                    <Group title={t('online.pub.interest')}>
                        {fields.program && programs.length > 0 ? (
                            <Select label={t('online.pub.program')} labelAside={opt} value={form.data.program_id} onChange={(ev) => form.setData('program_id', ev.target.value)} error={e.program_id}
                                options={[{ value: '', label: t('online.pub.programAny') }, ...programs.map((p) => ({ value: p.id, label: pick(p.name) }))]} />
                        ) : null}
                        {fields.slot && branchSlots.length > 0 ? (
                            <Field id="reg-slot" label={t('online.pub.slot')} labelAside={opt} error={e.slot_id}>
                                <div role="radiogroup" aria-label={t('online.pub.slot')} className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                    <ChoiceTile selected={form.data.slot_id === ''} onClick={() => form.setData('slot_id', '')} title={t('online.pub.slotAny')} />
                                    {branchSlots.map((s) => (
                                        <ChoiceTile key={s.id} selected={form.data.slot_id === s.id} onClick={() => form.setData('slot_id', s.id)} title={<span className="ltr-iso">{s.from}–{s.to}</span>} subtitle={sameAsTime(s) ? undefined : <span dir="auto">{s.label}</span>} />
                                    ))}
                                </div>
                            </Field>
                        ) : null}
                        {fields.coupon ? (
                            <div className="space-y-1.5">
                                <div className="flex items-end gap-2">
                                    <Input label={t('online.pub.coupon')} labelAside={opt} className="uppercase" dir="ltr" maxLength={40} autoComplete="off" fieldClassName="flex-1"
                                        leading={<TicketPercent className="size-4" aria-hidden />} value={form.data.coupon_code}
                                        onChange={(ev) => { form.setData('coupon_code', ev.target.value.toUpperCase().replace(/[^A-Z0-9-]/g, '')); setCouponState({ status: 'idle' }); }}
                                        onBlur={() => void checkCoupon()} error={e.coupon_code} />
                                    <Button type="button" variant="secondary" loading={couponState.status === 'checking'} disabled={!form.data.coupon_code} onClick={() => void checkCoupon()}>{t('online.pub.couponCheck')}</Button>
                                </div>
                                <CouponNote state={couponState} />
                            </div>
                        ) : null}
                    </Group>
                ) : null}

                {fields.photo ? (
                    <Group title={t('online.pub.extras')}>
                        <Field id="reg-photo" label={t('online.pub.photo')} labelAside={opt} hint={t('online.pub.photoHint')} error={e.photo}>
                            <div className="flex items-center gap-3">
                                {preview ? <img src={preview} alt="" className="size-16 rounded-[12px] object-cover" /> : <span className="grid size-16 place-items-center rounded-[12px] bg-surface-2 text-ink-3"><Camera className="size-6" aria-hidden /></span>}
                                <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" aria-hidden tabIndex={-1} onChange={(ev) => pickPhoto(ev.target.files?.[0])} />
                                <Button type="button" variant="secondary" onClick={() => fileRef.current?.click()}>{t('online.pub.photoPick')}</Button>
                                {preview ? <Button type="button" variant="ghost" icon={<X className="size-4" />} onClick={() => { pickPhoto(undefined); if (fileRef.current) fileRef.current.value = ''; }}>{t('online.pub.photoRemove')}</Button> : null}
                            </div>
                        </Field>
                    </Group>
                ) : null}

                <div className="space-y-4 px-1">
                    {question ? (
                        <Input label={t('online.pub.sum', { sum: question })} required inputMode="numeric" maxLength={3} dir="ltr" className="max-w-32" value={form.data.answer}
                            onChange={(ev) => form.setData('answer', ev.target.value.replace(/\D/g, ''))} error={e.answer} />
                    ) : null}
                    {/* honeypot: hidden from people and screen readers, bots fill it */}
                    <div aria-hidden className="absolute -start-[9999px] h-px w-px overflow-hidden">
                        <label>Website<input type="text" name="website" tabIndex={-1} autoComplete="off" value={form.data.website} onChange={(ev) => form.setData('website', ev.target.value)} /></label>
                    </div>
                    <Checkbox label={t('online.pub.consent')} checked={form.data.consent} onChange={(ev) => form.setData('consent', ev.target.checked)} error={e.consent} />
                    <Button type="submit" variant="primary" size="lg" className="w-full" loading={form.processing} icon={<BadgeCheck className="size-5" />}>
                        {form.processing ? t('online.pub.sending') : t('online.pub.submit')}
                    </Button>
                    <p className="flex items-center justify-center gap-1.5 text-[12px] text-ink-3"><Lock className="size-3.5" aria-hidden />{t('online.pub.private')}</p>
                </div>
            </form>
        </PublicLayout>
    );
}

function CouponNote({ state }: { state: CouponState }) {
    const { t } = useT();
    if (state.status === 'idle' || state.status === 'checking') return null;
    const ok = state.status === 'valid';
    const text = ok ? t('online.pub.coupon.valid', { offer: state.text ?? '' }) : t(`online.pub.coupon.${state.status}` as MessageKey);
    return <p role="status" className={ok ? 'px-1 text-[13px] font-medium text-success' : 'px-1 text-[13px] text-warning'}>{text}</p>;
}

/** A slot whose name is just its time ("09:00 - 10:00") needs no second line. */
function sameAsTime(s: { from: string; to: string; label: string }): boolean {
    const norm = (v: string) => v.replace(/[\s\u2013\u2014-]/g, '');
    return norm(s.label) === norm(`${s.from}${s.to}`);
}
