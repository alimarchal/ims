import type { Tone } from '@/components/ui';
import type { I18nLabel } from '@/types/core';

export interface AuditChange {
    field: I18nLabel;
    old: string | null;
    new: string | null;
    /** false = the new value was not recorded. */
    known?: boolean;
}

export interface AuditRow {
    id: number;
    event: string;
    sentence: I18nLabel;
    action: { key: string; tone: Tone } & I18nLabel;
    area: I18nLabel;
    sensitive: boolean;
    record: ({ name: string | null; href: string | null } & I18nLabel) | null;
    who: string | null;
    branch: string | null;
    ip: string | null;
    /** Institute time zone: yyyy-mm-dd and HH:mm. */
    day: string;
    time: string;
    note: string | null;
    changes: AuditChange[];
    facts: { field: I18nLabel; value: string }[];
}
