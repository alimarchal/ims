import { Fragment, useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { FileText, List, Printer, Receipt, Send } from 'lucide-react';
import { Badge, Button, Card, EmptyState, MenuItem, MenuLabel, MenuSeparator, Modal, Popover, SegmentedControl, Skeleton, buttonClass, useToast, type SelectOption } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import { Toolbar } from '@/components/catalog/Toolbar';
import type { FilterDef } from '@/components/datalist';
import { DayStepper, Kpis, query } from '@/components/reporting/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatMoney, formatPhone, isoDate } from '@/lib/format';
import { api } from '@/lib/http';
import { useT } from '@/lib/i18n';

interface Row {
    type: 'invoice' | 'receipt'; id: string; number: string; amount: string; balance: string; status: string; method: string | null;
    student_id: string; admission_no: string; student: string; phone: string | null; hour: string | null; hour_label: string | null;
    room_id: string | null; room: string | null; teacher_id: number | null; teacher: string | null;
}
interface Hour { hour: string; label: string | null; count: number; students: number; due: string; received: string }
interface Props {
    applied: Record<string, string>;
    rows: Row[];
    hours: Hour[];
    totals: { invoices: number; receipts: number; students: number; due: string; outstanding: string; received: string };
    options: { hours: SelectOption[]; teachers: SelectOption[]; rooms: SelectOption[]; branches: SelectOption[] };
    can: { send: boolean; collect: boolean };
    max: number;
}
type Channel = 'whatsapp' | 'sms' | 'email';
type Docs = 'all' | 'invoices' | 'receipts';

export default function FeeDayPage({ applied, rows, hours, totals, options, can, max }: Props) {
    const { t } = useT();
    const toast = useToast();
    const [find, setFind] = useState('');
    const [busy, setBusy] = useState(false);
    const [picked, setPicked] = useState<Set<string>>(new Set());
    const [pdf, setPdf] = useState<string | null>(null);
    const [send, setSend] = useState(false);
    useEffect(() => setPicked(new Set()), [rows]);
    const go = (next: Record<string, string>) => router.get(`/reporting/fee-day?${query({}, next)}`, {}, { preserveScroll: true });
    const setFilter = (k: string, v: string) => { go({ ...applied, [k]: v }); };
    const qs = query({}, applied);
    // one request for the whole selection: the ids go in the body, the server answers with a short link to ONE PDF
    const print = async (docs: Docs, format: 'a4' | 'thermal') => {
        setBusy(true);
        try {
            const job = await api.post<{ url: string }>('/reporting/fee-day/print', { docs, format, ids: picked.size ? [...picked] : null, filter: applied });
            setPdf(job.url);
        } catch (e) {
            toast.error(e instanceof Error ? e.message : t('common.error'));
        } finally {
            setBusy(false);
        }
    };
    const groups = useMemo(() => {
        const m = new Map<string, Row[]>();
        const q = find.trim().toLowerCase();
        rows.filter((r) => q === '' || `${r.student} ${r.admission_no} ${r.number} ${r.phone ?? ''}`.toLowerCase().includes(q)).forEach((r) => { const k = r.hour ?? 'none'; m.set(k, [...(m.get(k) ?? []), r]); });
        return [...m.entries()];
    }, [rows, find]);
    const shown = groups.flatMap(([, list]) => list);
    const allShown = shown.length > 0 && shown.every((r) => picked.has(r.id));
    const filters = useMemo<FilterDef[]>(() => [
        { key: 'q', label: t('reporting.student'), type: 'text' },
        { key: 'teacher', label: t('reporting.teacher'), type: 'select', options: options.teachers },
        { key: 'room', label: t('reporting.room'), type: 'select', options: options.rooms },
        ...(options.branches.length ? [{ key: 'branch', label: t('reporting.branch'), type: 'select', options: options.branches } as FilterDef] : []),
    ], [options, t]);
    const value = Object.fromEntries([...['teacher', 'room', 'branch'].filter((k) => applied[k]).map((k) => [k, applied[k]]), ...(find ? [['q', find]] : [])]) as Record<string, string>;
    const applyFilters = (next: Record<string, string>) => {
        setFind(next.q ?? '');
        const { q: _q, ...server } = next;
        const { q: _p, ...before } = value;
        if (JSON.stringify(server) !== JSON.stringify(before)) go({ date: applied.date ?? '', hour: applied.hour ?? '', kind: applied.kind ?? '', ...server });
    };
    const toggle = (id: string) => setPicked((s) => { const n = new Set(s); if (n.has(id)) n.delete(id); else n.add(id); return n; });
    const today = isoDate(new Date());

    return (
        <AppLayout
            title={t('reporting.feeday.title')}
            subtitle={t('reporting.feeday.sub')}
            actions={
                <div className="flex gap-2">
                    {can.send && rows.length ? <Button variant="secondary" icon={<Send className="size-4" aria-hidden />} onClick={() => setSend(true)} data-testid="feeday-send">{picked.size ? t('reporting.feeday.sendN', { n: picked.size }) : t('reporting.feeday.send')}</Button> : null}
                    <Popover label={t('reporting.print')} role="menu" align="end" trigger={(p) => (
                        <button {...p} type="button" className={buttonClass('primary')} disabled={rows.length === 0 || busy} aria-busy={busy} data-testid="feeday-print">
                            <Printer className="size-4" aria-hidden />{busy ? t('reporting.feeday.preparing') : picked.size ? t('reporting.feeday.printN', { n: picked.size }) : t('reporting.feeday.printAll')}
                        </button>
                    )}>
                        {({ close }) => (
                            <>
                                {(['a4', 'thermal'] as const).map((format) => (
                                    <Fragment key={format}>
                                        <MenuLabel>{t(format === 'a4' ? 'reporting.feeday.a4' : 'reporting.feeday.slips')}</MenuLabel>
                                        {([['all', 'reporting.feeday.both'], ['invoices', 'reporting.feeday.invoicesOnly'], ['receipts', 'reporting.feeday.receiptsOnly']] as const).map(([docs, label]) => (
                                            <MenuItem key={docs} icon={format === 'a4' ? <FileText className="size-4" aria-hidden /> : <Receipt className="size-4" aria-hidden />} onClick={() => { close(); void print(docs, format); }}>{t(label)}</MenuItem>
                                        ))}
                                        <MenuSeparator />
                                    </Fragment>
                                ))}
                                <MenuItem icon={<List className="size-4" aria-hidden />} onClick={() => { setPdf(`/reporting/fee-day/list?${qs}`); close(); }}>{t('reporting.feeday.list')}</MenuItem>
                            </>
                        )}
                    </Popover>
                </div>
            }
        >
            <div className="space-y-3">
                <Toolbar id="fee-day" filters={filters} value={value} onChange={applyFilters} searchKey="q" searchPlaceholder={t('reporting.feeday.search')}>
                    <SegmentedControl label={t('reporting.feeday.kind')} value={(applied.kind ?? '') as '' | 'due' | 'paid'} onChange={(v) => setFilter('kind', v)}
                        options={[{ value: '', label: t('reporting.feeday.kindAll') }, { value: 'due', label: t('reporting.feeday.kindDue') }, { value: 'paid', label: t('reporting.feeday.kindPaid') }]} />
                    <DayStepper value={applied.date ?? today} today={today} onChange={(d) => setFilter('date', d)} />
                </Toolbar>

                <Kpis items={[
                    { label: t('reporting.feeday.k.invoices'), value: totals.invoices },
                    { label: t('reporting.feeday.k.unpaid'), value: formatMoney(totals.outstanding), tone: Number(totals.outstanding) > 0 ? 'warning' : undefined },
                    { label: t('reporting.feeday.k.receipts'), value: totals.receipts },
                    { label: t('reporting.feeday.k.received'), value: formatMoney(totals.received), tone: 'success' },
                    { label: t('reporting.k.students'), value: totals.students },
                ]} />

                {hours.length > 1 || applied.hour ? (
                    <div className="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1" role="group" aria-label={t('reporting.feeday.byHour')}>
                        <HourChip on={!applied.hour} onClick={() => setFilter('hour', '')} label={t('reporting.feeday.allHours')} n={hours.reduce((a, h) => a + h.count, 0)} />
                        {(applied.hour ? options.hours.map((h) => ({ hour: h.value, label: h.label, count: 0 })) : hours).map((h) => (
                            <HourChip key={h.hour} on={applied.hour === h.hour} onClick={() => setFilter('hour', h.hour)} label={h.hour === 'none' ? t('reporting.feeday.noHour') : (h.label ?? h.hour)} n={h.count || undefined} />
                        ))}
                    </div>
                ) : null}

                {shown.length === 0 ? (
                    <Card><EmptyState title={t('reporting.feeday.empty')} description={t('reporting.feeday.emptyHint')} /></Card>
                ) : (
                    <Card className="!p-0 overflow-hidden">
                        {rows.length > max ? <p className="bg-warning-soft px-3 py-2 text-[13px] text-warning">{t('reporting.feeday.tooMany', { n: max })}</p> : null}
                        {picked.size ? (
                            <div className="flex items-center justify-between gap-2 bg-accent-soft px-3 py-2 text-[13px] font-medium text-accent">
                                <span>{t('reporting.feeday.selected', { n: picked.size })}</span>
                                <Button variant="ghost" size="sm" onClick={() => setPicked(new Set())}>{t('reporting.feeday.clearSel')}</Button>
                            </div>
                        ) : null}
                        <div className="overflow-x-auto">
                            <table className="w-full text-[13.5px]">
                                <thead className="bg-surface-2 text-[12px] text-ink-3">
                                    <tr>
                                        <th className="w-10 px-3 py-2 text-start">
                                            <input type="checkbox" aria-label={t('reporting.feeday.selectAll')} className="size-4 accent-[var(--color-accent-solid)]"
                                                checked={allShown} onChange={(e) => setPicked((old) => { const n = new Set(old); shown.forEach((r) => (e.target.checked ? n.add(r.id) : n.delete(r.id))); return n; })} />
                                        </th>
                                        <th className="px-2 py-2 text-start font-medium">{t('reporting.feeday.doc')}</th>
                                        <th className="px-2 py-2 text-start font-medium">{t('reporting.student')}</th>
                                        <th className="px-2 py-2 text-start font-medium max-md:hidden">{t('reporting.teacher')} · {t('reporting.room')}</th>
                                        <th className="px-2 py-2 text-end font-medium">{t('reporting.amount')}</th>
                                        <th className="px-3 py-2 text-end font-medium">{t('reporting.feeday.unpaid')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {groups.map(([hour, list]) => (
                                        <Fragment key={hour}>
                                            <tr className="bg-surface-3/60">
                                                <th colSpan={6} className="px-3 py-1.5 text-start text-[12.5px] font-semibold">
                                                    <span className="ltr-iso">{hour === 'none' ? t('reporting.feeday.noHour') : list[0]?.hour_label}</span>
                                                    <span className="ms-2 font-normal text-ink-3">{t('reporting.feeday.hourLine', { n: list.length, s: new Set(list.map((r) => r.student_id)).size })}</span>
                                                </th>
                                            </tr>
                                            {list.map((r) => (
                                                <tr key={r.id} className={cn('border-t border-line hover:bg-hover', picked.has(r.id) && 'bg-accent-soft/50')}>
                                                    <td className="px-3 py-2"><input type="checkbox" className="size-4" aria-label={r.number} checked={picked.has(r.id)} onChange={() => toggle(r.id)} /></td>
                                                    <td className="whitespace-nowrap px-2 py-2">
                                                        <Badge tone={r.type === 'invoice' ? (Number(r.balance) > 0 ? 'warning' : 'success') : 'info'}>{r.type === 'invoice' ? t('reporting.feeday.invoice') : t('reporting.feeday.receipt')}</Badge>
                                                        <a className="ms-2 tabular-nums text-accent hover:underline" href={r.type === 'invoice' ? `/invoices/${r.id}` : `/payments/${r.id}`}>{r.number}</a>
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <span className="font-medium">{r.student}</span>
                                                        <span className="block text-[12px] text-ink-3">{r.admission_no}{r.phone ? ` · ${formatPhone(r.phone)}` : ''}</span>
                                                    </td>
                                                    <td className="px-2 py-2 text-ink-2 max-md:hidden">{r.teacher ?? '—'}{r.room ? <span className="text-ink-3"> · {r.room}</span> : null}</td>
                                                    <td className="whitespace-nowrap px-2 py-2 text-end tabular-nums">{formatMoney(r.amount)}</td>
                                                    <td className="whitespace-nowrap px-3 py-2 text-end tabular-nums">
                                                        {r.type === 'invoice' && Number(r.balance) > 0 ? (
                                                            can.collect ? <a className="font-semibold text-warning hover:underline" href={`/payments/collect?student=${r.student_id}`}>{formatMoney(r.balance)}</a> : <span className="font-semibold text-warning">{formatMoney(r.balance)}</span>
                                                        ) : <span className="text-ink-4">—</span>}
                                                    </td>
                                                </tr>
                                            ))}
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}
            </div>
            <PdfPreview open={pdf !== null} onClose={() => setPdf(null)} title={t('reporting.feeday.title')} src={pdf} />
            {can.send ? <SendModal open={send} onClose={() => setSend(false)} applied={applied} ids={picked.size ? [...picked] : null} /> : null}
        </AppLayout>
    );
}

function HourChip({ on, onClick, label, n }: { on: boolean; onClick: () => void; label: string; n?: number }) {
    return (
        <button type="button" onClick={onClick} aria-pressed={on}
            className={cn('h-10 shrink-0 rounded-full px-3.5 text-[13px] font-medium tabular-nums transition lg:h-8', on ? 'bg-accent-solid text-white' : 'bg-surface text-ink shadow-[var(--shadow-xs)] hover:bg-hover')}>
            <span className="ltr-iso">{label}</span>{n !== undefined ? <span className={cn('ms-1.5', on ? 'text-white/80' : 'text-ink-3')}>{n}</span> : null}
        </button>
    );
}

/** Preview (who can be reached on the channel) then confirm; consent is enforced again on the server. */
function SendModal({ open, onClose, applied, ids }: { open: boolean; onClose: () => void; applied: Record<string, string>; ids: string[] | null }) {
    const { t } = useT();
    const toast = useToast();
    const [channel, setChannel] = useState<Channel>('whatsapp');
    const [docs, setDocs] = useState<Docs>('all');
    const [preview, setPreview] = useState<{ documents: number; students: number; reachable: number; no_consent: number } | null>(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        if (!open) return;
        setPreview(null);
        api.post<{ documents: number; students: number; reachable: number; no_consent: number }>('/reporting/fee-day/send', { channel, docs, ids, filter: applied, preview: true }).then(setPreview).catch(() => setPreview(null));
    }, [open, channel, docs, ids, applied]);
    const submit = async () => {
        setBusy(true);
        try {
            const r = await api.post<{ queued: number; skipped: number }>('/reporting/fee-day/send', { channel, docs, ids, filter: applied });
            toast.success(t('reporting.feeday.sent', { n: r.queued, s: r.skipped }));
            onClose();
        } finally {
            setBusy(false);
        }
    };
    return (
        <Modal open={open} onClose={onClose} title={t('reporting.feeday.sendTitle')} description={ids ? t('reporting.feeday.sendPicked', { n: ids.length }) : t('reporting.feeday.sendAll')} size="sm"
            footer={<>
                <Button variant="ghost" onClick={onClose}>{t('reporting.cancel')}</Button>
                <Button variant="primary" loading={busy} disabled={!preview || preview.reachable === 0} onClick={submit} data-testid="feeday-send-confirm">{t('reporting.feeday.sendNow', { n: preview?.reachable ?? 0 })}</Button>
            </>}>
            <div className="grid gap-4">
                <SegmentedControl<Channel> label={t('reporting.channel')} value={channel} onChange={setChannel}
                    options={[{ value: 'whatsapp', label: 'WhatsApp' }, { value: 'sms', label: 'SMS' }, { value: 'email', label: t('reporting.email') }]} />
                <SegmentedControl<Docs> label={t('reporting.feeday.documents')} value={docs} onChange={setDocs}
                    options={[{ value: 'all', label: t('reporting.feeday.kindAll') }, { value: 'invoices', label: t('reporting.feeday.invoices') }, { value: 'receipts', label: t('reporting.feeday.receipts') }]} />
                {preview === null ? <Skeleton className="h-16 w-full" /> : (
                    <div className="grid grid-cols-2 gap-2 text-center">
                        <div className="rounded-[12px] bg-success-soft p-3"><p className="text-[22px] font-semibold text-success tabular-nums">{preview.reachable}</p><p className="text-[12px] text-ink-3">{t('reporting.feeday.willGo')}</p></div>
                        <div className="rounded-[12px] bg-surface-2 p-3"><p className="text-[22px] font-semibold tabular-nums">{preview.no_consent}</p><p className="text-[12px] text-ink-3">{t('reporting.feeday.noConsent')}</p></div>
                    </div>
                )}
                <p className="text-[12.5px] text-ink-3">{t('reporting.feeday.sendHow')}</p>
            </div>
        </Modal>
    );
}
