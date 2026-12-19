import type { ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { Moon, Sun } from 'lucide-react';
import { IconButton } from '@/components/ui';
import { FlashBridge } from '@/components/shell/FlashBridge';
import { Brand } from '@/components/shell/Sidebar';
import { LanguageToggle } from '@/components/shell/UserMenu';
import { useT } from '@/lib/i18n';
import { useShared } from '@/lib/shared';
import { useTheme } from '@/lib/theme';

/** Auth pages (login, forgot / reset password, 2FA): a single frosted card centred on a soft gradient. */
export default function GuestLayout({ title, subtitle, children, footer }: { title: string; subtitle?: ReactNode; children: ReactNode; footer?: ReactNode }) {
    const shared = useShared();
    const theme = useTheme();
    const { t } = useT();
    return (
        <div className="relative flex min-h-dvh flex-col bg-[radial-gradient(1200px_600px_at_10%_-10%,rgb(10_132_255/0.14),transparent),radial-gradient(900px_500px_at_110%_110%,rgb(94_92_230/0.14),transparent)]">
            <Head title={title} />
            <FlashBridge />
            <div className="flex items-center justify-end gap-1 p-3">
                <LanguageToggle />
                <IconButton label={theme.resolved === 'dark' ? t('theme.light') : t('theme.dark')} icon={theme.resolved === 'dark' ? <Sun className="size-[18px]" aria-hidden /> : <Moon className="size-[18px]" aria-hidden />} onClick={theme.toggle} />
            </div>
            <main className="flex flex-1 items-start justify-center px-4 pt-[6dvh] pb-10 sm:items-center sm:pt-0">
                <div className="w-full max-w-[420px]">
                    <div className="mb-6 flex justify-center">
                        <Brand company={shared.company} appName={shared.app.name} />
                    </div>
                    <div className="glass rounded-[22px] p-6 shadow-[var(--shadow-lg)] sm:p-8">
                        <h1 className="text-[24px] font-bold tracking-tight text-ink">{title}</h1>
                        {subtitle ? <p className="mt-1 text-[14px] text-ink-3">{subtitle}</p> : null}
                        <div className="mt-6">{children}</div>
                    </div>
                    {footer ? <div className="mt-5 text-center text-[13px] text-ink-3">{footer}</div> : null}
                    <p className="mt-8 text-center text-[11px] text-ink-3">
                        {shared.app.name} <span className="ltr-iso">v{shared.app.version}</span>
                    </p>
                </div>
            </main>
        </div>
    );
}
