import { router } from '@inertiajs/react';
import { Select } from '@/components/ui';
import { formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { cn } from '@/lib/cn';

export interface BranchOption { id: string; name: string; code: string }
export interface ScopeProps { branches: BranchOption[]; selection: string; can_consolidate: boolean }
export interface VoucherRow { number: string; date: string; type: string; reference: string | null; description: string | null; amount: string; branch: string | null; origin: 'manual' | 'fees'; doc: string | null; reversed: boolean; is_reversal: boolean }
export interface Can { entries: boolean; journal: boolean; reverse: boolean; reports: boolean; chart: boolean; periods: boolean }

/** Rs amount, 2 decimals when needed, tabular digits, negative in red. */
export function Amount({ value, className, strong, decimals }: { value: string | number | null | undefined; className?: string; strong?: boolean; decimals?: 0 | 2 }) {
    const n = Number(value ?? 0);
    return <span className={cn('ltr-iso tabular-nums whitespace-nowrap', n < 0 && 'text-danger', strong && 'font-semibold text-ink', className)} dir="ltr">{formatMoney(decimals === 0 ? Math.round(n) : (value ?? 0), { decimals: decimals ?? 'auto' })}</span>;
}

/** Branch options for selects: "All branches" first for head office. */
export function scopeOptions(t: (k: MessageKey) => string, scope: ScopeProps) {
    return [...(scope.can_consolidate ? [{ value: 'all', label: t('accounting.scope.all') }] : []), ...scope.branches.map((b) => ({ value: b.id, label: b.name }))];
}

/** Branch selector for pages that are not DataLists (home, chart). Hidden when the user has one branch only. */
export function ScopePicker({ scope, path }: { scope: ScopeProps; path: string }) {
    const { t } = useT();
    const options = scopeOptions(t, scope);
    if (options.length < 2) return null;
    return (
        <Select
            label={t('accounting.scope')} hideLabel value={scope.selection} options={options} fieldClassName="min-w-[200px]" data-testid="scope-picker"
            onChange={(e) => router.get(path, { branch: e.target.value }, { preserveScroll: true })}
        />
    );
}

export function scopeName(t: (k: MessageKey) => string, scope: ScopeProps): string {
    return scope.selection === 'all' ? t('accounting.scope.all') : (scope.branches.find((b) => b.id === scope.selection)?.name ?? '');
}

/** Label of a voucher: the fee document kind for billing postings, else the voucher type. */
export function voucherLabel(t: (k: MessageKey) => string, v: { type: string; doc?: string | null }): string {
    return v.doc && ['receipt', 'invoice', 'credit_note', 'refund'].includes(v.doc) ? t(`accounting.doc.${v.doc}` as MessageKey) : t(typeKey(v.type));
}

export const typeKey = (type: string) => (`accounting.type.${['CRV', 'BRV', 'CPV', 'BPV', 'JV'].includes(type) ? type : 'JV'}`) as MessageKey;
