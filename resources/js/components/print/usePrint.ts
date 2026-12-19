import { useCallback } from 'react';

export type PrintMode = 'a4' | 'receipt';

export interface PrintOptions {
    /** Print only the `.print-scope` subtree (lists), not the whole page. */
    scoped?: boolean;
    mode?: PrintMode;
    /** Black & white friendly: drop fills/colours (saves toner on office printers). */
    bw?: boolean;
    /** Temporary document title (becomes the PDF file name in "Save as PDF"). */
    title?: string;
}

/**
 * Browser printing with the kit's print CSS (A4 portrait, 12 mm margins, repeating table headers, `.no-print` hidden, glass flattened).
 * `receipt` = 80 mm thermal roll. Works fully offline.
 */
export function printPage(opts: PrintOptions = {}): void {
    const html = document.documentElement;
    const classes = [opts.scoped && 'printing-scoped', opts.mode === 'receipt' && 'print-receipt', opts.bw && 'print-bw'].filter(Boolean) as string[];
    const oldTitle = document.title;
    html.classList.add(...classes);
    if (opts.title) document.title = opts.title;
    const done = () => {
        html.classList.remove(...classes);
        document.title = oldTitle;
        window.removeEventListener('afterprint', done);
    };
    window.addEventListener('afterprint', done);
    window.print();
    // Safari/older Chromium may not fire afterprint
    window.setTimeout(done, 1500);
}

export function usePrint(): (opts?: PrintOptions) => void {
    return useCallback((opts?: PrintOptions) => printPage(opts), []);
}
