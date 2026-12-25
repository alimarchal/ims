import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { IdCard, RotateCcw } from 'lucide-react';
import { Button, Card, CardHeader, Checkbox, Input, Select, Switch, Textarea, useConfirm } from '@/components/ui';
import { FormActions, FormSection, FullRow } from '@/components/form';
import { PdfPreview } from '@/components/print';
import { CardLive } from '@/components/settings/CardLive';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Values {
    design: string; color: string; orientation: string; brand_color: string; logo_position: string; logo_size: number;
    show_name: boolean; photo_shape: string; grace_days: number; bleed: boolean; terms: string;
    back: boolean; fields: string[]; signer: number;
}
interface Props {
    values: Values;
    branch_id: string | null;
    branches: { id: string; name: string; code: string }[];
    overridden: string[];
    options: { designs: string[]; colors: string[]; orientations: string[]; logo_positions: string[]; photo_shapes: string[]; front_fields: string[]; back_fields: string[] };
    signers: string[];
    preview: string | null;
}

/** Student ID card settings: institute default, or a branch override. Progressive: look first, then details. */
export default function CardSettings({ values, branch_id, branches, overridden, options, signers, preview }: Props) {
    const { t } = useT();
    const confirm = useConfirm();
    const [sample, setSample] = useState(false);
    const form = useForm<Values & { branch_id: string | null }>({ ...values, branch_id });
    const set = <K extends keyof Values>(k: K, v: Values[K]) => form.setData(k, v as never);
    const opt = (group: string, list: string[]) => list.map((v) => ({ value: v, label: t(`students.card.${group}.${v}` as MessageKey) }));
    const mark = (k: string) => (branch_id && overridden.includes(k) ? ` · ${t('students.cards.branchValue')}` : '');
    const fields = (list: string[], disabled = false) => list.map((f) => (
        <Checkbox key={f} label={t(`students.cards.field.${f}` as MessageKey)} disabled={disabled} checked={form.data.fields.includes(f)}
            onChange={(e) => set('fields', e.target.checked ? [...form.data.fields, f] : form.data.fields.filter((x) => x !== f))} />
    ));
    const reset = async () => {
        const [title, description] = branch_id
            ? [t('students.cards.resetBranch'), t('students.cards.resetBranchHint')]
            : [t('students.cards.reset'), t('students.cards.resetHint')];
        if (await confirm({ title, description, confirmLabel: title })) router.delete('/students/cards/settings', { data: { branch_id }, preserveScroll: true, preserveState: false });
    };
    const err = form.errors as Record<string, string>;

    return (
        <AppLayout title={t('students.cards.title')} subtitle={t('students.cards.subtitle')} crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}
            actions={preview ? <Button type="button" icon={<IdCard className="size-4" aria-hidden />} onClick={() => setSample(true)} data-testid="card-sample">{t('students.cards.sample')}</Button> : undefined}>
            <PdfPreview open={sample} onClose={() => setSample(false)} title={t('students.cards.sample')} src={sample ? preview : null} downloadName="student-card.pdf" />
            <form noValidate onSubmit={(e) => { e.preventDefault(); form.put('/students/cards/settings', { preserveScroll: true }); }} className="flex flex-col gap-5">
                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <Card className="order-first xl:sticky xl:top-20 xl:order-last" data-testid="card-live-preview">
                    <CardHeader title={t('admin.card.preview')} />
                    <CardLive values={form.data} />
                </Card>
                <div className="flex min-w-0 flex-col gap-5">
                {branches.length > 1 ? (
                    <Card>
                        <Select label={t('students.cards.scope')} value={branch_id ?? ''} hint={t('students.cards.scopeHint')}
                            options={[{ value: '', label: t('students.cards.institute') }, ...branches.map((b) => ({ value: b.id, label: `${b.name} (${b.code})` }))]}
                            onChange={(e) => router.get('/students/cards/settings', e.target.value ? { branch_id: e.target.value } : {}, { preserveScroll: true })} />
                    </Card>
                ) : null}
                <Card>
                    <FormSection columns={3} title={t('students.cards.look')} description={t('students.cards.lookHint')}>
                        <Select label={t('students.card.design') + mark('design')} value={form.data.design} options={opt('design', options.designs)} error={err.design} onChange={(e) => set('design', e.target.value)} />
                        <Select label={t('students.card.color') + mark('color')} value={form.data.color} options={opt('color', options.colors)} error={err.color} onChange={(e) => set('color', e.target.value)} />
                        <Select label={t('students.card.orientation') + mark('orientation')} value={form.data.orientation} options={opt('orientation', options.orientations)} onChange={(e) => set('orientation', e.target.value)} />
                        <Select label={t('students.card.photo') + mark('photo_shape')} value={form.data.photo_shape} options={opt('photo', options.photo_shapes)} onChange={(e) => set('photo_shape', e.target.value)} />
                        <div className="flex flex-col gap-1.5">
                            <label htmlFor="brand" className="text-[13px] font-medium text-ink-2">{t('students.cards.brand') + mark('brand_color')}</label>
                            <div className="flex items-center gap-2">
                                <input id="brand" type="color" value={form.data.brand_color} onChange={(e) => set('brand_color', e.target.value)} className="h-11 w-14 cursor-pointer rounded-lg border border-line bg-surface p-1" />
                                <Input hideLabel label={t('students.cards.brand')} value={form.data.brand_color} maxLength={7} error={err.brand_color} onChange={(e) => set('brand_color', e.target.value)} fieldClassName="flex-1" />
                            </div>
                        </div>
                    </FormSection>
                </Card>
                <Card>
                    <FormSection title={t('students.cards.fields')} description={t('students.cards.fieldsHint')}>
                        <fieldset className="flex flex-col gap-1.5">
                            <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('students.cards.front') + mark('fields')}</legend>
                            {fields(options.front_fields)}
                        </fieldset>
                        <fieldset className="flex flex-col gap-1.5">
                            <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('students.cards.backSide')}</legend>
                            {fields(options.back_fields, !form.data.back)}
                        </fieldset>
                        <FullRow><Switch label={t('students.cards.back') + mark('back')} description={t('students.cards.backHint')} checked={form.data.back} onChange={(v) => set('back', v)} /></FullRow>
                    </FormSection>
                </Card>
                <Card>
                    <FormSection title={t('students.cards.logo')} description={t('students.cards.logoHint')}>
                        <Select label={t('students.cards.logoPosition')} value={form.data.logo_position} options={opt('logo', options.logo_positions)} onChange={(e) => set('logo_position', e.target.value)} />
                        <Input type="number" min={6} max={16} label={t('students.cards.logoSize')} value={form.data.logo_size} error={err.logo_size} onChange={(e) => set('logo_size', Number(e.target.value))} />
                        <FullRow><Switch label={t('students.cards.showName')} checked={form.data.show_name} onChange={(v) => set('show_name', v)} /></FullRow>
                    </FormSection>
                </Card>
                <Card>
                    <FormSection title={t('students.cards.validity')} description={t('students.cards.validityHint')}>
                        <Input type="number" min={0} max={120} label={t('students.cards.grace')} value={form.data.grace_days} error={err.grace_days} onChange={(e) => set('grace_days', Number(e.target.value))} />
                        <Select label={t('students.cards.signer') + mark('signer')} hint={t('students.cards.signerHint')} value={String(form.data.signer)} error={err.signer} disabled={!form.data.back}
                            options={[{ value: '0', label: t('students.cards.signerNone') }, ...signers.map((n, i) => ({ value: String(i + 1), label: n }))]} onChange={(e) => set('signer', Number(e.target.value))} />
                        <FullRow><Textarea label={t('students.cards.terms')} hint={t('students.cards.termsHint')} rows={4} dir="auto" maxLength={600} value={form.data.terms} error={err.terms} onChange={(e) => set('terms', e.target.value)} disabled={!form.data.back} /></FullRow>
                        <FullRow><Switch label={t('students.cards.bleed')} description={t('students.cards.bleedHint')} checked={form.data.bleed} onChange={(v) => set('bleed', v)} /></FullRow>
                    </FormSection>
                </Card>
                </div>
                </div>
                <FormActions>
                    {!branch_id || overridden.length ? <Button type="button" variant="ghost" icon={<RotateCcw className="size-4" aria-hidden />} onClick={reset} data-testid="card-reset">{t(branch_id ? 'students.cards.resetBranch' : 'students.cards.reset')}</Button> : null}
                    <Button type="submit" variant="primary" loading={form.processing}>{t('common.save')}</Button>
                </FormActions>
            </form>
        </AppLayout>
    );
}
