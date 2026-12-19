import { Columns3 } from 'lucide-react';
import { Button, Checkbox, Popover } from '@/components/ui';
import { t } from '@/lib/i18n';
import type { DataListColumn } from '@/components/datalist/types';

export function ColumnChooser<T>({ columns, hidden, onToggle, onReset }: { columns: ReadonlyArray<DataListColumn<T>>; hidden: ReadonlySet<string>; onToggle: (key: string) => void; onReset: () => void }) {
    return (
        <Popover
            label={t('columns.title')}
            align="end"
            panelClassName="w-64 p-3"
            trigger={(p) => (
                <Button {...p} icon={<Columns3 className="size-4" aria-hidden />} title={t('columns.title')}>
                    <span className="max-xl:sr-only">{t('columns.title')}</span>
                </Button>
            )}
        >
            <div className="flex flex-col gap-2">
                <p className="text-[12px] font-semibold text-ink-3">{t('columns.hint')}</p>
                <div className="flex max-h-72 flex-col overflow-auto">
                    {columns.map((c) => (
                        <Checkbox key={c.key} label={c.header} checked={!hidden.has(c.key)} disabled={c.required} onChange={() => onToggle(c.key)} />
                    ))}
                </div>
                <Button size="sm" variant="ghost" onClick={onReset} className="self-start">
                    {t('columns.reset')}
                </Button>
            </div>
        </Popover>
    );
}
