import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types/core';
import type { ActiveFilter } from '@/components/datalist/types';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';

/** Institute name + title + filters + print time at the top of printed lists. */
export function PrintHeader({ title, filters = [] }: { title: string; filters?: ReadonlyArray<ActiveFilter> }) {
    const props = usePage<SharedProps>().props as Partial<SharedProps>;
    const company = props.company?.name ?? props.app?.name ?? '';
    const branch = props.branch?.current?.name;
    return (
        <div className="print-head">
            <p>{[company, branch].filter(Boolean).join(' · ')}</p>
            <h1>{title}</h1>
            {filters.length ? <p>{filters.map((f) => `${f.label}: ${f.value}`).join(' · ')}</p> : null}
            <p>{t('print.printedAt', { date: formatDate(new Date(), true) })}</p>
        </div>
    );
}
