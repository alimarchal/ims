import { useState, type ReactNode } from 'react';
import { Check, ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';

export interface StepDef {
    key: string;
    title: string;
    description?: string;
}

/** Progress header for wizards. Horizontal with labels on tablet+, compact "Step 2 of 4" bar on phones. */
export function Stepper({ steps, current, onStepClick, free }: { steps: ReadonlyArray<StepDef>; current: number; onStepClick?: (index: number) => void; free?: boolean }) {
    const step = steps[current];
    return (
        <nav aria-label={t('wizard.progress')}>
            <div className={cn('sm:hidden', free && 'mb-2')}>
                <p className="text-[12px] font-medium text-ink-3">{t('wizard.stepOf', { n: current + 1, total: steps.length })}</p>
                <p className="text-[17px] font-semibold text-ink">{step?.title}</p>
                <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-active">
                    <div className="h-full rounded-full bg-accent-solid transition-[width] duration-300" style={{ width: `${((current + 1) / steps.length) * 100}%` }} />
                </div>
            </div>
            <ol className={cn('items-center gap-2 sm:flex', free ? 'flex' : 'hidden')}>
                {steps.map((s, i) => {
                    const done = !free && i < current;
                    const on = i === current;
                    const clickable = onStepClick && (free ? i !== current : i < current);
                    return (
                        <li key={s.key} className="flex min-w-0 flex-1 items-center gap-2 last:flex-none">
                            <button
                                type="button"
                                disabled={!clickable}
                                onClick={() => clickable && onStepClick(i)}
                                aria-current={on ? 'step' : undefined}
                                className="flex min-w-0 items-center gap-2.5 rounded-full text-start disabled:cursor-default"
                            >
                                <span
                                    className={cn(
                                        'grid size-8 shrink-0 place-items-center rounded-full text-[13px] font-semibold transition',
                                        done && 'bg-success-solid text-white',
                                        on && 'bg-accent-solid text-white shadow-[var(--ring)]',
                                        !done && !on && 'bg-active text-ink-3',
                                    )}
                                >
                                    {done ? <Check className="size-4" aria-hidden /> : <span className="ltr-iso">{i + 1}</span>}
                                </span>
                                <span className="min-w-0 max-lg:hidden">
                                    <span className={cn('block truncate text-[13px] font-semibold', on ? 'text-ink' : 'text-ink-3')}>{s.title}</span>
                                    {s.description ? <span className="block truncate text-[12px] text-ink-3">{s.description}</span> : null}
                                </span>
                            </button>
                            {i < steps.length - 1 ? <span className={cn('h-0.5 min-w-4 flex-1 rounded-full', done ? 'bg-success-solid' : 'bg-line')} aria-hidden /> : null}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

export interface WizardStep extends StepDef {
    render: () => ReactNode;
    /** Return an error message (shown in a modal by the caller) or true. Async allowed (server check). */
    validate?: () => boolean | Promise<boolean>;
}

interface WizardProps {
    steps: ReadonlyArray<WizardStep>;
    /** Called on the last step's primary button. */
    onFinish: () => void | Promise<void>;
    finishLabel?: string;
    busy?: boolean;
    /** Controlled step (optional). */
    step?: number;
    onStepChange?: (i: number) => void;
    onCancel?: () => void;
    /** Editing an existing record: every step is reachable from the header and the record can be saved from any step. */
    free?: boolean;
}

/**
 * Wizard shell: Stepper on top, one step's content, sticky Back / Next bar (thumb reach on phones). Each step validates before moving on.
 * Keep 3-6 steps with few fields each (reception staff: one decision per screen).
 */
export function Wizard({ steps, onFinish, finishLabel, busy, step: controlled, onStepChange, onCancel, free }: WizardProps) {
    const [inner, setInner] = useState(0);
    const [checking, setChecking] = useState(false);
    const current = controlled ?? inner;
    const go = (i: number) => {
        if (onStepChange) onStepChange(i);
        else setInner(i);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };
    const def = steps[current];
    const last = current === steps.length - 1;

    const next = async () => {
        if (!def) return;
        if (def.validate) {
            setChecking(true);
            try {
                if (!(await def.validate())) return;
            } finally {
                setChecking(false);
            }
        }
        if (last) await onFinish();
        else go(current + 1);
    };

    return (
        <div className="flex flex-col gap-6">
            <Stepper steps={steps} current={current} onStepClick={go} free={free} />
            <div key={def?.key} className="anim-pop">
                {def?.render()}
            </div>
            <div className="glass sticky bottom-[calc(env(safe-area-inset-bottom)+4.5rem)] z-10 -mx-4 flex items-center gap-2 border-t border-line px-4 py-3 md:bottom-0 sm:mx-0 sm:rounded-2xl sm:border sm:shadow-[var(--shadow-md)]">
                {current > 0 ? (
                    <Button variant="ghost" icon={<ChevronLeft className="size-4 rtl:rotate-180" aria-hidden />} onClick={() => go(current - 1)} disabled={busy || checking}>
                        {t('wizard.back')}
                    </Button>
                ) : onCancel ? (
                    <Button variant="ghost" onClick={onCancel}>
                        {t('common.cancel')}
                    </Button>
                ) : null}
                <div className="flex-1" />
                {free && !last ? (
                    <Button variant="tinted" onClick={() => void onFinish()} disabled={busy || checking} data-testid="wizard-save">
                        {finishLabel ?? t('common.save')}
                    </Button>
                ) : null}
                <Button
                    variant="primary"
                    onClick={() => void next()}
                    loading={busy || checking}
                    iconEnd={last ? undefined : <ChevronRight className="size-4 rtl:rotate-180" aria-hidden />}
                    data-testid="wizard-next"
                    className="min-w-24 sm:min-w-32"
                >
                    {last ? (finishLabel ?? t('wizard.finish')) : t('wizard.next')}
                </Button>
            </div>
        </div>
    );
}
