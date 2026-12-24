import { useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Bell, CalendarClock, Check, MessageCircle, Phone, Printer, Wallet, X } from 'lucide-react';
import { PdfPreview } from '@/components/print';
import { Badge, Button, Modal, Popover, Switch, Textarea, buttonClass, useToast, type Tone } from '@/components/ui';
import { Money } from '@/components/billing/parts';
import { cn } from '@/lib/cn';
import { formatDate, formatNumber, isoDate, relativeTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Channel, DayCell, DeskCan, DeskRow, GroupKind } from '@/components/collections/types';

/** Progress ring: share of today's expected money that is already collected. */
export function Ring({ pct, size = 96 }: { pct: number; size?: number }) {
    const stroke = 10;
    const r = (size - stroke) / 2;
    const c = 2 * Math.PI * r;
    const clamped = Math.max(0, Math.min(100, pct));
    return (
        <div className="relative shrink-0" style={{ width: size, height: size }} role="img" aria-label={`${Math.round(clamped)}%`}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} className="-rotate-90">
                <circle cx={size / 2} cy={size / 2} r={r} fill="none" strokeWidth={stroke} className="stroke-active" />
                <circle cx={size / 2} cy={size / 2} r={r} fill="none" strokeWidth={stroke} strokeLinecap="round" className="stroke-success transition-[stroke-dashoffset] duration-700"
                    strokeDasharray={c} strokeDashoffset={c * (1 - clamped / 100)} />
            </svg>
            <span className="ltr-iso absolute inset-0 grid place-items-center text-[20px] font-semibold tabular-nums text-ink">{Math.round(clamped)}%</span>
        </div>
    );
}

/** Compact calendar heat strip: one cell per day, darker = more money falling due. Tap a day to open it. */
export function HeatStrip({ days, selected, onPick, compact }: { days: DayCell[]; selected?: string; onPick?: (date: string) => void; compact?: boolean }) {
    const { t } = useT();
    const max = useMemo(() => Math.max(1, ...days.map((d) => Number(d.amount))), [days]);
    const level = (v: number) => (v <= 0 ? 0 : Math.min(4, Math.ceil((v / max) * 4)));
    const tone = ['bg-active text-ink-3', 'bg-accent/15 text-ink', 'bg-accent/30 text-ink', 'bg-accent/55 text-white', 'bg-accent text-white'];
    return (
        <div role="list" aria-label={t('collections.up.heat')} className={cn('grid grid-cols-7 gap-1', !compact && (days.length <= 7 ? '' : days.length <= 14 ? 'sm:grid-cols-14' : 'sm:grid-cols-10'))}>
            {days.map((d) => {
                const dt = new Date(`${d.date}T00:00:00`);
                const lv = level(Number(d.amount));
                const Cell = onPick ? 'button' : 'div';
                return (
                    <Cell key={d.date} role="listitem" type={onPick ? 'button' : undefined} onClick={onPick ? () => onPick(d.date) : undefined}
                        title={`${formatDate(d.date)}: ${formatNumber(Number(d.amount))} (${d.invoices})`}
                        className={cn('flex min-h-11 flex-col items-center justify-center rounded-[9px] px-1 py-1 text-[11px] leading-tight transition', tone[lv],
                            selected === d.date && 'ring-2 ring-ink', onPick && 'hover:brightness-95 active:scale-95')}>
                        <span className="opacity-80">{dt.toLocaleDateString(undefined, { weekday: 'narrow' })}</span>
                        <span className="text-[13px] font-semibold tabular-nums">{dt.getDate()}</span>
                    </Cell>
                );
            })}
        </div>
    );
}

const CHANNEL_ICON: Record<Channel, string> = { whatsapp: 'collections.channel.whatsapp', sms: 'collections.channel.sms', email: 'collections.channel.email' };

