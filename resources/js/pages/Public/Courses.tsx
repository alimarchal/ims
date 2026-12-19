import { Link } from '@inertiajs/react';
import { BookOpen, CalendarClock, Clock3, Layers, UserPlus } from 'lucide-react';
import { PublicLayout, type Institute, type PublicBranch } from '@/components/online/PublicLayout';
import { formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

type Label = { en: string; ur: string };
interface Program { id: string; name: Label; kind: string; months: number | null; courses: number; fees: { label: Label; amount: number }[] }

export default function Courses({ code, institute, branches, pages, lang, programs, show_fees }: {
    code: string; institute: Institute; branches: PublicBranch[]; pages: string[]; lang: 'en' | 'ur' | null; programs: Program[]; show_fees: boolean;
}) {
    const { t, pick } = useT();
    return (
        <PublicLayout institute={institute} title={t('online.pub.coursesTitle')} lead={t('online.pub.coursesLead')} code={code} pages={pages} current="courses" lang={lang} phone={branches[0]?.phone}>
            {programs.length === 0 ? <p className="rounded-[18px] border border-line bg-surface p-6 text-center text-ink-2">{t('online.pub.noCourses')}</p> : null}
            <ul className="grid gap-3 sm:grid-cols-2" data-testid="public-courses">
                {programs.map((p) => (
                    <li key={p.id} className="flex flex-col rounded-[18px] border border-line bg-surface p-4 shadow-[var(--shadow-xs)]">
                        <div className="flex items-start gap-3">
                            <span className="grid size-10 shrink-0 place-items-center rounded-[12px] bg-accent-soft text-accent"><BookOpen className="size-5" aria-hidden /></span>
                            <div className="min-w-0">
                                <h2 dir="auto" className="text-[16px] leading-snug font-semibold text-ink">{pick(p.name)}</h2>
                                <p className="text-[12px] text-ink-3">{t(`online.kind.${p.kind}` as MessageKey)}</p>
                            </div>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[13px] text-ink-2">
                            {p.months ? <span className="inline-flex items-center gap-1"><Clock3 className="size-3.5" aria-hidden />{p.months === 1 ? t('online.pub.month1') : t('online.pub.months', { n: p.months })}</span> : null}
                            {p.courses > 0 ? <span className="inline-flex items-center gap-1"><Layers className="size-3.5" aria-hidden />{p.courses === 1 ? t('online.pub.course1') : t('online.pub.coursesCount', { n: p.courses })}</span> : null}
                        </div>
                        {show_fees && p.fees.length > 0 ? (
                            <dl className="mt-3 space-y-1 border-t border-line pt-3 text-[13px]">
                                {p.fees.map((f) => (
                                    <div key={f.label.en} className="flex justify-between gap-3"><dt className="text-ink-2">{pick(f.label)}</dt><dd className="font-semibold text-ink tabular-nums">{formatMoney(f.amount)}</dd></div>
                                ))}
                            </dl>
                        ) : null}
                    </li>
                ))}
            </ul>
            {show_fees ? <p className="mt-3 px-1 text-[12px] text-ink-3">{t('online.pub.feesNote')}</p> : null}
            {pages.includes('register') || pages.includes('book') ? (
                <div className="mt-6 grid gap-2 sm:grid-cols-2">
                    {pages.includes('register') ? <Link href={`/j/${code}/register`} className="inline-flex h-12 items-center justify-center gap-2 rounded-[12px] bg-accent-solid text-[15px] font-semibold text-white shadow-[var(--shadow-sm)]"><UserPlus className="size-5" aria-hidden />{t('online.pub.registerTitle')}</Link> : null}
                    {pages.includes('book') ? <Link href={`/j/${code}/book`} className="inline-flex h-12 items-center justify-center gap-2 rounded-[12px] border border-line bg-surface text-[15px] font-semibold text-accent"><CalendarClock className="size-5" aria-hidden />{t('online.pub.bookTitle')}</Link> : null}
                </div>
            ) : null}
        </PublicLayout>
    );
}
