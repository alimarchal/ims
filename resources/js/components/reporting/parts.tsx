import { useState, type ReactNode } from 'react';
import { ChevronLeft, ChevronRight, Download, FileText, Printer } from 'lucide-react';
import { MenuItem, MenuLabel, MenuSeparator, Popover, buttonClass } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';

/** `?view=..&filter[k]=v` from a flat map (empty values dropped). */
export function query(base: Record<string, string | undefined>, filters: Record<string, string | undefined> = {}): string {
    const p = new URLSearchParams();
    Object.entries(base).forEach(([k, v]) => v && p.set(k, v));
    Object.entries(filters).forEach(([k, v]) => v && p.set(`filter[${k}]`, v));
    return p.toString();
}

export function shiftDate(iso: string, days: number): string {
    const d = new Date(`${iso}T00:00:00`);
    d.setDate(d.getDate() + days);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** ‹ date › stepper with a native date field in the middle (Sundays are allowed: the page says "off day"). */
export function DayStepper({ value, onChange, today }: { value: string; onChange: (v: string) => void; today?: string }) {
    const { t } = useT();
    return (
        <div className="inline-flex items-center gap-1 rounded-[12px] bg-active p-0.5">
            <button type="button" className="grid size-11 place-items-center rounded-[10px] hover:bg-hover lg:size-9" onClick={() => onChange(shiftDate(value, -1))} aria-label={t('reporting.prevDay')}>
                <ChevronLeft className="size-4 rtl:rotate-180" aria-hidden />
            </button>
            <input type="date" value={value} onChange={(e) => e.target.value && onChange(e.target.value)} aria-label={t('reporting.date')}
                className="h-11 rounded-[10px] bg-surface px-2 text-[14px] tabular-nums shadow-[var(--shadow-xs)] outline-none focus-visible:ring-2 focus-visible:ring-[var(--ring)] lg:h-9" />
            <button type="button" className="grid size-11 place-items-center rounded-[10px] hover:bg-hover lg:size-9" onClick={() => onChange(shiftDate(value, 1))} aria-label={t('reporting.nextDay')}>
                <ChevronRight className="size-4 rtl:rotate-180" aria-hidden />
            </button>
            {today && today !== value ? (
                <button type="button" className="h-11 rounded-[10px] px-3 text-[13px] font-medium text-accent hover:bg-hover lg:h-9" onClick={() => onChange(today)}>{t('reporting.today')}</button>
            ) : null}
        </div>
    );
}

/** Print menu: A4 auto / portrait / landscape (+ optional extras) opening an in-app PDF preview; CSV beside it. */
export function PrintMenu({ pdfBase, csvHref, extras = [], title }: { pdfBase: string; csvHref?: string | null; extras?: { label: string; params: string }[]; title: string }) {
    const { t } = useT();
    const [src, setSrc] = useState<string | null>(null);
    const sep = pdfBase.includes('?') ? '&' : '?';
    const open = (params: string) => setSrc(`${pdfBase}${params ? sep + params : ''}`);
    return (
        <div className="flex gap-2">
            <Popover label={t('reporting.print')} role="menu" align="end" trigger={(p) => (
                <button {...p} type="button" className={buttonClass('primary')} data-testid="print-menu">
                    <Printer className="size-4" aria-hidden />
                    {t('reporting.print')}
                </button>
            )}>
                {({ close }) => (
                    <>
                        <MenuLabel>{t('reporting.printA4')}</MenuLabel>
                        <MenuItem icon={<FileText className="size-4" aria-hidden />} onClick={() => { open('orient=auto'); close(); }}>{t('reporting.orient.auto')}</MenuItem>
                        <MenuItem onClick={() => { open('orient=portrait'); close(); }}>{t('reporting.orient.portrait')}</MenuItem>
                        <MenuItem onClick={() => { open('orient=landscape'); close(); }}>{t('reporting.orient.landscape')}</MenuItem>
                        {extras.length ? <MenuSeparator /> : null}
                        {extras.map((x) => <MenuItem key={x.params} onClick={() => { open(x.params); close(); }}>{x.label}</MenuItem>)}
                    </>
                )}
            </Popover>
            {csvHref ? (
                <a href={csvHref} className={buttonClass('secondary')} data-testid="csv">
                    <Download className="size-4" aria-hidden />
                    <span className="max-sm:sr-only">CSV</span>
                </a>
            ) : null}
            <PdfPreview open={src !== null} onClose={() => setSrc(null)} title={title} src={src} />
        </div>
    );
}

/** Compact KPI chips in one row (wraps on phones). */
export function Kpis({ items }: { items: { label: string; value: ReactNode; tone?: 'danger' | 'success' | 'warning' }[] }) {
    return (
        <dl className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            {items.map((k) => (
                <div key={k.label} className="flex flex-col gap-0.5 rounded-[12px] bg-surface px-3 py-2 shadow-[var(--shadow-xs)] sm:flex-row sm:items-baseline sm:gap-2">
                    <dt className="text-[12.5px] text-ink-3">{k.label}</dt>
                    <dd className={cn('text-[17px] font-semibold tabular-nums', k.tone === 'danger' && 'text-danger', k.tone === 'success' && 'text-success', k.tone === 'warning' && 'text-warning')}>{k.value}</dd>
                </div>
            ))}
        </dl>
    );
}
