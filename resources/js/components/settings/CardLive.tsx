import { useEffect, useRef, useState } from 'react';
import '../../../css/card-fonts.css';
import { SegmentedControl } from '@/components/ui';
import { cn } from '@/lib/cn';
import { api } from '@/lib/http';
import { useT } from '@/lib/i18n';

type Sample = 'photo' | 'plain' | 'urdu';
interface Faces {
    size: [number, number];
    sides: string[];
}
const MM = 96 / 25.4;

/** Live preview of the unsaved ID card settings. The server sends the same HTML the PDF is made from (all values are escaped there). */
export function CardLive({ values }: { values: object }) {
    const { t } = useT();
    const [sample, setSample] = useState<Sample>('photo');
    const [faces, setFaces] = useState<Faces | null>(null);
    const [failed, setFailed] = useState(false);
    const key = JSON.stringify({ ...values, sample });

    useEffect(() => {
        const ctl = new AbortController();
        const id = window.setTimeout(() => {
            api.post<Faces>('/students/cards/settings/preview', JSON.parse(key), ctl.signal)
                .then((f) => { setFaces(f); setFailed(false); })
                .catch(() => { if (!ctl.signal.aborted) setFailed(true); });
        }, 250);
        return () => { window.clearTimeout(id); ctl.abort(); };
    }, [key]);

    return (
        <div className="flex flex-col gap-4">
            <SegmentedControl<Sample> label={t('students.cards.sampleLabel')} size="sm" value={sample} onChange={setSample}
                options={(['photo', 'plain', 'urdu'] as const).map((v) => ({ value: v, label: t(`students.cards.sample.${v}`) }))} />
            <div className={cn('grid gap-4', faces && faces.size[0] < faces.size[1] ? 'grid-cols-2' : 'sm:grid-cols-2 xl:grid-cols-1')}>
                {(faces?.sides ?? []).map((html, i) => (
                    <figure key={i} className="flex min-w-0 flex-col gap-1.5">
                        <Face html={html} size={faces!.size} label={t(i === 0 ? 'students.cards.front' : 'students.cards.backSide')} />
                        <figcaption className="text-center text-[12px] text-ink-3">{t(i === 0 ? 'students.cards.front' : 'students.cards.backSide')}</figcaption>
                    </figure>
                ))}
            </div>
            <p role={failed ? 'alert' : undefined} className={cn('text-center text-[12px]', failed ? 'text-danger' : 'text-ink-3')}>{t(failed ? 'students.cards.previewFail' : 'students.cards.previewHint')}</p>
        </div>
    );
}

/** One face in real millimetres, scaled to the width it gets. White paper in both themes, always left to right, like the print. */
function Face({ html, size: [w, h], label }: { html: string; size: [number, number]; label: string }) {
    const box = useRef<HTMLDivElement>(null);
    const [scale, setScale] = useState(1);
    useEffect(() => {
        const el = box.current;
        if (!el) return;
        const ro = new ResizeObserver(() => setScale(el.clientWidth / (w * MM)));
        ro.observe(el);
        return () => ro.disconnect();
    }, [w]);
    return (
        <div ref={box} dir="ltr" role="img" aria-label={label} data-testid="card-face" className="relative w-full overflow-hidden rounded-[10px] bg-white shadow-[var(--shadow-md)]" style={{ aspectRatio: `${w} / ${h}` }}>
            <div className="absolute start-0 top-0 origin-top-left" style={{ width: `${w}mm`, height: `${h}mm`, transform: `scale(${scale})` }} dangerouslySetInnerHTML={{ __html: html }} />
        </div>
    );
}