/** Send reminders (one or many) through one channel; shows how many of them agreed to receive it. */
export function RemindModal({ rows, open, onClose, onDone }: { rows: DeskRow[]; open: boolean; onClose: () => void; onDone?: () => void }) {
    const { t } = useT();
    const [channel, setChannel] = useState<Channel>('whatsapp');
    const [busy, setBusy] = useState(false);
    const ok = rows.filter((r) => r.consent[channel]).length;
    const send = () => {
        setBusy(true);
        router.post('/collections/remind', { student_ids: rows.map((r) => r.student_id), channel }, {
            preserveScroll: true, preserveState: true, only: ['rows', 'flash', 'groups', 'totals'],
            onFinish: () => setBusy(false), onSuccess: () => { onDone?.(); onClose(); },
        });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('collections.remind.title')} description={t('collections.remind.hint')} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={send} icon={<Bell className="size-4" aria-hidden />}>{t('collections.remind.send', { n: rows.length })}</Button></>}>
            <div role="radiogroup" className="grid gap-2">
                {(['whatsapp', 'sms', 'email'] as Channel[]).map((c) => {
                    const n = rows.filter((r) => r.consent[c]).length;
                    return (
                        <button key={c} type="button" role="radio" aria-checked={channel === c} onClick={() => setChannel(c)}
                            className={cn('flex min-h-14 items-center justify-between gap-3 rounded-[14px] px-4 text-start transition', channel === c ? 'bg-accent-soft ring-2 ring-accent' : 'bg-surface-2 hover:bg-hover')}>
                            <span className="text-[15px] font-medium text-ink">{t(CHANNEL_ICON[c] as 'collections.channel.sms')}</span>
                            <Badge tone={n === rows.length ? 'success' : n === 0 ? 'danger' : 'warning'}>{rows.length === 1 ? t(n ? 'collections.consent.yes' : 'collections.consent.no') : t('collections.consent.some', { n, total: rows.length })}</Badge>
                        </button>
                    );
                })}
            </div>
            {ok === 0 ? <p className="mt-3 text-[13px] text-warning">{t('collections.consent.no')}</p> : null}
        </Modal>
    );
}

/** "Will pay on <date>" for one student; quick date chips and an optional note. */
export function PromiseModal({ row, open, onClose }: { row: DeskRow | null; open: boolean; onClose: () => void }) {
    const { t } = useT();
    const toast = useToast();
    const plus = (n: number) => { const d = new Date(); d.setDate(d.getDate() + n); return isoDate(d); };
    const [date, setDate] = useState(plus(1));
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    if (!row) return null;
    const save = () => {
        setBusy(true);
        router.post('/collections/promises', { student_id: row.student_id, invoice_id: row.invoice_id, promised_date: date, note: note || null }, {
            preserveScroll: true, preserveState: true, onFinish: () => setBusy(false),
            onError: (e) => setError(e.promised_date ?? e.note),
            onSuccess: () => { toast.success(t('collections.promise.title')); setNote(''); onClose(); },
        });
    };
    return (
        <Modal open={open} onClose={onClose} title={`${t('collections.promise.title')}: ${row.name}`} description={t('collections.promise.hint')} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={save} icon={<Check className="size-4" aria-hidden />}>{t('collections.promise.save')}</Button></>}>
            <div className="flex flex-wrap gap-2">
                {([[1, 'collections.promise.tomorrow'], [3, 'collections.promise.in3'], [7, 'collections.promise.in7'], [15, 'collections.promise.in15']] as const).map(([n, k]) => (
                    <button key={n} type="button" onClick={() => setDate(plus(n))} className={cn('h-10 rounded-full px-4 text-[14px] font-medium', date === plus(n) ? 'bg-accent-solid text-white' : 'bg-active text-ink-2 hover:bg-hover')}>{t(k)}</button>
                ))}
            </div>
            <label className="mt-4 block text-[13px] font-medium text-ink-2" htmlFor="promise-date">{t('collections.promise.date')}</label>
            <input id="promise-date" type="date" value={date} min={plus(0)} max={plus(90)} onChange={(e) => setDate(e.target.value)}
                className="mt-1.5 h-12 w-full rounded-[12px] bg-surface-2 px-3 text-[16px] text-ink outline-none focus:ring-2 focus:ring-accent" />
            {error ? <p className="mt-1 text-[13px] text-danger">{error}</p> : null}
            <div className="mt-4"><Textarea label={t('collections.promise.note')} rows={2} maxLength={255} value={note} placeholder={t('collections.promise.notePh')} onChange={(e) => setNote(e.target.value)} /></div>
        </Modal>
    );
}

