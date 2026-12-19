import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { Badge, Button, Card, Checkbox, IconButton, Input, SegmentedControl, Select, Skeleton, Switch } from '@/components/ui';
import { DateInput } from '@/components/form';
import { ResultTable, type Definition, type Field, type Filter, type OutColumn, type Result } from '@/components/reporting/builder';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { HttpError, api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Source { key: string; label: { en: string; ur: string }; fields: Field[] }
interface Props {
    saved: { id: string; name: string; shared: boolean; definition: Definition } | null;
    sources: Source[]; ops: Record<string, string[]>; fns: string[]; source: string | null;
}
type Mode = 'list' | 'summary';

const starter = (source: Source): Definition => ({ source: source.key, columns: source.fields.slice(0, 4).map((f) => f.key), filters: [], group: [], aggregates: [], sort: { key: null, dir: 'asc' } });
const noValue = ['empty', 'not_empty', 'this_month'];

export default function BuilderEdit({ saved, sources, ops, fns, source }: Props) {
    const { t, pick } = useT();
    const [def, setDef] = useState<Definition>(() => saved?.definition ?? starter(sources.find((s) => s.key === source) ?? sources[0]!));
    const [mode, setMode] = useState<Mode>(saved && saved.definition.group.length ? 'summary' : 'list');
    const [name, setName] = useState(saved?.name ?? '');
    const [shared, setShared] = useState(saved?.shared ?? false);
    const [preview, setPreview] = useState<{ columns: OutColumn[] } & Result | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const src = (sources.find((s) => s.key === def.source) ?? sources[0])!;
    const first = src.fields[0]!;
    const opsOf = (type: string): string[] => ops[type] ?? [];
    const field = (k: string) => src.fields.find((f) => f.key === k);
    const set = (patch: Partial<Definition>) => setDef((d) => ({ ...d, ...patch }));
    const fieldOptions = (filter?: (f: Field) => boolean) => src.fields.filter(filter ?? (() => true)).map((f) => ({ value: f.key, label: pick(f.label) }));

    // the definition actually sent: list mode drops grouping, summary mode drops columns
    const sent = useMemo<Definition>(() => (mode === 'list' ? { ...def, group: [], aggregates: [] } : { ...def, columns: [] }), [def, mode]);
    const seq = useRef(0);
    useEffect(() => {
        const id = ++seq.current;
        const h = window.setTimeout(() => {
            api.post<{ columns: OutColumn[] } & Result>('/reporting/builder/preview', { definition: sent })
                .then((r) => { if (id === seq.current) { setPreview(r); setError(null); } })
                .catch((e: unknown) => { if (id === seq.current) setError(e instanceof HttpError ? Object.values(e.errors ?? {}).flat()[0] ?? e.message : t('reporting.builder.previewFailed')); });
        }, 350);
        return () => window.clearTimeout(h);
    }, [sent, t]);

    const changeSource = (key: string) => { const s = sources.find((x) => x.key === key)!; setDef(starter(s)); setMode('list'); };
    const toggleColumn = (k: string) => set({ columns: def.columns.includes(k) ? def.columns.filter((c) => c !== k) : [...def.columns, k] });
    const setFilter = (i: number, patch: Partial<Filter>) => set({ filters: def.filters.map((f, j) => (j === i ? { ...f, ...patch } : f)) });
    const addFilter = () => { const f = src.fields[0]!; set({ filters: [...def.filters, { field: f.key, op: ops[f.type]?.[0] ?? 'eq', value: '' }] }); };
    const sortKeys = mode === 'list' ? def.columns.map((k) => ({ value: k, label: field(k) ? pick(field(k)!.label) : k }))
        : (preview?.columns ?? []).map((c) => ({ value: c.key, label: pick(c.label) }));

    const save = () => {
        setBusy(true);
        setErrors({});
        const data = { name, shared, definition: sent } as unknown as Record<string, string>;
        const opts = { onError: (e: Record<string, string>) => setErrors(e), onFinish: () => setBusy(false) };
        if (saved) router.put(`/reporting/builder/${saved.id}`, data, opts);
        else router.post('/reporting/builder', data, opts);
    };

    return (
        <AppLayout wide title={saved ? saved.name : t('reporting.builder.new')} subtitle={t('reporting.builder.designSub')} backHref="/reporting/builder">
            <div className="grid items-start gap-4 lg:grid-cols-[23rem_minmax(0,1fr)]">
                <div className="flex flex-col gap-4">
                    <Card>
                        <Step n={1} title={t('reporting.builder.what')} />
                        <Select label={t('reporting.builder.source')} hideLabel value={def.source} onChange={(e) => changeSource(e.target.value)} options={sources.map((s) => ({ value: s.key, label: pick(s.label) }))} data-testid="builder-source" />
                        <div className="mt-4"><Step n={2} title={t('reporting.builder.show')} /></div>
                        <SegmentedControl<Mode> label={t('reporting.builder.show')} value={mode} onChange={setMode} className="w-full"
                            options={[{ value: 'list', label: t('reporting.builder.mode.list') }, { value: 'summary', label: t('reporting.builder.mode.summary') }]} />
                        {mode === 'list' ? (
                            <div className="mt-3 flex flex-wrap gap-1.5" role="group" aria-label={t('reporting.builder.columns')}>
                                {src.fields.map((f) => {
                                    const on = def.columns.includes(f.key);
                                    return (
                                        <button key={f.key} type="button" aria-pressed={on} onClick={() => toggleColumn(f.key)}
                                            className={cn('rounded-full border px-2.5 py-1 text-[12px] transition', on ? 'border-accent bg-accent-soft text-accent' : 'border-line text-ink-2 hover:bg-active')}>
                                            {on ? `${def.columns.indexOf(f.key) + 1}. ` : ''}{pick(f.label)}
                                        </button>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="mt-3 flex flex-col gap-3">
                                <p className="text-[12px] font-medium text-ink-2">{t('reporting.builder.groupBy')}</p>
                                {def.group.map((g, i) => (
                                    <div key={i} className="flex items-end gap-2">
                                        <div className="flex-1"><Select label={t('reporting.builder.groupBy')} hideLabel value={g.field} options={fieldOptions()}
                                            onChange={(e) => set({ group: def.group.map((x, j) => (j === i ? { field: e.target.value, ...(field(e.target.value)?.type === 'date' ? { grain: 'month' as const } : {}) } : x)) })} /></div>
                                        {field(g.field)?.type === 'date' ? (
                                            <div className="w-28"><Select label={t('reporting.builder.grain')} hideLabel value={g.grain ?? 'day'} onChange={(e) => set({ group: def.group.map((x, j) => (j === i ? { ...x, grain: e.target.value as 'day' } : x)) })}
                                                options={(['day', 'month', 'year'] as const).map((v) => ({ value: v, label: t(`reporting.builder.grain.${v}` as MessageKey) }))} /></div>
                                        ) : null}
                                        <IconButton label={t('common.delete')} onClick={() => set({ group: def.group.filter((_, j) => j !== i) })} icon={<X className="size-4" />} />
                                    </div>
                                ))}
                                {def.group.length < 3 ? <Button variant="ghost" size="sm" icon={<Plus className="size-4" aria-hidden />} onClick={() => set({ group: [...def.group, { field: first.key }] })}>{t('reporting.builder.addGroup')}</Button> : null}
                                <p className="text-[12px] font-medium text-ink-2">{t('reporting.builder.calc')}</p>
                                {(def.aggregates.length ? def.aggregates : [{ fn: 'count' }]).map((a, i) => (
                                    <div key={i} className="flex items-end gap-2">
                                        <div className="w-32"><Select label={t('reporting.builder.calc')} hideLabel value={a.fn} options={fns.map((f) => ({ value: f, label: t(`reporting.builder.fn.${f}` as MessageKey) }))}
                                            onChange={(e) => { const list: Definition['aggregates'] = def.aggregates.length ? [...def.aggregates] : [{ fn: 'count' }]; const fn = e.target.value; const cur = list[i]?.field; list[i] = fn === 'count' ? { fn } : { fn, field: cur && ['number', 'money'].includes(field(cur)?.type ?? '') ? cur : src.fields.find((f) => f.type === 'money' || f.type === 'number')?.key }; set({ aggregates: list }); }} /></div>
                                        <div className="flex-1">
                                            {a.fn === 'count' ? <p className="pb-2 text-[13px] text-ink-3">{t('reporting.builder.countRows')}</p> : (
                                                <Select label={t('reporting.builder.field')} hideLabel value={a.field ?? ''} options={fieldOptions((f) => f.type === 'money' || f.type === 'number')}
                                                    onChange={(e) => set({ aggregates: def.aggregates.map((x, j) => (j === i ? { ...x, field: e.target.value } : x)) })} />
                                            )}
                                        </div>
                                        {def.aggregates.length > 1 ? <IconButton label={t('common.delete')} onClick={() => set({ aggregates: def.aggregates.filter((_, j) => j !== i) })} icon={<X className="size-4" />} /> : null}
                                    </div>
                                ))}
                                {def.aggregates.length < 6 ? <Button variant="ghost" size="sm" icon={<Plus className="size-4" aria-hidden />} onClick={() => set({ aggregates: [...(def.aggregates.length ? def.aggregates : [{ fn: 'count' }]), { fn: 'sum', field: src.fields.find((f) => f.type === 'money' || f.type === 'number')?.key }] })}>{t('reporting.builder.addCalc')}</Button> : null}
                            </div>
                        )}
                    </Card>

                    <Card>
                        <Step n={3} title={t('reporting.builder.where')} />
                        <div className="flex flex-col gap-3">
                            {def.filters.map((f, i) => {
                                const fd = field(f.field) ?? first;
                                return (
                                    <div key={i} className="rounded-xl border border-line p-2.5">
                                        <div className="flex items-end gap-2">
                                            <div className="flex-1"><Select label={t('reporting.builder.field')} hideLabel value={f.field} options={fieldOptions()}
                                                onChange={(e) => { const nf = field(e.target.value)!; setFilter(i, { field: nf.key, op: opsOf(nf.type)[0] ?? 'eq', value: nf.type === 'enum' ? [] : '' }); }} /></div>
                                            <div className="w-32"><Select label={t('reporting.builder.op')} hideLabel value={f.op} options={opsOf(fd.type).map((o) => ({ value: o, label: t(`reporting.builder.op.${o}` as MessageKey) }))}
                                                onChange={(e) => setFilter(i, { op: e.target.value, value: e.target.value === 'between' ? ['', ''] : fd.type === 'enum' ? [] : '' })} /></div>
                                            <IconButton label={t('common.delete')} onClick={() => set({ filters: def.filters.filter((_, j) => j !== i) })} icon={<X className="size-4" />} />
                                        </div>
                                        {noValue.includes(f.op) ? null : <div className="mt-2"><ValueInput field={fd} filter={f} onChange={(v) => setFilter(i, { value: v })} /></div>}
                                    </div>
                                );
                            })}
                            <Button variant="ghost" size="sm" icon={<Plus className="size-4" aria-hidden />} onClick={addFilter}>{t('reporting.builder.addFilter')}</Button>
                        </div>
                    </Card>

                    <Card>
                        <Step n={4} title={t('reporting.builder.save')} />
                        <div className="flex flex-col gap-3">
                            <div className="flex items-end gap-2">
                                <div className="flex-1"><Select label={t('reporting.builder.sortBy')} value={def.sort.key ?? ''} onChange={(e) => set({ sort: { ...def.sort, key: e.target.value || null } })} options={[{ value: '', label: '—' }, ...sortKeys]} /></div>
                                <div className="w-32"><Select label={t('reporting.builder.order')} hideLabel value={def.sort.dir} onChange={(e) => set({ sort: { ...def.sort, dir: e.target.value as 'asc' } })}
                                    options={[{ value: 'asc', label: t('reporting.builder.asc') }, { value: 'desc', label: t('reporting.builder.desc') }]} /></div>
                            </div>
                            <Input label={t('reporting.builder.name')} value={name} maxLength={120} error={errors.name} onChange={(e) => setName(e.target.value)} placeholder={t('reporting.builder.namePh')} data-testid="builder-name" />
                            <Switch label={t('reporting.builder.shareLabel')} description={t('reporting.builder.shareHint')} checked={shared} onChange={setShared} />
                            {errors.definition || errors.columns || errors.source ? <p className="text-[13px] text-danger" role="alert">{errors.definition ?? errors.columns ?? errors.source}</p> : null}
                            <Button variant="primary" loading={busy} disabled={!name.trim() || !!error} onClick={save} data-testid="builder-save">{t('reporting.builder.saveRun')}</Button>
                        </div>
                    </Card>
                </div>

                <Card flush className="min-w-0 lg:sticky lg:top-4">
                    <div className="flex items-center gap-2 border-b border-line px-4 py-3">
                        <h2 className="text-[15px] font-semibold">{t('reporting.builder.preview')}</h2>
                        {preview ? <Badge>{t('reporting.builder.rows', { n: preview.total })}</Badge> : null}
                        <span className="ms-auto text-[12px] text-ink-3">{t('reporting.builder.previewHint')}</span>
                    </div>
                    {error ? <p className="p-6 text-[13px] text-danger" role="alert">{error}</p> : preview ? (
                        <div className="max-h-[70vh] overflow-auto"><ResultTable columns={preview.columns} result={preview} sort={def.sort}
                            onSort={(k) => set({ sort: { key: k, dir: def.sort.key === k && def.sort.dir === 'asc' ? 'desc' : 'asc' } })} /></div>
                    ) : <div className="flex flex-col gap-2 p-4">{[0, 1, 2, 3, 4].map((i) => <Skeleton key={i} className="h-6" />)}</div>}
                </Card>
            </div>
        </AppLayout>
    );
}

function Step({ n, title }: { n: number; title: string }) {
    return <h2 className="mb-2 flex items-center gap-2 text-[14px] font-semibold"><span className="grid size-5 place-items-center rounded-full bg-accent text-[11px] text-white">{n}</span>{title}</h2>;
}

function ValueInput({ field, filter, onChange }: { field: Field; filter: Filter; onChange: (v: unknown) => void }) {
    const { t } = useT();
    const v = filter.value;
    if (field.type === 'enum') {
        const list = Array.isArray(v) ? (v as string[]) : [];
        return (
            <div className="flex flex-wrap gap-x-4">
                {(field.options ?? []).map((o) => <Checkbox key={o} label={o.replace(/_/g, ' ')} checked={list.includes(o)} onChange={(e) => onChange(e.target.checked ? [...list, o] : list.filter((x) => x !== o))} />)}
            </div>
        );
    }
    if (filter.op === 'last_days') return <Input label={t('reporting.builder.days')} type="number" min={0} value={String(v ?? '')} onChange={(e) => onChange(e.target.value)} />;
    const one = (val: string, set: (x: string) => void, label: string) => field.type === 'date'
        ? <DateInput label={label} hideLabel value={val} onChange={set} />
        : <Input label={label} hideLabel type={field.type === 'text' ? 'text' : 'number'} value={val} onChange={(e) => set(e.target.value)} />;
    if (filter.op === 'between') {
        const pair = Array.isArray(v) ? (v as string[]) : ['', ''];
        return <div className="grid grid-cols-2 gap-2">{one(pair[0] ?? '', (x) => onChange([x, pair[1] ?? '']), t('reporting.biz.from'))}{one(pair[1] ?? '', (x) => onChange([pair[0] ?? '', x]), t('reporting.biz.to'))}</div>;
    }
    return one(String(v ?? ''), onChange, t('reporting.builder.value'));
}
