import { Head } from '@inertiajs/react';
import { LinkIcon } from 'lucide-react';
import { LanguageToggle } from '@/components/shell/UserMenu';
import { useT } from '@/lib/i18n';

/** Same page for unknown, expired, paused or switched-off links and bad tokens: it never says which. */
export default function Unavailable({ status }: { status: number }) {
    const { t } = useT();
    return (
        <div className="flex min-h-dvh flex-col bg-bg">
            <Head title={t('online.na.title')} />
            <div className="flex justify-end p-3"><LanguageToggle /></div>
            <main className="flex flex-1 items-center justify-center px-6 pb-20">
                <div className="max-w-sm text-center">
                    <span className="mx-auto mb-5 grid size-16 place-items-center rounded-full bg-surface-2 text-ink-3"><LinkIcon className="size-7" aria-hidden /></span>
                    <h1 className="text-[22px] font-bold text-ink">{t('online.na.title')}</h1>
                    <p className="mt-2 text-[15px] text-ink-2">{status === 429 ? t('online.na.busy') : t('online.na.text')}</p>
                </div>
            </main>
        </div>
    );
}
