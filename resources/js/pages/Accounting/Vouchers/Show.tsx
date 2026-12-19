import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Paperclip, Printer, Undo2 } from 'lucide-react';
import { Badge, Button, Card, DescriptionList, useConfirm } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import { Amount, voucherLabel, type Can } from '@/components/accounting/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Line { code: string | null; account: string | null; description: string | null; debit: string; credit: string }
interface Voucher {
    number: string; date: string; type: string; doc: string | null; type_name: string; reference: string | null; description: string | null; branch: string | null; origin: 'manual' | 'fees';
    amount: string; amount_words: string; lines: Line[]; created_by: string | null; posted_at: string | null; reversed_by: string | null; reverses: string | null;
    can_reverse: boolean; source: { type: 'invoice' | 'payment' | 'refund'; id: string } | null; attachments: { id: number; name: string; size: number }[];
}
interface Props { voucher: Voucher; can: Can; selection: string }

export default function VoucherShow({ voucher: v, can, selection }: Props) {
    const { t } = useT();
    const confirm = useConfirm();
    const [preview, setPreview] = useState(false);
    const q = selection ? `?branch=${selection}` : '';
    const sourceHref = v.source?.type === 'invoice' ? `/invoices/${v.source.id}` : v.source?.type === 'payment' ? `/payments/${v.source.id}` : null;

    const reverse = async () => {
        const r = await confirm({ title: t('accounting.reverse.title', { n: v.number }), description: t('accounting.reverse.body'), danger: true, confirmLabel: t('accounting.reverse'), reason: { label: t('accounting.reverse.reason'), required: true, minLength: 3 } });
        if (r.confirmed) router.post(`/accounting/vouchers/${v.number}/reverse${q}`, { reason: r.reason });
    };

    return (
        <AppLayout
            title={`${t('accounting.voucher')} ${v.number}`}
            subtitle={[voucherLabel(t, v), v.branch].filter(Boolean).join(' · ')}
            backHref={`/accounting/vouchers${q}`}
            actions={
                <div className="flex gap-2">
                    <Button icon={<Printer className="size-4" aria-hidden />} onClick={() => setPreview(true)} data-testid="voucher-pdf">{t('accounting.print')}</Button>
                    {can.reverse && v.can_reverse ? <Button variant="danger-ghost" icon={<Undo2 className="size-4" aria-hidden />} onClick={() => void reverse()} data-testid="voucher-reverse">{t('accounting.reverse')}</Button> : null}
                </div>
            }
        >
            <div className="flex flex-col gap-5">
                <Card>
                    <div className="mb-4 flex flex-wrap items-center gap-2">
                        <Badge tone={v.origin === 'fees' ? 'info' : 'neutral'}>{v.origin === 'fees' ? t('accounting.origin.fees') : t('accounting.origin.manual')}</Badge>
                        {v.reversed_by ? <Badge tone="danger">{t('accounting.reversed')}</Badge> : null}
                        {v.reverses ? <Badge tone="warning">{t('accounting.reversal')}</Badge> : null}
                        <span className="ms-auto text-[22px] font-semibold"><Amount value={v.amount} strong /></span>
                    </div>
                    <DescriptionList items={[
                        { label: t('accounting.col.date'), value: formatDate(v.date) },
                        { label: t('accounting.col.description'), value: v.description },
                        ...(v.reference ? [{ label: t('accounting.reference'), value: <span className="ltr-iso" dir="ltr">{v.reference}</span> }] : []),
                        ...(v.created_by ? [{ label: t('accounting.createdBy'), value: v.created_by }] : []),
                        ...(v.reversed_by ? [{ label: t('accounting.reversedBy'), value: <a className="text-accent ltr-iso" dir="ltr" href={`/accounting/vouchers/${v.reversed_by}${q}`}>{v.reversed_by}</a> }] : []),
                        ...(v.reverses ? [{ label: t('accounting.reverses'), value: <a className="text-accent ltr-iso" dir="ltr" href={`/accounting/vouchers/${v.reverses}${q}`}>{v.reverses}</a> }] : []),
                        ...(v.source ? [{ label: t('accounting.source'), value: sourceHref ? <a className="text-accent" href={sourceHref}>{t(`accounting.source.${v.source.type}`)}</a> : t(`accounting.source.${v.source.type}`) }] : []),
                    ]} />
                </Card>

                <Card flush className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[560px] text-[13px]" data-testid="voucher-lines">
                            <thead className="bg-surface-2 text-ink-3">
                                <tr>
                                    <th className="px-4 py-2 text-start font-medium sm:px-6">{t('accounting.col.account')}</th>
                                    <th className="px-3 py-2 text-start font-medium">{t('accounting.field.narration')}</th>
                                    <th className="px-3 py-2 text-end font-medium">{t('accounting.col.debit')}</th>
                                    <th className="px-4 py-2 text-end font-medium sm:px-6">{t('accounting.col.credit')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {v.lines.map((l, i) => (
                                    <tr key={i}>
                                        <td className="px-4 py-2.5 sm:px-6"><span className="ltr-iso me-2 text-ink-3" dir="ltr">{l.code}</span><span className="font-medium text-ink">{l.account}</span></td>
                                        <td className="px-3 py-2.5 text-ink-2">{l.description}</td>
                                        <td className="px-3 py-2.5 text-end">{Number(l.debit) ? <Amount value={l.debit} /> : ''}</td>
                                        <td className="px-4 py-2.5 text-end sm:px-6">{Number(l.credit) ? <Amount value={l.credit} /> : ''}</td>
                                    </tr>
                                ))}
                                <tr className="bg-surface-2 font-semibold">
                                    <td className="px-4 py-2.5 sm:px-6" colSpan={2}>{t('accounting.total')}</td>
                                    <td className="px-3 py-2.5 text-end"><Amount value={v.amount} strong /></td>
                                    <td className="px-4 py-2.5 text-end sm:px-6"><Amount value={v.amount} strong /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p className="border-t border-line px-4 py-3 text-[13px] text-ink-2 sm:px-6"><span className="text-ink-3">{t('accounting.inWords')}: </span><span dir="ltr">{v.amount_words}</span></p>
                </Card>

                {v.attachments.length > 0 ? (
                    <Card>
                        <h3 className="mb-2 text-[15px] font-semibold">{t('accounting.attachments')}</h3>
                        <ul className="flex flex-col gap-1">
                            {v.attachments.map((a) => (
                                <li key={a.id}><a className="inline-flex items-center gap-2 text-accent" href={`/accounting/vouchers/${v.number}/attachments/${a.id}${q}`} target="_blank" rel="noreferrer"><Paperclip className="size-4" aria-hidden />{a.name}</a></li>
                            ))}
                        </ul>
                    </Card>
                ) : null}

                {v.origin === 'fees' ? <p className="text-[13px] text-ink-3">{t('accounting.feeNote')}</p> : null}
            </div>
            <PdfPreview open={preview} onClose={() => setPreview(false)} title={`${t('accounting.voucher')} ${v.number}`} src={`/accounting/vouchers/${v.number}/pdf${q}`} downloadName={`voucher-${v.number}.pdf`} />
        </AppLayout>
    );
}
