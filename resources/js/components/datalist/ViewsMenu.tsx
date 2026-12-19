import { useState } from 'react';
import { Bookmark, Trash2 } from 'lucide-react';
import { Button, Popover, useToast } from '@/components/ui';
import { t } from '@/lib/i18n';
import type { SavedView } from '@/components/datalist/views';

/** Saved views: apply, save current filters/sort under a name, delete. */
export function ViewsMenu({ views, onApply, onSave, onRemove }: { views: ReadonlyArray<SavedView>; onApply: (v: SavedView) => void; onSave: (name: string) => Promise<void>; onRemove: (id: string) => Promise<void> }) {
    const toast = useToast();
    const [name, setName] = useState('');
    return (
        <Popover
            label={t('views.title')}
            align="end"
            panelClassName="w-72 p-3"
            trigger={(p) => (
                <Button {...p} icon={<Bookmark className="size-4" aria-hidden />} title={t('views.title')}>
                    <span className="max-xl:sr-only">{t('views.title')}</span>
                </Button>
            )}
        >
            {({ close }) => (
                <div className="flex flex-col gap-3">
                    {views.length === 0 ? (
                        <p className="text-[13px] text-ink-3">{t('views.none')}</p>
                    ) : (
                        <ul className="flex flex-col gap-0.5">
                            {views.map((v) => (
                                <li key={v.id} className="flex items-center gap-1">
                                    <button
                                        type="button"
                                        className="min-h-9 min-w-0 flex-1 truncate rounded-[9px] px-2.5 text-start text-[14px] font-medium text-ink hover:bg-hover"
                                        onClick={() => {
                                            onApply(v);
                                            close();
                                        }}
                                    >
                                        {v.name}
                                    </button>
                                    <button
                                        type="button"
                                        aria-label={t('views.delete', { name: v.name })}
                                        className="grid size-8 shrink-0 place-items-center rounded-full text-ink-3 hover:bg-hover hover:text-danger"
                                        onClick={() => void onRemove(v.id)}
                                    >
                                        <Trash2 className="size-3.5" aria-hidden />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <form
                        className="flex gap-2 border-t border-line pt-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const n = name.trim();
                            if (!n) return;
                            void onSave(n).then(() => {
                                setName('');
                                toast.success(t('views.saved'));
                            });
                        }}
                    >
                        <input
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            aria-label={t('views.name')}
                            placeholder={t('views.name')}
                            maxLength={60}
                            className="h-9 min-w-0 flex-1 rounded-[9px] bg-surface px-2.5 text-[14px] text-ink shadow-[0_0_0_1px_var(--border-strong)] placeholder:text-ink-3"
                        />
                        <Button size="sm" type="submit" variant="primary" disabled={name.trim() === ''} className="h-9">
                            {t('views.save')}
                        </Button>
                    </form>
                </div>
            )}
        </Popover>
    );
}
