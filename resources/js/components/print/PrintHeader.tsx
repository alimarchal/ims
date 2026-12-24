import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types/core';
import type { ActiveFilter } from '@/components/datalist/types';
import { formatDate, formatPhone } from '@/lib/format';
import { t } from '@/lib/i18n';

interface Props {
    title: string;
    /** Period or "as at" line under the title. */
    subtitle?: string;
    filters?: ReadonlyArray<ActiveFilter>;
    /** Print the "amounts in Rs" note. */
    currency?: boolean;
}

/** Letterhead of a browser print: institute, branch, address and phone | title, period, filters. Same layout as the PDF reports. */
export function PrintHeader({ title, subtitle, filters = [], currency }: Props) {
    const props = usePage<SharedProps>().props as Partial<SharedProps>;
    const company = props.company;
    const branch = props.branch?.current;
    const address = branch?.address ?? company?.address;
    const phone = branch?.phone ?? company?.phone;
    return (
        <div className="print-head">
            <div>
                <p className="print-inst">{company?.name ?? props.app?.name ?? ''}</p>
                <p>{branch?.name ?? t('print.allBranches')}</p>
                {address ? <p>{address}</p> : null}
                {phone ? <p>{t('print.tel', { n: formatPhone(phone) })}</p> : null}
            </div>
            <div className="print-title">
                <h1>{title}</h1>
                {subtitle ? <p className="print-period">{subtitle}</p> : null}
                {filters.length ? <p>{filters.map((f) => `${f.label}: ${f.value}`).join(' · ')}</p> : null}
                {currency ? <p>{t('print.currency')}</p> : null}
                <p>{t('print.by', { date: formatDate(new Date(), true), name: props.auth?.user?.name ?? '' })}</p>
            </div>
        </div>
    );
}

/** Prepared / Checked / Approved lines at the end of a printed financial sheet. */
export function PrintSignatures() {
    return (
        <div className="print-sign" aria-hidden>
            {(['prepared', 'checked', 'approved'] as const).map((k) => <span key={k}>{t(`print.sign.${k}`)}</span>)}
        </div>
    );
}
