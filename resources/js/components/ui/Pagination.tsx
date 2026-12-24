import { useId } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { SelectPicker } from '@/components/ui/SearchSelect';
import type { PageMeta } from '@/types/core';
import { t } from '@/lib/i18n';
import { formatNumber } from '@/lib/format';

const SIZES = [10, 25, 50, 100] as const;

interface Props {
    meta: PageMeta;
    onPage: (page: number) => void;
    onPerPage?: (n: number) => void;
    disabled?: boolean;
}

/** "1-25 of 340" + per-page + prev/next. Big targets, mirrored arrows in RTL. */
export function Pagination({ meta, onPage, onPerPage, disabled }: Props) {
    const sizeId = useId();
    const btn = 'grid size-10 place-items-center rounded-full text-ink-2 transition hover:bg-hover disabled:pointer-events-none disabled:opacity-35 lg:size-8';
    return (
        <nav aria-label={t('list.pagination')} className="no-print flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-[13px] text-ink-3 sm:px-6">
            <p aria-live="polite" data-testid="range">
                {meta.total === 0
                    ? t('list.noRows')
                    : t('list.range', { from: formatNumber(meta.from ?? 0), to: formatNumber(meta.to ?? 0), total: formatNumber(meta.total) })}
            </p>
            <div className="flex items-center gap-1.5">
                {onPerPage ? (
                    <div className="me-2 flex items-center gap-2">
                        <span className="max-sm:sr-only">{t('list.perPage')}</span>
                        <SelectPicker
                            id={sizeId}
                            label={t('list.perPage')}
                            value={String(meta.per_page)}
                            disabled={disabled}
                            onPick={(v) => onPerPage(Number(v))}
                            options={[...new Set([...SIZES, meta.per_page])].sort((a, b) => a - b).map((n) => ({ value: String(n), label: String(n) }))}
                            triggerProps={{ 'aria-label': t('list.perPage') }}
                            className="h-9 w-20 px-2.5 text-[13px] lg:h-8 lg:text-[13px]"
                        />
                    </div>
                ) : null}
                <button type="button" className={btn} disabled={disabled || meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)} aria-label={t('list.prev')}>
                    <ChevronLeft className="size-4 rtl:rotate-180" aria-hidden />
                </button>
                <span className="min-w-16 text-center text-ink-2 tabular-nums">
                    {t('list.pageOf', { page: formatNumber(meta.current_page), pages: formatNumber(meta.last_page) })}
                </span>
                <button type="button" className={btn} disabled={disabled || meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)} aria-label={t('list.next')}>
                    <ChevronRight className="size-4 rtl:rotate-180" aria-hidden />
                </button>
            </div>
        </nav>
    );
}
