import { useEffect, useRef, useState } from 'react';
import { Armchair, Undo2 } from 'lucide-react';
import { hoursFrom, revalidate, SeatMap, tapHour, type Seat, type Seats } from '@/components/billing/SeatMap';
import { Button } from '@/components/ui';
import { useT } from '@/lib/i18n';

/** Seat map of a re-join; `current` is the seat the student had before the break. */
export interface RejoinSeats extends Seats { current: Seat | null }
export interface Blocked { reason: string; message: string }

/** Refusals that another room or hour can solve. */
const SOLVABLE = ['seat_unavailable', 'student_time_clash', 'teacher_time_clash', 'slot_invalid', 'slot_range_invalid', 'room_invalid', 'room_kind_mismatch', 'room_kind_not_allowed'];

/** Best other seat: the free hours nearest to the old ones, in the old room first, then in any suitable room. All needed hours or nothing. */
export function proposeSeat(seats: RejoinSeats): Seat | null {
    const rooms = seats.rooms.filter((r) => r.suitable).sort((a, b) => Number(b.room_id === seats.current?.room_id) - Number(a.room_id === seats.current?.room_id));
    for (const room of rooms) {
        const at = Math.max(0, room.slots.findIndex((s) => s.slot_id === seats.current?.slot_ids[0]));
        const near = room.slots.map((s, i) => ({ s, i, d: Math.abs(i - at) })).sort((a, b) => a.d - b.d || b.i - a.i);
        for (const { s } of near) {
            const ids = hoursFrom(room, s.slot_id, seats.slot_count);
            if (ids.length === seats.slot_count) return { room_id: room.room_id, slot_ids: ids };
        }
    }
    return null;
}

/** The chosen seat of a re-join. `sent` goes to the server: undefined while the old seat is kept or the choice is not complete. */
export function useRejoinSeat(key: string, seats: RejoinSeats | null, blocked: Blocked | null) {
    const [seat, setSeat] = useState<Seat | null>(null);
    const [open, setOpen] = useState(false);
    const [why, setWhy] = useState<string | null>(null);
    const proposed = useRef(false);

    useEffect(() => { setSeat(null); setOpen(false); setWhy(null); proposed.current = false; }, [key]);

    useEffect(() => {
        if (!seats) return;
        if (open) { setSeat((s) => revalidate(seats, s)); return; }
        if (blocked && SOLVABLE.includes(blocked.reason) && !proposed.current) {
            proposed.current = true;
            setWhy(blocked.message);
            setOpen(true);
            setSeat(proposeSeat(seats));
        }
        // a new answer of the server; opening the picker by hand must not run it again
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [seats, blocked]);

    const complete = seat !== null && seats !== null && seat.slot_ids.length === seats.slot_count;
    return {
        seat, open, why, seats,
        /** The old seat is kept, or every hour of the new one is chosen. */
        ready: !open || complete,
        sent: open && complete ? seat : undefined,
        tap: (room: string, slot: string) => { if (seats) setSeat((s) => tapHour(seats, s, room, slot)); },
        start: () => { if (seats) { setOpen(true); setSeat(proposeSeat(seats)); } },
        back: () => { setOpen(false); setSeat(null); setWhy(null); },
    };
}

/** "Choose another room or hour" of the re-join dialogs, with the same seat map as an enrolment. */
export function RejoinSeatPicker({ choice }: { choice: ReturnType<typeof useRejoinSeat> }) {
    const { t } = useT();
    const { seats, seat, open, why } = choice;
    const box = useRef<HTMLElement>(null);
    // the proposed hours can lie outside the visible part of the grid
    useEffect(() => {
        if (open) box.current?.querySelector('[aria-pressed=true]')?.scrollIntoView({ block: 'nearest', inline: 'center' });
    }, [open]);
    if (!seats || seats.rooms.length === 0) return null;
    if (!open) {
        return <Button size="sm" variant="ghost" className="self-start" icon={<Armchair className="size-4" aria-hidden />} onClick={choice.start} data-testid="rejoin-seat-open">{t('life.seat.change')}</Button>;
    }
    const got = seat?.slot_ids.length ?? 0;
    return (
        <section ref={box} className="flex flex-col gap-2.5 rounded-[12px] border border-line p-3" aria-label={t('life.seat.title')} data-testid="rejoin-seat">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-[14px] font-semibold text-ink">{t('life.seat.title')}</h3>
                <span className={got === seats.slot_count ? 'text-[13px] font-medium text-success' : 'text-[13px] font-medium text-warning'} aria-live="polite">{t('billing.seats.counter', { got, n: seats.slot_count })}</span>
            </div>
            {why ? <p className="text-[13px] text-ink-2">{why}</p> : null}
            <p className="text-[12.5px] text-ink-3">{t('life.seat.hint')}</p>
            <SeatMap seats={seats} value={seat} onTap={choice.tap} />
            <Button size="sm" variant="ghost" className="self-start" icon={<Undo2 className="size-4 rtl:-scale-x-100" aria-hidden />} onClick={choice.back}>{t('life.seat.keep')}</Button>
        </section>
    );
}
