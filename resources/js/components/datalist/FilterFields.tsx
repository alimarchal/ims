import { Checkbox, Input, Select } from '@/components/ui';
import { AsyncSelect, MultiSelect, type ComboOption } from '@/components/form/Combobox';
import { DateInput } from '@/components/form/inputs';
import { t } from '@/lib/i18n';
import type { FilterDef } from '@/components/datalist/types';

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

/** Every filter type. Values live in a flat `{ key: "serialised" }` draft that maps 1:1 onto `filter[key]`. */
export function FilterFields({ defs, draft, onChange, labels, onLabel, idPrefix }: Props) {
    const set = (key: string, value: string) => {
        const next = { ...draft };
        if (value === '') delete next[key];
        else next[key] = value;
        onChange(next);
    };
    return (
        <div className="grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            {defs.map((def) => {
                const id = `${idPrefix}-${def.key}`;
                switch (def.type) {
                    case 'text':
                        return <Input key={def.key} id={id} label={def.label} placeholder={def.placeholder} value={draft[def.key] ?? ''} onChange={(e) => set(def.key, e.target.value)} />;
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
                            <fieldset key={def.key} className="grid min-w-0 grid-cols-2 gap-2 sm:col-span-2 lg:col-span-1">
                                <legend className="sr-only">{def.label}</legend>
                                <DateInput id={`${id}-from`} label={`${def.label} · ${t('filters.from')}`} value={draft[def.fromKey] ?? ''} onChange={(v) => set(def.fromKey, v)} max={draft[def.toKey] || undefined} />
                                <DateInput id={`${id}-to`} label={t('filters.to')} value={draft[def.toKey] ?? ''} onChange={(v) => set(def.toKey, v)} min={draft[def.fromKey] || undefined} />
                            </fieldset>
                        );
                    case 'numberRange':
                        return (
                            <fieldset key={def.key} className="grid min-w-0 grid-cols-2 gap-2">
                                <legend className="sr-only">{def.label}</legend>
                                <Input id={`${id}-min`} label={`${def.label} · ${t('filters.min')}`} type="number" inputMode="decimal" dir="ltr" step={def.step ?? 1} value={draft[def.minKey] ?? ''} onChange={(e) => set(def.minKey, e.target.value)} />
                                <Input id={`${id}-max`} label={t('filters.max')} type="number" inputMode="decimal" dir="ltr" step={def.step ?? 1} value={draft[def.maxKey] ?? ''} onChange={(e) => set(def.maxKey, e.target.value)} />
                            </fieldset>
                        );
                    case 'boolean':
                        return (
                            <div key={def.key} className="flex items-end pb-1.5">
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
