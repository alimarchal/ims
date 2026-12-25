import { useEffect, useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, ChevronLeft, ChevronRight, DoorClosed, DoorOpen, Download, Plus, Settings2 } from 'lucide-react';
import { Badge, Button, Card, Checkbox, EmptyState, IconButton, Input, Modal, Select, Switch, useDialog } from '@/components/ui';
import { DateInput } from '@/components/form';
import { FormModal, kindKey, nm, useDeleter } from '@/components/catalog/parts';
import { useDebounced } from '@/hooks/useDebounced';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, isoDate } from '@/lib/format';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Br { id: string; name: string; code: string }
interface Holiday { id: string; date: string; name: string; name_ur: string | null; kind: string; is_closed: boolean; branch: Br | null; estimate: boolean }
interface Today { date: string; weekly_off: boolean; holiday: { id: string; name: string; name_ur: string | null; kind: string; is_closed: boolean; branch_id: string | null } | null }
interface Change { action: 'save' | 'delete' | 'load'; holiday_id?: string; year?: number; date?: string; is_closed?: boolean; branch_id?: string | null }
interface Props { today: Today; year: number; holidays: Holiday[]; weekly_off: number[]; kinds: string[]; branches: Br[]; branch_id: string | null; can: { manage: boolean; all_branches: boolean } }

const kindTone: Record<string, string> = {
    public: 'bg-accent-solid text-white',
    religious: 'bg-success-solid text-white',
    custom: 'bg-warning text-white',
};
/** One line about whose class and fee dates a change would move; nothing is saved. '' when it cannot be worked out (saving then shows the error). */
const effectOf = (change: Change) => api.post<{ message: string }>('/calendar/preview', change).then((r) => r.message, () => '');
const pad = (n: number) => String(n).padStart(2, '0');

