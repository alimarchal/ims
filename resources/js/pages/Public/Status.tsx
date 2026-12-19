import { useState } from 'react';
import { Check, CircleCheck, CircleX, Copy, Hourglass, MapPin, Phone } from 'lucide-react';
import { Button } from '@/components/ui';
import { PublicLayout, type Institute } from '@/components/online/PublicLayout';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    institute: Institute;
    registration: {
        reference: string; status: 'pending' | 'approved' | 'rejected'; first_name: string; received: string;
        program: { en: string; ur: string } | null; branch: { name: string; phone: string | null; address: string | null };
    };
}

const ICON = { pending: Hourglass, approved: CircleCheck, rejected: CircleX } as const;
const TONE = { pending: 'bg-warning-soft text-warning', approved: 'bg-success-soft text-success', rejected: 'bg-danger-soft text-danger' } as const;

/** Applicant's status page (`/r/{token}`): reference, review progress, branch contact. No personal data beyond the first name. */
export default function Status({ institute, registration: r }: Props) {
    const { t, pick } = useT();
    const [copied, setCopied] = useState(false);
    const Icon = ICON[r.status];
    const steps = [t('online.status.step1'), t('online.status.step2'), t('online.status.step3')];
    const reached = r.status === 'pending' ? 1 : r.status === 'approved' ? 3 : 2;

    return (
        <PublicLayout institute={institute} title={t('online.status.title')} phone={r.branch.phone}>
            <div className="space-y-5" data-testid="public-status">
                <section className="rounded-[20px] border border-line bg-surface p-5 text-center shadow-[var(--shadow-sm)]">
                    <span className={cn('mx-auto grid size-16 place-items-center rounded-full', TONE[r.status])}><Icon className="size-8" aria-hidden /></span>
                    <p className="mt-3 text-[20px] font-bold text-ink">{t(`online.status.${r.status}` as MessageKey)}</p>
                    <p className="mt-1 text-[15px] text-ink-2">{t(`online.status.${r.status}Text` as MessageKey, { name: r.first_name })}</p>
                    <div className="mx-auto mt-5 max-w-xs rounded-[14px] bg-surface-2 px-4 py-3">
                        <p className="text-[12px] text-ink-3">{t('online.status.reference')}</p>
                        <div className="flex items-center justify-center gap-2">
                            <span className="ltr-iso font-mono text-[26px] font-bold tracking-[0.12em] text-ink" data-testid="reference">{r.reference}</span>
                            <Button variant="ghost" size="sm" aria-label={t('online.status.copy')} icon={copied ? <Check className="size-4" /> : <Copy className="size-4" />}
                                onClick={() => { void navigator.clipboard?.writeText(r.reference).then(() => setCopied(true)); }} />
                        </div>
                    </div>
                    <p className="mt-3 text-[12px] text-ink-3">{t('online.status.keep')}</p>
                </section>

                <ol className="grid grid-cols-3 gap-2" aria-label={t('online.status.title')}>
                    {steps.map((s, i) => (
                        <li key={s} className={cn('rounded-[14px] border px-2 py-3 text-center text-[12px] font-medium', i < reached ? 'border-transparent bg-accent-soft text-accent' : 'border-line bg-surface text-ink-3',
                            r.status === 'rejected' && i === 1 && 'bg-danger-soft text-danger')}>
                            <span className="mb-1 block text-[18px] font-bold tabular-nums">{i + 1}</span>{s}
                        </li>
                    ))}
                </ol>

                <section className="divide-y divide-line rounded-[18px] border border-line bg-surface text-[14px] shadow-[var(--shadow-xs)]">
                    <div className="flex justify-between gap-3 px-4 py-3"><span className="text-ink-3">{t('online.col.received')}</span><span className="text-ink">{formatDate(r.received, true)}</span></div>
                    {r.program ? <div className="flex justify-between gap-3 px-4 py-3"><span className="text-ink-3">{t('online.status.programme')}</span><span dir="auto" className="text-end text-ink">{pick(r.program)}</span></div> : null}
                    <div className="flex items-start gap-3 px-4 py-3"><MapPin className="mt-0.5 size-4 shrink-0 text-ink-3" aria-hidden /><span dir="auto" className="text-ink">{r.branch.name}{r.branch.address ? <span className="block text-[13px] text-ink-3">{r.branch.address}</span> : null}</span></div>
                    {r.branch.phone ? <a href={`tel:${r.branch.phone.replace(/[^\d+]/g, '')}`} className="flex items-center gap-3 px-4 py-3 text-accent"><Phone className="size-4" aria-hidden /><span className="ltr-iso">{r.branch.phone}</span></a> : null}
                </section>
            </div>
        </PublicLayout>
    );
}
