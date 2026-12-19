import { Fragment, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Download, Printer, SlidersHorizontal } from 'lucide-react';
import { Card, EmptyState, Input, Select, Tabs, buttonClass, Button, StatusPill, type SelectOption } from '@/components/ui';
import { SimpleTable } from '@/components/billing/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

type View = 'slots' | 'timetable' | 'load' | 'unassigned' | 'occupancy';
interface Pupil { admission_no: string; name: string; course: string; from: string; to: string; status: string; room: string | null; role: string | null }
interface SlotRow { time: string; rooms: string[]; courses: string[]; students: number; running: number; completed: number; list: Pupil[] }
interface TeacherRow { teacher_id: number; teacher: string; slots: SlotRow[]; students: number; running: number; completed: number }
interface Grid { slots: string[]; rows: { teacher: string; cells: Record<string, number>; total: number }[]; totals: Record<string, number> }
interface Load { teacher: string; students: number; runs: number; courses: number; slots: number; hours_per_day: string; running: number; completed: number }
interface Unassigned { admission_no: string; student: string; course: string; room: string | null; time: string | null; starts_on: string; ends_on: string; status: string; enrollment_id: string }
interface Occ { room: string; branch: string; slot: string; students: number; capacity: number; percent: number; teachers: string[] }
interface Props {
    view: View;
    views: View[];
    applied: Record<string, string>;
    options: { teachers: SelectOption[]; rooms: SelectOption[]; slots: SelectOption[]; branches: SelectOption[] };
    own_only: boolean;
    data: { rows?: unknown[] } & Partial<Grid>;
    can_export: boolean;
}

function query(view: View, f: Record<string, string>): string {
    const p = new URLSearchParams({ view });
    Object.entries(f).forEach(([k, v]) => v && p.set(`filter[${k}]`, v));
    return p.toString();
}

export default function TeacherReportsPage({ view, views, applied, options, own_only, data, can_export }: Props) {
    const { t } = useT();
    const [f, setF] = useState<Record<string, string>>(applied);
    const [more, setMore] = useState(Boolean(applied.teacher || applied.room || applied.slot || applied.branch) && !own_only);
    const go = (v: View, filters = f) => router.get(`/teacher-reports?${query(v, filters)}`, {}, { preserveScroll: true, preserveState: true });
    const submit = (e: FormEvent) => { e.preventDefault(); go(view); };
    const set = (k: string) => (v: string) => setF((x) => ({ ...x, [k]: v }));
    const qs = query(view, applied);
    const any = { value: '', label: t('treports.any') };

    return (
        <AppLayout
            title={t('treports.title')}
            subtitle={`${t('treports.subtitle')} · ${formatDate(applied.from)} – ${formatDate(applied.to)}`}
            actions={
                <div className="flex gap-2">
                    <a href={`/teacher-reports/pdf?${qs}`} target="_blank" rel="noopener" className={buttonClass('secondary')} data-testid="treports-print">
                        <Printer className="size-4" aria-hidden />
                        {t('treports.print')}
                    </a>
                    {can_export ? (
                        <a href={`/teacher-reports/export?${qs}`} className={buttonClass('secondary')} data-testid="treports-csv">
                            <Download className="size-4" aria-hidden />
                            {t('treports.csv')}
                        </a>
                    ) : null}
                </div>
            }
        >
            <div className="space-y-4">
                <Tabs<View> label={t('treports.title')} tabs={views.map((v) => ({ key: v, label: t(`treports.view.${v}`) }))} value={view} onChange={(v) => go(v)} />
                <Card>
                    <form onSubmit={submit} className="grid grid-cols-2 items-end gap-3 sm:grid-cols-4">
                        <Input type="date" label={t('treports.from')} value={f.from ?? ''} onChange={(e) => set('from')(e.target.value)} />
                        <Input type="date" label={t('treports.to')} value={f.to ?? ''} onChange={(e) => set('to')(e.target.value)} />
                        <div className="col-span-2 flex gap-2 sm:col-span-2">
                            <Button type="submit">{t('treports.apply')}</Button>
                            {!own_only ? (
                                <Button type="button" variant="ghost" onClick={() => setMore((m) => !m)} aria-expanded={more}>
                                    <SlidersHorizontal className="size-4" aria-hidden />
                                    {t('treports.filters')}
                                </Button>
                            ) : null}
                        </div>
                        {more && !own_only ? (
                            <>
                                <Select label={t('treports.teacher')} options={[any, ...options.teachers]} value={f.teacher ?? ''} onChange={(e) => set('teacher')(e.target.value)} />
                                <Select label={t('treports.room')} options={[any, ...options.rooms]} value={f.room ?? ''} onChange={(e) => set('room')(e.target.value)} />
                                <Select label={t('treports.slot')} options={[any, ...options.slots]} value={f.slot ?? ''} onChange={(e) => set('slot')(e.target.value)} />
                                {options.branches.length ? (
                                    <Select label={t('treports.branch')} options={[any, ...options.branches]} value={f.branch ?? ''} onChange={(e) => set('branch')(e.target.value)} />
                                ) : null}
                            </>
                        ) : null}
                    </form>
                    {own_only ? <p className="mt-3 text-[13px] text-ink-3">{t('treports.own')}</p> : null}
                </Card>
                <Body view={view} data={data} />
            </div>
        </AppLayout>
    );
}

