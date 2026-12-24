import { Link } from '@inertiajs/react';
import { ArrowRight, BadgePercent, BookOpen, Building2, CalendarDays, Check, Clock, DoorOpen, Gauge, GraduationCap, Receipt, Tags, Timer, Upload, type LucideIcon } from 'lucide-react';
import { Badge, Card, CardHeader, LinkButton } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

interface Step { key: string; done: boolean; count: number; href: string; optional: boolean; allowed: boolean }
interface Props { steps: Step[]; progress: { done: number; total: number } }

const ICON: Record<string, LucideIcon> = {
    branches: Building2, courses: BookOpen, programs: GraduationCap, pace_plans: Gauge, rooms: DoorOpen, slots: Clock, fee_types: Tags, fee_rates: Receipt, calendar: CalendarDays, discounts: BadgePercent, late_fee: Timer,
};

export default function CatalogHome({ steps, progress }: Props) {
    const { t } = useT();
    const pct = progress.total ? Math.round((progress.done / progress.total) * 100) : 0;
    const next = steps.find((s) => !s.done && !s.optional);
    const name = (s: Step) => t(`catalog.step.${s.key}` as MessageKey);
    const groups = [{ key: 'setup', rows: steps.filter((s) => !s.optional) }, { key: 'optional', rows: steps.filter((s) => s.optional) }].filter((g) => g.rows.length);

    return (
        <AppLayout title={t('catalog.home.title')} subtitle={t('catalog.home.subtitle')}>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="grid gap-8 max-xl:order-2">
                    {groups.map((g) => (
                        <section key={g.key} aria-label={t(`catalog.home.${g.key}` as MessageKey)}>
                            <h2 className="mb-3 text-[17px] font-semibold text-ink">{t(`catalog.home.${g.key}` as MessageKey)}</h2>
                            <ol className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
                                {g.rows.map((s) => {
                                    const Icon = ICON[s.key] ?? BookOpen;
                                    const body = (
                                        <Card interactive={s.allowed} className={cn('flex h-full items-start gap-3', !s.allowed && 'opacity-60')}>
                                            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent"><Icon className="size-5" aria-hidden /></span>
                                            <span className="min-w-0 flex-1">
                                                <span className="flex items-start justify-between gap-2">
                                                    <span className="text-[15.5px] font-semibold text-ink">{name(s)}</span>
                                                    {s.done ? <span className="grid size-6 shrink-0 place-items-center rounded-full bg-success-solid text-white"><Check className="size-3.5" aria-hidden /></span> : null}
                                                </span>
                                                <span className="block text-[13px] text-ink-3">{t(`catalog.step.${s.key}.hint` as MessageKey)}</span>
                                                <span className={cn('mt-1.5 block text-[13px] font-medium tabular-nums', s.done ? 'text-ink-2' : 'text-warning')}>{s.count > 0 ? t('catalog.home.count', { n: s.count }) : t('catalog.home.missing')}</span>
                                            </span>
                                        </Card>
                                    );
                                    return <li key={s.key}>{s.allowed ? <Link href={s.href} className="block h-full" data-testid={`step-${s.key}`}>{body}</Link> : body}</li>;
                                })}
                            </ol>
                        </section>
                    ))}
                </div>

                <aside className="grid gap-5 max-xl:order-1 md:grid-cols-2 xl:sticky xl:top-20 xl:grid-cols-1">
                    <Card>
                        <p className="text-[13px] font-medium text-ink-3">{t('catalog.home.progress')}</p>
                        <p className="text-[24px] font-semibold tabular-nums text-ink">{t('catalog.home.of', { done: progress.done, total: progress.total })}</p>
                        <div className="mt-3 h-2 overflow-hidden rounded-full bg-active" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('catalog.home.progress')}>
                            <div className="h-full rounded-full bg-accent-solid transition-[width] duration-500" style={{ width: `${pct}%` }} />
                        </div>
                        {next ? (
                            <div className="mt-5 border-t border-line pt-4">
                                <p className="text-[13px] text-ink-3">{t('catalog.home.nextTitle')}</p>
                                <p className="text-[16px] font-semibold text-ink">{name(next)}</p>
                                <p className="text-[13px] text-ink-2">{t(`catalog.step.${next.key}.hint` as MessageKey)}</p>
                                {next.allowed ? <LinkButton href={next.href} variant="primary" className="mt-3" icon={<ArrowRight className="size-4 rtl:rotate-180" aria-hidden />}>{t('catalog.home.open')}</LinkButton> : null}
                            </div>
                        ) : <div className="mt-4"><Badge tone="success">{t('catalog.home.ready')}</Badge><p className="mt-2 text-[13px] text-ink-2">{t('catalog.home.allDone')}</p></div>}
                    </Card>
                    {steps.some((s) => s.key === 'courses' && s.allowed) ? (
                        <Card>
                            <CardHeader title={t('catalog.home.shortcuts')} />
                            <LinkButton href="/academics/import" icon={<Upload className="size-4" aria-hidden />}>{t('catalog.import.title')}</LinkButton>
                        </Card>
                    ) : null}
                </aside>
            </div>
        </AppLayout>
    );
}
