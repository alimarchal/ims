import { api } from '@/lib/http';
import { formatMoney } from '@/lib/format';
import { getLocale, t } from '@/lib/i18n';

export interface PrintColumn {
    header: string;
    align?: 'end';
    /** The amount shown at the top of each block on the 80 mm slip. */
    money?: boolean;
}

export interface PrintSection {
    heading?: string;
    columns: PrintColumn[];
    /** Cell texts; a line break starts the smaller second line. */
    rows: string[][];
    /** One text per column. */
    totals?: string[];
}

export interface PrintDoc {
    title: string;
    period?: string;
    /** Filters and other lines under the title. */
    details?: string[];
    note?: string;
    /** Prepared / checked / approved lines at the end. */
    signs?: boolean;
    /** Landscape unless the user turns it. */
    wide?: boolean;
    sections: PrintSection[];
}

/** More rows than this are not printed; the document says so (App\Services\Pdf\ListDocument). */
export const MAX_PRINT_ROWS = 3000;

/** Hands a table to the server and gets the address of its PDF (`url` of PrintMenu). */
export async function prepareList(doc: PrintDoc): Promise<string> {
    const currency = doc.sections.some((s) => s.columns.some((c) => c.money));
    return (await api.post<{ url: string }>('/print/list', { ...doc, lang: getLocale(), currency })).url;
}

/** A section from plain objects, for screens that are not a DataList. `total` adds the column up. */
export function section<T>(rows: ReadonlyArray<T>, columns: ReadonlyArray<{ header: string; text: (row: T) => string | number | null | undefined; end?: boolean; total?: (row: T) => string | number | null | undefined }>, heading?: string): PrintSection {
    return {
        heading,
        columns: columns.map((c) => ({ header: c.header, align: c.end || c.total ? 'end' : undefined, money: c.total !== undefined })),
        rows: rows.map((r) => columns.map((c) => String(c.text(r) ?? ''))),
        totals: totalsOf(rows, columns),
    };
}

/** "Total" and the sum of every column with a `total`, added in paisa so that nothing is lost to rounding. */
export function totalsOf<T>(rows: ReadonlyArray<T>, columns: ReadonlyArray<{ total?: (row: T) => string | number | null | undefined }>): string[] | undefined {
    if (rows.length < 2 || !columns.some((c) => c.total)) return undefined;
    return columns.map((c, i) => {
        if (c.total) return formatMoney(rows.reduce((sum, r) => sum + Math.round(Number(c.total?.(r) ?? 0) * 100), 0) / 100);
        return i === 0 ? t('print.total') : '';
    });
}

const SKIP = 'svg, img, input, button[aria-label], [role=img], [aria-hidden=true], [data-no-print]';

/** The text of a rendered cell as people read it: separate blocks become separate lines, icons and pictures are left out. */
export function cellLines(cell: Element): string {
    let out = '';
    const walk = (node: Node) => {
        if (node.nodeType === Node.TEXT_NODE) {
            out += node.textContent ?? '';
            return;
        }
        if (!(node instanceof HTMLElement) || node.matches(SKIP)) return;
        // `data-print`: what paper should say instead ("2 hours ago" becomes the date)
        if (node.dataset.print !== undefined) {
            out += ` ${node.dataset.print} `;
            return;
        }
        const edge = /^(DIV|P|LI|BR|DD|DT)$/.test(node.tagName) || node.classList.contains('block') ? '\n' : ' ';
        out += edge;
        node.childNodes.forEach(walk);
        out += edge;
    };
    cell.childNodes.forEach(walk);
    return out.split('\n').map((l) => l.replace(/\s+/g, ' ').trim()).filter(Boolean).join('\n');
}

/** Every table inside `root` as a section (screens whose whole table is already loaded). Heading: `data-print-heading` of the table. */
export function tableSections(root: Element): PrintSection[] {
    return [...root.querySelectorAll('table')].map((table) => {
        const head = [...(table.tHead?.rows[table.tHead.rows.length - 1]?.cells ?? [])];
        const keep = head.map((h, i) => ({ i, header: cellLines(h).replace('\n', ' '), align: getComputedStyle(h).textAlign === 'end' ? ('end' as const) : undefined })).filter((c) => c.header !== '');
        const read = (row: HTMLTableRowElement) => {
            const at: string[] = [];
            for (const c of row.cells) {
                at.push(cellLines(c));
                for (let n = 1; n < c.colSpan; n++) at.push('');
            }
            return keep.map((k) => at[k.i] ?? '');
        };
        const foot = table.tFoot?.rows[0];
        return {
            heading: table.dataset.printHeading,
            columns: keep.map(({ header, align }) => ({ header, align })),
            rows: [...table.tBodies].flatMap((b) => [...b.rows].map(read)),
            totals: foot ? read(foot) : undefined,
        };
    });
}
