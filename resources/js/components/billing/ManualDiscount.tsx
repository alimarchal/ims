import { MoneyInput, PercentInput } from '@/components/form';
import { Button, Card, SegmentedControl } from '@/components/ui';
import { formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';

export interface ManualDiscountValue { type: 'percent' | 'flat'; value: string; scope: 'course' | 'plan' }
export const NO_DISCOUNT: ManualDiscountValue = { type: 'percent', value: '', scope: 'plan' };
export const hasManual = (m: ManualDiscountValue) => Number(m.value) > 0;

const QUICK = [5, 10, 15, 20, 25, 50];

/** A discount typed at the desk: percent of every fee, or rupees off every course / once over the whole plan. The planner computes it. */
export function ManualDiscount({ value: m, onChange, maxPercent, allowed, given, error }: {
    value: ManualDiscountValue; onChange: (m: ManualDiscountValue) => void; maxPercent: number; allowed: boolean;
    /** What the current plan really gives (Rs), null while unknown. */
    given: string | null; error?: string;
}) {
    const { t } = useT();
    const capped = m.type === 'percent' && Number(m.value) > maxPercent ? t('billing.manual.max', { n: maxPercent }) : undefined;
    return (
        <Card className="flex h-fit flex-col gap-3" data-testid="manual-discount">
            <div>
                <h3 className="text-[15px] font-semibold">{t('billing.manual')}</h3>
                <p className="text-[13px] text-ink-3">{allowed ? t('billing.manual.hint') : t('billing.manual.noPermission')}</p>
            </div>
            {allowed ? (
                <>
                    <SegmentedControl label={t('billing.manual.kind')} value={m.type} onChange={(type) => onChange({ ...m, type, value: '' })} className="self-start"
                        options={[{ value: 'percent', label: t('billing.manual.percent') }, { value: 'flat', label: t('billing.manual.flat') }]} />
                    {m.type === 'percent' ? (
                        <>
                            <PercentInput label={t('billing.manual.percentLabel')} value={m.value} onChange={(value) => onChange({ ...m, value })} error={capped ?? error} />
                            <div className="flex flex-wrap gap-1.5">
                                {QUICK.filter((q) => q <= maxPercent).map((q) => (
                                    <Button key={q} size="sm" variant={Number(m.value) === q ? 'primary' : 'tinted'} aria-pressed={Number(m.value) === q}
                                        onClick={() => onChange({ ...m, value: Number(m.value) === q ? '' : String(q) })}>{q}%</Button>
                                ))}
                            </div>
                        </>
                    ) : (
                        <>
                            <MoneyInput label={t('billing.manual.flatLabel')} value={m.value} onChange={(value) => onChange({ ...m, value })} error={error} />
                            <SegmentedControl label={t('billing.manual.scope')} value={m.scope} onChange={(scope) => onChange({ ...m, scope })} className="self-start"
                                options={[{ value: 'plan', label: t('billing.manual.scopePlan') }, { value: 'course', label: t('billing.manual.scopeCourse') }]} />
                        </>
                    )}
                    {hasManual(m) && given !== null && !error && !capped ? (
                        <p className="text-[13px] text-ink-2" aria-live="polite">{t('billing.manual.given', { amount: formatMoney(given, { decimals: 'auto' }) })}</p>
                    ) : null}
                </>
            ) : null}
        </Card>
    );
}
