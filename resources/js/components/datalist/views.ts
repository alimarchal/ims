import { useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/http';
import { uid } from '@/lib/uid';
import { readJson, writeJson } from '@/lib/storage';
import type { ListQuery } from '@/components/datalist/types';

export interface SavedView {
    id: string;
    name: string;
    query: Pick<ListQuery, 'filters' | 'sort' | 'perPage'>;
    createdAt: string;
}

/** Where saved views live. Default = localStorage per browser; pass `serverViewStore` once the backend exposes an endpoint. */
export interface SavedViewStore {
    list(): Promise<SavedView[]>;
    save(view: SavedView): Promise<void>;
    remove(id: string): Promise<void>;
}

export function localViewStore(listId: string): SavedViewStore {
    const key = `ims.views.${listId}`;
    return {
        list: () => Promise.resolve(readJson<SavedView[]>(key, [])),
        save: (view) => {
            writeJson(key, [...readJson<SavedView[]>(key, []).filter((v) => v.id !== view.id), view]);
            return Promise.resolve();
        },
        remove: (id) => {
            writeJson(key, readJson<SavedView[]>(key, []).filter((v) => v.id !== id));
            return Promise.resolve();
        },
    };
}

/** Optional server contract: `GET {base}?list=id` -> `{data}`, `POST {base}` (view + list), `DELETE {base}/{id}`. */
export function serverViewStore(listId: string, base: string): SavedViewStore {
    return {
        list: async () => (await api.get<{ data: SavedView[] }>(base, { list: listId })).data,
        save: async (view) => {
            await api.post(base, { ...view, list: listId });
        },
        remove: async (id) => {
            await api.delete(`${base}/${id}`);
        },
    };
}

export function useSavedViews(listId: string, store?: SavedViewStore) {
    const [views, setViews] = useState<SavedView[]>([]);
    const [fallback] = useState(() => localViewStore(listId));
    const active = store ?? fallback;
    useEffect(() => {
        let live = true;
        active.list().then((v) => live && setViews(v)).catch(() => live && setViews([]));
        return () => {
            live = false;
        };
    }, [active]);
    const save = useCallback(
        async (name: string, query: SavedView['query']) => {
            const view: SavedView = { id: uid(), name, query, createdAt: new Date().toISOString() };
            await active.save(view);
            setViews((v) => [...v, view]);
        },
        [active],
    );
    const remove = useCallback(
        async (id: string) => {
            await active.remove(id);
            setViews((v) => v.filter((x) => x.id !== id));
        },
        [active],
    );
    return { views, save, remove };
}
