/**
 * Offline earcons: every sound is synthesised with the Web Audio API (no audio files, no CDN).
 *
 *   success  rising two-note chime            error   low double buzz
 *   warning  mid "beating" tone pair           info    soft single ping
 *   urgent   bright three-note arpeggio (payment received, anything needing action now)
 *
 * Browsers only allow audio after a user gesture: `unlock()` is called on the first pointer/key event.
 * Preferences live server-side (`user_notification_preferences`) and are mirrored in localStorage (`ims.feedback`).
 */
import { readJson, writeJson } from '@/lib/storage';

export type SoundLevel = 'success' | 'error' | 'warning' | 'info' | 'urgent';
export const SOUND_LEVELS: ReadonlyArray<SoundLevel> = ['success', 'error', 'warning', 'info', 'urgent'];

export interface FeedbackPrefs {
    sound_enabled: boolean;
    /** 0..100 */
    volume: number;
    /** Quiet mode: only `error` and `urgent` make a sound, at half volume. */
    quiet_mode: boolean;
    /** Switch UI animations off (also honours the OS setting). */
    reduced_motion: boolean;
    muted_levels: SoundLevel[];
}

export const DEFAULT_PREFS: FeedbackPrefs = { sound_enabled: true, volume: 70, quiet_mode: false, reduced_motion: false, muted_levels: [] };
export const PREFS_KEY = 'ims.feedback';

interface Note {
    /** Hz */
    f: number;
    /** start offset, seconds */
    at: number;
    /** duration, seconds */
    d: number;
    wave: OscillatorType;
    /** peak gain 0..1 (before master volume) */
    g: number;
}

/** The earcon table. Exported for tests and the "Test sound" buttons. */
export const EARCONS: Record<SoundLevel, Note[]> = {
    success: [
        { f: 523.25, at: 0, d: 0.14, wave: 'sine', g: 0.55 }, // C5
        { f: 783.99, at: 0.11, d: 0.24, wave: 'sine', g: 0.6 }, // G5
    ],
    error: [
        { f: 155, at: 0, d: 0.13, wave: 'sawtooth', g: 0.4 },
        { f: 155, at: 0.19, d: 0.17, wave: 'sawtooth', g: 0.4 },
    ],
    warning: [
        { f: 392, at: 0, d: 0.3, wave: 'triangle', g: 0.42 }, // G4 + G#4: a beating pair, clearly "off"
        { f: 415.3, at: 0, d: 0.3, wave: 'triangle', g: 0.42 },
    ],
    info: [{ f: 880, at: 0, d: 0.22, wave: 'sine', g: 0.3 }],
    urgent: [
        { f: 1046.5, at: 0, d: 0.11, wave: 'triangle', g: 0.55 }, // C6
        { f: 1318.5, at: 0.1, d: 0.11, wave: 'triangle', g: 0.55 }, // E6
        { f: 1568, at: 0.2, d: 0.3, wave: 'triangle', g: 0.6 }, // G6
    ],
};

type CtxFactory = () => AudioContext | null;
const defaultFactory: CtxFactory = () => {
    const w = window as unknown as { AudioContext?: typeof AudioContext; webkitAudioContext?: typeof AudioContext };
    const Ctor = w.AudioContext ?? w.webkitAudioContext;
    return Ctor ? new Ctor() : null;
};

export type PlaySource = 'own' | 'live' | 'test';

export class SoundEngine {
    private ctx: AudioContext | null = null;
    private unlocked = false;
    private lastAt = 0;
    private lastLevel: SoundLevel | null = null;
    private prefs: FeedbackPrefs;
    private listeners = new Set<() => void>();
    private version = 0;
    /** Played earcons (level + volume) kept for diagnostics and tests. */
    readonly log: Array<{ level: SoundLevel; gain: number }> = [];

    constructor(
        private readonly factory: CtxFactory = defaultFactory,
        private readonly now: () => number = () => performance.now(),
        initial?: Partial<FeedbackPrefs>,
    ) {
        this.prefs = { ...DEFAULT_PREFS, ...initial };
    }

