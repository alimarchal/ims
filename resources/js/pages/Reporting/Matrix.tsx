import { useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarOff, Settings2, UserPlus } from 'lucide-react';
import { Button, Card, EmptyState, Input, Modal, SegmentedControl, Select, Skeleton, Switch, buttonClass, type SelectOption } from '@/components/ui';
import { DayStepper, FilterSheet, Kpis, PrintMenu, query } from '@/components/reporting/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

type View = 'teachers' | 'teacher_capacity' | 'rooms' | 'courses';
interface Cell { n: number; cap?: number; free?: number; slot_id?: string }
interface Row { key: string; label: string; sub: string | null; cells: Record<string, Cell>; total: number; hours?: number; branch_id?: string; room_id?: string; course_id?: string }
interface Col { key: string; from: string; to: string; label: string }
interface Data {
    mode: 'count' | 'capacity';
    columns: Col[];
    rows: Row[];
    totals: Record<string, { n: number; cap?: number; free?: number }>;
    summary: { students: number; classes: number; teachers: number; busiest: { slot: string; students: number } | null; free: number | null; full: number };
    off_day: string | null;
}
interface Props {
    view: View;
    views: View[];
    applied: Record<string, string>;
    options: { branches: SelectOption[]; courses: SelectOption[]; room_kinds: SelectOption[]; rooms: SelectOption[]; teachers: SelectOption[] };
    own_only: boolean;
    data: Data;
    teacher_capacity: number;
    can: { export: boolean; book: boolean; settings: boolean; period: boolean };
}
interface Pupil { student_id: string; admission_no: string; name: string; course: string; room: string | null; teacher: string | null; time: string; from: string; to: string; enrollment_id: string; role: string | null }

const FILTER_KEYS = ['branch', 'course', 'room_kind', 'room', 'teacher', 'only_busy'] as const;

