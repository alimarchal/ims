import { Fragment, useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { FileText, Printer, Receipt, Send } from 'lucide-react';
import { Badge, Button, Card, EmptyState, MenuItem, MenuLabel, MenuSeparator, Modal, Popover, SegmentedControl, Select, Skeleton, buttonClass, useToast, type SelectOption } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import { DayStepper, FilterSheet, Kpis, query } from '@/components/reporting/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatMoney, formatPhone } from '@/lib/format';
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
    const [f, setF] = useState<Record<string, string>>(applied);
    const [picked, setPicked] = useState<Set<string>>(new Set());
    const [pdf, setPdf] = useState<string | null>(null);
    const [send, setSend] = useState(false);
    useEffect(() => setPicked(new Set()), [rows]);
    const go = (next: Record<string, string> = f) => router.get(`/reporting/fee-day?${query({}, next)}`, {}, { preserveScroll: true });
    const setFilter = (k: string, v: string) => { const next = { ...f, [k]: v }; setF(next); go(next); };
    const qs = query({}, applied);
    const ids = picked.size ? `&ids=${[...picked].join(',')}` : '';
    const open = (params: string) => setPdf(`/reporting/fee-day/print?${qs}&${params}${ids}`);
    const groups = useMemo(() => {
        const m = new Map<string, Row[]>();
        rows.forEach((r) => { const k = r.hour ?? 'none'; m.set(k, [...(m.get(k) ?? []), r]); });
        return [...m.entries()];
    }, [rows]);
    const active = ['teacher', 'room', 'kind', 'branch'].filter((k) => applied[k]).length;
    const any = { value: '', label: t('reporting.any') };
    const toggle = (id: string) => setPicked((s) => { const n = new Set(s); if (n.has(id)) n.delete(id); else n.add(id); return n; });
    const today = new Date().toISOString().slice(0, 10);

    return (
        <AppLayout
            wide
            title={t('reporting.feeday.title')}
            subtitle={t('reporting.feeday.sub')}
            actions={
                <div className="flex gap-2">
                    {can.send && rows.length ? <Button variant="secondary" icon={<Send className="size-4" aria-hidden />} onClick={() => setSend(true)} data-testid="feeday-send">{picked.size ? t('reporting.feeday.sendN', { n: picked.size }) : t('reporting.feeday.send')}</Button> : null}
                    <Popover label={t('reporting.print')} role="menu" align="end" trigger={(p) => (
                        <button {...p} type="button" className={buttonClass('primary')} disabled={rows.length === 0} data-testid="feeday-print">
                            <Printer className="size-4" aria-hidden />{picked.size ? t('reporting.feeday.printN', { n: picked.size }) : t('reporting.feeday.printAll')}
                        </button>
                    )}>
                        {({ close }) => (
                            <>
                                <MenuLabel>{t('reporting.feeday.documents')}</MenuLabel>
                                <MenuItem icon={<FileText className="size-4" aria-hidden />} onClick={() => { open('docs=all&format=a4'); close(); }}>{t('reporting.feeday.allA4')}</MenuItem>
                                <MenuItem onClick={() => { open('docs=invoices&format=a4'); close(); }}>{t('reporting.feeday.invoicesA4')}</MenuItem>
                                <MenuItem onClick={() => { open('docs=receipts&format=a4'); close(); }}>{t('reporting.feeday.receiptsA4')}</MenuItem>
                                <MenuItem icon={<Receipt className="size-4" aria-hidden />} onClick={() => { open('docs=receipts&format=thermal'); close(); }}>{t('reporting.feeday.thermal')}</MenuItem>
                                <MenuSeparator />
                                <MenuItem onClick={() => { setPdf(`/reporting/fee-day/list?${qs}`); close(); }}>{t('reporting.feeday.list')}</MenuItem>
                            </>
                        )}
                    </Popover>
                </div>
            }
        >
            <div className="space-y-3">
                <div className="flex flex-wrap items-center gap-2">
                    <DayStepper value={applied.date ?? today} today={today} onChange={(d) => setFilter('date', d)} />
                    <SegmentedControl label={t('reporting.feeday.kind')} value={(applied.kind ?? '') as '' | 'due' | 'paid'} onChange={(v) => setFilter('kind', v)}
                        options={[{ value: '', label: t('reporting.feeday.kindAll') }, { value: 'due', label: t('reporting.feeday.kindDue') }, { value: 'paid', label: t('reporting.feeday.kindPaid') }]} />
                    <div className="ms-auto">
                        <FilterSheet count={active} onApply={() => go()} onReset={() => { const next = { date: f.date ?? '' }; setF(next); go(next); }}>
                            {options.branches.length ? <Select label={t('reporting.branch')} options={[any, ...options.branches]} value={f.branch ?? ''} onChange={(e) => setF({ ...f, branch: e.target.value })} /> : null}
                            <Select label={t('reporting.teacher')} options={[any, ...options.teachers]} value={f.teacher ?? ''} onChange={(e) => setF({ ...f, teacher: e.target.value })} />
                            <Select label={t('reporting.room')} options={[any, ...options.rooms]} value={f.room ?? ''} onChange={(e) => setF({ ...f, room: e.target.value })} />
                        </FilterSheet>
                    </div>
                </div>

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

                {rows.length === 0 ? (
                    <Card><EmptyState title={t('reporting.feeday.empty')} description={t('reporting.feeday.emptyHint')} /></Card>
                ) : (
                    <Card className="!p-0 overflow-hidden">
                        {rows.length > max ? <p className="bg-warning-soft px-3 py-2 text-[13px] text-warning">{t('reporting.feeday.tooMany', { n: max })}</p> : null}
                        <div className="overflow-x-auto">
                            <table className="w-full text-[13.5px]">
                                <thead className="bg-surface-2 text-[12px] text-ink-3">
                                    <tr>
                                        <th className="w-10 px-3 py-2 text-start">
                                            <input type="checkbox" aria-label={t('reporting.feeday.selectAll')} className="size-4 accent-[var(--color-accent-solid)]"
                                                checked={picked.size === rows.length} onChange={(e) => setPicked(e.target.checked ? new Set(rows.map((r) => r.id)) : new Set())} />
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
