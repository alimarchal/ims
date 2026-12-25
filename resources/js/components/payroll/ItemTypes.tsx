import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button, Input, Modal, SegmentedControl, Switch } from '@/components/ui';
import { useT } from '@/lib/i18n';

export interface ItemType { id: string; direction: 'earning' | 'deduction'; name: string; name_ur: string | null; is_active: boolean }

export const typeName = (x: ItemType, locale: string) => (locale === 'ur' && x.name_ur ? x.name_ur : x.name);

/** The institute's own names of earnings and deductions: add, rename, switch off (never deleted; payslips keep the old name). */
export function ItemTypesModal({ types, onClose }: { types: ItemType[]; onClose: () => void }) {
    const { t } = useT();
    const [direction, setDirection] = useState<'earning' | 'deduction'>('earning');
    const [name, setName] = useState('');
    const [ur, setUr] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const opts = { preserveScroll: true, preserveState: true, onError: (e: Record<string, string>) => setErrors(e) };
    const add = () => router.post('/payroll/item-types', { direction, name, name_ur: ur || null }, { ...opts, onSuccess: () => { setName(''); setUr(''); setErrors({}); } });
    const put = (x: ItemType, p: Partial<ItemType>) => {
        const next = { ...x, ...p };
        if (next.name.trim() === '' || (next.name === x.name && next.name_ur === x.name_ur && next.is_active === x.is_active)) return;
        router.put(`/payroll/item-types/${x.id}`, { name: next.name, name_ur: next.name_ur || null, is_active: next.is_active }, opts);
    };
    return (
        <Modal open onClose={onClose} size="lg" title={t('payroll.types.title')} description={t('payroll.types.hint')} footer={<Button variant="primary" onClick={onClose}>{t('common.close')}</Button>}>
            <div className="flex flex-col gap-4">
                <SegmentedControl label={t('payroll.adjust.kind')} value={direction} onChange={setDirection} options={[{ value: 'earning', label: t('payroll.earnings') }, { value: 'deduction', label: t('payroll.deductions') }]} />
                <ul className="flex flex-col gap-2">
                    {types.filter((x) => x.direction === direction).map((x) => (
                        <li key={x.id} className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-center gap-2">
                            <Input label={t('payroll.types.name')} hideLabel defaultValue={x.name} maxLength={80} onBlur={(e) => put(x, { name: e.target.value.trim() })} />
                            <Input label={t('payroll.types.nameUr')} hideLabel dir="rtl" defaultValue={x.name_ur ?? ''} maxLength={80} onBlur={(e) => put(x, { name_ur: e.target.value.trim() || null })} />
                            <Switch label={x.name} hideLabel checked={x.is_active} onChange={(v) => put(x, { is_active: v })} />
                        </li>
                    ))}
                </ul>
                <div className="grid gap-3 rounded-2xl bg-surface-2 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
                    <Input label={t('payroll.types.name')} value={name} maxLength={80} onChange={(e) => setName(e.target.value)} error={errors.name} />
                    <Input label={t('payroll.types.nameUr')} dir="rtl" value={ur} maxLength={80} onChange={(e) => setUr(e.target.value)} />
                    <Button variant="secondary" icon={<Plus className="size-4" aria-hidden />} disabled={!name.trim()} onClick={add}>{t('payroll.types.add')}</Button>
                </div>
            </div>
        </Modal>
    );
}
