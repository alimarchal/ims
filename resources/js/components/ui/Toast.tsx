import { createContext, useCallback, useContext, useMemo, useRef, useState, type ReactNode } from 'react';
import { AlertTriangle, CheckCircle2, Info, Loader2, XCircle, X } from 'lucide-react';
import { t } from '@/lib/i18n';
import { cue } from '@/lib/feedback';

export type ToastTone = 'success' | 'error' | 'info' | 'warning' | 'loading';

interface ToastItem {
    id: number;
    tone: ToastTone;
    message: string;
    action?: { label: string; onClick: () => void };
}

export interface ToastOptions {
    action?: { label: string; onClick: () => void };
    /** ms; 0 = stays until dismissed. Default 4000. */
    duration?: number;
    /** true = no sound (the caller already played one, e.g. live notifications). */
    silent?: boolean;
}

/** Toasts are for SUCCESS and light info only. Errors that need attention go through `useDialog().error()` (a modal). */
export interface ToastApi {
    show: (message: string, tone?: ToastTone, options?: ToastOptions) => number;
    success: (message: string, options?: ToastOptions) => number;
    info: (message: string, options?: ToastOptions) => number;
    warning: (message: string, options?: ToastOptions) => number;
    /** Background, non-blocking failures only (autosave, refresh). */
    error: (message: string, options?: ToastOptions) => number;
    dismiss: (id: number) => void;
    /** Loading toast that flips to success/error when the promise settles. */
    promise: <T>(promise: Promise<T>, messages: { loading: string; success: string | ((value: T) => string); error?: string }) => Promise<T>;
}

const ToastContext = createContext<ToastApi | null>(null);

const icons: Record<ToastTone, ReactNode> = {
    success: <CheckCircle2 className="size-5 shrink-0 text-success" aria-hidden />,
    error: <XCircle className="size-5 shrink-0 text-danger" aria-hidden />,
    info: <Info className="size-5 shrink-0 text-accent" aria-hidden />,
    warning: <AlertTriangle className="size-5 shrink-0 text-warning" aria-hidden />,
    loading: <Loader2 className="size-5 shrink-0 animate-spin text-ink-3" aria-hidden />,
};

export function ToastProvider({ children }: { children: ReactNode }) {
    const [items, setItems] = useState<ToastItem[]>([]);
    const seq = useRef(0);
    const timers = useRef(new Map<number, number>());

    const dismiss = useCallback((id: number) => {
        window.clearTimeout(timers.current.get(id));
        timers.current.delete(id);
        setItems((prev) => prev.filter((x) => x.id !== id));
    }, []);

    const schedule = useCallback(
        (id: number, tone: ToastTone, duration?: number) => {
            window.clearTimeout(timers.current.get(id));
            const ms = duration ?? (tone === 'error' ? 7000 : 4000);
            if (ms > 0 && tone !== 'loading') timers.current.set(id, window.setTimeout(() => dismiss(id), ms));
        },
        [dismiss],
    );

    const show = useCallback(
        (message: string, tone: ToastTone = 'info', options?: ToastOptions) => {
            const id = ++seq.current;
            if (!options?.silent) cue(tone, 'own');
            setItems((prev) => [...prev.slice(-2), { id, tone, message, action: options?.action }]);
            schedule(id, tone, options?.duration);
            return id;
        },
        [schedule],
    );

    const api = useMemo<ToastApi>(
        () => ({
            show,
            success: (m, o) => show(m, 'success', o),
            error: (m, o) => show(m, 'error', o),
            info: (m, o) => show(m, 'info', o),
            warning: (m, o) => show(m, 'warning', o),
            dismiss,
            promise: async (promise, messages) => {
                const id = show(messages.loading, 'loading');
                const update = (tone: ToastTone, message: string) => {
                    setItems((prev) => prev.map((x) => (x.id === id ? { ...x, tone, message } : x)));
                    cue(tone, 'own');
                    schedule(id, tone);
                };
                try {
                    const value = await promise;
                    update('success', typeof messages.success === 'function' ? messages.success(value) : messages.success);
                    return value;
                } catch (err) {
                    update('error', messages.error ?? (err instanceof Error ? err.message : t('common.error')));
                    throw err;
                }
            },
        }),
        [show, dismiss, schedule],
    );

    return (
        <ToastContext.Provider value={api}>
            {children}
            {/* top-centre on phones (clear of the bottom tab bar), bottom-end on larger screens */}
            <div
                className="no-print pointer-events-none fixed inset-x-0 top-3 z-[70] mx-auto flex w-[min(26rem,calc(100vw-1.5rem))] flex-col gap-2 md:inset-x-auto md:end-6 md:top-auto md:bottom-6 md:mx-0"
                role="region"
                aria-label={t('toast.region')}
            >
                {items.map((x) => (
                    <div
                        key={x.id}
                        role={x.tone === 'error' ? 'alert' : 'status'}
                        className="glass anim-pop pointer-events-auto flex items-center gap-3 rounded-2xl px-4 py-3 text-[14px] text-ink shadow-[var(--shadow-lg)]"
                        data-testid={`toast-${x.tone}`}
                    >
                        {icons[x.tone]}
                        <span className="min-w-0 flex-1 break-words">{x.message}</span>
                        {x.action ? (
                            <button
                                type="button"
                                onClick={() => {
                                    x.action?.onClick();
                                    dismiss(x.id);
                                }}
                                className="shrink-0 rounded-md px-1.5 text-[13px] font-semibold text-accent hover:underline"
                            >
                                {x.action.label}
                            </button>
                        ) : null}
                        <button type="button" onClick={() => dismiss(x.id)} aria-label={t('common.dismiss')} className="-me-1 grid size-7 shrink-0 place-items-center rounded-full text-ink-3 hover:bg-hover hover:text-ink">
                            <X className="size-3.5" aria-hidden />
                        </button>
                    </div>
                ))}
            </div>
        </ToastContext.Provider>
    );
}

export function useToast(): ToastApi {
    const ctx = useContext(ToastContext);
    if (!ctx) throw new Error('useToast must be used inside <ToastProvider>');
    return ctx;
}
