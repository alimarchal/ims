import { router } from '@inertiajs/react';
import { DateInput } from '@/components/form';
import { PrintButton } from '@/components/print/PrintButton';
import { PrintHeader } from '@/components/print/PrintHeader';
import { Card } from '@/components/ui';
import { Money, nm } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Nx { from: string; amount: string }
interface Pace { id: string; name: string; name_ur: string | null; hours: string }
interface Props {
    list: {
        date: string; paces: Pace[];
        general: { name: string; name_ur: string | null; amount: string; next: Nx | null }[];
        courses: { name: string; name_ur: string | null; code: string; hours: number; prices: Record<string, { amount: string; next: Nx | null }> }[];
        programs: { name: string; name_ur: string | null; code: string; courses: number; duration_months: number | null; charges: { name: string; name_ur: string | null; amount: string }[]; tuition_total: Record<string, string> }[];
    };
}

const th = 'border-b border-line px-3 py-2 text-start text-[12px] font-semibold uppercase tracking-wide text-ink-3 print:border-black print:text-black';
const td = 'border-b border-line px-3 py-2 text-[14px] print:border-gray-400 print:py-1 print:text-[9pt]';

export default function PriceList({ list }: Props) {
    const { t, isRtl } = useT();
    const title = t('catalog.price.title');

    return (
        <AppLayout title={title} subtitle={t('catalog.price.asOf', { date: formatDate(list.date) })} wide
            actions={<><span className="w-44 max-sm:w-full"><DateInput label={t('catalog.price.date')} hideLabel value={list.date} onChange={(v) => v && router.get('/fees/price-list', { date: v }, { preserveState: true, replace: true })} /></span><PrintButton title={title} scoped /></>}>
            <div className="print-scope">
                <div className="print-only"><PrintHeader title={`${title} — ${formatDate(list.date)}`} /></div>

                {list.general.length ? (
                    <Card flush className="mb-5 overflow-hidden print:shadow-none">
                        <h2 className="px-4 pt-4 text-[16px] font-semibold text-ink sm:px-5 print:px-0">{t('catalog.price.general')}</h2>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[280px]">
                                <thead><tr><th className={th}>{t('catalog.price.item')}</th><th className={`${th} text-end`}>{t('catalog.rate.amount')}</th></tr></thead>
                                <tbody>{list.general.map((g) => (
                                    <tr key={g.name}>
                                        <td className={td}>{nm(g, isRtl)}</td>
                                        <td className={`${td} text-end font-medium`}><Money value={g.amount} />{g.next ? <span className="block text-[11px] font-normal text-ink-3">{t('catalog.price.from', { date: formatDate(g.next.from), amount: Number(g.next.amount).toLocaleString('en-US') })}</span> : null}</td>
                                    </tr>
                                ))}</tbody>
                            </table>
                        </div>
                    </Card>
                ) : null}

                <Card flush className="mb-5 overflow-hidden print:shadow-none">
                    <h2 className="px-4 pt-4 text-[16px] font-semibold text-ink sm:px-5 print:px-0">{t('catalog.price.courses')}</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[480px]">
                            <thead><tr>
                                <th className={th}>{t('catalog.course.name')}</th>
                                <th className={`${th} text-end`}>{t('catalog.course.hours')}</th>
                                {list.paces.map((p) => <th key={p.id} className={`${th} text-end`}>{nm(p, isRtl)}<span className="block text-[10px] font-normal normal-case">{t('catalog.price.hrs', { n: Number(p.hours) })}</span></th>)}
                            </tr></thead>
                            <tbody>{list.courses.map((c) => (
                                <tr key={c.code}>
                                    <td className={`${td} font-medium`}>{nm(c, isRtl)}</td>
                                    <td className={`${td} text-end tabular-nums`}>{c.hours}</td>
                                    {list.paces.map((p) => {
                                        const price = c.prices[p.id];
                                        return <td key={p.id} className={`${td} text-end`}>{price ? <><Money value={price.amount} />{price.next ? <span className="block text-[11px] text-ink-3">{t('catalog.price.from', { date: formatDate(price.next.from), amount: Number(price.next.amount).toLocaleString('en-US') })}</span> : null}</> : '—'}</td>;
                                    })}
                                </tr>
                            ))}</tbody>
                        </table>
                    </div>
                </Card>

                {list.programs.length ? (
                    <Card flush className="overflow-hidden print:shadow-none">
                        <h2 className="px-4 pt-4 text-[16px] font-semibold text-ink sm:px-5 print:px-0">{t('catalog.price.programs')}</h2>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[480px]">
                                <thead><tr>
                                    <th className={th}>{t('catalog.program.name')}</th>
                                    <th className={`${th} text-end`}>{t('catalog.program.courses')}</th>
                                    {list.paces.map((p) => <th key={p.id} className={`${th} text-end`}>{nm(p, isRtl)}</th>)}
                                    <th className={th}>{t('catalog.price.extras')}</th>
                                </tr></thead>
                                <tbody>{list.programs.map((p) => (
                                    <tr key={p.code}>
                                        <td className={`${td} font-medium`}>{nm(p, isRtl)}</td>
                                        <td className={`${td} text-end tabular-nums`}>{p.courses}</td>
                                        {list.paces.map((pc) => <td key={pc.id} className={`${td} text-end`}><Money value={p.tuition_total[pc.id]} /></td>)}
                                        <td className={`${td} text-[13px]`}>{p.charges.map((c) => <span key={c.name} className="block">{nm(c, isRtl)}: <Money value={c.amount} /></span>)}</td>
                                    </tr>
                                ))}</tbody>
                            </table>
                        </div>
                        <p className="px-4 pb-3 pt-2 text-[12px] text-ink-3 sm:px-5 print:px-0">{t('catalog.price.programNote')}</p>
                    </Card>
                ) : null}
            </div>
        </AppLayout>
    );
}
