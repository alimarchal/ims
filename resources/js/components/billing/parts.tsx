import { useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { FileText, Printer, Receipt } from 'lucide-react';
import { AsyncSelect, endpointLoader, type ComboOption } from '@/components/form';
import { PdfPreview } from '@/components/print';
import { Button, Popover, MenuItem, StatusPill } from '@/components/ui';
import { cn } from '@/lib/cn';
import { formatDate, formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

export interface StudentRef { id: string; name: string; admission_no: string; phone?: string | null }
export interface Paged<T> { data: T[]; meta: PageMeta }
export interface Option { value: string; label: string }

/** Rs amount, tabular; red when negative / flagged. */
export function Money({ value, className, strong, danger }: { value: string | number | null | undefined; className?: string; strong?: boolean; danger?: boolean }) {
    return <span className={cn('ltr-iso whitespace-nowrap tabular-nums', strong && 'font-semibold', danger && 'text-danger', className)}>{formatMoney(value ?? 0, { decimals: 'auto' })}</span>;
}

export function DateText({ value }: { value: string | null | undefined }) {
    return <span className="whitespace-nowrap tabular-nums">{value ? formatDate(value) : '—'}</span>;
}

/** Invoice status pill; issued/partial past due show as "overdue". */
export function InvoiceStatus({ status, overdue }: { status: string; overdue?: boolean }) {
    return <StatusPill status={overdue ? 'overdue' : status} />;
}

export function StudentLink({ s, sub = true }: { s: StudentRef; sub?: boolean }) {
    return (
        <span className="min-w-0">
            <Link href={`/students/${s.id}`} className="block truncate font-medium text-ink hover:underline">{s.name}</Link>
            {sub ? <span className="ltr-iso block truncate text-[12px] text-ink-3">{s.admission_no}{s.phone ? ` · ${s.phone}` : ''}</span> : null}
        </span>
    );
}

/** Student typeahead (name, admission no, phone, CNIC). */
export function StudentPicker({ value, onChange, label, autoFocus }: { value: StudentRef | null; onChange: (s: StudentRef | null) => void; label?: string; autoFocus?: boolean }) {
    const { t } = useT();
    const [cache] = useState(() => new Map<string, StudentRef>());
    const loader = endpointLoader<StudentRef>('/enrollments/students', (s) => {
        cache.set(s.id, s);
        return { value: s.id, label: s.name, description: `${s.admission_no}${s.phone ? ` · ${s.phone}` : ''}` };
    });
    const opt: ComboOption | null = value ? { value: value.id, label: value.name, description: value.admission_no } : null;
    return (
        <div data-autofocus={autoFocus ? '' : undefined}>
            <AsyncSelect label={label ?? t('billing.student')} placeholder={t('billing.studentSearch')} value={opt} loader={loader} minChars={1}
                onChange={(o) => onChange(o ? (cache.get(o.value) ?? { id: o.value, name: o.label, admission_no: o.description ?? '' }) : null)} />
        </div>
    );
}

/** "Print" menu: A4 / A4 black & white / 80 mm thermal, opened in the frosted PDF preview. */
export function PrintMenu({ url, title, thermal, label, variant = 'secondary' }: { url: string; title: string; thermal?: boolean; label?: string; variant?: 'secondary' | 'primary' | 'ghost' | 'tinted' }) {
    const { t } = useT();
    const [src, setSrc] = useState<string | null>(null);
    const join = (q: string) => `${url}${url.includes('?') ? '&' : '?'}${q}`;
    return (
        <>
            <Popover role="menu" align="end" label={label ?? t('billing.print')}
                trigger={(p) => <Button {...p} variant={variant} icon={<Printer className="size-4" aria-hidden />}>{label ?? t('billing.print')}</Button>}
            >
                {({ close }) => (
                    <>
                        <MenuItem icon={<FileText className="size-4" aria-hidden />} onClick={() => { close(); setSrc(url); }}>{t('billing.printA4')}</MenuItem>
                        <MenuItem icon={<FileText className="size-4" aria-hidden />} onClick={() => { close(); setSrc(join('bw=1')); }}>{t('billing.printBw')}</MenuItem>
                        {thermal ? <MenuItem icon={<Receipt className="size-4" aria-hidden />} onClick={() => { close(); setSrc(join('format=80mm&bw=1')); }}>{t('billing.print80')}</MenuItem> : null}
                    </>
                )}
            </Popover>
            <PdfPreview open={src !== null} onClose={() => setSrc(null)} title={title} src={src} />
        </>
    );
}

/** Key/value summary tile row (totals above tables). */
export function Totals({ items }: { items: ReadonlyArray<{ label: string; value: ReactNode; tone?: 'danger' | 'success' | 'muted' }> }) {
    return (
        <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
            {items.map((i) => (
                <div key={i.label} className="rounded-[14px] bg-surface-2 px-3.5 py-2.5">
                    <dt className="text-[12px] text-ink-3">{i.label}</dt>
                    <dd className={cn('text-[17px] font-semibold', i.tone === 'danger' && 'text-danger', i.tone === 'success' && 'text-success', i.tone === 'muted' && 'text-ink-2')}>{i.value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** Plain responsive table (scrolls sideways on phones) for fixed small lists. */
export function SimpleTable({ head, children, foot, className }: { head: ReactNode; children: ReactNode; foot?: ReactNode; className?: string }) {
    return (
        <div className={cn('-mx-1 overflow-x-auto px-1', className)}>
            <table className="w-full min-w-[34rem] border-separate border-spacing-0 text-[13.5px]">
                <thead className="text-start text-[12px] text-ink-3 [&_th]:border-b [&_th]:border-line [&_th]:px-2.5 [&_th]:py-2 [&_th]:text-start [&_th]:font-medium">{head}</thead>
                <tbody className="[&_td]:border-b [&_td]:border-line/60 [&_td]:px-2.5 [&_td]:py-2 [&_td]:align-top">{children}</tbody>
                {foot ? <tfoot className="font-semibold [&_td]:px-2.5 [&_td]:py-2">{foot}</tfoot> : null}
            </table>
        </div>
    );
}
