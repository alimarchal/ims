import { useEffect, useState, type ReactElement } from 'react';
import { router } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { Button, DialogProvider, Modal, ToastProvider, useToast } from '@/components/ui';
import { announceInvalid, focusFirstError } from '@/components/form/useApiForm';
import { ErrorBoundary } from '@/components/shell/ErrorBoundary';
import { ErrorView } from '@/components/shell/ErrorView';
import { clearSessionExpired, markSessionExpired, useSessionExpired } from '@/lib/session';
import { adoptServerLocale, t } from '@/lib/i18n';
import type { Locale } from '@/types/core';

/**
 * App plumbing that needs no page props:
 *  - Inertia `httpException` (non-Inertia error response): 419 -> session-expired modal; 403/404/5xx -> full error view (not Inertia's raw HTML modal)
 *  - session-expired modal (also raised by lib/http.ts on 401/419)
 *  - adopts the server locale on first visit
 *  - validation errors (Inertia form posts and useApiForm 422s): inline messages stay on the fields, plus one warning toast
 */
function AppEffects() {
    const expired = useSessionExpired();
    const toast = useToast();
    const [overlay, setOverlay] = useState<number | null>(null);

    useEffect(() => {
        const offHttp = router.on('httpException', (event) => {
            const status = event.detail.response.status;
            if (status === 419) {
                markSessionExpired();
                event.preventDefault();
            } else if (status === 403 || status === 404 || status === 429 || status >= 500) {
                setOverlay(status);
                event.preventDefault();
            }
        });
        const offNet = router.on('networkError', (event) => {
            setOverlay(0);
            event.preventDefault();
        });
        const offNav = router.on('navigate', (event) => {
            setOverlay(null);
            adoptServerLocale((event.detail.page.props as { locale?: Locale }).locale);
        });
        // persist the language choice on the server (users.locale / session): fire and forget, never blocks the UI
        const onLocale = (e: Event) => {
            const token = /(?:^|;\s*)XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1];
            void fetch('/locale', {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'manual',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) },
                body: JSON.stringify({ locale: (e as CustomEvent<Locale>).detail }),
            }).catch(() => undefined);
        };
        window.addEventListener('ims:locale', onLocale);
        const offInvalid = router.on('error', (event) => {
            announceInvalid(Object.keys(event.detail.errors ?? {}).length);
            focusFirstError();
        });
        let lastInvalid = 0;
        const onInvalid = (e: Event) => {
            const now = Date.now();
            if (now - lastInvalid < 1500) return;
            lastInvalid = now;
            const n = Number((e as CustomEvent<number>).detail) || 1;
            toast.warning(n > 1 ? t('validation.fixMany', { n }) : t('validation.fix'));
        };
        window.addEventListener('ims:invalid', onInvalid);
        return () => {
            window.removeEventListener('ims:locale', onLocale);
            window.removeEventListener('ims:invalid', onInvalid);
            offInvalid();
            offHttp();
            offNet();
            offNav();
        };
    }, []);

    return (
        <>
            {overlay !== null ? (
                <div className="fixed inset-0 z-[60] overflow-auto bg-bg">
                    <ErrorView status={overlay} />
                </div>
            ) : null}
            <Modal
                open={expired}
                onClose={clearSessionExpired}
                title={t('session.expired.title')}
                description={t('session.expired.body')}
                size="sm"
                centered
                icon={
                    <span className="grid size-12 place-items-center rounded-full bg-warning-soft text-warning">
                        <Clock className="size-6" aria-hidden />
                    </span>
                }
                footer={
                    <>
                        <Button onClick={clearSessionExpired}>{t('session.expired.stay')}</Button>
                        <Button variant="primary" data-autofocus onClick={() => window.location.assign('/login')}>
                            {t('session.expired.signin')}
                        </Button>
                    </>
                }
            />
        </>
    );
}

/** Pass as `withApp` to createInertiaApp. */
export function withProviders(app: ReactElement): ReactElement {
    return (
        <ErrorBoundary>
            <ToastProvider>
                <DialogProvider>
                    <AppEffects />
                    {app}
                </DialogProvider>
            </ToastProvider>
        </ErrorBoundary>
    );
}