function Body({ view, data }: { view: View; data: Props['data'] }) {
    const { t } = useT();
    const rows = data.rows ?? [];
    if (rows.length === 0) return <Card><EmptyState title={t('treports.empty')} /></Card>;

    if (view === 'timetable') {
        const g = data as Grid;
        return (
            <Card>
                <SimpleTable
                    head={<tr><th>{t('treports.teacher')}</th>{g.slots.map((s) => <th key={s} className="!text-center tabular-nums">{s}</th>)}<th className="!text-end">{t('treports.students')}</th></tr>}
                    foot={<tr><td>{t('treports.total')}</td>{g.slots.map((s) => <td key={s} className="text-center tabular-nums">{g.totals[s] ?? 0}</td>)}<td /></tr>}
                >
                    {g.rows.map((r) => (
                        <tr key={r.teacher}>
                            <td className="whitespace-nowrap font-medium">{r.teacher}</td>
                            {g.slots.map((s) => <td key={s} className={`text-center tabular-nums ${r.cells[s] ? '' : 'text-ink-4'}`}>{r.cells[s] ?? '·'}</td>)}
                            <td className="text-end font-semibold tabular-nums">{r.total}</td>
                        </tr>
                    ))}
                </SimpleTable>
            </Card>
        );
    }
    if (view === 'load') {
        const rs = rows as Load[];
        return (
            <Card>
                <SimpleTable head={<tr><th>{t('treports.teacher')}</th><th>{t('treports.students')}</th><th>{t('treports.running')}</th><th>{t('treports.completed')}</th><th>{t('treports.runs')}</th><th>{t('treports.courses')}</th><th>{t('treports.slots')}</th><th>{t('treports.hoursPerDay')}</th></tr>}
                    foot={<tr><td>{t('treports.total')}</td><td className="tabular-nums">{rs.reduce((a, r) => a + r.students, 0)}</td><td colSpan={6} /></tr>}>
                    {rs.map((r) => (
                        <tr key={r.teacher}><td className="whitespace-nowrap font-medium">{r.teacher}</td><td className="tabular-nums">{r.students}</td><td className="tabular-nums">{r.running}</td><td className="tabular-nums">{r.completed}</td><td className="tabular-nums">{r.runs}</td><td className="tabular-nums">{r.courses}</td><td className="tabular-nums">{r.slots}</td><td className="tabular-nums">{r.hours_per_day}</td></tr>
                    ))}
                </SimpleTable>
            </Card>
        );
    }
    if (view === 'unassigned') {
        const rs = rows as Unassigned[];
        return (
            <Card>
                <SimpleTable head={<tr><th>{t('treports.student')}</th><th>{t('treports.course')}</th><th>{t('treports.room')}</th><th>{t('treports.time')}</th><th>{t('treports.dates')}</th><th>{t('treports.status')}</th></tr>}>
                    {rs.map((r, i) => (
                        <tr key={i}>
                            <td><a className="font-medium text-accent hover:underline" href={`/enrollments/${r.enrollment_id}`}>{r.student}</a> <span className="text-ink-3">{r.admission_no}</span></td>
                            <td>{r.course}</td><td>{r.room ?? '—'}</td><td className="tabular-nums">{r.time ?? '—'}</td>
                            <td className="tabular-nums">{formatDate(r.starts_on)} – {formatDate(r.ends_on)}</td><td><StatusPill status={r.status} /></td>
                        </tr>
                    ))}
                </SimpleTable>
            </Card>
        );
    }
    if (view === 'occupancy') {
        const rs = rows as Occ[];
        return (
            <Card>
                <SimpleTable head={<tr><th>{t('treports.room')}</th><th>{t('treports.slot')}</th><th>{t('treports.students')}</th><th>{t('treports.capacity')}</th><th>{t('treports.occupancy')}</th><th>{t('treports.teachers')}</th></tr>}>
                    {rs.map((r) => (
                        <tr key={`${r.room}${r.slot}`}>
                            <td className="font-medium">{r.room} <span className="text-ink-3">{r.branch}</span></td><td className="tabular-nums">{r.slot}</td>
                            <td className="tabular-nums">{r.students}</td><td className="tabular-nums">{r.capacity}</td>
                            <td><div className="flex items-center gap-2"><div className="h-1.5 w-16 overflow-hidden rounded bg-line"><div className={`h-full ${r.percent >= 100 ? 'bg-danger' : 'bg-accent'}`} style={{ width: `${Math.min(100, r.percent)}%` }} /></div><span className="tabular-nums">{r.percent}%</span></div></td>
                            <td>{r.teachers.join(', ')}</td>
                        </tr>
                    ))}
                </SimpleTable>
            </Card>
        );
    }
    return <>{(rows as TeacherRow[]).map((tr) => <TeacherCard key={tr.teacher_id} row={tr} />)}</>;
}

