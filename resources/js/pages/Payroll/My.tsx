import { useState } from 'react';
import { FileText } from 'lucide-react';
import { DateText, Money, SimpleTable, periodName } from '@/components/payroll/parts';
import { PdfPreview } from '@/components/print';
import { Button, Card, EmptyState } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Slip { id: string; number: string; starts_on: string; ends_on: string; branch: string; earnings: string; deductions: string; retention: string; recovery: string; net: string; paid_on: string | null; paid_method: string | null }
interface Props { payslips: Slip[]; has_profile: boolean; security_held: string }

export default function MyPayslips({ payslips, has_profile, security_held }: Props) {
    const { t, locale } = useT();
    const [src, setSrc] = useState<string | null>(null);
    return (
        <AppLayout title={t('payroll.my.title')} subtitle={t('payroll.my.subtitle')}>
            {!has_profile ? <EmptyState icon={FileText} title={t('payroll.my.noProfile')} /> : (
                <div className="flex flex-col gap-3">
                    {Number(security_held) > 0 ? <p className="rounded-[14px] bg-surface-2 px-4 py-2.5 text-[14px]">{t('payroll.my.security', { amount: formatMoney(security_held) })}</p> : null}
                    <Card>
                        {payslips.length === 0 ? <EmptyState compact title={t('payroll.my.none')} /> : (
                            <SimpleTable head={<tr><th>{t('payroll.month')}</th><th className="!text-end max-md:hidden">{t('payroll.earnings')}</th><th className="!text-end max-md:hidden">{t('payroll.cuts')}</th><th className="!text-end">{t('payroll.net')}</th><th className="max-md:hidden">{t('payroll.paid')}</th><th /></tr>}>
                                {payslips.map((s) => (
                                    <tr key={s.id}>
                                        <td><span className="font-medium">{periodName(s.starts_on, s.ends_on, locale)}</span><span className="block text-[11.5px] text-ink-3">{s.branch}</span></td>
                                        <td className="text-end max-md:hidden"><Money value={s.earnings} /></td>
                                        <td className="text-end max-md:hidden"><Money value={Number(s.deductions) + Number(s.retention) + Number(s.recovery)} /></td>
                                        <td className="text-end"><Money value={s.net} strong /></td>
                                        <td className="max-md:hidden">{s.paid_on ? <DateText value={s.paid_on} /> : <span className="text-ink-3">{t('payroll.unpaid')}</span>}</td>
                                        <td className="text-end whitespace-nowrap">
                                            <Button size="sm" variant="ghost" onClick={() => setSrc(`/payroll/my/${s.id}/pdf`)}>{t('payroll.payslip')}</Button>
                                            <Button size="sm" variant="ghost" onClick={() => setSrc(`/payroll/my/${s.id}/pdf?lang=ur`)}>اردو</Button>
                                        </td>
                                    </tr>
                                ))}
                            </SimpleTable>
                        )}
                    </Card>
                </div>
            )}
            <PdfPreview open={src !== null} onClose={() => setSrc(null)} title={t('payroll.payslip')} src={src} />
        </AppLayout>
    );
}
