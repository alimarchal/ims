import { PrintMenu } from '@/components/print/PrintMenu';
import { prepareList, type PrintSection } from '@/components/print/list';
import { describeFilters } from '@/components/datalist/queryString';
import { EMPTY_QUERY, type FilterDef } from '@/components/datalist/types';
import { useT } from '@/lib/i18n';

interface Props {
    title: string;
    period?: string;
    /** The rows as sections, read when the user prints (`section()` or `tableSections()`). */
    sections: () => PrintSection[] | Promise<PrintSection[]>;
    /** Filters of the page, printed in words. */
    filters?: ReadonlyArray<FilterDef>;
    values?: Record<string, string>;
    disabled?: boolean;
}

/** Print button of a page that shows cards or its own table instead of a DataList; same paper, menu and preview as the lists. */
export function PagePrint({ title, period, sections, filters = [], values = {}, disabled }: Props) {
    const { t } = useT();
    const prepare = async () => {
        const all = await sections();
        return prepareList({
            title, period, sections: all,
            details: [
                ...describeFilters({ ...EMPTY_QUERY, filters: values }, filters, undefined, t('common.yes')).map((f) => `${f.label}: ${f.value}`),
                t('print.rows', { n: all.reduce((n, s) => n + s.rows.length, 0) }),
            ],
        });
    };
    return <PrintMenu title={title} url={prepare} orient disabled={disabled} />;
}
