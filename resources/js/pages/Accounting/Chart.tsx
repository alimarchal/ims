import { useMemo, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { CalendarRange, Plus, Search } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Input, LinkButton, Modal, Select } from '@/components/ui';
import { Amount, ScopePicker, scopeName, type Can, type ScopeProps } from '@/components/accounting/parts';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Account { code: string; name: string; type: string | null; depth: number; is_group: boolean; is_active: boolean; control: string | null; balance: string }
interface Props extends ScopeProps { accounts: Account[]; groups: { code: string; name: string }[]; can: Can }

export default function Chart({ accounts, groups, can, ...scope }: Props) {
    const { t } = useT();
    const [q, setQ] = useState('');
    const [adding, setAdding] = useState(false);
    const form = useForm({ parent: '', name: '', code: '' });
    const rows = useMemo(() => {
        const s = q.trim().toLowerCase();
        return s === '' ? accounts : accounts.filter((a) => a.code.toLowerCase().startsWith(s) || a.name.toLowerCase().includes(s));
    }, [accounts, q]);
    const save = () => {
        form.transform((d) => ({ ...d, code: d.code || null }));
        form.post('/accounting/chart', { preserveScroll: true, onSuccess: () => { setAdding(false); form.reset(); } });
    };

    return (
        <AppLayout title={t('accounting.chart')} subtitle={scopeName(t, scope) || t('accounting.chart.subtitle')}
            actions={<div className="flex flex-wrap gap-2"><ScopePicker scope={scope} path="/accounting/chart" /><PagePrint title={t('accounting.chart')} period={scopeName(t, scope) || undefined} disabled={rows.length === 0}
                filters={[{ key: 'q', label: t('catalog.search'), type: 'text' }]} values={q ? { q } : {}} sections={() => [section(rows, [
                    { header: t('accounting.chart.name'), text: (a) => `${'· '.repeat(q ? 0 : a.depth)}${a.name}` }, { header: t('accounting.chart.code'), text: (a) => a.code },
                    { header: t('catalog.status'), text: (a) => (a.is_active ? '' : t('accounting.chart.inactive')) }, { header: t('accounting.chart.balance'), end: true, text: (a) => formatMoney(a.balance) },
                ])]} />{can.periods ? <LinkButton href="/accounting/periods" icon={<CalendarRange className="size-4" aria-hidden />}>{t('accounting.periods')}</LinkButton> : null}{can.chart ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setAdding(true)} data-testid="add-account">{t('accounting.chart.add')}</Button> : null}</div>}>
            <Card flush>
                <div className="border-b border-line p-4">
                    <Input label={t('accounting.chart.search')} hideLabel type="search" placeholder={t('accounting.chart.search')} leading={<Search className="size-4" aria-hidden />} value={q} onChange={(e) => setQ(e.target.value)} fieldClassName="lg:max-w-md" />
                </div>
                {rows.length === 0 ? <EmptyState title={t('accounting.noRows')} compact /> : (
                    <ul className="divide-y divide-line" data-testid="chart">
                        {rows.map((a) => (
                            <li key={a.code} className={cn('flex items-center gap-3 py-2.5 pe-4 sm:pe-6', a.is_group && 'bg-surface-2/60')} style={{ paddingInlineStart: `${16 + (q ? 0 : a.depth) * 18}px` }}>
                                <span className="ltr-iso w-14 shrink-0 text-[12px] text-ink-3" dir="ltr">{a.code}</span>
                                <span className={cn('min-w-0 flex-1 truncate text-[14px]', a.is_group ? 'font-semibold text-ink' : 'text-ink-2', !a.is_active && 'line-through opacity-60')}>{a.name}</span>
                                {a.control ? <Badge tone="info">{t('accounting.chart.control')}</Badge> : null}
                                {!a.is_active ? <Badge>{t('accounting.chart.inactive')}</Badge> : null}
                                <Amount value={a.balance} strong={a.is_group} className="text-[13px]" />
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
            <Modal open={adding} onClose={() => setAdding(false)} title={t('accounting.chart.add')}
                footer={<><Button variant="ghost" onClick={() => setAdding(false)}>{t('accounting.cancel')}</Button><Button variant="primary" loading={form.processing} onClick={save} data-testid="save-account">{t('accounting.chart.add')}</Button></>}>
                <div className="flex flex-col gap-4">
                    <Select label={t('accounting.chart.parent')} required placeholder={t('accounting.pickAccount')} value={form.data.parent} error={form.errors.parent}
                        options={groups.map((g) => ({ value: g.code, label: `${g.code} · ${g.name}` }))} onChange={(e) => form.setData('parent', e.target.value)} />
                    <Input label={t('accounting.chart.name')} required maxLength={120} value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <Input label={t('accounting.chart.code')} labelAside={t('accounting.optional')} hint={t('accounting.chart.codeHint')} dir="ltr" maxLength={20} value={form.data.code} error={form.errors.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
                </div>
            </Modal>
        </AppLayout>
    );
}
