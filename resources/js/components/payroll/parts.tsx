import { useState, type ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import { FileText, Printer } from 'lucide-react';
import { PdfPreview } from '@/components/print';
import { Button, Checkbox, MenuItem, Modal, Popover, RadioGroup, Select, StatusPill } from '@/components/ui';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { usePermission } from '@/lib/permissions';

export { Money, DateText, type Option, type Paged } from '@/components/billing/parts';

/** Plain table; narrow tables fit phones (columns hidden with max-md:hidden), wide ones scroll sideways. */
export function SimpleTable({ head, children, foot, className }: { head: ReactNode; children: ReactNode; foot?: ReactNode; className?: string }) {
    return (
        <div className={cn('-mx-1 overflow-x-auto px-1', className)}>
            <table className="print-table w-full border-separate border-spacing-0 text-[13.5px] md:min-w-[34rem]">
                <thead className="text-start text-[12px] text-ink-3 [&_th]:border-b [&_th]:border-line [&_th]:px-2.5 [&_th]:py-2 [&_th]:text-start [&_th]:font-medium">{head}</thead>
                <tbody className="[&_td]:border-b [&_td]:border-line/60 [&_td]:px-2.5 [&_td]:py-2 [&_td]:align-top">{children}</tbody>
                {foot ? <tfoot className="font-semibold [&_td]:px-2.5 [&_td]:py-2">{foot}</tfoot> : null}
            </table>
        </div>
    );
}

export const EARNING_KINDS = ['base', 'share', 'per_class', 'per_hour', 'per_student', 'allowance', 'bonus', 'release'] as const;

/** Section links under the page title: Payrolls · People · Absences · Reports (only what the user may open). */
export function PayrollNav({ active }: { active: 'runs' | 'staff' | 'advances' | 'absences' | 'reports' }) {
    const { t } = useT();
    const { can } = usePermission();
    if (!can('payroll.view')) return null;
    const tabs = [
        { key: 'runs', href: '/payroll', label: t('payroll.tab.runs') },
        { key: 'staff', href: '/payroll/staff', label: t('payroll.tab.staff') },
        { key: 'advances', href: '/payroll/advances', label: t('payroll.tab.advances') },
        { key: 'absences', href: '/payroll/absences', label: t('payroll.tab.absences') },
        { key: 'reports', href: '/payroll/reports', label: t('payroll.tab.reports') },
    ] as const;
    return (
        <nav aria-label={t('payroll.title')} className="-mx-1 mb-4 flex gap-1 overflow-x-auto px-1 print:hidden">
            {tabs.map((tab) => (
                <Link key={tab.key} href={tab.href} aria-current={tab.key === active ? 'page' : undefined}
                    className={cn('inline-flex min-h-9 shrink-0 items-center rounded-full px-3.5 text-[14px] font-medium transition-colors',
                        tab.key === active ? 'bg-ink text-surface' : 'text-ink-2 hover:bg-hover')}>
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}

export function RunStatus({ status }: { status: string }) {
    const { t } = useT();
    const map: Record<string, string> = { draft: 'draft', posted: 'issued', paid: 'paid' };
    return <StatusPill status={map[status] ?? status} label={t(`payroll.status.${status}` as MessageKey)} />;
}

const BUILT_IN = /^(Basic salary|Allowance|Allowance \(one-off\)|Monthly fine|Bonus|Deduction|Fee share|Security deposit.*)( \(\d+\/\d+ days\))?$/;

/** Name of a payslip item: what a person typed stays as typed, the names the calculation gives itself are translated. */
export function itemName(t: (k: MessageKey) => string, locale: string, kind: string, label: string | null): string {
    if (!label) return itemLabel(t, kind);
    if (locale !== 'ur') return label;
    return label === 'Brought forward from earlier payrolls' ? t('payroll.item.carried') : BUILT_IN.test(label) ? itemLabel(t, kind) : label;
}

export function itemLabel(t: (k: MessageKey) => string, kind: string): string {
    return t(`payroll.item.${kind}` as MessageKey);
}

/** "March 2027" */
export function monthName(period: string, locale: string): string {
    const d = new Date(`${period.slice(0, 7)}-01T00:00:00`);
    return d.toLocaleDateString(locale === 'ur' ? 'ur-PK' : 'en-GB', { month: 'long', year: 'numeric' });
}

/** "March 2027" for a calendar month, else the days: "5 Mar 2027 – 4 Apr 2027". */
export function periodName(from: string, to: string, locale: string): string {
    const last = new Date(Number(from.slice(0, 4)), Number(from.slice(5, 7)), 0).getDate();
    return from.endsWith('-01') && to === `${from.slice(0, 7)}-${last}` ? monthName(from, locale) : `${formatDate(from)} – ${formatDate(to)}`;
}

/** Print menu for payroll PDFs (opens the in-app PDF preview). */
export function PdfMenu({ items, label, variant = 'secondary' }: { items: ReadonlyArray<{ label: string; url: string }>; label?: string; variant?: 'secondary' | 'ghost' | 'primary' }) {
    const { t } = useT();
    const [src, setSrc] = useState<{ url: string; title: string } | null>(null);
    return (
        <>
            <Popover role="menu" align="end" label={label ?? t('payroll.print')}
                trigger={(p) => <Button {...p} variant={variant} icon={<Printer className="size-4" aria-hidden />}>{label ?? t('payroll.print')}</Button>}>
                {({ close }) => (
                    <>
                        {items.map((i) => (
                            <MenuItem key={i.url} icon={<FileText className="size-4" aria-hidden />} onClick={() => { close(); setSrc({ url: i.url, title: i.label }); }}>{i.label}</MenuItem>
                        ))}
                    </>
                )}
            </Popover>
            <PdfPreview open={src !== null} onClose={() => setSrc(null)} title={src?.title ?? ''} src={src?.url ?? null} />
        </>
    );
}

/** Institute-wide payroll settings: fee share basis and fee kinds. */
export function SettingsModal({ open, onClose, settings }: { open: boolean; onClose: () => void; settings: { basis: string; fee_kinds: string[]; kinds: string[]; start_day: number } }) {
    const { t } = useT();
    const [basis, setBasis] = useState(settings.basis);
    const [kinds, setKinds] = useState<string[]>(settings.fee_kinds);
    const [day, setDay] = useState(String(settings.start_day));
    const [busy, setBusy] = useState(false);
    const save = () => {
        setBusy(true);
        router.post('/payroll/settings', { share_basis: basis, share_fee_kinds: kinds, period_start_day: Number(day) }, { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('payroll.settings.title')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={kinds.length === 0} onClick={save}>{t('common.save')}</Button></>}>
            <div className="flex flex-col gap-4">
                <div>
                    <Select label={t('payroll.period.setting')} value={day} onChange={(e) => setDay(e.target.value)}
                        options={Array.from({ length: 28 }, (_, i) => ({ value: String(i + 1), label: i === 0 ? t('payroll.period.calendar') : t('payroll.period.days', { a: i + 1, b: i }) }))} />
                    {Number(day) !== settings.start_day ? <p className="mt-1.5 rounded-[12px] bg-warning-soft px-3 py-2 text-[13px]">{t('payroll.period.changed')}</p> : null}
                </div>
                <RadioGroup label={t('payroll.settings.basis')} value={basis} onChange={setBasis} variant="cards" columns={1} options={[
                    { value: 'collected', label: t('payroll.settings.collected'), description: t('payroll.settings.collectedHint') },
                    { value: 'completed', label: t('payroll.settings.completed'), description: t('payroll.settings.completedHint') },
                    { value: 'invoiced', label: t('payroll.settings.invoiced'), description: t('payroll.settings.invoicedHint') },
                ]} />
                {basis !== settings.basis ? <p role="status" className="rounded-xl bg-warning-soft px-3 py-2 text-[13px] text-warning">{t('payroll.settings.basisChange')}</p> : null}
                <fieldset className="flex flex-col gap-2">
                    <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('payroll.settings.kinds')}</legend>
                    <div className="grid grid-cols-2 gap-2">
                        {settings.kinds.map((k) => (
                            <Checkbox key={k} label={t(`payroll.kind.${k}` as MessageKey)} checked={kinds.includes(k)}
                                onChange={(e) => setKinds((c) => (e.target.checked ? [...c, k] : c.filter((x) => x !== k)))} />
                        ))}
                    </div>
                </fieldset>
            </div>
        </Modal>
    );
}

/** Small label/value row used in the payslip drill-down. */
export function Row({ label, children, strong, muted }: { label: ReactNode; children: ReactNode; strong?: boolean; muted?: boolean }) {
    return (
        <div className={cn('flex items-baseline justify-between gap-3 py-1.5', strong && 'font-semibold', muted && 'text-ink-3')}>
            <span className="min-w-0">{label}</span>
            <span className="shrink-0">{children}</span>
        </div>
    );
}
