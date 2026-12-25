import { useState } from 'react';
import { FileText, Printer, Receipt } from 'lucide-react';
import { Button, IconButton, MenuItem, MenuSeparator, Popover, SegmentedControl, Switch, errorMessage, useToast } from '@/components/ui';
import { PdfPreview } from '@/components/print/PdfPreview';
import { useT } from '@/lib/i18n';

type Orient = 'auto' | 'portrait' | 'landscape';
interface Paper { format: 'a4' | '80mm'; bw: boolean; orient: Orient }

type Address = string | (() => Promise<string>);

export interface PrintMenuProps {
    title: string;
    /** PDF address of the document, or a function that prepares one (lists). The choices are added as `format`, `orient` and `bw`. */
    url?: Address;
    /** Instead of `url`: several documents to choose from (payslips, summary ...); the paper is then chosen in the preview. */
    docs?: ReadonlyArray<{ label: string; url: Address; thermal?: boolean }>;
    /** The document also has an 80 mm version. */
    thermal?: boolean;
    /** The document can be turned (tables). */
    orient?: boolean;
    /** False: the document is black and white only. */
    color?: boolean;
    /** Other versions of the same document (Urdu, with names ...): `params` go into the address. */
    extras?: ReadonlyArray<{ label: string; params: string }>;
    label?: string;
    variant?: 'secondary' | 'primary' | 'ghost' | 'tinted';
    size?: 'sm' | 'md';
    iconOnly?: boolean;
    disabled?: boolean;
}

/** The one print button of the app: A4, black and white or 80 mm slip, shown in the in-app preview where the paper can still be changed. */
export function PrintMenu({ title, url, docs, thermal = true, orient = false, color = true, extras = [], label, variant = 'secondary', size, iconOnly, disabled }: PrintMenuProps) {
    const { t } = useT();
    const toast = useToast();
    const [open, setOpen] = useState(false);
    const [base, setBase] = useState<string | null>(null);
    const [paper, setPaper] = useState<Paper>({ format: 'a4', bw: false, orient: 'auto' });
    const [doc, setDoc] = useState<{ label: string; thermal: boolean } | null>(null);
    const text = label ?? t('print.title');
    const roll = doc?.thermal ?? thermal;

    const start = async (address: Address, next: Partial<Paper> = {}, params = '') => {
        setPaper({ format: 'a4', bw: !color, orient: 'auto', ...next });
        setBase(null);
        setOpen(true);
        try {
            const href = typeof address === 'string' ? address : await address();
            setBase(params ? `${href}${href.includes('?') ? '&' : '?'}${params}` : href);
        } catch (e) {
            setOpen(false);
            toast.error(errorMessage(e));
        }
    };
    const set = (next: Partial<Paper>) => setPaper((p) => ({ ...p, ...next }));
    const a4 = paper.format === 'a4';
    const choice = new URLSearchParams({ format: paper.format, bw: paper.bw || !a4 ? '1' : '0', ...(orient && a4 ? { orient: paper.orient } : {}) });
    const src = base ? `${base}${base.includes('?') ? '&' : '?'}${choice.toString()}` : null;
    const icon = <Printer className="size-4" aria-hidden />;
    const file = <FileText className="size-4" aria-hidden />;

    return (
        <>
            <Popover label={text} role="menu" align="end"
                trigger={(p) => iconOnly
                    ? <IconButton {...p} variant="secondary" label={text} icon={icon} disabled={disabled} data-testid="print-menu" />
                    : <Button {...p} variant={variant} size={size} icon={icon} disabled={disabled} data-testid="print-menu">{text}</Button>}
            >
                {({ close }) => (
                    <>
                        {url ? <MenuItem icon={file} onClick={() => { close(); void start(url); }}>{t('print.a4')}</MenuItem> : null}
                        {url && color ? <MenuItem icon={file} onClick={() => { close(); void start(url, { bw: true }); }}>{t('print.bw')}</MenuItem> : null}
                        {url && thermal ? <MenuItem icon={<Receipt className="size-4" aria-hidden />} onClick={() => { close(); void start(url, { format: '80mm' }); }}>{t('print.80mm')}</MenuItem> : null}
                        {docs?.map((d) => <MenuItem key={d.label} icon={file} onClick={() => { close(); setDoc({ label: d.label, thermal: d.thermal ?? thermal }); void start(d.url); }}>{d.label}</MenuItem>)}
                        {extras.length ? <MenuSeparator /> : null}
                        {url ? extras.map((x) => <MenuItem key={x.params} icon={file} onClick={() => { close(); void start(url, {}, x.params); }}>{x.label}</MenuItem>) : null}
                    </>
                )}
            </Popover>
            <PdfPreview open={open} onClose={() => setOpen(false)} title={doc?.label ?? title} src={src}
                toolbar={roll || orient || color ? (
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2" data-testid="print-options">
                        {roll ? <SegmentedControl label={t('print.paper')} size="sm" value={paper.format} onChange={(format) => set({ format })}
                            options={[{ value: 'a4', label: 'A4' }, { value: '80mm', label: t('print.paper80') }]} /> : null}
                        {orient && a4 ? <SegmentedControl label={t('print.orient')} size="sm" value={paper.orient} onChange={(o) => set({ orient: o })}
                            options={(['auto', 'portrait', 'landscape'] as const).map((o) => ({ value: o, label: t(`print.orient.${o}`) }))} /> : null}
                        {color && a4 ? <Switch label={t('print.bwOnly')} checked={paper.bw} onChange={(bw) => set({ bw })} /> : null}
                    </div>
                ) : undefined}
            />
        </>
    );
}