/** One student of the desk: who, how much, how late, and the quick actions (big tap targets on phones). */
export function StudentCard({ row, can, selected, onSelect, onRemind, onPromise, showTeacher = true, future = false }: {
    row: DeskRow; can: DeskCan; selected: boolean; onSelect?: (on: boolean) => void; onRemind: (r: DeskRow) => void; onPromise: (r: DeskRow) => void; showTeacher?: boolean; future?: boolean;
}) {
    const { t } = useT();
    const toast = useToast();
    const late: { tone: Tone; text: string } = row.days_overdue > 0
        ? { tone: row.days_overdue > 30 ? 'danger' : 'warning', text: t('collections.daysLate', { n: row.days_overdue }) }
        : { tone: 'accent', text: t('collections.dueTodayBadge') };
    const context = [showTeacher ? row.teachers : '', row.rooms, row.slots, row.programs].filter(Boolean).join(' · ');
    const cancelPromise = () => row.promise_id && router.delete(`/collections/promises/${row.promise_id}`, { preserveScroll: true, preserveState: true, onSuccess: () => toast.success(t('collections.promise.cancel')) });
    return (
        <article className={cn('rounded-2xl bg-surface p-4 shadow-[var(--shadow-sm)] transition', selected && 'ring-2 ring-accent')} data-testid="desk-row">
            <div className="flex items-start gap-3">
                {onSelect ? (
                    <input type="checkbox" checked={selected} onChange={(e) => onSelect(e.target.checked)} aria-label={row.name}
                        className="mt-1 size-6 shrink-0 cursor-pointer accent-[var(--color-accent-solid,#0a84ff)]" />
                ) : null}
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <Link href={`/billing/students/${row.student_id}/statement`} className="truncate text-[17px] font-semibold text-ink hover:underline">{row.name}</Link>
                        {future ? null : <Badge tone={late.tone}>{late.text}</Badge>}
                        {row.scheduled ? <Badge tone="neutral">{t('collections.up.notIssued')}</Badge> : null}
                    </div>
                    <p className="ltr-iso mt-0.5 text-[13px] text-ink-3">{row.admission_no}{row.invoices > 1 ? ` · ${t('collections.invoices', { n: row.invoices })}` : ''}</p>
                    {context ? <p className="mt-0.5 line-clamp-2 text-[13px] text-ink-3">{context}</p> : null}
                </div>
                <div className="shrink-0 text-end">
                    <p className="text-[20px] leading-tight font-semibold text-ink"><Money value={row.amount} strong /></p>
                    <p className="text-[12px] text-ink-3">{t('collections.oldest', { date: formatDate(row.oldest_due) })}</p>
                </div>
            </div>

            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[12.5px] text-ink-3">
                {row.phone ? <span className="ltr-iso">{row.phone}{row.phone_of === 'guardian' ? ` (${t('collections.guardianPhone')})` : ''}</span> : <span className="text-warning">{t('collections.noPhone')}</span>}
                <span>{row.last_reminder ? t('collections.lastReminder', { when: relativeTime(row.last_reminder.at), channel: row.last_reminder.channel }) : t('collections.neverReminded')}</span>
                {row.promised_date ? (
                    <span className="inline-flex items-center gap-1.5">
                        <Badge tone={row.promise_broken ? 'danger' : 'info'} icon={<CalendarClock className="size-3.5" aria-hidden />}>
                            {row.promise_broken ? t('collections.promiseBroken', { date: formatDate(row.promised_date) }) : t('collections.promisedOn', { date: formatDate(row.promised_date) })}
                        </Badge>
                        {can.promise && row.promise_id ? <button type="button" onClick={cancelPromise} className="text-ink-3 hover:text-danger" aria-label={t('collections.promise.cancel')}><X className="size-4" aria-hidden /></button> : null}
                    </span>
                ) : null}
            </div>

            <div className="mt-3 grid grid-cols-4 gap-2 sm:flex sm:flex-wrap">
                {row.tel ? <a href={row.tel} className={buttonClass('secondary', 'md', false, 'max-sm:flex-col max-sm:gap-0.5 max-sm:h-14 max-sm:text-[12px]')}><Phone className="size-4" aria-hidden />{t('collections.call')}</a> : <span />}
                {row.wa_link ? <a href={row.wa_link} target="_blank" rel="noopener noreferrer" className={buttonClass('secondary', 'md', false, 'max-sm:flex-col max-sm:gap-0.5 max-sm:h-14 max-sm:text-[12px]')}><MessageCircle className="size-4" aria-hidden />{t('collections.whatsapp')}</a> : <span />}
                {can.remind ? <Button className="max-sm:h-14 max-sm:flex-col max-sm:gap-0.5 max-sm:text-[12px]" icon={<Bell className="size-4" aria-hidden />} onClick={() => onRemind(row)}>{t('collections.remind')}</Button> : <span />}
                {can.promise ? <Button className="max-sm:h-14 max-sm:flex-col max-sm:gap-0.5 max-sm:text-[12px]" icon={<CalendarClock className="size-4" aria-hidden />} onClick={() => onPromise(row)}>{t('collections.promise')}</Button> : <span />}
                {can.collect ? <Link href={row.collect_url} className={buttonClass('primary', 'md', false, 'max-sm:col-span-4 sm:ms-auto')}><Wallet className="size-4" aria-hidden />{t('collections.collect')}</Link> : null}
            </div>
        </article>
    );
}

