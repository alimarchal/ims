import { formatDate, formatMoney, formatNumber, formatPhone } from '@/lib/format';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';

export type FieldType = 'text' | 'number' | 'money' | 'date' | 'enum' | 'bool';
export interface Field { key: string; label: { en: string; ur: string }; type: FieldType; options?: string[] }
export interface OutColumn { key: string; label: { en: string; ur: string }; type: FieldType }
export interface Filter { field: string; op: string; value: unknown }
export interface Definition {
    source: string;
    columns: string[];
    filters: Filter[];
    group: { field: string; grain?: 'day' | 'month' | 'year' }[];
    aggregates: { fn: string; field?: string }[];
    sort: { key: string | null; dir: 'asc' | 'desc' };
}
export interface Result { rows: Record<string, unknown>[]; total: number; page: number; per_page: number; totals: Record<string, unknown> }

const numeric = (t: FieldType) => t === 'number' || t === 'money';

export function cellText(v: unknown, type: FieldType, key = ''): string {
    if (v === null || v === undefined || v === '') return '—';
    if (key === 'phone' && typeof v === 'string') return formatPhone(v);
    if (type === 'enum' && typeof v === 'string') return (v.charAt(0).toUpperCase() + v.slice(1)).replace(/_/g, ' ');
    if (type === 'money') return formatMoney(String(v));
    if (type === 'number') return formatNumber(Number(v), Number(v) % 1 ? 1 : 0);
    if (type === 'date' && typeof v === 'string' && /^\d{4}-\d{2}-\d{2}/.test(v)) return formatDate(v.slice(0, 10));
    if (type === 'bool') return v ? '✓' : '—';
    return String(v);
}

/** The result grid shared by the designer preview and the run page: sticky header, numbers right-aligned, totals row. */
export function ResultTable({ columns, result, onSort, sort }: { columns: OutColumn[]; result: Result; onSort?: (key: string) => void; sort?: Definition['sort'] }) {
    const { t, pick } = useT();
    if (result.rows.length === 0) return <p className="p-6 text-center text-[13px] text-ink-3">{t('reporting.builder.noRows')}</p>;
    const hasTotals = Object.keys(result.totals ?? {}).length > 0;
    return (
        <div className="overflow-auto">
            <table className="w-full text-[13px]" data-testid="builder-table">
                <thead className="sticky top-0 z-10 bg-surface text-[12px] text-ink-3">
                    <tr className="border-b border-line">
                        {columns.map((c) => (
                            <th key={c.key} scope="col" className={cn('px-3 py-2 font-medium whitespace-nowrap first:ps-4 last:pe-4', numeric(c.type) ? 'text-end' : 'text-start')}
                                aria-sort={sort?.key === c.key ? (sort.dir === 'asc' ? 'ascending' : 'descending') : undefined}>
                                {onSort ? <button type="button" className="hover:text-ink" onClick={() => onSort(c.key)}>{pick(c.label)}{sort?.key === c.key ? (sort.dir === 'asc' ? ' ↑' : ' ↓') : ''}</button> : pick(c.label)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {result.rows.map((r, i) => (
                        <tr key={i} className="border-b border-line/70 even:bg-active/30">
                            {columns.map((c) => <td key={c.key} className={cn('px-3 py-1.5 first:ps-4 last:pe-4', numeric(c.type) ? 'text-end tabular-nums' : 'text-start')}>{cellText(r[c.key], c.type, c.key)}</td>)}
                        </tr>
                    ))}
                </tbody>
                {hasTotals ? (
                    <tfoot>
                        <tr className="border-t-2 border-line font-semibold">
                            {columns.map((c, i) => (
                                <td key={c.key} className={cn('px-3 py-2 first:ps-4 last:pe-4', numeric(c.type) ? 'text-end tabular-nums' : 'text-start')}>
                                    {i === 0 && !(c.key in result.totals) ? t('reporting.total') : c.key in result.totals ? cellText(result.totals[c.key], c.type) : ''}
                                </td>
                            ))}
                        </tr>
                    </tfoot>
                ) : null}
            </table>
        </div>
    );
}
