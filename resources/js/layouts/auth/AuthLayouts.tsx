import type { ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import { Languages, Moon, ShieldCheck, Sun, WifiOff } from 'lucide-react';
import { IconButton } from '@/components/ui';
import { FlashBridge } from '@/components/shell/FlashBridge';
import { BrandMark } from '@/components/shell/Sidebar';
import { LanguageToggle } from '@/components/shell/UserMenu';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { useShared } from '@/lib/shared';
import { useTheme } from '@/lib/theme';

/*
 * The three auth layouts of the Laravel React starter kit (auth-simple, auth-card, auth-split), on our tokens and frosted look.
 * Pages pick one through GuestLayout's `variant`: login = split, forgot / reset = card, two-factor = simple.
 */
export interface AuthLayoutProps {
    title: string;
    subtitle?: ReactNode;
    footer?: ReactNode;
    children: ReactNode;
}

function Toolbar({ className }: { className?: string }) {
    const theme = useTheme();
    const { t } = useT();
    return (
        <div className={cn('flex items-center justify-end gap-1', className)}>
            <LanguageToggle />
            <IconButton
                label={theme.resolved === 'dark' ? t('theme.light') : t('theme.dark')}
                icon={theme.resolved === 'dark' ? <Sun className="size-[18px]" aria-hidden /> : <Moon className="size-[18px]" aria-hidden />}
                onClick={theme.toggle}
                data-testid="theme-toggle"
            />
        </div>
    );
}

function Heading({ title, subtitle, center = true }: { title: string; subtitle?: ReactNode; center?: boolean }) {
    return (
        <div className={cn('space-y-1.5', center && 'text-center')}>
            <h1 className="text-[24px] leading-tight font-bold tracking-tight text-ink">{title}</h1>
            {subtitle ? <p className="text-[14px] text-balance text-ink-3">{subtitle}</p> : null}
        </div>
    );
}

function Version() {
    const shared = useShared();
    return (
        <p className="text-center text-[11px] text-ink-3">
            {shared.app.name} <span className="ltr-iso">v{shared.app.version}</span>
        </p>
    );
}

function LogoLink({ withName }: { withName?: boolean }) {
    const shared = useShared();
    const name = shared.company?.short_name || shared.company?.name || shared.app.name;
    return (
        <Link href="/" className="flex flex-col items-center gap-2 rounded-xl outline-none focus-visible:shadow-[var(--ring)]" aria-label={name}>
            <BrandMark company={shared.company} size="lg" />
            {withName ? <span dir="auto" className="text-[14px] font-semibold text-ink">{name}</span> : null}
        </Link>
    );
}

const gradient = 'bg-[radial-gradient(1200px_600px_at_10%_-10%,rgb(10_132_255/0.14),transparent),radial-gradient(900px_500px_at_110%_110%,rgb(94_92_230/0.14),transparent)]';

/** auth-simple: logo, heading and the form straight on the page. */
export function AuthSimpleLayout({ title, subtitle, footer, children }: AuthLayoutProps) {
    return (
        <div className={cn('relative flex min-h-dvh flex-col', gradient)}>
            <Head title={title} />
            <FlashBridge />
            <Toolbar className="p-3" />
            <main className="flex flex-1 items-start justify-center px-6 pt-[8dvh] pb-10 sm:items-center sm:pt-0">
                <div className="flex w-full max-w-sm flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <LogoLink />
                        <Heading title={title} subtitle={subtitle} />
                    </div>
                    <div>{children}</div>
                    {footer ? <div className="text-center text-[13px] text-ink-3">{footer}</div> : null}
                    <Version />
                </div>
            </main>
        </div>
    );
}

/** auth-card: logo above a frosted card (the IMS default). */
export function AuthCardLayout({ title, subtitle, footer, children }: AuthLayoutProps) {
    return (
        <div className={cn('relative flex min-h-dvh flex-col', gradient)}>
            <Head title={title} />
            <FlashBridge />
            <Toolbar className="p-3" />
            <main className="flex flex-1 items-start justify-center px-4 pt-[5dvh] pb-10 sm:items-center sm:pt-0">
                <div className="flex w-full max-w-[440px] flex-col gap-6">
                    <div className="flex justify-center">
                        <LogoLink withName />
                    </div>
                    <div className="glass rounded-[22px] px-6 py-7 shadow-[var(--shadow-lg)] sm:px-10 sm:py-9">
                        <Heading title={title} subtitle={subtitle} />
                        <div className="mt-7">{children}</div>
                    </div>
                    {footer ? <div className="text-center text-[13px] text-ink-3">{footer}</div> : null}
                    <Version />
                </div>
            </main>
        </div>
    );
}

/** auth-split: brand panel on the start half (>= 1024 px), form on the other half. */
export function AuthSplitLayout({ title, subtitle, footer, children }: AuthLayoutProps) {
    const shared = useShared();
    const { t } = useT();
    const name = shared.company?.name || shared.app.name;
    const points = [
        { icon: WifiOff, text: t('access.login.pointOffline') },
        { icon: Languages, text: t('access.login.pointLanguage') },
        { icon: ShieldCheck, text: t('access.login.pointSecure') },
    ];
    return (
        <div className="relative grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <Head title={title} />
            <FlashBridge />
            <aside className="relative hidden overflow-hidden p-10 text-white lg:flex lg:flex-col" aria-hidden={false}>
                <div className="absolute inset-0 bg-[linear-gradient(140deg,#0a2a5e_0%,#0b4fb3_45%,#5e5ce6_100%)]" />
                <div className="absolute -start-24 -bottom-32 size-[520px] rounded-full bg-white/10 blur-3xl" />
                <div className="absolute -end-16 top-10 size-72 rounded-full bg-[#64d2ff]/20 blur-3xl" />
                <Link href="/" className="relative z-10 flex items-center gap-3 text-[18px] font-semibold">
                    <BrandMark company={shared.company} />
                    <span dir="auto">{name}</span>
                </Link>
                <div className="relative z-10 mt-auto max-w-md">
                    <p className="text-[30px] leading-tight font-bold tracking-tight">{t('access.login.tagline')}</p>
                    <ul className="mt-8 flex flex-col gap-4">
                        {points.map((p) => (
                            <li key={p.text} className="flex items-center gap-3 text-[15px] text-white/90">
                                <span className="grid size-9 shrink-0 place-items-center rounded-[10px] bg-white/15 backdrop-blur">
                                    <p.icon className="size-[18px]" aria-hidden />
                                </span>
                                {p.text}
                            </li>
                        ))}
                    </ul>
                    <p className="mt-10 text-[12px] text-white/60">
                        {shared.app.name} <span className="ltr-iso">v{shared.app.version}</span>
                    </p>
                </div>
            </aside>
            <div className={cn('flex flex-col', gradient, 'lg:bg-none lg:bg-bg')}>
                <Toolbar className="p-3" />
                <main className="flex flex-1 items-start justify-center px-6 pt-[4dvh] pb-10 sm:items-center sm:pt-0">
                    <div className="flex w-full max-w-[380px] flex-col gap-7">
                        <div className="flex justify-center lg:hidden">
                            <LogoLink withName />
                        </div>
                        <Heading title={title} subtitle={subtitle} center={false} />
                        <div>{children}</div>
                        {footer ? <div className="text-[13px] text-ink-3">{footer}</div> : null}
                        <div className="lg:hidden">
                            <Version />
                        </div>
                    </div>
                </main>
            </div>
        </div>
    );
}