    get preferences(): FeedbackPrefs {
        return this.prefs;
    }

    get snapshotVersion(): number {
        return this.version;
    }

    get isUnlocked(): boolean {
        return this.unlocked;
    }

    configure(patch: Partial<FeedbackPrefs>): void {
        const next = { ...this.prefs, ...patch };
        next.volume = Math.min(100, Math.max(0, Math.round(next.volume)));
        next.muted_levels = SOUND_LEVELS.filter((l) => next.muted_levels.includes(l));
        this.prefs = next;
        this.version += 1;
        this.listeners.forEach((l) => l());
    }

    subscribe(cb: () => void): () => void {
        this.listeners.add(cb);
        return () => this.listeners.delete(cb);
    }

    /** Create/resume the AudioContext from inside a user gesture (autoplay policy). Safe to call repeatedly. */
    unlock(): void {
        if (!this.ctx) this.ctx = this.factory();
        if (this.ctx && this.ctx.state === 'suspended') void this.ctx.resume().catch(() => undefined);
        this.unlocked = this.ctx !== null;
    }

    /** Would this level be audible right now? (`test` ignores everything but the volume, so users can check their speakers). */
    audible(level: SoundLevel, source: PlaySource = 'live'): boolean {
        const p = this.prefs;
        if (source === 'test') return p.volume > 0;
        if (!p.sound_enabled || p.volume === 0 || p.muted_levels.includes(level)) return false;
        if (p.quiet_mode && level !== 'error' && level !== 'urgent') return false;
        return true;
    }

    /** Play the earcon of a level. Returns true when a sound was scheduled. */
    play(level: SoundLevel, source: PlaySource = 'live'): boolean {
        if (!this.audible(level, source)) return false;
        const t = this.now();
        // never stack identical cues (a burst of 20 live items should chirp once, not 20 times)
        if (source !== 'test' && t - this.lastAt < 350 && (this.lastLevel === level || level !== 'urgent')) return false;
        if (!this.ctx && navigator.userActivation?.hasBeenActive === false) return false; // the browser would only log a warning
        if (!this.ctx) this.ctx = this.factory();
        const ctx = this.ctx;
        if (!ctx) return false;
        if (ctx.state === 'suspended') {
            void ctx.resume().catch(() => undefined);
            if (!this.unlocked) return false; // no user gesture yet: browsers would drop it anyway
        }
        this.lastAt = t;
        this.lastLevel = level;

        const master = (this.prefs.volume / 100) * (this.prefs.quiet_mode && source !== 'test' ? 0.5 : 1) * 0.5;
        const start = ctx.currentTime + 0.01;
        for (const n of EARCONS[level]) {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = n.wave;
            osc.frequency.value = n.f;
            const peak = Math.max(0.0001, n.g * master);
            gain.gain.setValueAtTime(0.0001, start + n.at);
            gain.gain.exponentialRampToValueAtTime(peak, start + n.at + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + n.at + n.d);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(start + n.at);
            osc.stop(start + n.at + n.d + 0.03);
        }
        this.log.push({ level, gain: master });
        if (this.log.length > 50) this.log.shift();

        return true;
    }
}

function stored(): Partial<FeedbackPrefs> {
    return typeof localStorage === 'undefined' ? {} : readJson<Partial<FeedbackPrefs>>(PREFS_KEY, {});
}

/** The app-wide engine. */
export const sound = new SoundEngine(defaultFactory, () => performance.now(), stored());

export function persistPrefsLocally(prefs: FeedbackPrefs): void {
    writeJson(PREFS_KEY, prefs);
}

let gestureHooked = false;
/** Unlock audio on the first user gesture. */
export function hookAudioUnlock(): void {
    if (gestureHooked || typeof window === 'undefined') return;
    gestureHooked = true;
    const off = () => {
        sound.unlock();
        ['pointerdown', 'keydown', 'touchstart'].forEach((e) => window.removeEventListener(e, off, true));
    };
    ['pointerdown', 'keydown', 'touchstart'].forEach((e) => window.addEventListener(e, off, { capture: true, passive: true }));
}
