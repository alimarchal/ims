import { useCallback, useState } from 'react';
import { readJson, writeJson } from '@/lib/storage';
import type { DataListColumn } from '@/components/datalist/types';

export type Density = 'comfortable' | 'compact';

export function useDensity(): [Density, (d: Density) => void] {
    const [density, set] = useState<Density>(() => readJson<Density>('ims.density', 'comfortable'));
    return [
        density,
        useCallback((d: Density) => {
            set(d);
            writeJson('ims.density', d);
        }, []),
    ];
}

/** Hidden column keys per list, per browser. `defaultHidden` columns start hidden; `required` never hides. */
export function useColumnPrefs<T>(listId: string, columns: ReadonlyArray<DataListColumn<T>>) {
    const storeKey = `ims.cols.${listId}`;
    const defaults = columns.filter((c) => c.defaultHidden).map((c) => c.key);
    const [hiddenKeys, setHiddenKeys] = useState<string[]>(() => readJson<string[]>(storeKey, defaults));
    const hidden = new Set(hiddenKeys.filter((k) => !columns.find((c) => c.key === k)?.required));
    const persist = (next: string[]) => {
        setHiddenKeys(next);
        writeJson(storeKey, next);
    };
    return {
        visible: columns.filter((c) => !hidden.has(c.key)),
        hidden: hidden as ReadonlySet<string>,
        toggle: (key: string) => persist(hidden.has(key) ? [...hidden].filter((k) => k !== key) : [...hidden, key]),
        reset: () => persist(defaults),
    };
}

/** Async-select labels so chips show "Ali Raza" instead of a uuid after reload. */
export function useLabelCache(listId: string) {
    const key = `ims.labels.${listId}`;
    const [cache, setCache] = useState<Record<string, string>>(() => readJson<Record<string, string>>(key, {}));
    return {
        get: (defKey: string, value: string): string | undefined => cache[`${defKey}:${value}`],
        put: (defKey: string, value: string, label: string) => {
            const next = { ...cache, [`${defKey}:${value}`]: label };
            setCache(next);
            writeJson(key, next);
        },
    };
}
