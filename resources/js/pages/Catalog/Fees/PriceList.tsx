import { useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { DateInput } from '@/components/form';
import { PrintMenu, prepareList, tableSections } from '@/components/print';
import { Button, Card, EmptyState, SegmentedControl } from '@/components/ui';
import { EMPTY_QUERY, describeFilters, type FilterDef } from '@/components/datalist';
import { Money, kindKey, nm } from '@/components/catalog/parts';
import { Toolbar } from '@/components/catalog/Toolbar';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Nx { from: string; amount: string }
interface Pace { id: string; name: string; name_ur: string | null; hours: string }
interface Props {
    categories: { value: string; label: string }[];
    program_kinds: string[];
    list: {
        date: string; paces: Pace[];
        general: { name: string; name_ur: string | null; amount: string; next: Nx | null }[];
        courses: { name: string; name_ur: string | null; code: string; category: string | null; hours: number; prices: Record<string, { amount: string; next: Nx | null }> }[];
        programs: { name: string; name_ur: string | null; code: string; category: string | null; kind: string; courses: number; duration_months: number | null; charges: { name: string; name_ur: string | null; amount: string }[]; tuition_total: Record<string, string> }[];
    };
}

function readFilters(): Record<string, string> {
    const out: Record<string, string> = {};
    new URLSearchParams(window.location.search).forEach((v, k) => {
        const m = /^filter\[(\w+)\]$/.exec(k);
        if (m?.[1] && v) out[m[1]] = v;
    });
    return out;
}

const th = 'border-b border-line px-3 py-2 text-start text-[12px] font-semibold uppercase tracking-wide text-ink-3';
const td = 'border-b border-line px-3 py-2 text-[14px]';

export default function PriceList({ list: all, categories, program_kinds }: Props) {
    const { t, isRtl } = useT();
    const title = t('catalog.price.title');
    // every filter is in the address bar, so refresh, back and sharing keep the same sheet
    const [f, setF] = useState<Record<string, string>>(readFilters);
    const show = (f.show ?? 'all') as 'all' | 'general' | 'courses' | 'programs';
    const visit = (date: string, next: Record<string, string>) => {
        setF(next);
        router.get('/fees/price-list', { date, ...(Object.keys(next).length ? { filter: next } : {}) }, { preserveState: true, preserveScroll: true, replace: true });
    };
    const set = (next: Record<string, string>) => visit(all.date, f.show ? { ...next, show: f.show } : next);
    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'category', label: t('catalog.course.category'), type: 'multiselect', options: categories },
        { key: 'kind', label: t('catalog.program.kind'), type: 'multiselect', options: program_kinds.map((k) => ({ value: k, label: t(kindKey('catalog.kind', k)) })) },
        { key: 'pace', label: t('catalog.pace'), type: 'multiselect', options: all.paces.map((p) => ({ value: p.id, label: nm(p, isRtl) })) },
        { key: 'priced', label: t('catalog.price.priced'), type: 'boolean' },
    ];
    const list = useMemo(() => {
        const q = (f.q ?? '').toLowerCase();
        const has = (key: string, v: string | null) => !f[key] || f[key].split(',').includes(v ?? '');
        const text = (r: { name: string; name_ur: string | null; code?: string }) => !q || `${r.name} ${r.name_ur ?? ''} ${r.code ?? ''}`.toLowerCase().includes(q);
        const paces = all.paces.filter((p) => has('pace', p.id));
        return {
            ...all, paces,
            general: show === 'all' || show === 'general' ? all.general.filter((g) => text(g) && !f.category && !f.kind) : [],
            courses: show === 'all' || show === 'courses' ? all.courses.filter((c) => text(c) && has('category', c.category) && !f.kind && (!f.priced || paces.some((p) => c.prices[p.id]))) : [],
            programs: show === 'all' || show === 'programs' ? all.programs.filter((p) => text(p) && has('category', p.category) && has('kind', p.kind) && (!f.priced || p.charges.length > 0 || paces.some((x) => Number(p.tuition_total[x.id]) > 0))) : [],
        };
    }, [all, f, show]);
    const empty = !list.general.length && !list.courses.length && !list.programs.length;
    const { show: _show, ...panel } = f;
    const sheet = useRef<HTMLDivElement>(null);
    const prepare = () => prepareList({
        title, period: t('catalog.price.asOf', { date: formatDate(list.date) }), note: t('catalog.price.note'),
        details: describeFilters({ ...EMPTY_QUERY, filters: panel }, filters, undefined, t('common.yes')).map((x) => `${x.label}: ${x.value}`),
        sections: sheet.current ? tableSections(sheet.current) : [],
    });

    return (
        <AppLayout title={title} subtitle={t('catalog.price.asOf', { date: formatDate(list.date) })}
            actions={<PrintMenu title={title} url={prepare} orient disabled={empty} />}>
            <Toolbar id="price-list" filters={filters} value={panel} onChange={set} searchKey="q" searchPlaceholder={t('catalog.price.searchHint')}>
                <div className="max-w-full overflow-x-auto"><SegmentedControl label={t('catalog.price.show')} value={show} onChange={(v) => visit(all.date, v === 'all' ? panel : { ...panel, show: v })}
                    options={(['all', 'general', 'courses', 'programs'] as const).map((v) => ({ value: v, label: t(`catalog.price.show.${v}`) }))} /></div>
                <span className="w-44 max-sm:w-full"><DateInput label={t('catalog.price.date')} hideLabel value={all.date} onChange={(v) => v && visit(v, f)} /></span>
            </Toolbar>
            <div ref={sheet}>
                {list.general.length ? (
                    <Card flush className="mb-5 overflow-hidden">
                        <h2 className="px-4 pt-4 text-[16px] font-semibold text-ink sm:px-5">{t('catalog.price.general')}</h2>
                        <div className="overflow-x-auto">
                            <table data-print-heading={t('catalog.price.general')} className="w-full min-w-[280px]">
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

                {empty ? <Card><EmptyState title={t('catalog.price.none')} description={t('catalog.rooms.noneHint')} action={<Button onClick={() => visit(all.date, {})}>{t('filters.clearAll')}</Button>} /></Card> : null}
                {list.courses.length ? <Card flush className="mb-5 overflow-hidden">
                    <h2 className="px-4 pt-4 text-[16px] font-semibold text-ink sm:px-5">{t('catalog.price.courses')}</h2>
                    <div className="overflow-x-auto">
                        <table data-print-heading={t('catalog.price.courses')} className="w-full min-w-[480px]">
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
                </Card> : null}

                {list.programs.length ? (
                    <Card flush className="overflow-hidden">
                        <h2 className="px-4 pt-4 text-[16px] font-semibold text-ink sm:px-5">{t('catalog.price.programs')}</h2>
                        <div className="overflow-x-auto">
                            <table data-print-heading={t('catalog.price.programs')} className="w-full min-w-[480px]">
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
                        <p className="px-4 pb-3 pt-2 text-[12px] text-ink-3 sm:px-5">{t('catalog.price.programNote')}</p>
                    </Card>
                ) : null}
            </div>
        </AppLayout>
    );
}
