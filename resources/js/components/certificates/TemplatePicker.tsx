import { Check } from 'lucide-react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import type { TemplateInfo } from '@/components/certificates/types';

/** Gallery of certificate designs with live thumbnails (server cached PNG, offline). */
export function TemplatePicker({ templates, value, onChange, defaultKey }: { templates: TemplateInfo[]; value: string; onChange: (key: string) => void; defaultKey?: string }) {
    const { t } = useT();

    return (
        <ul className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-4" role="radiogroup" aria-label={t('cert.issue.design')}>
            {templates.map((tpl) => {
                const on = tpl.key === value;
                return (
                    <li key={tpl.key}>
                        <button
                            type="button"
                            role="radio"
                            aria-checked={on}
                            onClick={() => onChange(tpl.key)}
                            className={cn(
                                'group relative flex w-full flex-col gap-2 rounded-2xl bg-surface p-2.5 text-start shadow-[var(--shadow-xs)] transition hover:-translate-y-0.5 hover:shadow-[var(--shadow-md)]',
                                on && 'shadow-[0_0_0_2px_var(--accent-solid),var(--shadow-md)]',
                            )}
                        >
                            <span className={cn('flex items-center justify-center overflow-hidden rounded-xl bg-surface-3', tpl.orientation === 'portrait' ? 'aspect-[3/4]' : 'aspect-[4/3]')}>
                                <img src={tpl.thumb} alt="" loading="lazy" className="size-full object-contain" />
                            </span>
                            <span className="flex items-start gap-1.5 px-0.5">
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-[13px] font-semibold text-ink">{tpl.name}</span>
                                    <span className="block truncate text-[11px] text-ink-3">{tpl.orientation === 'portrait' ? t('cert.tpl.portrait') : t('cert.tpl.landscape')}{defaultKey === tpl.key ? ` · ${t('cert.tpl.default')}` : ''}</span>
                                </span>
                                {on ? <span className="grid size-5 shrink-0 place-items-center rounded-full bg-accent-solid text-white"><Check className="size-3.5" aria-hidden /></span> : null}
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}
