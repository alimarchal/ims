import { Link } from '@inertiajs/react';
import { Check, ChevronRight, Circle } from 'lucide-react';
import { Badge, Card } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

interface Step { key: string; done: boolean; count: number; href: string; optional: boolean; allowed: boolean }
interface Props { steps: Step[]; progress: { done: number; total: number } }

export default function CatalogHome({ steps, progress }: Props) {
    const { t } = useT();
    const pct = progress.total ? Math.round((progress.done / progress.total) * 100) : 0;
    const complete = progress.done >= progress.total;
    const next = steps.find((s) => !s.done && !s.optional);

    return (
        <AppLayout title={t('catalog.home.title')} subtitle={t('catalog.home.subtitle')} narrow>
            <Card className="mb-4">
                <div className="flex items-center justify-between gap-3">
                    <div>
                        <p className="text-[13px] font-medium text-ink-3">{t('catalog.home.progress')}</p>
                        <p className="text-[22px] font-semibold tabular-nums text-ink">{t('catalog.home.of', { done: progress.done, total: progress.total })}</p>
                    </div>
                    {complete ? <Badge tone="success">{t('catalog.home.ready')}</Badge> : null}
                </div>
                <div className="mt-3 h-2 overflow-hidden rounded-full bg-active" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('catalog.home.progress')}>
                    <div className="h-full rounded-full bg-accent-solid transition-[width] duration-500" style={{ width: `${pct}%` }} />
                </div>
                {next && next.allowed ? <p className="mt-3 text-[13px] text-ink-2">{t('catalog.home.next', { step: t(`catalog.step.${next.key}` as MessageKey) })}</p> : null}
            </Card>
            <Card flush>
                <ol className="divide-y divide-line">
                    {steps.map((s, i) => {
                        const label = t(`catalog.step.${s.key}` as MessageKey);
                        const body = (
                            <>
                                <span className={cn('grid size-8 shrink-0 place-items-center rounded-full', s.done ? 'bg-success-solid text-white' : 'bg-active text-ink-3')}>
                                    {s.done ? <Check className="size-4" aria-hidden /> : <Circle className="size-3" aria-hidden />}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="flex flex-wrap items-center gap-2 font-medium text-ink">
                                        <span className="ltr-iso text-[12px] text-ink-3">{i + 1}</span>{label}
                                        {s.optional ? <Badge>{t('catalog.optional')}</Badge> : null}
                                    </span>
                                    <span className="block text-[13px] text-ink-3">{t(`catalog.step.${s.key}.hint` as MessageKey)}{s.count > 0 ? ` · ${t('catalog.home.count', { n: s.count })}` : ''}</span>
                                </span>
                                {s.allowed ? <ChevronRight className="size-4 shrink-0 text-ink-3 rtl:rotate-180" aria-hidden /> : null}
                            </>
                        );
                        return (
                            <li key={s.key}>
                                {s.allowed ? (
                                    <Link href={s.href} className="flex items-center gap-3 px-4 py-3.5 transition hover:bg-hover sm:px-6" data-testid={`step-${s.key}`}>{body}</Link>
                                ) : (
                                    <div className="flex items-center gap-3 px-4 py-3.5 opacity-60 sm:px-6">{body}</div>
                                )}
                            </li>
                        );
                    })}
                </ol>
            </Card>
        </AppLayout>
    );
}