export default function CalendarIndex({ year, holidays, weekly_off, kinds, branches, branch_id, can, today: now }: Props) {
    const { t, locale, isRtl } = useT();
    const dialog = useDialog();
    const del = useDeleter();
    const [editing, setEditing] = useState<Holiday | { date: string } | null>(null);
    const [offOpen, setOffOpen] = useState(false);
    const [off, setOff] = useState<number[]>(weekly_off);
    const [busy, setBusy] = useState(false);
    const byDate = useMemo(() => new Map(holidays.map((h) => [h.date, h])), [holidays]);
    const form = useForm({ date: '', name: '', name_ur: '', kind: 'custom', is_closed: true, branch_id: branch_id ?? '' });
    const existing = editing && 'id' in editing ? editing : null;

    // the effect on the students is shown before saving
    const [effect, setEffect] = useState({ of: '', line: '' });
    const { date, is_closed, branch_id: scope } = form.data;
    const changes = editing !== null && date !== '' && (existing ? existing.date !== date || existing.is_closed !== is_closed : is_closed);
    const wanted = changes ? JSON.stringify({ action: 'save', holiday_id: existing?.id, date, is_closed, branch_id: scope || null }) : '';
    const change = useDebounced(wanted, 300);
    useEffect(() => {
        let current = true;
        if (change) void effectOf(JSON.parse(change) as Change).then((line) => { if (current) setEffect({ of: change, line }); });
        return () => { current = false; };
    }, [change]);
    const remove = async (h: Holiday) => {
        setEditing(null);
        const line = h.is_closed ? await effectOf({ action: 'delete', holiday_id: h.id }) : '';
        void del(`/calendar/holidays/${h.id}`, nm(h, isRtl), { description: `${t('catalog.cal.deleteBody')} ${line}`.trim() });
    };

    // "Closed today" / "Open again"
    const closed = now.holiday?.is_closed ? now.holiday : null;
    const branchName = (id: string | null) => branches.find((b) => b.id === id)?.name ?? t('catalog.cal.allBranches');
    const toggleToday = async () => {
        setBusy(true);
        const same = now.holiday && now.holiday.branch_id === branch_id ? now.holiday : null; // a day that is in the calendar already, but open
        const drop = closed?.kind === 'custom';
        const line = await effectOf(drop ? { action: 'delete', holiday_id: closed.id } : { action: 'save', holiday_id: (closed ?? same)?.id, date: now.date, is_closed: !closed, branch_id });
        setBusy(false);
        const r = await dialog.confirm({
            title: closed ? t('catalog.cal.openTitle') : t('catalog.cal.closeTitle'), confirmLabel: closed ? t('catalog.cal.openAgain') : t('catalog.cal.closedToday'),
            description: `${branchName(closed ? closed.branch_id : branch_id)}, ${formatDate(now.date)}. ${line}`.trim(),
        });
        if (!r.confirmed) return;
        const o = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
        const row = closed ?? same;
        if (drop) router.delete(`/calendar/holidays/${closed.id}`, o);
        else if (row) router.put(`/calendar/holidays/${row.id}`, { date: now.date, name: row.name, name_ur: row.name_ur, kind: row.kind, is_closed: !closed }, o);
        else router.post('/calendar/holidays', { date: now.date, name: 'Institute closed', name_ur: 'ادارہ بند', kind: 'custom', is_closed: true, branch_id }, o);
    };
    const loc = locale === 'ur' ? 'ur-PK' : 'en-GB';
    const monthName = (m: number) => new Date(year, m, 1).toLocaleDateString(loc, { month: 'long' });
    const go = (y: number) => router.get('/calendar', { year: y }, { preserveScroll: true, only: ['year', 'holidays', 'weekly_off', 'today'] });
    const today = isoDate(new Date());

    const openDay = (date: string, h = byDate.get(date)) => { // one day can have two rows: all branches and one branch
        form.clearErrors();
        if (h) form.setData({ date: h.date, name: h.name, name_ur: h.name_ur ?? '', kind: h.kind, is_closed: h.is_closed, branch_id: h.branch?.id ?? '' });
        else form.setData({ date, name: '', name_ur: '', kind: 'custom', is_closed: true, branch_id: branch_id ?? '' });
        setEditing(h ?? { date });
    };
    /** "Add holiday": today in the shown year, or the next day that is not a holiday yet (else the button would edit that holiday). */
    const openNew = () => {
        const d = new Date(year, new Date().getMonth(), new Date().getDate());
        while (byDate.has(isoDate(d))) d.setDate(d.getDate() + 1);
        openDay(isoDate(d));
    };
    const save = () => {
        const o = { preserveScroll: true, onSuccess: () => setEditing(null) };
        form.transform((d) => ({ ...d, branch_id: d.branch_id || null }));
        if (existing) form.put(`/calendar/holidays/${existing.id}`, o); else form.post('/calendar/holidays', o);
    };
    const loadPk = async () => {
        setBusy(true);
        const line = await effectOf({ action: 'load', year, branch_id });
        setBusy(false);
        const r = await dialog.confirm({ title: t('catalog.cal.loadTitle', { year }), description: `${t('catalog.cal.loadBody')} ${line}`.trim(), confirmLabel: t('catalog.cal.load', { year }) });
        if (!r.confirmed) return;
        setBusy(true);
        router.post('/calendar/load-pakistan', { year, branch_id: branch_id }, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    const saveOff = () => router.put('/calendar/weekly-off', { days: off, branch_id }, { preserveScroll: true, onSuccess: () => setOffOpen(false) });
    const dayLabels = [0, 1, 2, 3, 4, 5, 6].map((d) => t(`core.day.${d}` as MessageKey));

    const monthGrid = (m: number) => {
        const first = new Date(year, m, 1).getDay();
        const days = new Date(year, m + 1, 0).getDate();
        const cells: (number | null)[] = [...Array<null>(first).fill(null), ...Array.from({ length: days }, (_, i) => i + 1)];
        return cells;
    };
    const estimates = holidays.filter((h) => h.estimate).length;

    return (
        <AppLayout
            title={t('catalog.calendar')} subtitle={t('catalog.cal.hint')}
            actions={
                <>
                    <span className="inline-flex items-center rounded-[11px] bg-surface shadow-[var(--shadow-sm)]">
                        <IconButton label={t('catalog.cal.prev')} onClick={() => go(year - 1)} icon={<ChevronLeft className="size-4 rtl:rotate-180" aria-hidden />} />
                        <span className="ltr-iso min-w-14 text-center text-[15px] font-semibold tabular-nums" data-testid="cal-year">{year}</span>
                        <IconButton label={t('catalog.cal.next')} onClick={() => go(year + 1)} icon={<ChevronRight className="size-4 rtl:rotate-180" aria-hidden />} />
                    </span>
                    {can.manage ? (
                        <>
                            {!now.weekly_off && (can.all_branches || (closed ? closed.branch_id !== null : branch_id !== null)) ? (
                                <Button icon={closed ? <DoorOpen className="size-4" aria-hidden /> : <DoorClosed className="size-4" aria-hidden />} disabled={busy} onClick={() => void toggleToday()} data-testid="toggle-today">
                                    {closed ? t('catalog.cal.openAgain') : t('catalog.cal.closedToday')}
                                </Button>
                            ) : null}
                            <Button icon={<Settings2 className="size-4" aria-hidden />} onClick={() => { setOff(weekly_off); setOffOpen(true); }} data-testid="weekly-off">{t('catalog.cal.weeklyOff')}</Button>
                            <Button icon={<Download className="size-4" aria-hidden />} loading={busy} onClick={() => void loadPk()} data-testid="load-pk">{t('catalog.cal.load', { year })}</Button>
                            <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={openNew} data-testid="new-holiday">{t('catalog.cal.add')}</Button>
                        </>
                    ) : null}
                </>
            }
        >
            <div className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px] text-ink-2">
                <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded bg-accent-solid" aria-hidden />{t('catalog.holiday.public')}</span>
                <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded bg-success-solid" aria-hidden />{t('catalog.holiday.religious')}</span>
                <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded bg-warning" aria-hidden />{t('catalog.holiday.custom')}</span>
                <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded bg-active ring-1 ring-line" aria-hidden />{t('catalog.cal.weeklyOffLegend')}: {weekly_off.map((d) => dayLabels[d]).join(', ') || '—'}</span>
                <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded border-2 border-dashed border-ink-2" aria-hidden />{t('catalog.cal.estimated')}</span>
            </div>
            {estimates > 0 ? <p className="mb-4 rounded-xl bg-warning-soft px-4 py-3 text-[14px] text-warning" role="status">{t('catalog.cal.estimateNote', { n: estimates })}</p> : null}

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                {Array.from({ length: 12 }, (_, m) => (
                    <Card key={m} className="!p-3 sm:!p-4">
                        <h3 className="mb-2 text-[14px] font-semibold text-ink">{monthName(m)}</h3>
                        <div className="grid grid-cols-7 gap-0.5 text-center" role="grid" aria-label={`${monthName(m)} ${year}`}>
                            {dayLabels.map((d, i) => <span key={i} className="pb-1 text-[10px] font-medium uppercase text-ink-3">{d.slice(0, isRtl ? 3 : 2)}</span>)}
                            {monthGrid(m).map((d, i) => {
                                if (d === null) return <span key={`e${i}`} />;
                                const iso = `${year}-${pad(m + 1)}-${pad(d)}`;
                                const h = byDate.get(iso);
                                const isOff = weekly_off.includes(new Date(year, m, d).getDay());
                                const cell = (
                                    <span
                                        className={cn(
                                            'grid aspect-square w-full place-items-center rounded-lg text-[12px] tabular-nums',
                                            h ? kindTone[h.kind] : isOff ? 'bg-active text-ink-3' : 'text-ink',
                                            h?.estimate && 'border-2 border-dashed border-white/70',
                                            iso === today && !h && 'font-bold ring-2 ring-accent-solid',
                                            can.manage && 'transition hover:brightness-95',
                                        )}
                                    >
                                        {d}
                                    </span>
                                );
                                return can.manage ? (
                                    <button key={d} type="button" onClick={() => openDay(iso)} aria-label={h ? `${formatDate(iso)}: ${nm(h, isRtl)}` : formatDate(iso)} title={h ? nm(h, isRtl) : undefined}>{cell}</button>
                                ) : (
                                    <span key={d} title={h ? nm(h, isRtl) : undefined}>{cell}</span>
                                );
                            })}
                        </div>
                    </Card>
                ))}
            </div>

            <Card flush className="mt-6">
                <div className="px-5 pt-5 sm:px-6"><h2 className="text-[17px] font-semibold text-ink">{t('catalog.cal.listTitle', { year })}</h2></div>
                {holidays.length === 0 ? (
                    <EmptyState icon={CalendarCheck} title={t('catalog.cal.empty', { year })} description={t('catalog.cal.emptyHint')} action={can.manage ? <Button variant="primary" onClick={() => void loadPk()}>{t('catalog.cal.load', { year })}</Button> : null} />
                ) : (
                    <ul className="mt-2 divide-y divide-line">
                        {holidays.map((h) => (
                            <li key={h.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-3 sm:px-6" data-testid="holiday-row">
                                <span className="w-28 shrink-0 text-[14px] font-medium tabular-nums text-ink">{formatDate(h.date)}</span>
                                <span className="min-w-0 flex-1 basis-40 truncate text-ink">{nm(h, isRtl)}</span>
                                <span className="flex flex-wrap items-center gap-1.5">
                                    <Badge tone={h.kind === 'public' ? 'accent' : h.kind === 'religious' ? 'success' : 'warning'}>{t(kindKey('catalog.holiday', h.kind))}</Badge>
                                    {h.estimate ? <Badge tone="warning">{t('catalog.cal.estimated')}</Badge> : null}
                                    {h.branch ? <Badge>{h.branch.name}</Badge> : null}
                                    {!h.is_closed ? <Badge>{t('catalog.cal.open')}</Badge> : null}
                                </span>
                                {can.manage ? (
                                    <span className="flex gap-1">
                                        {h.estimate ? <Button size="sm" variant="tinted" onClick={() => router.post(`/calendar/holidays/${h.id}/confirm`, {}, { preserveScroll: true })}>{t('catalog.cal.confirm')}</Button> : null}
                                        <Button size="sm" variant="ghost" onClick={() => openDay(h.date, h)}>{t('common.edit')}</Button>
                                    </span>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <FormModal
                open={editing !== null} onClose={() => setEditing(null)} title={existing ? t('catalog.cal.edit') : t('catalog.cal.add')} onSubmit={save} busy={form.processing}
                description={existing?.estimate ? t('catalog.cal.estimateNote', { n: 1 }) : undefined}
            >
                <DateInput label={t('catalog.cal.date')} required value={form.data.date} error={form.errors.date} onChange={(v) => form.setData('date', v)} />
                <Input label={t('catalog.cal.name')} required data-autofocus value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" value={form.data.name_ur} error={form.errors.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                <Select label={t('catalog.cal.kind')} value={form.data.kind} options={kinds.map((k) => ({ value: k, label: t(kindKey('catalog.holiday', k)) }))} onChange={(e) => form.setData('kind', e.target.value)} />
                {can.all_branches ? (
                    <Select label={t('catalog.cal.scope')} value={form.data.branch_id} disabled={!!existing} error={form.errors.branch_id}
                        options={[{ value: '', label: t('catalog.cal.allBranches') }, ...branches.map((b) => ({ value: b.id, label: b.name }))]} onChange={(e) => form.setData('branch_id', e.target.value)} />
                ) : null}
                <Switch label={t('catalog.cal.closed')} description={t('catalog.cal.closedHint')} checked={form.data.is_closed} onChange={(v) => form.setData('is_closed', v)} />
                <p className="min-h-5 text-[13px] text-ink-2" role="status" data-testid="holiday-effect">{effect.of === wanted ? effect.line : ''}</p>
                {existing ? <Button variant="danger-ghost" onClick={() => void remove(existing)}>{t('common.delete')}</Button> : null}
            </FormModal>

            <Modal open={offOpen} onClose={() => setOffOpen(false)} title={t('catalog.cal.weeklyOff')} description={t('catalog.cal.weeklyOffHint')} footer={<><Button variant="ghost" onClick={() => setOffOpen(false)}>{t('common.cancel')}</Button><Button variant="primary" onClick={saveOff} data-testid="save-off">{t('common.save')}</Button></>}>
                <div className="grid grid-cols-2 gap-1">
                    {dayLabels.map((label, d) => (
                        <Checkbox key={d} label={label} checked={off.includes(d)} onChange={(e) => setOff(e.target.checked ? [...off, d] : off.filter((x) => x !== d))} />
                    ))}
                </div>
            </Modal>
        </AppLayout>
    );
}
