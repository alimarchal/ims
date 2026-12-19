import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarClock, CalendarX2, MapPin, Phone } from 'lucide-react';
import { Button, useDialog } from '@/components/ui';
import { Group, PublicLayout, type Institute } from '@/components/online/PublicLayout';
import { DayPicker, SlotPicker, type DayOption, type SlotOption } from '@/components/online/SlotPickers';
import { cn } from '@/lib/cn';
import { http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    institute: Institute;
    token: string;
    booking: {
        reference: string; purpose: string; first_name: string; date: string; time: string; status: string; can_change: boolean;
        branch: { name: string; phone: string | null; address: string | null };
    };
    dates: DayOption[];
}

/** Manage a booked visit (`/a/{token}`): details, change time, cancel. */
export default function Booking({ institute, token, booking: b, dates }: Props) {
    const { t, locale } = useT();
    const dialog = useDialog();
    const [moving, setMoving] = useState(false);
    const [date, setDate] = useState('');
    const [time, setTime] = useState('');
    const [slots, setSlots] = useState<SlotOption[] | null>(null);
    const [busy, setBusy] = useState(false);
    const when = new Date(`${b.date}T${b.time}:00`);

    useEffect(() => {
        if (!moving || !date) return;
        setSlots(null);
        let live = true;
        void http<{ slots: SlotOption[] }>('GET', `/a/${token}/slots`, { query: { date } }).then((r) => live && setSlots(r.slots)).catch(() => live && setSlots([]));
        return () => { live = false; };
    }, [moving, date, token]);

    const cancel = async () => {
        const r = await dialog.confirm({ title: t('online.visit.cancelConfirm'), description: t('online.visit.cancelBody'), confirmLabel: t('online.visit.cancel'), cancelLabel: t('online.visit.keep'), danger: true });
        if (r.confirmed) router.post(`/a/${token}/cancel`, {}, { preserveScroll: true });
    };

    const save = () => {
        setBusy(true);
        router.post(`/a/${token}/reschedule`, { date, time }, { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => { setMoving(false); setTime(''); } });
    };

    const tone = b.status === 'scheduled' ? 'bg-success-soft text-success' : b.status === 'cancelled' ? 'bg-danger-soft text-danger' : 'bg-surface-2 text-ink-2';

    return (
        <PublicLayout institute={institute} title={t('online.visit.title')} lead={t('online.visit.hello', { name: b.first_name })} phone={b.branch.phone}>
            <div className="space-y-5" data-testid="public-booking">
                <section className="overflow-hidden rounded-[20px] border border-line bg-surface shadow-[var(--shadow-sm)]">
                    <div className="flex items-center gap-4 p-5">
                        <div className="grid w-16 shrink-0 place-items-center rounded-[14px] bg-accent-soft py-2 text-accent">
                            <span className="text-[11px] font-semibold uppercase">{when.toLocaleDateString(locale === 'ur' ? 'ur-PK' : 'en-GB', { month: 'short' })}</span>
                            <span className="text-[26px] leading-none font-bold tabular-nums">{when.getDate()}</span>
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="text-[18px] font-bold text-ink">{when.toLocaleDateString(locale === 'ur' ? 'ur-PK' : 'en-GB', { weekday: 'long', day: 'numeric', month: 'long' })}</p>
                            <p className="text-[15px] text-ink-2"><span dir="ltr" className="tabular-nums">{when.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}</span> · {t(`online.purpose.${b.purpose}` as MessageKey)}</p>
                        </div>
                        <span className={cn('rounded-full px-2.5 py-1 text-[12px] font-semibold', tone)}>{t(`online.visit.${b.status}` as MessageKey)}</span>
                    </div>
                    <div className="divide-y divide-line border-t border-line text-[14px]">
                        <div className="flex justify-between px-5 py-3"><span className="text-ink-3">{t('online.status.reference')}</span><span className="ltr-iso font-mono font-semibold tracking-wider text-ink">{b.reference}</span></div>
                        <div className="flex items-start gap-3 px-5 py-3"><MapPin className="mt-0.5 size-4 shrink-0 text-ink-3" aria-hidden /><span dir="auto">{b.branch.name}{b.branch.address ? <span className="block text-[13px] text-ink-3">{b.branch.address}</span> : null}</span></div>
                        {b.branch.phone ? <a href={`tel:${b.branch.phone.replace(/[^\d+]/g, '')}`} className="flex items-center gap-3 px-5 py-3 text-accent"><Phone className="size-4" aria-hidden /><span className="ltr-iso">{b.branch.phone}</span></a> : null}
                    </div>
                </section>

                {b.status === 'scheduled' && !b.can_change ? <p className="px-1 text-[13px] text-ink-3">{t('online.visit.locked')}</p> : null}

                {b.can_change && !moving ? (
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Button variant="secondary" size="lg" icon={<CalendarClock className="size-5" />} onClick={() => { setMoving(true); setDate(dates.find((d) => d.free > 0)?.date ?? ''); }}>{t('online.visit.reschedule')}</Button>
                        <Button variant="danger-ghost" size="lg" icon={<CalendarX2 className="size-5" />} onClick={() => void cancel()}>{t('online.visit.cancel')}</Button>
                    </div>
                ) : null}

                {moving ? (
                    <Group title={t('online.visit.reschedule')}>
                        <DayPicker days={dates} value={date} onChange={(d) => { setDate(d); setTime(''); }} />
                        {date ? <SlotPicker slots={slots} value={time} onChange={setTime} /> : null}
                        <div className="flex gap-2">
                            <Button variant="ghost" className="flex-1" onClick={() => setMoving(false)}>{t('online.visit.keep')}</Button>
                            <Button variant="primary" className="flex-1" disabled={!time} loading={busy} onClick={save}>{t('online.visit.save')}</Button>
                        </div>
                    </Group>
                ) : null}
            </div>
        </PublicLayout>
    );
}
