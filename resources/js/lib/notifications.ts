/**
 * Client store of the signed-in user's notifications: initial feed, live delivery over Server-Sent Events, 25 s polling fallback.
 * New rows arriving after the first load are "live": they fire `onLive` (sound + toast). Everything is same-origin (offline safe).
 *
 * Many tabs, one connection: a held stream costs the server a PHP worker, so the tabs of a browser elect one LEADER (Web Locks) that
 * streams or polls and relays to the others (BroadcastChannel). Close the leader and the next tab takes over. The visible tab makes the
 * sound and toast; when none is visible the leader does. Without Web Locks (plain http on another computer) only a visible tab listens.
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
/** After a full server or repeated errors: poll, and try the live stream again after this time. */
const RETRY_STREAM_MS = 120_000;
/** Every page has its own layout, so the bell unmounts and mounts on navigation: keep the connection across that gap. */
const STOP_GRACE_MS = 2_000;

type Relay =
    | { type: 'new'; id: string; items: AppNotification[]; unread: number | null }
    | { type: 'seen'; id: string }
    | { type: 'state'; read?: string | 'all'; removed?: string; unread: number };

let onLive: ((n: AppNotification) => void) | null = null;
let source: EventSource | null = null;
let pollTimer: number | undefined;
let retryTimer: number | undefined;
let stopTimer: number | undefined;
let started = 0;
let running = false;
let leader = false;
let owner: string | null = null;
let sseErrors = 0;
let channel: BroadcastChannel | null = null;
let releaseLock: (() => void) | null = null;
let lockAbort: AbortController | null = null;
const unseen = new Map<string, number>();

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

function alertUser(list: AppNotification[]): void {
    for (const n of list) if (!n.read_at) onLive?.(n);
}

const relay = (m: Relay) => channel?.postMessage(m);

/** New rows this tab fetched itself: tell the other tabs, and let exactly one place make the noise. */
function arrived(fresh: AppNotification[], unread: number | null): void {
    if (fresh.length === 0) return;
    const id = `${fresh[0]?.id}:${fresh.length}`;
    relay({ type: 'new', id, items: fresh, unread });
    if (!document.hidden || !channel) return alertUser(fresh);
    // in the background: a visible tab answers "seen"; when none does, alert from here
    unseen.set(id, window.setTimeout(() => {
        unseen.delete(id);
        alertUser(fresh);
    }, 400));
}

function onRelay(m: Relay): void {
    if (m.type === 'seen') {
        window.clearTimeout(unseen.get(m.id));
        unseen.delete(m.id);
    } else if (m.type === 'new') {
        const fresh = merge(m.items);
        if (m.unread !== null) set({ unread: m.unread });
        if (!document.hidden) {
            relay({ type: 'seen', id: m.id });
            alertUser(fresh);
        }
    } else {
        const now = new Date().toISOString();
        set({
            unread: m.unread,
            items: state.items.filter((i) => i.id !== m.removed).map((i) => (m.read === 'all' || m.read === i.id ? { ...i, read_at: i.read_at ?? now } : i)),
        });
    }
}

export async function loadFeed(): Promise<void> {
    const who = owner;
    try {
        const feed = await api.get<Feed>('/notifications', { per_page: 20 });
        if (who !== owner) return; // somebody else signed in meanwhile
        adoptServerPrefs(feed.preferences);
        if (!state.loaded || state.failed) set({ items: feed.data, unread: feed.unread, loaded: true, failed: false });
        else {
            const fresh = merge(feed.data);
            set({ unread: feed.unread, failed: false });
            arrived(fresh, feed.unread);
        }
    } catch {
        // keep what is on screen: one failed poll must not empty the bell
        set(state.items.length > 0 ? { loaded: true } : { failed: true, loaded: true });
    }
}

function disconnect(): void {
    source?.close();
    source = null;
    window.clearInterval(pollTimer);
    window.clearTimeout(retryTimer);
}

function startPolling(retryStream: boolean): void {
    disconnect();
    set({ mode: 'poll' });
    pollTimer = window.setInterval(() => {
        if (navigator.onLine) void loadFeed();
    }, POLL_MS);
    if (retryStream) retryTimer = window.setTimeout(connect, RETRY_STREAM_MS);
}

