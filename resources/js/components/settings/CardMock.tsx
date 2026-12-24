import { UserRound } from 'lucide-react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';

interface Props {
    design: string;
    color: string;
    orientation: string;
    brand: string;
    logoPosition: string;
    logoSize: number;
    showName: boolean;
    photoShape: string;
    terms: string;
    company: string;
    logo: string | null;
}

/** Quick look of the student ID card while the settings change (proportions of a real card, sample data). The sample PDF is exact. */
export function CardMock({ design, color, orientation, brand, logoPosition, logoSize, showName, photoShape, terms, company, logo }: Props) {
    const { t } = useT();
    const portrait = orientation === 'portrait';
    const accent = color === 'bw' ? '#1d1d1f' : /^#[0-9a-f]{6}$/i.test(brand) ? brand : '#1d1d1f';
    const filled = (design === 'classic' || design === 'modern') && color !== 'bw';
    const center = logoPosition === 'center' || logoPosition === 'top';

    return (
        <div className="flex flex-col items-center gap-4">
            {/* a printed card is white paper in both themes and always shown left to right, like the PDF */}
            <div
                dir="ltr"
                role="img"
                aria-label={t('admin.card.preview')}
                className={cn('flex w-full flex-col overflow-hidden rounded-[14px] bg-white text-[#1d1d1f] shadow-[var(--shadow-md)]', portrait ? 'aspect-[54/86] max-w-56' : 'aspect-[86/54] max-w-90')}
            >
                <div
                    className={cn('flex items-center gap-2 px-3 py-2', center && 'justify-center', logoPosition === 'right' && 'flex-row-reverse')}
                    style={filled ? { background: accent, color: '#fff' } : { borderBottom: `2px solid ${accent}`, color: accent }}
                >
                    <span className="grid shrink-0 place-items-center overflow-hidden rounded bg-white" style={{ height: logoSize * 2.4, minWidth: logoSize * 2.4 }}>
                        {logo ? <img src={logo} alt="" className="h-full w-auto" /> : <span className="px-1 text-[10px] font-bold" style={{ color: accent }}>{company.slice(0, 2).toUpperCase()}</span>}
                    </span>
                    {showName ? <span className="line-clamp-2 text-[11px] leading-tight font-semibold">{company}</span> : null}
                </div>
                <div className={cn('flex flex-1 gap-3 p-3', portrait ? 'flex-col items-center text-center' : 'items-center')}>
                    <span
                        className={cn('grid shrink-0 place-items-center bg-[#eef0f3] text-[#8a8a8e]', photoShape === 'circle' ? 'size-18 rounded-full' : photoShape === 'rounded' ? 'h-20 w-16 rounded-xl' : 'h-20 w-16')}
                        style={{ boxShadow: `0 0 0 1.5px ${accent}` }}
                    >
                        <UserRound className="size-8" aria-hidden />
                    </span>
                    <div className="min-w-0 text-[10.5px] leading-snug">
                        <p className="text-[13px] font-bold">Ayesha Khan</p>
                        <p>Diploma in IT</p>
                        <p className="mt-1 text-[#55555a]">No. HO-2026-0001</p>
                        <p className="text-[#55555a]">Valid until 31-12-2026</p>
                    </div>
                </div>
                <div className="h-1.5 shrink-0" style={{ background: accent }} />
            </div>
            {terms ? <p className="line-clamp-4 w-full rounded-xl bg-surface-2 p-3 text-[12px] whitespace-pre-line text-ink-3" dir="auto">{terms}</p> : null}
            <p className="text-center text-[12px] text-ink-3">{t('admin.card.previewHint')}</p>
        </div>
    );
}
