import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Badge, Button, Card, CardHeader, Select, useToast } from '@/components/ui';
import { TemplatePicker } from '@/components/certificates/TemplatePicker';
import type { TemplateInfo } from '@/components/certificates/types';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import { useState } from 'react';

interface Props {
    templates: TemplateInfo[];
    default: string;
    programs: { id: string; name: string; template: string | null }[];
    can: { settings: boolean };
}

export default function TemplatesIndex({ templates, default: current, programs, can }: Props) {
    const { t } = useT();
    const toast = useToast();
    const [picked, setPicked] = useState(current);
    const save = (program: string | null, template: string | null) =>
        router.put('/certificates/templates/default', { program, template }, { preserveScroll: true, onSuccess: () => toast.success(t('cert.tpl.saved')) });
    const name = (key: string) => templates.find((x) => x.key === key)?.name ?? key;

    return (
        <AppLayout title={t('cert.tpl.title')} subtitle={t('cert.tpl.subtitle')}>
            <div className="flex flex-col gap-6">
                <Card>
                    <CardHeader
                        title={t('cert.tpl.gallery')}
                        description={t('cert.tpl.galleryHint', { name: name(current) })}
                        actions={can.settings ? <Button variant="primary" size="sm" icon={<Check className="size-4" aria-hidden />} disabled={picked === current} onClick={() => save(null, picked)}>{t('cert.tpl.makeDefault')}</Button> : undefined}
                    />
                    <TemplatePicker templates={templates} value={picked} onChange={setPicked} defaultKey={current} />
                </Card>

                <Card>
                    <CardHeader title={t('cert.tpl.perProgram')} description={t('cert.tpl.perProgramHint')} />
                    <ul className="divide-y divide-line">
                        {programs.map((p) => (
                            <li key={p.id} className="flex flex-wrap items-center gap-3 py-3">
                                <p className="min-w-0 flex-1 truncate font-medium text-ink">{p.name}</p>
                                {can.settings ? (
                                    <Select
                                        label={p.name}
                                        hideLabel
                                        fieldClassName="w-full sm:w-64"
                                        value={p.template ?? ''}
                                        placeholder={t('cert.tpl.followDefault', { name: name(current) })}
                                        options={templates.map((x) => ({ value: x.key, label: x.name }))}
                                        onChange={(e) => save(p.id, e.target.value || null)}
                                    />
                                ) : (
                                    <Badge>{p.template ? name(p.template) : t('cert.tpl.default')}</Badge>
                                )}
                            </li>
                        ))}
                        {programs.length === 0 ? <li className="py-6 text-center text-ink-3">{t('cert.tpl.noPrograms')}</li> : null}
                    </ul>
                </Card>
            </div>
        </AppLayout>
    );
}
