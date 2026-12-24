import { useLayoutEffect, useRef, useState } from 'react';
import { PrintMenu } from '@/components/print/PrintMenu';
import { MAX_PRINT_ROWS, cellLines, prepareList, totalsOf } from '@/components/print/list';
import type { ActiveFilter, DataListColumn, ListController } from '@/components/datalist/types';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Props<T> {
    title: string;
    list: ListController;
    columns: ReadonlyArray<DataListColumn<T>>;
    rows: ReadonlyArray<T>;
    meta: PageMeta | null;
    filters: ReadonlyArray<ActiveFilter>;
    /** Ticked rows; when there are any, only these are printed. */
    selected: ReadonlyArray<T>;
    wide?: boolean;
}

/**
 * Print button of a list. All rows of the current filters come from the list page itself (its own query, permission and branch rules);
 * the visible columns are rendered once off screen, so the paper shows the same words as the screen.
 */
export function ListPrint<T>({ title, list, columns, rows, meta, filters, selected, wide }: Props<T>) {
    const { t } = useT();
    const [job, setJob] = useState<{ rows: ReadonlyArray<T>; done: (text: string[][]) => void } | null>(null);

    const prepare = async () => {
        const all = selected.length ? selected : await (list.fetchAll?.(rows, meta, MAX_PRINT_ROWS + 1) ?? rows);
        const text = await new Promise<string[][]>((done) => setJob({ rows: all, done }));
        setJob(null);
        return prepareList({
            title, wide,
            details: [
                ...filters.map((f) => `${f.label}: ${f.value}`),
                selected.length ? t('print.selected', { n: selected.length }) : t('print.rows', { n: Math.max(all.length, meta?.total ?? 0) }),
            ],
            sections: [{
                columns: columns.map((c) => ({ header: c.header, align: c.align === 'end' || c.total ? 'end' : undefined, money: c.total !== undefined })),
                rows: text,
                totals: totalsOf(all, columns),
            }],
        });
    };

    return (
        <>
            <PrintMenu title={title} url={prepare} orient iconOnly disabled={rows.length === 0} />
            {job ? <Reader columns={columns} rows={job.rows} onRead={job.done} /> : null}
        </>
    );
}

function Reader<T>({ columns, rows, onRead }: { columns: ReadonlyArray<DataListColumn<T>>; rows: ReadonlyArray<T>; onRead: (text: string[][]) => void }) {
    const body = useRef<HTMLTableSectionElement>(null);
    const once = useRef(false);
    useLayoutEffect(() => {
        if (once.current || !body.current) return;
        once.current = true;
        onRead([...body.current.rows].map((r) => [...r.cells].map(cellLines)));
    }, [onRead]);
    return (
        <table hidden>
            <tbody ref={body}>
                {rows.map((row, i) => <tr key={i}>{columns.map((c) => <td key={c.key}>{c.cell(row)}</td>)}</tr>)}
            </tbody>
        </table>
    );
}
