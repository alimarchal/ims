/**
 * One place for "tell the user what happened": maps toasts/dialogs/live notifications to earcons, keeps the user's
 * feedback preferences in sync (server <-> localStorage <-> sound engine) and classifies failures for consistent display.
 *
 *   success / info / warning  -> toast (+ its sound)       error / rule violation -> modal (+ error or warning sound)
 *   network failure            -> offline banner / modal    419 / 401 -> session-expired modal      403 -> permission modal
 */
import { useSyncExternalStore } from 'react';
import { api, HttpError } from '@/lib/http';
import { DEFAULT_PREFS, persistPrefsLocally, sound, SOUND_LEVELS, type FeedbackPrefs, type PlaySource, type SoundLevel } from '@/lib/sound';

export type { FeedbackPrefs, SoundLevel } from '@/lib/sound';

/** Toast / dialog tone -> earcon level. `loading` and unknown tones are silent. */
export function levelForTone(tone: string): SoundLevel | null {
    switch (tone) {
        case 'success':
            return 'success';
        case 'error':
        case 'danger':
            return 'error';
        case 'warning':
            return 'warning';
        case 'info':
            return 'info';
        case 'urgent':
            return 'urgent';
        default:
            return null;
    }
}

/** Play the sound for a tone (called by the toast and dialog providers; `own` = caused by the user's own action). */
export function cue(tone: string, source: PlaySource = 'own'): void {
    const level = levelForTone(tone);
    if (level) sound.play(level, source);
}

// ---- preferences ----------------------------------------------------------------------------------------------------------------

function sanitize(raw: Partial<FeedbackPrefs> | null | undefined): FeedbackPrefs {
    const p = { ...DEFAULT_PREFS, ...(raw ?? {}) };
    return { ...p, volume: Math.min(100, Math.max(0, Number(p.volume) || 0)), muted_levels: (p.muted_levels ?? []).filter((l): l is SoundLevel => SOUND_LEVELS.includes(l)) };
}

function applyReducedMotion(on: boolean): void {
    if (typeof document !== 'undefined') document.documentElement.toggleAttribute('data-reduce-motion', on);
}

export function applyPrefs(raw: Partial<FeedbackPrefs>, persist = true): FeedbackPrefs {
    const p = sanitize({ ...sound.preferences, ...raw });
    sound.configure(p);
    applyReducedMotion(p.reduced_motion);
    if (persist) persistPrefsLocally(p);
    return p;
}

/** Server -> engine (called once after sign-in with the preferences the feed returned). */
export function adoptServerPrefs(raw: Partial<FeedbackPrefs> | undefined): void {
    if (raw) applyPrefs(raw);
}

/** Engine + server. The local change is applied first so the UI answers instantly; a failed save is reported by the caller. */
export async function savePrefs(patch: Partial<FeedbackPrefs>): Promise<FeedbackPrefs> {
    applyPrefs(patch);
    const saved = await api.put<FeedbackPrefs>('/notifications/preferences', patch);
    return applyPrefs(saved);
}

export function usePrefs(): FeedbackPrefs {
    useSyncExternalStore(
        (cb) => sound.subscribe(cb),
        () => sound.snapshotVersion,
        () => 0,
    );
    return sound.preferences;
}

if (typeof document !== 'undefined') applyReducedMotion(sound.preferences.reduced_motion);

// ---- failures --------------------------------------------------------------------------------------------------------------------

export type FailureKind = 'network' | 'session' | 'forbidden' | 'validation' | 'rule' | 'server';

/** How a thrown error should be presented: one decision table for forms, fetches and background jobs. */
export function classifyFailure(err: unknown): FailureKind {
    if (!(err instanceof HttpError)) return 'server';
    if (err.status === 0) return 'network';
    if (err.status === 401 || err.status === 419) return 'session';
    if (err.status === 403) return 'forbidden';
    if (err.status === 422) return Object.keys(err.errors).length > 0 ? 'validation' : 'rule';
    return 'server';
}

/** Sound level of a failure: rule violations and permission problems are warnings, everything else is an error. */
export function levelForFailure(kind: FailureKind): SoundLevel {
    return kind === 'rule' || kind === 'forbidden' || kind === 'session' || kind === 'validation' ? 'warning' : 'error';
}