/** Collection sheet menu: pick what one page stands for (teacher, class, slot ...) and open the A4 PDF in the preview. */
export function SheetMenu({ date, group, keyValue, only, variant = 'secondary', label }: { date?: string; only?: Record<string, string>; group?: GroupKind; keyValue?: string | null; variant?: 'secondary' | 'primary' | 'ghost' | 'tinted'; label?: string }) {
    const { t } = useT();
    const [src, setSrc] = useState<string | null>(null);
    const [bw, setBw] = useState(true);
    const open = (by: GroupKind | 'none', key?: string | null) => {
        const p = new URLSearchParams();
        if (date) p.set('date', date);
        if (by !== 'none') p.set('by', by);
        if (by !== 'none' && key) p.set('key', key);
        if (bw) p.set('bw', '1');
        Object.entries(only ?? {}).forEach(([k, v]) => v && p.set(`filter[${k}]`, v));
        setSrc(`/collections/sheet.pdf?${p.toString()}`);
    };
    const opts: Array<[GroupKind | 'none', string]> = [['teacher', 'collections.group.teacher'], ['room', 'collections.group.room'], ['slot', 'collections.group.slot'], ['program', 'collections.group.program'], ['none', 'collections.sheet.all']];
    return (
        <>
            <Popover label={t('collections.sheet.print')} align="end"
                trigger={(p) => <Button {...p} variant={variant} icon={<Printer className="size-4" aria-hidden />}>{label ?? t('collections.sheet')}</Button>}>
                {({ close }) => (
                    <div className="w-72 p-1">
                        <p className="px-2 pt-1 pb-2 text-[12px] font-medium text-ink-3">{t('collections.sheet.by')}</p>
                        <div className="grid gap-1">
                            {opts.map(([by, k]) => (
                                <button key={by} type="button" className="flex h-11 items-center rounded-[10px] px-3 text-start text-[15px] text-ink hover:bg-hover" onClick={() => { close(); open(by, by === group ? keyValue : null); }}>
                                    {t(k as 'collections.group.teacher')}{by === group && keyValue ? <span className="ms-2 text-[12px] text-ink-3">(1)</span> : null}
                                </button>
                            ))}
                        </div>
                        <div className="mt-2 border-t border-line px-1 pt-2"><Switch label={t('collections.sheet.bw')} checked={bw} onChange={setBw} /></div>
                    </div>
                )}
            </Popover>
            <PdfPreview open={src !== null} onClose={() => setSrc(null)} title={t('collections.sheet')} src={src} />
        </>
    );
}
