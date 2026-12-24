import { nodeText } from '@/components/datalist/nodeText';
import type { DataListColumn } from '@/components/datalist/types';

export function cellText<T>(col: DataListColumn<T>, row: T): string {
    const v = col.value ? col.value(row) : nodeText(col.cell(row));
    return v === null || v === undefined ? '' : String(v);
}

/** Client-side CSV of the loaded rows (UTF-8 BOM so Excel shows Urdu correctly). Server exports go through `onExport`. */
export function downloadCsv<T>(filename: string, columns: ReadonlyArray<DataListColumn<T>>, rows: ReadonlyArray<T>): void {
    // a text that a spreadsheet would run as a formula gets a leading apostrophe (plain and signed numbers stay as they are)
    const guard = (s: string) => (/^[=+\-@\t\r]/.test(s) && !/^[+-]?[\d.,\s]+$/.test(s) ? `'${s}` : s);
    const quote = (s: string) => (/[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s);
    const esc = (s: string) => quote(guard(s));
    const lines = [columns.map((c) => esc(c.header)).join(','), ...rows.map((r) => columns.map((c) => esc(cellText(c, r))).join(','))];
    const blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename.endsWith('.csv') ? filename : `${filename}.csv`;
    a.click();
    window.setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
