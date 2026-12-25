import { Link, router } from '@inertiajs/react';
import { Ban, Clock, FileQuestion, Hourglass, ServerCrash, WifiOff } from 'lucide-react';
import { buttonClass } from '@/components/ui/Button';
import { BRANCH_SWITCH_URL } from './BranchSwitcher';
import { t, type MessageKey } from '@/lib/i18n';

const ICONS = { 403: Ban, 404: FileQuestion, 419: Clock, 429: Hourglass, 500: ServerCrash, 503: ServerCrash, 0: WifiOff } as const;

/** Friendly full-page error: big icon, one sentence, one action. Used by pages/Errors/Error and the httpException overlay. */
export function ErrorView({ status, message, branch }: { status: number; message?: string | null; branch?: { id: string; name: string } | null }) {
    const known = ([403, 404, 419, 429, 500, 503, 0] as const).find((s) => s === status) ?? 500;
    const Icon = ICONS[known];
    return (
        <div className="flex min-h-[70dvh] flex-col items-center justify-center gap-4 px-6 py-16 text-center">
            <div className="grid size-20 place-items-center rounded-[24px] bg-surface shadow-[var(--shadow-md)]">
                <Icon className="size-9 text-ink-3" strokeWidth={1.5} aria-hidden />
            </div>
            {status > 0 ? <p className="text-[13px] font-semibold tracking-widest text-ink-3"><span className="ltr-iso">{status}</span></p> : null}
            <h1 className="text-[28px] font-semibold tracking-tight text-ink">{t(`errors.${known}.title` as MessageKey)}</h1>
            <p className="max-w-md text-[15px] text-ink-2">{message || t(`errors.${known}.body` as MessageKey)}</p>
            <div className="mt-2 flex flex-wrap justify-center gap-2">
                {known === 419 ? (
                    <button type="button" onClick={() => window.location.reload()} className={buttonClass('primary')}>{t('errors.reload')}</button>
                ) : (
                    <>
                        <button type="button" onClick={() => window.history.back()} className={buttonClass('secondary')}>{t('errors.back')}</button>
                        <Link href="/" className={buttonClass(branch ? 'secondary' : 'primary')}>{t('errors.home')}</Link>
                        {branch ? <button type="button" onClick={() => router.post(BRANCH_SWITCH_URL, { branch_id: branch.id })} className={buttonClass('primary')}>{t('errors.openIn', { branch: branch.name })}</button> : null}
                    </>
                )}
            </div>
        </div>
    );
}
