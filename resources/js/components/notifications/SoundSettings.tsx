import { useState } from 'react';
import { Play, Volume2 } from 'lucide-react';
import { Card, useToast } from '@/components/ui';
import { Switch } from '@/components/ui/Field';
import { levelLabel, LEVEL_ICON, LEVEL_TONE } from '@/components/notifications/parts';
import { savePrefs, usePrefs } from '@/lib/feedback';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/cn';
import { sound, SOUND_LEVELS, type FeedbackPrefs, type SoundLevel } from '@/lib/sound';

/** Sound, volume, quiet mode, reduced motion, per-type mute and "Test sound" buttons. Saves instantly (server + this device). */
export function SoundSettings() {
    const prefs = usePrefs();
    const toast = useToast();
    const [locked, setLocked] = useState(!sound.isUnlocked);

    const save = async (patch: Partial<FeedbackPrefs>) => {
        try {
            await savePrefs(patch);
        } catch {
            toast.warning(t('notif.settings.saveFailed'));
        }
    };
    const test = (level: SoundLevel) => {
        sound.unlock(); // the click is the user gesture
        setLocked(false);
        sound.play(level, 'test');
    };
    const toggleMute = (level: SoundLevel) => {
        const muted = prefs.muted_levels.includes(level) ? prefs.muted_levels.filter((l) => l !== level) : [...prefs.muted_levels, level];
        void save({ muted_levels: muted });
    };

    return (
        <div className="grid items-start gap-5 2xl:grid-cols-2" data-testid="sound-settings">
            <Card flush className="divide-y divide-line [&>*]:px-4 [&>*]:py-3.5 sm:[&>*]:px-5">
                <Switch label={t('notif.settings.sound')} description={t('notif.settings.soundHint')} checked={prefs.sound_enabled} onChange={(v) => void save({ sound_enabled: v })} />
                <div className={cn('flex items-center gap-3', !prefs.sound_enabled && 'opacity-45')}>
                    <Volume2 className="size-5 shrink-0 text-ink-3" aria-hidden />
                    <label htmlFor="feedback-volume" className="shrink-0 text-[14px] font-medium text-ink">
                        {t('notif.settings.volume')}
                    </label>
                    <input
                        id="feedback-volume"
                        type="range"
                        min={0}
                        max={100}
                        step={5}
                        value={prefs.volume}
                        disabled={!prefs.sound_enabled}
                        onChange={(e) => sound.configure({ volume: Number(e.target.value) })}
                        onPointerUp={(e) => void save({ volume: Number((e.target as HTMLInputElement).value) })}
                        onKeyUp={(e) => void save({ volume: Number((e.target as HTMLInputElement).value) })}
                        className="h-2 min-w-0 flex-1 accent-[var(--accent-solid)]"
                    />
                    <span className="w-10 shrink-0 text-end text-[13px] text-ink-3 tabular-nums">{prefs.volume}%</span>
                </div>
                <Switch label={t('notif.settings.quiet')} description={t('notif.settings.quietHint')} checked={prefs.quiet_mode} onChange={(v) => void save({ quiet_mode: v })} disabled={!prefs.sound_enabled} />
                <Switch label={t('notif.settings.motion')} description={t('notif.settings.motionHint')} checked={prefs.reduced_motion} onChange={(v) => void save({ reduced_motion: v })} />
            </Card>

            <Card>
                <h2 className="text-[15px] font-semibold text-ink">{t('notif.settings.test')}</h2>
                <p className="mt-0.5 text-[13px] text-ink-3">{t('notif.settings.testHint')}</p>
                {locked ? <p className="mt-2 text-[12px] text-warning">{t('notif.settings.locked')}</p> : null}
                <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    {SOUND_LEVELS.map((l) => {
                        const Icon = LEVEL_ICON[l];
                        return (
                            <div key={l} className="flex items-center gap-2 rounded-xl border border-line bg-surface-2 p-2">
                                <span className={cn('grid size-9 shrink-0 place-items-center rounded-full', LEVEL_TONE[l])}>
                                    <Icon className="size-[18px]" aria-hidden />
                                </span>
                                <span className="min-w-0 flex-1 truncate text-[14px] font-medium text-ink">{levelLabel(l)}</span>
                                <button
                                    type="button"
                                    onClick={() => test(l)}
                                    aria-label={t('notif.settings.play', { level: levelLabel(l) })}
                                    title={t('notif.settings.play', { level: levelLabel(l) })}
                                    data-testid={`test-sound-${l}`}
                                    className="grid size-10 place-items-center rounded-full bg-accent-solid text-white transition active:scale-95 lg:size-9"
                                >
                                    <Play className="size-4 rtl:rotate-180" aria-hidden />
                                </button>
                            </div>
                        );
                    })}
                </div>
            </Card>

            <Card>
                <h2 className="text-[15px] font-semibold text-ink">{t('notif.settings.mute')}</h2>
                <div className="mt-3 flex flex-wrap gap-2">
                    {SOUND_LEVELS.map((l) => {
                        const muted = prefs.muted_levels.includes(l);
                        return (
                            <button key={l} type="button" role="switch" aria-checked={muted} onClick={() => toggleMute(l)} className={cn('h-9 rounded-full px-3.5 text-[13px] font-medium transition', muted ? 'bg-ink text-bg' : cn(LEVEL_TONE[l], 'opacity-90'))}>
                                {levelLabel(l)}
                            </button>
                        );
                    })}
                </div>
            </Card>
        </div>
    );
}
