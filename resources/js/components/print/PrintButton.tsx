import { ChevronDown, Printer } from 'lucide-react';
import { Button, MenuItem, Popover } from '@/components/ui';
import { t } from '@/lib/i18n';
import { printPage, type PrintOptions } from '@/components/print/usePrint';

interface Props {
    title?: string;
    /** Print only `.print-scope` (DataList passes true). */
    scoped?: boolean;
    /** Offer the 80 mm receipt layout (payment receipts). */
    receipt?: boolean;
    /** Extra menu entries (e.g. "PDF (exact A4)" opening PdfPreview). */
    extra?: ReadonlyArray<{ label: string; onClick: () => void }>;
    iconOnly?: boolean;
}

/** Print menu: A4 colour, A4 black & white, optional receipt + extra (server PDF) entries. */
export function PrintButton({ title, scoped, receipt, extra = [], iconOnly }: Props) {
    const go = (o: PrintOptions) => printPage({ scoped, title, ...o });
    return (
        <Popover
            label={t('print.title')}
            role="menu"
            align="end"
            trigger={(p) => (
                <Button {...p} icon={<Printer className="size-4" aria-hidden />} iconEnd={iconOnly ? undefined : <ChevronDown className="size-3.5 opacity-60" aria-hidden />} aria-label={t('print.title')} data-testid="print-button">
                    {iconOnly ? null : <span className="max-xl:sr-only">{t('print.title')}</span>}
                </Button>
            )}
        >
            {({ close }) => (
                <>
                    <MenuItem onClick={() => { close(); go({}); }}>{t('print.a4')}</MenuItem>
                    <MenuItem onClick={() => { close(); go({ bw: true }); }}>{t('print.bw')}</MenuItem>
                    {receipt ? <MenuItem onClick={() => { close(); go({ mode: 'receipt' }); }}>{t('print.receipt')}</MenuItem> : null}
                    {extra.map((e) => (
                        <MenuItem key={e.label} onClick={() => { close(); e.onClick(); }}>{e.label}</MenuItem>
                    ))}
                </>
            )}
        </Popover>
    );
}
