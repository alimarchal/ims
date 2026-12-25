import { useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { KeyRound, ListChecks, Plus, Trash2 } from 'lucide-react';
import { EffectivePermissionsSheet } from '@/pages/Admin/Users/EffectivePermissions';
import { Button, Card, CardHeader, Checkbox, IconButton, Input, Select, Switch, useConfirm } from '@/components/ui';
import { EmailInput, MobileInput } from '@/components/form';
import { FormActions, FormSection } from '@/components/form/FormSection';
import { SideHelp } from '@/components/settings/SettingsGroup';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { UserOptions, UserRow } from '@/pages/Admin/Users/Index';

interface Override {
    permission: string;
    effect: 'grant' | 'deny';
    reason: string | null;
}

export interface Explain {
    permission: string;
    module: string;
    roles: string[];
    direct: boolean;
    override: 'grant' | 'deny' | null;
    effective: boolean;
}

interface EditUser extends UserRow {
    default_branch_id: string | null;
    account_type: string;
    locale: 'en' | 'ur';
    two_factor: boolean;
    overrides: Override[];
    effective_permissions: string[];
    explain: Explain[];
}

interface Props {
    user: EditUser | null;
    /** Language of the institute, for a new person. */
    default_locale?: 'en' | 'ur';
    options: UserOptions;
    /** What the signed-in person may change on this account; false for people with more administration rights. */
    can?: { update: boolean; access: boolean };
    temporary_password?: string | null;
}

function toggle(list: string[], value: string, on: boolean): string[] {
    return on ? Array.from(new Set([...list, value])) : list.filter((v) => v !== value);
}

/** The key starts the forms afresh for the saved person: after "Create" the same page component shows the new user, and the empty access form must not stay. */
export default function UserForm(props: Props) {
    return <UserFormBody key={props.user?.uuid ?? 'new'} {...props} />;
}

function UserFormBody({ user, default_locale, options, can = { update: true, access: true }, temporary_password }: Props) {
    const { t, pick } = useT();
    const confirm = useConfirm();
    const isNew = user === null;
    const [explain, setExplain] = useState(false);

    const profile = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        phone: user?.phone ?? '',
        locale: user?.locale ?? default_locale ?? 'en',
        is_active: user?.is_active ?? true,
        password: '',
        roles: user?.roles ?? ([] as string[]),
        branch_ids: user?.branches.map((b) => b.id) ?? ([] as string[]),
        default_branch_id: user?.default_branch_id ?? '',
    });
    const access = useForm({
        roles: user?.roles ?? ([] as string[]),
        branch_ids: user?.branches.map((b) => b.id) ?? ([] as string[]),
        default_branch_id: user?.default_branch_id ?? '',
        overrides: (user?.overrides ?? []).map((o) => ({ ...o, reason: o.reason ?? '' })),
    });

    const overrideError = Object.entries(access.errors).find(([k]) => k.startsWith('overrides'))?.[1];

    const submitProfile = (e: FormEvent) => {
        e.preventDefault();
        if (isNew) profile.post('/admin/users');
        else profile.put(`/admin/users/${user.uuid}`, { preserveScroll: true });
    };

    type Pick3 = { roles: string[]; branch_ids: string[]; default_branch_id: string };
    const rolesAndBranches = (
        data: Pick3,
        setField: <K extends keyof Pick3>(key: K, value: Pick3[K]) => void,
        errors: Partial<Record<string, string>>,
    ) => (
        <>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('core.users.roles')}</legend>
                <div className="grid gap-x-4 gap-y-1 sm:grid-cols-2 2xl:grid-cols-3">
                {options.roles.map((r) => (
                    <Checkbox key={r.value} label={pick(r.label)} checked={data.roles.includes(r.value)} onChange={(e) => setField('roles', toggle(data.roles, r.value, e.target.checked))} />
                ))}
                </div>
                {errors.roles ? <p className="text-[12px] text-danger">{errors.roles}</p> : null}
            </fieldset>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('core.users.branches')}</legend>
                <div className="grid gap-x-4 gap-y-1 sm:grid-cols-2 2xl:grid-cols-3">
                {options.branches.map((b) => (
                    <Checkbox key={b.id} label={`${b.name} (${b.code})`} checked={data.branch_ids.includes(b.id)} onChange={(e) => setField('branch_ids', toggle(data.branch_ids, b.id, e.target.checked))} />
                ))}
                </div>
                {errors.branch_ids ? <p className="text-[12px] text-danger">{errors.branch_ids}</p> : null}
            </fieldset>
            <Select
                label={t('core.users.defaultBranch')}
                value={data.default_branch_id}
                placeholder="-"
                options={options.branches.filter((b) => data.branch_ids.includes(b.id)).map((b) => ({ value: b.id, label: b.name }))}
                onChange={(e) => setField('default_branch_id', e.target.value)}
            />
        </>
    );

    const fields = (
        <>
            <Input label={t('core.common.name')} required value={profile.data.name} onChange={(e) => profile.setData('name', e.target.value)} error={profile.errors.name} />
            <EmailInput label={t('core.common.email')} required value={profile.data.email} onChange={(v) => profile.setData('email', v)} error={profile.errors.email} />
            <MobileInput label={t('core.common.phone')} value={profile.data.phone} onChange={(v) => profile.setData('phone', v)} error={profile.errors.phone} />
            <Select label={t('core.common.language')} value={profile.data.locale} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} onChange={(e) => profile.setData('locale', e.target.value as 'en' | 'ur')} />
        </>
    );

    return (
        <AppLayout title={isNew ? t('core.users.new') : user.name} backHref="/admin/users" crumbs={[{ label: t('core.users.title'), href: '/admin/users' }]}>
            {temporary_password ? (
                <Card className="mb-5 border border-warning">
                    <p className="text-[14px] text-ink-2">{t('core.users.temporary')}</p>
                    <p className="ltr-iso mt-2 font-mono text-[18px] font-semibold text-ink" dir="ltr">{temporary_password}</p>
                </Card>
            ) : null}

            {isNew ? (
                <form onSubmit={submitProfile} className="flex flex-col gap-5" noValidate>
                    <div className="grid items-start gap-5 xl:grid-cols-2">
                        <Card>
                            <FormSection title={t('core.users.profile')} description={t('admin.user.profileHelp')}>
                                {fields}
                                <Input label={t('core.login.password')} type="password" dir="ltr" autoComplete="new-password" hint={t('core.users.passwordHint')} value={profile.data.password} onChange={(e) => profile.setData('password', e.target.value)} error={profile.errors.password} />
                            </FormSection>
                        </Card>
                        <Card className="flex flex-col gap-5">
                            <CardHeader className="!mb-0" title={t('core.users.access')} description={t('admin.user.accessHelp')} />
                            {rolesAndBranches(profile.data, (k, v) => profile.setData((d) => ({ ...d, [k]: v })), profile.errors)}
                        </Card>
                    </div>
                    <FormActions><Button type="submit" variant="primary" loading={profile.processing}>{t('core.common.create')}</Button></FormActions>
                </form>
            ) : null}

            {!isNew ? (
                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                <div className="flex min-w-0 flex-col gap-5">
                <Card>
                    <CardHeader
                        title={t('core.users.profile')}
                        actions={can.update ? (
                            <Button
                                size="sm"
                                icon={<KeyRound className="size-4" aria-hidden />}
                                onClick={async () => {
                                    if ((await confirm({ title: t('core.users.resetPassword'), description: t('core.users.resetConfirm') })).confirmed) router.post(`/admin/users/${user.uuid}/reset-password`, {}, { preserveScroll: true });
                                }}
                            >
                                {t('core.users.resetPassword')}
                            </Button>
                        ) : null}
                    />
                    <form onSubmit={submitProfile} noValidate>
                        <fieldset disabled={!can.update} className="flex flex-col gap-4">
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2">{fields}</div>
                        <Switch label={t('core.common.active')} description={t('admin.user.activeHelp')} checked={profile.data.is_active} onChange={(v) => profile.setData('is_active', v)} />
                        {can.update ? <div className="flex justify-end"><Button type="submit" variant="primary" loading={profile.processing}>{t('core.common.save')}</Button></div> : <p className="text-[13px] text-ink-3">{t('admin.user.readOnly')}</p>}
                        </fieldset>
                    </form>
                </Card>
                <SideHelp title={t('admin.goodToKnow')}>
                    <p>{t('admin.user.help1')}</p>
                    <p>{t('admin.user.help2')}</p>
                </SideHelp>
                </div>
                <Card>
                    <CardHeader title={t('core.users.access')} />
                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            access.put(`/admin/users/${user.uuid}/access`, { preserveScroll: true });
                        }}
                    >
                        <fieldset disabled={!can.access} className="flex flex-col gap-4">
                        {rolesAndBranches(access.data, (k, v) => access.setData((d) => ({ ...d, [k]: v })), access.errors)}
                        <div>
                            <p className="text-[13px] font-medium text-ink-2">{t('core.users.overrides')}</p>
                            <p className="mb-2 text-[12px] text-ink-3">{t('core.users.overridesHint')}</p>
                            <div className="flex flex-col gap-2">
                                {access.data.overrides.map((o, i) => (
                                    <div key={i} className="grid gap-2 sm:grid-cols-[1fr_8rem_1fr_auto] sm:items-end">
                                        <Select label={t('admin.user.permission')} hideLabel value={o.permission} options={options.permissions.map((p) => ({ value: p.name, label: `${pick(p.label)} (${p.name})` }))} onChange={(e) => access.setData('overrides', access.data.overrides.map((x, j) => (j === i ? { ...x, permission: e.target.value } : x)))} />
                                        <Select label={t('admin.user.effect')} hideLabel value={o.effect} options={[{ value: 'grant', label: t('core.users.grant') }, { value: 'deny', label: t('core.users.deny') }]} onChange={(e) => access.setData('overrides', access.data.overrides.map((x, j) => (j === i ? { ...x, effect: e.target.value as 'grant' | 'deny' } : x)))} />
                                        <Input label={t('core.users.reason')} hideLabel placeholder={t('core.users.reason')} value={o.reason} onChange={(e) => access.setData('overrides', access.data.overrides.map((x, j) => (j === i ? { ...x, reason: e.target.value } : x)))} />
                                        <IconButton label={t('common.remove')} variant="danger-ghost" icon={<Trash2 className="size-4" aria-hidden />} onClick={() => access.setData('overrides', access.data.overrides.filter((_, j) => j !== i))} />
                                    </div>
                                ))}
                            </div>
                            {overrideError ? <p className="mt-2 text-[12px] text-danger" role="alert">{overrideError}</p> : null}
                            <Button type="button" variant="ghost" size="sm" className="mt-2" icon={<Plus className="size-4" aria-hidden />} onClick={() => access.setData('overrides', [...access.data.overrides, { permission: options.permissions[0]?.name ?? '', effect: 'deny', reason: '' }])}>
                                {t('core.users.addOverride')}
                            </Button>
                        </div>
                        {can.access ? <div className="flex justify-end"><Button type="submit" variant="primary" loading={access.processing}>{t('core.users.saveAccess')}</Button></div> : <p className="text-[13px] text-ink-3">{t('admin.user.accessReadOnly')}</p>}
                        </fieldset>
                    </form>
                    <div className="mt-4 flex flex-wrap items-center gap-3 border-t border-line pt-4">
                        <span className="text-[13px] text-ink-2">{t('core.users.effective')}: <span className="ltr-iso font-semibold text-ink">{user.effective_permissions.length}</span></span>
                        <Button variant="tinted" size="sm" icon={<ListChecks className="size-4" aria-hidden />} onClick={() => setExplain(true)} data-testid="explain-open">{t('access.explain.open')}</Button>
                    </div>
                    <EffectivePermissionsSheet open={explain} onClose={() => setExplain(false)} rows={user.explain} options={options} />
                </Card>
                </div>
            ) : null}
        </AppLayout>
    );
}