export default function MatrixPage({ view, views, applied, options, own_only, data, teacher_capacity, can }: Props) {
    const { t } = useT();
    const [f, setF] = useState<Record<string, string>>(applied);
    const [cell, setCell] = useState<{ row: Row; col: Col } | null>(null);
    const [settings, setSettings] = useState(false);
    const go = (v: View, filters: Record<string, string> = f) => router.get(`/reporting/matrix?${query({ view: v }, filters)}`, {}, { preserveScroll: true, preserveState: false });
    const setDate = (d: string) => { const next = { ...f, date: d }; setF(next); go(view, next); };
    const qs = query({ view }, applied);
    const active = FILTER_KEYS.filter((k) => applied[k] && !(own_only && k === 'teacher')).length;
    const cap = data.mode === 'capacity';
    const any = { value: '', label: t('reporting.any') };
    const today = new Date().toISOString().slice(0, 10);

    return (
        <AppLayout
            wide
            title={t('reporting.matrix.title')}
            subtitle={own_only ? t('reporting.matrix.own') : t(`reporting.matrix.sub.${view}` as MessageKey)}
            actions={can.export ? <PrintMenu title={t(`reporting.matrix.view.${view}` as MessageKey)} pdfBase={`/reporting/matrix/pdf?${qs}`} csvHref={`/reporting/matrix/export?${qs}`}
                extras={[{ label: t('reporting.matrix.printNames'), params: 'orient=auto&names=1' }]} /> : null}
        >
            <div className="space-y-3">
                <div className="flex flex-wrap items-center gap-2">
                    {views.length > 1 ? (
                        <div className="max-w-full overflow-x-auto [scrollbar-width:none]">
                            <SegmentedControl<View> label={t('reporting.matrix.title')} value={view} onChange={(v) => go(v)} className="whitespace-nowrap"
                                options={views.map((v) => ({ value: v, label: t(`reporting.matrix.view.${v}` as MessageKey) }))} />
                        </div>
                    ) : null}
                    <DayStepper value={applied.date ?? today} onChange={setDate} today={today} />
                    <div className="ms-auto flex gap-2">
                        {!own_only ? (
                            <FilterSheet count={active} onApply={() => go(view)} onReset={() => { const next = { date: f.date ?? '' }; setF(next); go(view, next); }}>
                                {options.branches.length ? <Select label={t('reporting.branch')} options={[any, ...options.branches]} value={f.branch ?? ''} onChange={(e) => setF({ ...f, branch: e.target.value })} /> : null}
                                <Select label={t('reporting.course')} options={[any, ...options.courses]} value={f.course ?? ''} onChange={(e) => setF({ ...f, course: e.target.value })} />
                                <Select label={t('reporting.roomKind')} options={[any, ...options.room_kinds.map((k) => ({ value: k.value, label: t(`reporting.kind.${k.value}` as MessageKey) }))]} value={f.room_kind ?? ''} onChange={(e) => setF({ ...f, room_kind: e.target.value })} />
                                <Select label={t('reporting.room')} options={[any, ...options.rooms]} value={f.room ?? ''} onChange={(e) => setF({ ...f, room: e.target.value })} />
                                {options.teachers.length ? <Select label={t('reporting.teacher')} options={[any, ...options.teachers]} value={f.teacher ?? ''} onChange={(e) => setF({ ...f, teacher: e.target.value })} /> : null}
                                <Switch label={t('reporting.onlyBusy')} checked={f.only_busy === '1'} onChange={(v) => setF({ ...f, only_busy: v ? '1' : '' })} />
                            </FilterSheet>
                        ) : null}
                        {can.settings && view === 'teacher_capacity' ? (
                            <Button variant="ghost" onClick={() => setSettings(true)} icon={<Settings2 className="size-4" aria-hidden />}>{t('reporting.matrix.perTeacher', { n: teacher_capacity })}</Button>
                        ) : null}
                    </div>
                </div>

                {data.off_day ? (
                    <div className="flex items-center gap-2 rounded-[12px] bg-warning-soft px-3 py-2 text-[13.5px] text-warning">
                        <CalendarOff className="size-4" aria-hidden />{t('reporting.offDay', { name: data.off_day })}
                    </div>
                ) : null}

                <Kpis items={[
                    { label: t('reporting.k.students'), value: data.summary.students },
                    { label: t('reporting.k.classes'), value: data.summary.classes },
                    ...(own_only ? [] : [{ label: t('reporting.k.teachers'), value: data.summary.teachers }]),
                    ...(data.summary.busiest ? [{ label: t('reporting.k.busiest'), value: <span className="ltr-iso">{data.summary.busiest.slot} · {data.summary.busiest.students}</span> }] : []),
                    ...(cap ? [{ label: t('reporting.k.free'), value: data.summary.free ?? 0, tone: 'success' as const }, { label: t('reporting.k.full'), value: data.summary.full, tone: data.summary.full ? ('danger' as const) : undefined }] : []),
                ]} />

                {data.rows.length === 0 || data.columns.length === 0 ? (
                    <Card><EmptyState title={t('reporting.matrix.empty')} description={t('reporting.matrix.emptyHint')} /></Card>
                ) : (
                    <Card className="!p-0 overflow-hidden">
                        <div className="max-h-[calc(100dvh-280px)] overflow-auto" data-testid="matrix">
                            <table className="w-full border-separate border-spacing-0 text-[13px]">
                                <thead className="sticky top-0 z-20">
                                    <tr>
                                        <th className="sticky start-0 z-30 min-w-40 border-b border-line bg-surface-2 px-3 py-2 text-start font-semibold">{t(`reporting.matrix.rowHead.${view}` as MessageKey)}</th>
                                        {data.columns.map((c) => (
                                            <th key={c.key} className="min-w-16 border-b border-s border-line bg-surface-2 px-1.5 py-1.5 text-center font-semibold tabular-nums">
                                                <span className="block"><span className="ltr-iso">{c.from}</span></span>
                                                <span className="block text-[11px] font-normal text-ink-3"><span className="ltr-iso">{c.to}</span></span>
                                            </th>
                                        ))}
                                        <th className="min-w-16 border-b border-s-2 border-line-strong bg-surface-2 px-2 py-2 text-center font-semibold">{t('reporting.k.students')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.rows.map((r) => (
                                        <tr key={r.key} className="group">
                                            <th scope="row" className="sticky start-0 z-10 border-b border-line bg-surface px-3 py-1.5 text-start font-medium group-hover:bg-hover">
                                                <span className="block truncate">{r.label}</span>
                                                {r.sub ? <span className="block truncate text-[11.5px] font-normal text-ink-3">{r.sub}</span> : null}
                                            </th>
                                            {data.columns.map((c) => <MatrixCell key={c.key} cell={r.cells[c.key]} cap={cap} onOpen={() => setCell({ row: r, col: c })} />)}
                                            <td className="border-b border-s-2 border-line border-s-line-strong px-2 text-center font-semibold tabular-nums">{r.total}</td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="sticky bottom-0 z-20">
                                    <tr>
                                        <th className="sticky start-0 z-30 border-t border-line-strong bg-surface-2 px-3 py-2 text-start">{cap ? t('reporting.matrix.totalFree') : t('reporting.total')}</th>
                                        {data.columns.map((c) => (
                                            <td key={c.key} className="border-t border-s border-line border-t-line-strong bg-surface-2 px-1 py-1.5 text-center font-semibold tabular-nums">
                                                {cap ? data.totals[c.key]?.free ?? 0 : data.totals[c.key]?.n ?? 0}
                                                {cap ? <span className="block text-[11px] font-normal text-ink-3">{t('reporting.matrix.nStudents', { n: data.totals[c.key]?.n ?? 0 })}</span> : null}
                                            </td>
                                        ))}
                                        <td className="border-t border-s-2 border-line-strong bg-surface-2 text-center font-semibold tabular-nums">{data.summary.students}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <Legend cap={cap} />
                    </Card>
                )}

                {can.period && !own_only ? <p className="text-[12.5px] text-ink-3">{t('reporting.matrix.periodHint')} <a className="text-accent hover:underline" href="/teacher-reports">{t('reporting.matrix.periodLink')}</a></p> : null}
            </div>

            <CellModal open={cell} onClose={() => setCell(null)} view={view} applied={applied} canBook={can.book && cap && view !== 'teacher_capacity'} />
            <CapacitySettings open={settings} onClose={() => setSettings(false)} value={teacher_capacity} />
        </AppLayout>
    );
}

/** One cell. Count mode: a heat shade + number. Capacity mode: free places big, used/total small; full cells hatched + "Full". */
function MatrixCell({ cell, cap, onOpen }: { cell?: Cell; cap: boolean; onOpen: () => void }) {
    const { t } = useT();
    if (!cell) return <td className="border-b border-s border-line text-center text-ink-4">{cap ? '—' : '·'}</td>;
    if (!cap) {
        const shade = cell.n >= 12 ? 'bg-accent-solid text-white' : cell.n >= 7 ? 'bg-accent/45' : cell.n >= 3 ? 'bg-accent/25' : 'bg-accent-soft';
        return (
            <td className="border-b border-s border-line p-0.5 text-center">
                <button type="button" onClick={onOpen} className={cn('h-9 w-full rounded-[8px] font-semibold tabular-nums transition hover:ring-2 hover:ring-[var(--ring)]', shade)} aria-label={t('reporting.matrix.cellAria', { n: cell.n })}>{cell.n}</button>
            </td>
        );
    }
    const full = (cell.cap ?? 0) > 0 && cell.free === 0;
    const low = !full && (cell.free ?? 0) <= Math.max(1, Math.floor((cell.cap ?? 0) * 0.2));
    return (
        <td className="border-b border-s border-line p-0.5 text-center">
            <button type="button" onClick={onOpen} disabled={cell.n === 0 && !cell.slot_id && !cell.free}
                className={cn('flex h-11 w-full flex-col items-center justify-center rounded-[8px] tabular-nums leading-tight transition hover:ring-2 hover:ring-[var(--ring)]',
                    full ? 'bg-danger-soft text-danger [background-image:repeating-linear-gradient(135deg,transparent_0_5px,rgba(0,0,0,.06)_5px_7px)]' : low ? 'bg-warning-soft text-warning' : 'bg-success-soft text-success')}>
                <span className="text-[15px] font-semibold">{full ? t('reporting.full') : cell.free}</span>
                <span className="text-[10.5px] text-ink-3">{cell.n}/{cell.cap}</span>
            </button>
        </td>
    );
}

function Legend({ cap }: { cap: boolean }) {
    const { t } = useT();
    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-3 py-2 text-[12px] text-ink-3">
            {cap ? (
                <>
                    <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded bg-success-soft ring-1 ring-success/40" />{t('reporting.legend.free')}</span>
                    <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded bg-warning-soft ring-1 ring-warning/40" />{t('reporting.legend.low')}</span>
                    <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded bg-danger-soft ring-1 ring-danger/40" />{t('reporting.legend.full')}</span>
                    <span>{t('reporting.legend.capHow')}</span>
                </>
            ) : <span>{t('reporting.legend.count')}</span>}
        </div>
    );
}

function CellModal({ open, onClose, view, applied, canBook }: { open: { row: Row; col: Col } | null; onClose: () => void; view: View; applied: Record<string, string>; canBook: boolean }) {
    const { t } = useT();
    const [list, setList] = useState<Pupil[] | null>(null);
    const [key, setKey] = useState('');
    const k = open ? `${open.row.key}|${open.col.key}` : '';
    if (open && k !== key) {
        setKey(k);
        setList(null);
        api.get<{ students: Pupil[] }>(`/reporting/matrix/cell?${query({ view, row: open.row.key, slot: open.col.key }, applied)}`).then((r) => setList(r.students)).catch(() => setList([]));
    }
    const c = open ? open.row.cells[open.col.key] : undefined;
    const slotId = c?.slot_id;
    const book = open && canBook && (c?.free ?? 0) > 0
        ? `/enrollments/create?${new URLSearchParams({ joining: applied.date ?? '', ...(view === 'rooms' && open.row.room_id && slotId ? { room: open.row.room_id, slot: slotId } : {}) }).toString()}`
        : null;
    return (
        <Modal open={open !== null} onClose={() => { onClose(); setKey(''); }} size="md"
            title={open ? `${open.row.label} · ${open.col.from}–${open.col.to}` : ''}
            description={c ? (c.cap !== undefined ? t('reporting.matrix.cellCap', { n: c.n, cap: c.cap, free: c.free ?? 0 }) : t('reporting.matrix.nStudents', { n: c.n })) : undefined}
            footer={book ? <a href={book} className={buttonClass('primary')}><UserPlus className="size-4" aria-hidden />{t('reporting.matrix.book')}</a> : undefined}>
            {list === null ? <Skeleton className="h-24 w-full" /> : list.length === 0 ? <p className="text-[14px] text-ink-3">{t('reporting.matrix.nobody')}</p> : (
                <ol className="divide-y divide-line">
                    {list.map((p, i) => (
                        <li key={`${p.student_id}${i}`} className="flex items-baseline justify-between gap-3 py-2">
                            <span className="min-w-0">
                                <a href={`/enrollments/${p.enrollment_id}`} className="font-medium text-accent hover:underline">{p.name}</a>
                                <span className="block truncate text-[12.5px] text-ink-3">{p.admission_no} · {p.course}{p.room ? ` · ${p.room}` : ''}{p.teacher && view !== 'teachers' ? ` · ${p.teacher}` : ''}{p.role ? ` · ${p.role}` : ''}</span>
                            </span>
                            <span className="shrink-0 text-[12px] text-ink-3 tabular-nums">{formatDate(p.from)} – {formatDate(p.to)}</span>
                        </li>
                    ))}
                </ol>
            )}
        </Modal>
    );
}

function CapacitySettings({ open, onClose, value }: { open: boolean; onClose: () => void; value: number }) {
    const { t } = useT();
    const [v, setV] = useState(String(value));
    const [busy, setBusy] = useState(false);
    return (
        <Modal open={open} onClose={onClose} title={t('reporting.matrix.capTitle')} size="sm"
            footer={<Button variant="primary" loading={busy} onClick={() => { setBusy(true); router.post('/reporting/matrix/settings', { teacher_capacity: Number(v) }, { preserveScroll: true, onFinish: () => { setBusy(false); onClose(); } }); }}>{t('reporting.save')}</Button>}>
            <Input type="number" min={1} max={500} label={t('reporting.matrix.capLabel')} hint={t('reporting.matrix.capHint')} value={v} onChange={(e) => setV(e.target.value)} />
        </Modal>
    );
}
