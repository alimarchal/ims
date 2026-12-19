import { useEffect, useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { CalendarCheck } from 'lucide-react';
import { Button, Checkbox, Input } from '@/components/ui';
import { PhoneInput } from '@/components/form';
import { BranchPicker, ChoiceTile, Group, PublicLayout, type Institute, type PublicBranch } from '@/components/online/PublicLayout';
import { DayPicker, SlotPicker, type DayOption, type SlotOption } from '@/components/online/SlotPickers';
import { http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    code: string;
    institute: Institute;
    branches: PublicBranch[];
    pages: string[];
    lang: 'en' | 'ur' | null;
    purposes: string[];
    form_token: string;
    question: string | null;
    utm: Record<string, string>;
}

export default function Book({ code, institute, branches, pages, lang, purposes, form_token, question, utm }: Props) {
    const { t, locale } = useT();
    const form = useForm({
        branch_id: branches.length === 1 ? (branches[0]?.id ?? '') : '', purpose: purposes.length === 1 ? purposes[0] : '', date: '', time: '',
        name: '', mobile: '', whatsapp_opt_in: false as boolean, answer: '', website: '', form_token, locale: locale as string, utm,
    });
    // every page load (also the reload after a validation error) brings a fresh token, and with it a fresh sum: keep the form in step
    useEffect(() => { form.setData('form_token', form_token); }, [form_token]); // eslint-disable-line react-hooks/exhaustive-deps
    const [days, setDays] = useState<DayOption[] | null>(null);
    const [slots, setSlots] = useState<SlotOption[] | null>(null);
    const e = form.errors as Record<string, string | undefined>;
    const branch = branches.find((b) => b.id === form.data.branch_id);

    useEffect(() => {
        if (!form.data.branch_id) return;
        setDays(null);
        let live = true;
        void http<{ dates: DayOption[] }>('GET', `/j/${code}/slots`, { query: { branch: form.data.branch_id } }).then((r) => {
            if (!live) return;
            setDays(r.dates);
            const first = r.dates.find((d) => d.free > 0);
            form.setData((d) => ({ ...d, date: first?.date ?? '', time: '' }));
        }).catch(() => live && setDays([]));
        return () => { live = false; };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data.branch_id, code]);

    useEffect(() => {
        if (!form.data.branch_id || !form.data.date) { setSlots(null); return; }
        setSlots(null);
        let live = true;
        void http<{ slots: SlotOption[] }>('GET', `/j/${code}/slots`, { query: { branch: form.data.branch_id, date: form.data.date } })
            .then((r) => live && setSlots(r.slots)).catch(() => live && setSlots([]));
        return () => { live = false; };
    }, [form.data.branch_id, form.data.date, code]);

    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        form.transform((d) => ({ ...d, locale }));
        form.post(`/j/${code}/book`, { preserveScroll: true });
    };

    return (
        <PublicLayout institute={institute} title={t('online.pub.bookTitle')} lead={t('online.pub.bookLead')} code={code} pages={pages} current="book" lang={lang} phone={branch?.phone}>
            <form onSubmit={submit} noValidate className="space-y-6" data-testid="public-book">
                {e.form ? <p role="alert" className="rounded-[14px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{e.form}</p> : null}

                {purposes.length > 1 ? (
                    <Group title={t('online.pub.purpose')}>
                        <div role="radiogroup" aria-label={t('online.pub.purpose')} className="grid grid-cols-2 gap-2">
                            {purposes.map((p) => (
                                <ChoiceTile key={p} selected={form.data.purpose === p} onClick={() => form.setData('purpose', p)}
                                    title={t(`online.purpose.${p}` as MessageKey)} subtitle={t(`online.purpose.${p}Hint` as MessageKey)} />
                            ))}
                        </div>
                        {e.purpose ? <p role="alert" className="text-[12px] text-danger">{e.purpose}</p> : null}
                    </Group>
                ) : null}

                <BranchPicker branches={branches} value={form.data.branch_id} onChange={(id) => form.setData((d) => ({ ...d, branch_id: id, date: '', time: '' }))} error={e.branch_id} />

                {form.data.branch_id ? (
                    <Group title={t('online.pub.day')}>
                        <DayPicker days={days} value={form.data.date} onChange={(date) => form.setData((d) => ({ ...d, date, time: '' }))} />
                        {form.data.date ? <SlotPicker slots={slots} value={form.data.time} onChange={(time) => form.setData('time', time)} /> : null}
                        {e.date || e.time ? <p role="alert" className="text-[12px] text-danger">{e.date ?? e.time}</p> : null}
                    </Group>
                ) : null}

                <Group title={t('online.pub.yourDetails')}>
                    <Input label={t('online.pub.name')} required autoComplete="name" maxLength={120} placeholder={t('online.pub.namePh')} value={form.data.name}
                        onChange={(ev) => form.setData('name', ev.target.value)} error={e.name} />
                    <PhoneInput kind="mobile" label={t('online.pub.mobile')} required value={form.data.mobile} onChange={(v) => form.setData('mobile', v)} error={e.mobile} />
                    <Checkbox label={t('online.pub.whatsapp')} hint={t('online.pub.whatsappHint')} checked={form.data.whatsapp_opt_in} onChange={(ev) => form.setData('whatsapp_opt_in', ev.target.checked)} />
                    {question ? (
                        <Input label={t('online.pub.sum', { sum: question })} required inputMode="numeric" maxLength={3} dir="ltr" className="max-w-32" value={form.data.answer}
                            onChange={(ev) => form.setData('answer', ev.target.value.replace(/\D/g, ''))} error={e.answer} />
                    ) : null}
                    <div aria-hidden className="absolute -start-[9999px] h-px w-px overflow-hidden">
                        <label>Website<input type="text" name="website" tabIndex={-1} autoComplete="off" value={form.data.website} onChange={(ev) => form.setData('website', ev.target.value)} /></label>
                    </div>
                </Group>

                <div className="px-1">
                    <Button type="submit" variant="primary" size="lg" className="w-full" loading={form.processing} disabled={!form.data.time || !form.data.purpose} icon={<CalendarCheck className="size-5" />}>
                        {form.data.time ? t('online.pub.book') : t('online.pub.pickTime')}
                    </Button>
                </div>
            </form>
        </PublicLayout>
    );
}
