import type { ReactNode } from 'react';
import { Checkbox, Input, Select } from '@/components/ui';
import { AsyncSelect, MultiSelect, type ComboOption } from '@/components/form/Combobox';
import { t } from '@/lib/i18n';
import { datePresets } from '@/components/datalist/queryString';
import type { FilterDef } from '@/components/datalist/types';
import { cn } from '@/lib/cn';

export type Draft = Record<string, string>;
export type LabelMap = Record<string, ComboOption>;

interface Props {
    defs: ReadonlyArray<FilterDef>;
    draft: Draft;
    onChange: (next: Draft) => void;
    labels: LabelMap;
    onLabel: (defKey: string, option: ComboOption | null) => void;
    idPrefix: string;
}

/** Two inputs under one label, two columns wide so they sit side by side; `aside` holds the quick ranges. */
function Range({ id, label, aside, children }: { id: string; label: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <div role="group" aria-labelledby={`${id}-label`} className="flex min-w-0 flex-col gap-1.5 sm:col-span-2">
            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <span id={`${id}-label`} className="text-[13px] font-medium text-ink-2">{label}</span>
                {aside}
            </div>
            <div className="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2">{children}</div>
        </div>
    );
}

/** Today / This week / This month / Custom. Choosing a preset fills both dates; "Custom" jumps to the From box. */
function Presets({ from, to, onPick, onCustom }: { from: string; to: string; onPick: (from: string, to: string) => void; onCustom: () => void }) {
    const presets = datePresets();
    const match = presets.find((p) => p.from === from && p.to === to)?.key;
    const chip = (key: string, label: string, on: boolean, click: () => void) => (
        <button
            key={key}
            type="button"
            onClick={click}
            aria-pressed={on}
            className={cn(
                'h-9 rounded-full px-3 text-[12px] font-medium whitespace-nowrap transition lg:h-6 lg:px-2.5 lg:pointer-coarse:h-9',
                on ? 'bg-accent-solid text-white' : 'bg-active text-ink-2 hover:text-ink',
            )}
        >
            {label}
        </button>
    );
    return (
        <div className="-my-0.5 flex flex-wrap gap-1.5">
            {presets.map((p) => chip(p.key, p.label, match === p.key, () => (match === p.key ? onPick('', '') : onPick(p.from, p.to))))}
            {chip('custom', t('filters.custom'), !match && (from !== '' || to !== ''), onCustom)}
        </div>
    );
}

function Cue({ children }: { children: ReactNode }) {
    return <span className="text-[11px] font-semibold text-ink-3 uppercase">{children}</span>;
}

/** Every filter type. Values live in a flat `{ key: "serialised" }` draft that maps 1:1 onto `filter[key]`. */
export function FilterFields({ defs, draft, onChange, labels, onLabel, idPrefix }: Props) {
    const set = (key: string, value: string) => {
        const next = { ...draft };
        if (value === '') delete next[key];
        else next[key] = value;
        onChange(next);
    };
    const setPair = (a: string, av: string, b: string, bv: string) => {
        const next = { ...draft, [a]: av, [b]: bv };
        if (av === '') delete next[a];
        if (bv === '') delete next[b];
        onChange(next);
    };
    return (
        <div className="grid grid-cols-1 items-start gap-x-4 gap-y-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            {defs.map((def) => {
                const id = `${idPrefix}-${def.key}`;
                switch (def.type) {
                    case 'text':
                        return <Input key={def.key} id={id} label={def.label} placeholder={def.placeholder} value={draft[def.key] ?? ''} onChange={(e) => set(def.key, e.target.value)} />;
                    case 'date':
                        return <Input key={def.key} type="date" dir="ltr" id={id} label={def.label} value={draft[def.key] ?? ''} onChange={(e) => set(def.key, e.target.value)} />;
                    case 'select':
                        return <Select key={def.key} id={id} label={def.label} value={draft[def.key] ?? ''} onChange={(e) => set(def.key, e.target.value)} options={[{ value: '', label: t('filters.any') }, ...def.options]} />;
                    case 'multiselect':
                        return (
                            <MultiSelect
                                key={def.key}
                                id={id}
                                label={def.label}
                                options={def.options}
                                placeholder={t('filters.any')}
                                value={(draft[def.key] ?? '').split(',').filter(Boolean)}
                                onChange={(vals) => set(def.key, vals.join(','))}
                            />
                        );
                    case 'dateRange':
                        return (
                            <Range
                                key={def.key}
                                id={id}
                                label={def.label}
                                aside={
                                    <Presets
                                        from={draft[def.fromKey] ?? ''}
                                        to={draft[def.toKey] ?? ''}
                                        onPick={(f, to) => setPair(def.fromKey, f, def.toKey, to)}
                                        onCustom={() => document.getElementById(`${id}-from`)?.focus()}
                                    />
                                }
                            >
                                <Input type="date" dir="ltr" id={`${id}-from`} label={`${def.label} · ${t('filters.from')}`} hideLabel leading={<Cue>{t('filters.from')}</Cue>} className="ps-13" value={draft[def.fromKey] ?? ''} onChange={(e) => set(def.fromKey, e.target.value)} max={draft[def.toKey] || undefined} />
                                <Input type="date" dir="ltr" id={`${id}-to`} label={`${def.label} · ${t('filters.to')}`} hideLabel leading={<Cue>{t('filters.to')}</Cue>} className="ps-13" value={draft[def.toKey] ?? ''} onChange={(e) => set(def.toKey, e.target.value)} min={draft[def.fromKey] || undefined} />
                            </Range>
                        );
                    case 'numberRange':
                        return (
                            <Range key={def.key} id={id} label={def.label}>
                                <Input id={`${id}-min`} label={`${def.label} · ${t('filters.min')}`} hideLabel leading={<Cue>{t('filters.min')}</Cue>} className="ps-13" type="number" inputMode="decimal" dir="ltr" step={def.step ?? 1} value={draft[def.minKey] ?? ''} onChange={(e) => set(def.minKey, e.target.value)} />
                                <Input id={`${id}-max`} label={`${def.label} · ${t('filters.max')}`} hideLabel leading={<Cue>{t('filters.max')}</Cue>} className="ps-13" type="number" inputMode="decimal" dir="ltr" step={def.step ?? 1} value={draft[def.maxKey] ?? ''} onChange={(e) => set(def.maxKey, e.target.value)} />
                            </Range>
                        );
                    case 'boolean':
                        return (
                            <div key={def.key} className="flex min-h-11 items-center self-end lg:min-h-10">
                                <Checkbox id={id} label={def.label} checked={draft[def.key] === '1'} onChange={(e) => set(def.key, e.target.checked ? '1' : '')} />
                            </div>
                        );
                    case 'async':
                        return (
                            <AsyncSelect
                                key={def.key}
                                id={id}
                                label={def.label}
                                loader={def.loader}
                                placeholder={def.placeholder}
                                value={draft[def.key] ? (labels[def.key] ?? { value: draft[def.key] ?? '', label: draft[def.key] ?? '' }) : null}
                                onChange={(o) => {
                                    onLabel(def.key, o);
                                    set(def.key, o?.value ?? '');
                                }}
                            />
                        );
                }
            })}
        </div>
    );
}
