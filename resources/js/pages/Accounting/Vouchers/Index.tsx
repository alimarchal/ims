import { ArrowDownLeft, ArrowUpRight } from 'lucide-react';
import { Badge, LinkButton } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Amount, scopeName, scopeOptions, typeKey, voucherLabel, type Can, type ScopeProps, type VoucherRow } from '@/components/accounting/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Props extends ScopeProps { vouchers: { data: VoucherRow[]; meta: PageMeta }; can: Can }

export default function VouchersIndex({ vouchers, can, ...scope }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['vouchers', 'filters', 'selection'] });
    const branchOptions = scopeOptions(t, scope);
    const filters: FilterDef[] = [
        ...(branchOptions.length > 1 ? [{ key: 'branch', label: t('accounting.scope'), type: 'select' as const, options: branchOptions }] : []),
        { key: 'q', label: t('billing.search'), type: 'text' },
        { key: 'period', label: t('accounting.filter.period'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
        { key: 'type', label: t('accounting.col.type'), type: 'select', options: (['CRV', 'BRV', 'CPV', 'BPV', 'JV'] as const).map((v) => ({ value: v, label: t(typeKey(v)) })) },
        { key: 'origin', label: t('accounting.col.origin'), type: 'select', options: [{ value: 'manual', label: t('accounting.origin.manual') }, { value: 'fees', label: t('accounting.origin.fees') }] },
    ];
    const columns: DataListColumn<VoucherRow>[] = [
        { key: 'number', header: t('accounting.col.number'), required: true, card: 'title', cell: (v) => <span className="ltr-iso font-medium text-ink" dir="ltr">{v.number}</span>, value: (v) => v.number },
        { key: 'date', header: t('accounting.col.date'), card: 'subtitle', cell: (v) => formatDate(v.date), value: (v) => v.date },
        { key: 'type', header: t('accounting.col.type'), cell: (v) => (
            <span className="flex flex-wrap gap-1">
                <Badge tone={v.origin === 'fees' ? 'info' : 'neutral'}>{voucherLabel(t, v)}</Badge>
                {v.reversed ? <Badge tone="danger">{t('accounting.reversed')}</Badge> : null}
                {v.is_reversal ? <Badge tone="warning">{t('accounting.reversal')}</Badge> : null}
            </span>
        ), value: (v) => v.type },
        { key: 'description', header: t('accounting.col.description'), wrap: true, cell: (v) => <span className="line-clamp-2">{v.description}</span>, value: (v) => v.description },
        { key: 'branch', header: t('accounting.col.branch'), show: 'lg', cell: (v) => v.branch ?? '—', value: (v) => v.branch },
        { key: 'amount', header: t('accounting.col.amount'), align: 'end', card: 'badge', cell: (v) => <Amount value={v.amount} strong />, value: (v) => v.amount, total: (v) => v.amount },
    ];

    return (
        <AppLayout title={t('accounting.vouchers')} subtitle={scopeName(t, scope) || t('accounting.vouchers.subtitle')}
            actions={can.entries ? (
                <div className="flex gap-2">
                    <LinkButton href="/accounting/money-in/create" variant="primary" icon={<ArrowDownLeft className="size-4" aria-hidden />}>{t('accounting.moneyIn')}</LinkButton>
                    <LinkButton href="/accounting/money-out/create" icon={<ArrowUpRight className="size-4" aria-hidden />}>{t('accounting.moneyOut')}</LinkButton>
                </div>
            ) : undefined}>
            <DataList<VoucherRow>
                id="accounting-vouchers" title={t('accounting.vouchers')} list={list} rows={vouchers.data} meta={vouchers.meta} rowKey={(v) => v.number}
                columns={columns} filters={filters} searchKey="q" searchPlaceholder={t('accounting.vouchers.search')}
                rowHref={(v) => `/accounting/vouchers/${v.number}`} emptyTitle={t('accounting.vouchers.empty')}
            />
        </AppLayout>
    );
}
