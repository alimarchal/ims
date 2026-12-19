/**
 * Client store of the signed-in user's notifications: initial feed, live delivery over Server-Sent Events, 25 s polling fallback.
 * New rows arriving after the first load are "live": they fire `onLive` (sound + toast). Everything is same-origin (offline safe).
 */
import { useSyncExternalStore } from 'react';
import { api } from '@/lib/http';
import { adoptServerPrefs, type FeedbackPrefs, type SoundLevel } from '@/lib/feedback';

export interface AppNotification {
    id: string;
    level: SoundLevel;
    title: { en: string; ur?: string };
    body: { en: string; ur?: string };
    url: string | null;
    icon: string | null;
    branch_id: string | null;
    read_at: string | null;
    created_at: string;
}

interface Feed {
    data: AppNotification[];
    unread: number;
    meta: { current_page: number; last_page: number; total: number };
    preferences?: FeedbackPrefs;
}

interface State {
    items: AppNotification[];
    unread: number;
    loaded: boolean;
    failed: boolean;
    mode: 'idle' | 'sse' | 'poll';
}

const POLL_MS = 25_000;
let state: State = { items: [], unread: 0, loaded: false, failed: false, mode: 'idle' };
const subs = new Set<() => void>();
let onLive: ((n: AppNotification) => void) | null = null;
let source: EventSource | null = null;
let pollTimer: number | undefined;
let started = 0;
let sseErrors = 0;

function set(patch: Partial<State>): void {
    state = { ...state, ...patch };
    subs.forEach((s) => s());
}

export function useNotificationState(): State {
    return useSyncExternalStore(
        (cb) => {
            subs.add(cb);
            return () => subs.delete(cb);
        },
        () => state,
        () => state,
    );
}

function merge(incoming: AppNotification[]): AppNotification[] {
    const seen = new Set(state.items.map((i) => i.id));
    const fresh = incoming.filter((n) => !seen.has(n.id));
    if (fresh.length === 0) return [];
    set({ items: [...fresh, ...state.items].sort((a, b) => b.created_at.localeCompare(a.created_at)).slice(0, 50) });

    return fresh;
}

function arrived(list: AppNotification[]): void {
    for (const n of list) if (!n.read_at) onLive?.(n);
}

export async function loadFeed(): Promise<void> {
    try {
        const feed = await api.get<Feed>('/notifications', { per_page: 20 });
        adoptServerPrefs(feed.preferences);
        if (!state.loaded) set({ items: feed.data, unread: feed.unread, loaded: true, failed: false });
        else {
            const fresh = merge(feed.data);
            set({ unread: feed.unread, failed: false });
            arrived(fresh);
        }
    } catch {
        set({ failed: true, loaded: true });
    }
}

function startPolling(): void {
    window.clearInterval(pollTimer);
    set({ mode: 'poll' });
    pollTimer = window.setInterval(() => {
        if (navigator.onLine && !document.hidden) void loadFeed();
    }, POLL_MS);
}

function startStream(): void {
    if (typeof EventSource === 'undefined') return startPolling();
    set({ mode: 'sse' });
    const latest = state.items[0]?.created_at;
    source = new EventSource(latest ? `/notifications/stream?after=${encodeURIComponent(latest)}` : '/notifications/stream', { withCredentials: true });
    source.addEventListener('notification', (e) => {
        sseErrors = 0;
        const n = JSON.parse((e as MessageEvent<string>).data) as AppNotification;
        arrived(merge([n]));
    });
    source.addEventListener('count', (e) => set({ unread: (JSON.parse((e as MessageEvent<string>).data) as { unread: number }).unread }));
    source.addEventListener('open', () => {
        sseErrors = 0;
    });
    // the server cannot hold the connection (built-in PHP server / sse_seconds=0): poll instead
    source.addEventListener('fallback', () => {
        source?.close();
        source = null;
        startPolling();
    });
    source.onerror = () => {
        sseErrors += 1;
        if (sseErrors >= 4) {
            source?.close();
            source = null;
            startPolling();
        }
    };
}

/** Begin once per page load; returns a stop function (React StrictMode safe: reference counted). */
export function startNotifications(live: (n: AppNotification) => void): () => void {
    onLive = live;
    started += 1;
    if (started === 1) {
        void loadFeed().then(() => {
            if (started > 0 && !source && state.mode === 'idle') startStream();
        });
        document.addEventListener('visibilitychange', onVisible);
        window.addEventListener('online', onVisible);
    }
    return () => {
        started = Math.max(0, started - 1);
        if (started === 0) {
            source?.close();
            source = null;
            window.clearInterval(pollTimer);
            document.removeEventListener('visibilitychange', onVisible);
            window.removeEventListener('online', onVisible);
            set({ mode: 'idle' });
        }
    };
}

function onVisible(): void {
    if (!document.hidden && navigator.onLine) void loadFeed();
}

export async function markRead(id: string): Promise<void> {
    const wasUnread = state.items.find((i) => i.id === id)?.read_at === null;
    set({ items: state.items.map((i) => (i.id === id ? { ...i, read_at: i.read_at ?? new Date().toISOString() } : i)), unread: Math.max(0, state.unread - (wasUnread ? 1 : 0)) });
    try {
        const r = await api.post<{ unread: number }>(`/notifications/${id}/read`);
        set({ unread: r.unread });
    } catch {
        void loadFeed();
    }
}

export async function markAllRead(): Promise<void> {
    set({ items: state.items.map((i) => ({ ...i, read_at: i.read_at ?? new Date().toISOString() })), unread: 0 });
    try {
        await api.post('/notifications/read-all');
    } catch {
        void loadFeed();
    }
}

export async function removeNotification(id: string): Promise<void> {
    set({ items: state.items.filter((i) => i.id !== id) });
    try {
        const r = await api.delete<{ unread: number }>(`/notifications/${id}`);
        set({ unread: r.unread });
    } catch {
        void loadFeed();
    }
}