function TeacherCard({ row }: { row: TeacherRow }) {
    const { t } = useT();
    const [open, setOpen] = useState<string | null>(null);
    return (
        <Card>
            <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="text-[16px] font-semibold">{row.teacher}</h2>
                <p className="text-[13px] text-ink-3 tabular-nums">{row.students} {t('treports.students')} · {row.running} {t('treports.running')} · {row.completed} {t('treports.completed')}</p>
            </div>
            <SimpleTable head={<tr><th>{t('treports.time')}</th><th>{t('treports.courses')}</th><th>{t('treports.room')}</th><th className="!text-end">{t('treports.students')}</th><th className="!text-end">{t('treports.running')}</th><th className="!text-end">{t('treports.completed')}</th><th /></tr>}>
                {row.slots.map((s) => (
                    <Fragment key={s.time}>
                        <tr>
                            <td className="whitespace-nowrap font-medium tabular-nums">{s.time}</td><td>{s.courses.join(', ')}</td><td>{s.rooms.join(', ') || '—'}</td>
                            <td className="text-end font-semibold tabular-nums">{s.students}</td><td className="text-end tabular-nums">{s.running}</td><td className="text-end tabular-nums">{s.completed}</td>
                            <td className="text-end">
                                <button type="button" className="min-h-11 px-2 text-[13px] text-accent hover:underline" onClick={() => setOpen(open === s.time ? null : s.time)} aria-expanded={open === s.time}>
                                    {open === s.time ? t('treports.hideNames') : t('treports.showNames')}
                                </button>
                            </td>
                        </tr>
                        {open === s.time ? (
                            <tr><td colSpan={7} className="bg-surface-2">
                                <ol className="grid gap-1 text-[13px] sm:grid-cols-2">
                                    {s.list.map((p, i) => (
                                        <li key={i}><span className="font-medium">{p.name}</span> <span className="text-ink-3">{p.admission_no} · {p.course} · {formatDate(p.from)}–{formatDate(p.to)}{p.role ? ` · ${p.role}` : ''}{p.status === 'done' ? ` · ${t('treports.completed')}` : ''}</span></li>
                                    ))}
                                </ol>
                            </td></tr>
                        ) : null}
                    </Fragment>
                ))}
            </SimpleTable>
        </Card>
    );
}
