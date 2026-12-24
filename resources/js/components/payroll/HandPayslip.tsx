import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, RotateCcw, X } from 'lucide-react';
import { MoneyInput } from '@/components/form';
import { typeName, type ItemType } from '@/components/payroll/ItemTypes';
import { EARNING_KINDS, itemLabel, itemName } from '@/components/payroll/parts';
import { Button, IconButton, Input, Modal, Select } from '@/components/ui';
import { cn } from '@/lib/cn';
import { formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';

export interface HandItem { id: string; kind: string; label: string; amount: string; auto_amount: string | null }
export interface HandLine { id: string; name: string; by_hand: boolean; hand_reason: string | null; share_auto: string; advances: { id: string; label: string }[]; items: HandItem[] }
interface Draft { key: string; id: string | null; kind: string; label: string; amount: string; auto: string | null; name: string; advance: string }

const NEW_KINDS = ['base', 'share', 'allowance', 'bonus', 'deduction', 'retention', 'release', 'advance'] as const;
let uid = 0;

/** One person's payslip typed by hand: starts from the calculated lines, every change keeps the calculated amount beside it. */
export function HandPayslipModal({ runId, line, types, onClose }: { runId: string; line: HandLine; types: ItemType[]; onClose: () => void }) {
    const { t, locale } = useT();
    const [rows, setRows] = useState<Draft[]>(() => line.items.map((i) => ({ key: i.id, id: i.id, kind: i.kind, label: i.label, amount: i.amount, auto: line.by_hand ? i.auto_amount : i.amount, name: '', advance: '' })));
    const [reason, setReason] = useState(line.hand_reason ?? '');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (key: string, p: Partial<Draft>) => setRows((c) => c.map((r) => (r.key === key ? { ...r, ...p } : r)));
    const earning = (k: string) => (EARNING_KINDS as readonly string[]).includes(k);
    const net = rows.reduce((s, r) => s + (earning(r.kind) ? 1 : -1) * Math.round((Number(r.amount) || 0) * 100), 0) / 100;
    const share = rows.filter((r) => r.kind === 'share').reduce((s, r) => s + (Number(r.amount) || 0), 0);
    const kinds = NEW_KINDS.filter((k) => k !== 'advance' || line.advances.length > 0);

    const save = () => {
        setBusy(true);
        router.post(`/payroll/runs/${runId}/lines/${line.id}/hand`, {
            reason, items: rows.map((r) => ({ id: r.id, kind: r.kind, name: r.name || null, amount: r.amount || '0', advance_id: r.kind === 'advance' && !r.id ? r.advance || line.advances[0]?.id : null })),
        }, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false) });
    };

    return (
        <Modal open onClose={onClose} size="lg" title={t('payroll.hand.title', { name: line.name })} description={t('payroll.hand.hint')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 3} onClick={save}>{t('common.save')}</Button></>}>
            <div className="flex flex-col gap-3">
                <ul className="flex flex-col divide-y divide-line/60">
                    {rows.map((r, i) => (
                        <li key={r.key} className="flex flex-wrap items-end gap-3 py-3">
                            <div className={cn('min-w-0 flex-1 basis-52', r.auto !== null && !Number(r.amount) && 'text-ink-3 line-through')}>
                                {r.id ? <><span className="block text-[12px] text-ink-3">{itemLabel(t, r.kind)}</span><span className="text-[14px]">{itemName(t, locale, r.kind, r.label)}</span></> : (
                                    <div className="grid grid-cols-2 gap-2">
                                        <Select label={t('payroll.adjust.kind')} value={r.kind} onChange={(e) => set(r.key, { kind: e.target.value, name: '' })} options={kinds.map((k) => ({ value: k, label: itemLabel(t, k) }))} error={errors[`items.${i}.kind`]} />
                                        {r.kind === 'advance' ? <Select label={t('payroll.advance')} value={r.advance || line.advances[0]?.id} onChange={(e) => set(r.key, { advance: e.target.value })} options={line.advances.map((a) => ({ value: a.id, label: a.label }))} />
                                            : ['allowance', 'bonus', 'deduction'].includes(r.kind) ? <Select label={t('payroll.types.name')} value={r.name} onChange={(e) => set(r.key, { name: e.target.value })}
                                                options={[{ value: '', label: itemLabel(t, r.kind) }, ...types.filter((x) => x.is_active && x.direction === (r.kind === 'deduction' ? 'deduction' : 'earning')).map((x) => ({ value: x.name, label: typeName(x, locale) }))]} /> : null}
                                    </div>
                                )}
                                {r.auto !== null && Number(r.auto) !== (Number(r.amount) || 0) ? <span className="block text-[12.5px] text-warning no-underline">{t('payroll.hand.was', { amount: formatMoney(r.auto) })}</span> : null}
                            </div>
                            <div className="w-36"><MoneyInput label={`${earning(r.kind) ? '+' : '−'} ${t('payroll.rule.amount')}`} value={r.amount} onChange={(v) => set(r.key, { amount: v })} error={errors[`items.${i}.amount`]} /></div>
                            {r.auto !== null && Number(r.auto) !== (Number(r.amount) || 0)
                                ? <IconButton label={t('payroll.hand.restore')} icon={<RotateCcw className="size-4" aria-hidden />} onClick={() => set(r.key, { amount: r.auto ?? '0' })} />
                                : <IconButton label={t('common.remove')} icon={<X className="size-4" aria-hidden />} onClick={() => (r.auto === null ? setRows((c) => c.filter((x) => x.key !== r.key)) : set(r.key, { amount: '0' }))} />}
                        </li>
                    ))}
                </ul>
                <div><Button size="sm" variant="secondary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setRows((c) => [...c, { key: `new${++uid}`, id: null, kind: 'bonus', label: '', amount: '', auto: null, name: '', advance: '' }])}>{t('payroll.hand.add')}</Button></div>
                {Number(line.share_auto) > 0 ? (
                    <p className="rounded-[14px] bg-surface-2 px-4 py-2.5 text-[13px] text-ink-2">
                        {t('payroll.hand.fees', { auto: formatMoney(line.share_auto), hand: formatMoney(share) })}
                    </p>
                ) : null}
                <Input label={t('payroll.hand.reason')} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} />
                <p className="flex items-baseline justify-between rounded-[14px] bg-surface-2 px-4 py-3 font-semibold"><span>{t('payroll.net')}</span><span className={cn('text-[18px] tabular-nums', net < 0 && 'text-danger')}>{formatMoney(net)}</span></p>
            </div>
        </Modal>
    );
}
