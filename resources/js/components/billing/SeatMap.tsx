import { CalendarClock, Check, Lock } from 'lucide-react';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

export interface SeatSlot { slot_id: string; label: string; starts_at: string; ends_at: string; taken: number; free: number; bookable: boolean }
export interface SeatRoom {
    room_id: string; room: string; capacity: number; slots: SeatSlot[]; kind: string | null;
    /** false = no course of the programme may be taught here (`reason`, `needs` = room kinds the courses ask for). */
    suitable: boolean; reason: string | null; needs: string[];
    /** Courses that do not suit this room: the planner places them in another room at the same hours. */
    elsewhere: string[];
}
export interface Seats { from: string; to: string | null; slot_count: number; rooms: SeatRoom[] }
/** Chosen hours of one room, in time order. */
export interface Seat { room_id: string; slot_ids: string[] }

/**
 * The hours ticked by one tap: `need` consecutive free hours that include the tapped one, starting there when possible, else shifted
 * back (the day ends early, or the next hour is full). When no such window exists only the tapped hour is ticked.
 */
export function hoursFrom(room: SeatRoom, slotId: string, need: number): string[] {
    const at = room.slots.findIndex((s) => s.slot_id === slotId);
    if (at < 0) return [];
    for (let start = at; start > at - need && start >= 0; start--) {
        const window = room.slots.slice(start, start + need);
        if (window.length === need && window.every((s) => s.free > 0)) return window.map((s) => s.slot_id);
    }
    return room.slots[at]!.free > 0 ? [slotId] : [];
}

/** One tap on an hour: untick it, add it to an unfinished choice of the same room, or start afresh. Never more than `need` hours. */
export function tapHour(seats: Seats, seat: Seat | null, roomId: string, slotId: string): Seat | null {
    const room = seats.rooms.find((r) => r.room_id === roomId);
    if (!room) return seat;
    const mine = seat?.room_id === roomId ? seat.slot_ids : [];
    let next: string[];
    if (mine.includes(slotId)) next = mine.filter((id) => id !== slotId);
    else if (mine.length > 0 && mine.length < seats.slot_count) next = [...mine, slotId];
    else next = hoursFrom(room, slotId, seats.slot_count);
    const sorted = room.slots.map((s) => s.slot_id).filter((id) => next.includes(id));
    return sorted.length ? { room_id: roomId, slot_ids: sorted } : null;
}

/** Keep only what is still possible after the map changed (other date, programme or pace). */
export function revalidate(seats: Seats, seat: Seat | null): Seat | null {
    const room = seat ? seats.rooms.find((r) => r.room_id === seat.room_id && r.suitable) : undefined;
    if (!seat || !room || seat.slot_ids.length > seats.slot_count) return null;
    const ids = room.slots.filter((s) => s.free > 0 && seat.slot_ids.includes(s.slot_id)).map((s) => s.slot_id);
    return ids.length ? { room_id: seat.room_id, slot_ids: ids } : null;
}

/** Rooms x hours. The number is the free seats of that single hour for the whole course period; tap to tick the daily hours. */
export function SeatMap({ seats, value, onTap }: { seats: Seats; value: Seat | null; onTap: (room: string, slot: string) => void }) {
    const { t } = useT();
    const slots = seats.rooms[0]?.slots ?? [];
    const kinds = (k: string[]) => k.map((x) => t(`catalog.roomKind.${x}` as MessageKey)).join(', ');
    const why = (r: SeatRoom) => (r.reason === 'room_kind_mismatch' && r.needs.length ? t('billing.seats.needsKind', { kinds: kinds(r.needs) }) : t('billing.seats.notAllowed'));
    const chosen = seats.rooms.find((r) => r.room_id === value?.room_id);
    return (
        <div className="flex flex-col gap-3">
            <div className="-mx-1 overflow-x-auto px-1">
                <table className="w-full border-separate border-spacing-1 text-[12.5px]">
                    <thead>
                        <tr>
                            <th className="sticky start-0 z-10 bg-surface px-1 text-start align-bottom font-medium text-ink-3"><CalendarClock className="size-4" aria-label={t('billing.col.time')} /></th>
                            {seats.rooms.map((r) => (
                                <th key={r.room_id} className={cn('min-w-24 px-1 text-start align-bottom font-medium', !r.suitable && 'text-ink-3')}>
                                    <span className="flex items-center gap-1">{r.suitable ? null : <Lock className="size-3 shrink-0" aria-hidden />}{r.room}</span>
                                    <span className="block text-[11px] font-normal text-ink-3">{r.suitable ? t('billing.seats.cap', { n: r.capacity }) : why(r)}</span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {slots.map((s, si) => (
                            <tr key={s.slot_id}>
                                <th className="ltr-iso sticky start-0 z-10 bg-surface px-1 text-start font-medium whitespace-nowrap tabular-nums">{s.starts_at.slice(0, 5)}</th>
                                {seats.rooms.map((r) => {
                                    const c = r.slots[si];
                                    if (!c) return <td key={r.room_id} />;
                                    const on = value?.room_id === r.room_id && value.slot_ids.includes(c.slot_id);
                                    const open = r.suitable && c.free > 0;
                                    return (
                                        <td key={r.room_id}>
                                            <button type="button" disabled={!open && !on} onClick={() => onTap(r.room_id, c.slot_id)} aria-pressed={on} title={r.suitable ? undefined : why(r)}
                                                aria-label={`${r.room} ${c.starts_at.slice(0, 5)}: ${r.suitable ? t('billing.seats.free', { n: c.free }) : why(r)}`}
                                                className={cn('flex h-11 w-full items-center justify-center gap-1.5 rounded-[10px] px-2 text-[12.5px] font-semibold tabular-nums transition md:h-10',
                                                    on ? 'bg-accent-solid text-white shadow-[var(--shadow-sm)]'
                                                        : open ? (c.free <= 2 ? 'bg-warning-soft text-warning hover:brightness-95' : 'bg-success-soft text-success hover:brightness-95')
                                                            : cn('cursor-not-allowed bg-active text-ink-3', r.suitable && 'line-through'))}>
                                                {on ? <Check className="size-4" strokeWidth={3} aria-hidden /> : null}
                                                {r.suitable ? c.free : '—'}
                                            </button>
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {chosen && chosen.elsewhere.length > 0 ? (
                <p className="rounded-[12px] bg-surface-2 px-3 py-2 text-[13px] text-ink-2">{t('billing.seats.elsewhere', { room: chosen.room, courses: chosen.elsewhere.join(', ') })}</p>
            ) : null}
        </div>
    );
}
