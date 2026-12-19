import { useCallback, useRef, useState } from 'react';
import { useDialog } from '@/components/ui/Dialogs';
import { HttpError, http } from '@/lib/http';

type Method = 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface ApiForm<T extends Record<string, unknown>> {
    data: T;
    set: <K extends keyof T>(key: K, value: T[K]) => void;
    setData: (next: T | ((prev: T) => T)) => void;
    /** First message per field from Laravel 422 `errors` (nested keys like `contacts.0.value` preserved). */
    errors: Record<string, string>;
    setError: (field: string, message: string) => void;
    processing: boolean;
    /** True once anything changed (use to warn before leaving). */
    dirty: boolean;
    /**
     * Send JSON. 422 field errors -> `errors` (and focus the first invalid field); a `RuleViolation` (422 + reason, no field errors) ->
     * rule modal; network / 403 / 5xx -> error modal. Rejects with the HttpError so callers can branch; resolves with the body.
     */
    submit: <R>(method: Method, url: string, opts?: { extra?: Record<string, unknown>; transform?: (d: T) => unknown; silent?: boolean }) => Promise<R>;
    clearErrors: () => void;
    reset: () => void;
}

/** Tell the shell that a form came back with field errors: it shows one "please correct the highlighted fields" toast. */
export function announceInvalid(count: number): void {
    if (typeof window !== 'undefined' && count > 0) window.dispatchEvent(new CustomEvent('ims:invalid', { detail: count }));
}

/** Focus + scroll to the first invalid control after a 422. */
export function focusFirstError(): void {
    window.requestAnimationFrame(() => {
        const el = document.querySelector<HTMLElement>('[aria-invalid="true"]');
        el?.focus({ preventScroll: true });
        el?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    });
}

/**
 * Form state for JSON endpoints (wizards, sheets, quick-create dialogs). For classic Inertia form posts use Inertia's `useForm`:
 * its `errors` plug into the same `<Field error>` props and RuleViolation arrives as `flash.rule` (shown by FlashBridge).
 */
export function useApiForm<T extends Record<string, unknown>>(initial: T): ApiForm<T> {
    const dialog = useDialog();
    const first = useRef(initial);
    const [data, setDataState] = useState<T>(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [dirty, setDirty] = useState(false);

    const set = useCallback(<K extends keyof T>(key: K, value: T[K]) => {
        setDataState((d) => ({ ...d, [key]: value }));
        setDirty(true);
        setErrors((e) => {
            if (!((key as string) in e)) return e;
            const { [key as string]: _drop, ...rest } = e;
            return rest;
        });
    }, []);

    const setData = useCallback((next: T | ((prev: T) => T)) => {
        setDataState(next);
        setDirty(true);
    }, []);

    const submit = useCallback(
        async <R,>(method: Method, url: string, opts: { extra?: Record<string, unknown>; transform?: (d: T) => unknown; silent?: boolean } = {}): Promise<R> => {
            setProcessing(true);
            setErrors({});
            try {
                const body = opts.transform ? opts.transform(data) : { ...data, ...opts.extra };
                const res = await http<R>(method, url, { body });
                setDirty(false);
                return res;
            } catch (e) {
                if (e instanceof HttpError && e.status === 422 && Object.keys(e.errors).length) {
                    setErrors(e.firstErrors);
                    focusFirstError();
                    announceInvalid(Object.keys(e.firstErrors).length);
                } else if (!opts.silent) {
                    if (e instanceof HttpError && e.reason && e.status !== 0) void dialog.rule({ reason: e.reason, message: e.message });
                    else if (!(e instanceof HttpError && (e.status === 419 || e.status === 401))) void dialog.error(e);
                }
                throw e;
            } finally {
                setProcessing(false);
            }
        },
        [data, dialog],
    );

    return {
        data,
        set,
        setData,
        errors,
        setError: (f, m) => setErrors((e) => ({ ...e, [f]: m })),
        processing,
        dirty,
        submit,
        clearErrors: () => setErrors({}),
        reset: () => {
            setDataState(first.current);
            setErrors({});
            setDirty(false);
        },
    };
}