/** Leader only: hold the live stream. */
function connect(): void {
    disconnect();
    if (!running || !leader) return;
    if (typeof EventSource === 'undefined') return startPolling(false);
    set({ mode: 'sse' });
    sseErrors = 0;
    const latest = state.items[0]?.created_at;
    source = new EventSource(latest ? `/notifications/stream?after=${encodeURIComponent(latest)}` : '/notifications/stream', { withCredentials: true });
    source.addEventListener('notification', (e) => {
        const n = JSON.parse((e as MessageEvent<string>).data) as AppNotification;
        arrived(merge([n]), null);
    });
    source.addEventListener('count', (e) => {
        const { unread } = JSON.parse((e as MessageEvent<string>).data) as { unread: number };
        set({ unread });
        relay({ type: 'state', unread });
    });
    source.addEventListener('open', () => {
        sseErrors = 0;
    });
    // the server cannot hold the connection (busy, built-in PHP server, sse_seconds=0): poll instead
    source.addEventListener('fallback', (e) => startPolling((JSON.parse((e as MessageEvent<string>).data) as { busy?: boolean }).busy === true));
    source.onerror = () => {
        sseErrors += 1;
        // CLOSED = the browser gave up (an error page instead of a stream): it will not reconnect by itself
        if (sseErrors >= 4 || source?.readyState === EventSource.CLOSED) startPolling(true);
    };
}

function lead(): void {
    leader = true;
    void loadFeed().then(connect);
}

function elect(): void {
    if (!('locks' in navigator)) {
        if (!document.hidden) lead();
        return;
    }
    lockAbort = new AbortController();
    navigator.locks
        .request('ims-notifications', { signal: lockAbort.signal }, () => {
            lead();
            return new Promise<void>((resolve) => {
                releaseLock = resolve;
            });
        })
        .catch(() => undefined); // aborted while waiting: the tab stopped listening
}

function run(): void {
    running = true;
    if (typeof BroadcastChannel !== 'undefined') {
        channel = new BroadcastChannel(`ims-notifications:${owner ?? ''}`);
        channel.onmessage = (e: MessageEvent<Relay>) => onRelay(e.data);
    }
    document.addEventListener('visibilitychange', onVisible);
    window.addEventListener('online', onVisible);
    void loadFeed();
    elect();
}

function halt(): void {
    running = false;
    leader = false;
    disconnect();
    lockAbort?.abort();
    releaseLock?.();
    releaseLock = null;
    channel?.close();
    channel = null;
    unseen.forEach((timer) => window.clearTimeout(timer));
    unseen.clear();
    document.removeEventListener('visibilitychange', onVisible);
    window.removeEventListener('online', onVisible);
    set({ mode: 'idle' });
}

/** Begin listening for this user; returns a stop function. Remounting within a moment (page change, StrictMode) keeps the connection. */
export function startNotifications(user: string | null, live: (n: AppNotification) => void): () => void {
    onLive = live;
    started += 1;
    window.clearTimeout(stopTimer);
    if (owner !== user) {
        if (running) halt();
        owner = user;
        set({ items: [], unread: 0, loaded: false, failed: false }); // never show the previous person's notifications
    }
    if (!running && user !== null) run();
    return () => {
        started = Math.max(0, started - 1);
        if (started === 0) stopTimer = window.setTimeout(halt, STOP_GRACE_MS);
    };
}

function onVisible(): void {
    const locks = 'locks' in navigator;
    if (document.hidden || !navigator.onLine) {
        if (!locks && document.hidden) {
            leader = false;
            disconnect();
        }
        return;
    }
    if (!locks && !leader) lead();
    else void loadFeed();
}

export async function markRead(id: string): Promise<void> {
    const wasUnread = state.items.find((i) => i.id === id)?.read_at === null;
    set({ items: state.items.map((i) => (i.id === id ? { ...i, read_at: i.read_at ?? new Date().toISOString() } : i)), unread: Math.max(0, state.unread - (wasUnread ? 1 : 0)) });
    try {
        const r = await api.post<{ unread: number }>(`/notifications/${id}/read`);
        set({ unread: r.unread });
        relay({ type: 'state', read: id, unread: r.unread });
    } catch {
        void loadFeed();
    }
}

export async function markAllRead(): Promise<void> {
    set({ items: state.items.map((i) => ({ ...i, read_at: i.read_at ?? new Date().toISOString() })), unread: 0 });
    try {
        await api.post('/notifications/read-all');
        relay({ type: 'state', read: 'all', unread: 0 });
    } catch {
        void loadFeed();
    }
}

export async function removeNotification(id: string): Promise<void> {
    set({ items: state.items.filter((i) => i.id !== id) });
    try {
        const r = await api.delete<{ unread: number }>(`/notifications/${id}`);
        set({ unread: r.unread });
        relay({ type: 'state', removed: id, unread: r.unread });
    } catch {
        void loadFeed();
    }
}
