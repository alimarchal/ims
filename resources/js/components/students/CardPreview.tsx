import { useState } from 'react';
import { Select } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    open: boolean;
    onClose: () => void;
    studentId: string;
    admissionNo: string;
}

const DESIGNS = ['classic', 'modern', 'minimal', 'compact'] as const;

/** ID card preview with print-time choices (design, colour, orientation); empty = the institute / branch card settings. */
export function CardPreview({ open, onClose, studentId, admissionNo }: Props) {
    const { t } = useT();
    const [o, setO] = useState({ design: '', color: '', orientation: '' });
    const q = new URLSearchParams(Object.entries(o).filter(([, v]) => v !== '')).toString();
    const src = open ? `/students/${studentId}/id-card.pdf${q ? `?${q}` : ''}` : null;
    const def = { value: '', label: t('students.card.default') };
    const set = (k: keyof typeof o) => (e: { target: { value: string } }) => setO((x) => ({ ...x, [k]: e.target.value }));
    return (
        <PdfPreview
            open={open}
            onClose={onClose}
            title={t('students.print.card')}
            src={src}
            downloadName={`student-card-${admissionNo}.pdf`}
            toolbar={
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3" data-testid="card-options">
                    <Select label={t('students.card.design')} value={o.design} onChange={set('design')}
                        options={[def, ...DESIGNS.map((d) => ({ value: d, label: t(`students.card.design.${d}` as MessageKey) }))]} />
                    <Select label={t('students.card.color')} value={o.color} onChange={set('color')}
                        options={[def, { value: 'color', label: t('students.card.color.color') }, { value: 'bw', label: t('students.card.color.bw') }]} />
                    <Select label={t('students.card.orientation')} value={o.orientation} onChange={set('orientation')}
                        options={[def, { value: 'landscape', label: t('students.card.orientation.landscape') }, { value: 'portrait', label: t('students.card.orientation.portrait') }]} />
                </div>
            }
        />
    );
}
