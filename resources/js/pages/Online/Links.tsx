import { useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Copy, Download, ExternalLink, FileText, Image, MessageCircle, Pause, Play, Plus, QrCode } from 'lucide-react';
import { Badge, Button, EmptyState, Input, Modal, Popover, MenuItem, MenuSeparator, Select } from '@/components/ui';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { useToast } from '@/components/ui';

interface LinkRow {
    id: string; name: string; code: string; url: string; page: string; channel: string; branch: string | null; coupon_code: string | null; is_default: boolean;
    is_active: boolean; live: boolean; expires_on: string | null; visits: number; submissions: number; utm_campaign: string | null; whatsapp: string;
}
interface Props { links: LinkRow[]; branches: { value: string; label: string }[]; all_branches_allowed: boolean; png: boolean }

const PAGES = ['register', 'book', 'courses', 'offer'] as const;
const CHANNELS = ['facebook', 'whatsapp', 'sms', 'qr', 'instagram', 'website', 'other'] as const;

export default function Links({ links, branches, all_branches_allowed, png }: Props) {
    const { t } = useT();
    const toast = useToast();
    const [creating, setCreating] = useState(false);
    const copy = (text: string) => void navigator.clipboard?.writeText(text).then(() => toast.success(t('online.links.copied')));
    const toggle = (l: LinkRow) => router.put(`/online/links/${l.id}`, { is_active: !l.is_active }, { preserveScroll: true });

    return (
        <AppLayout title={t('online.links.title')} subtitle={t('online.links.subtitle')}
            actions={<>
                <PagePrint title={t('online.links.title')} disabled={links.length === 0} sections={() => [section(links, [
                    { header: t('online.links.name'), text: (l) => `${l.name}\n${l.url.replace(/^https?:\/\//, '')}` }, { header: t('online.links.page'), text: (l) => t(`online.links.page.${l.page}` as MessageKey) },
                    { header: t('online.col.source'), text: (l) => t(`online.channel.${l.channel}` as MessageKey) }, { header: t('online.links.branch'), text: (l) => l.branch ?? t('online.links.allBranchesShort') },
                    { header: t('online.links.expires'), text: (l) => (l.expires_on ? formatDate(l.expires_on) : '') },
                    { header: t('catalog.status'), text: (l) => (!l.is_active ? t('online.links.paused') : l.live ? t('catalog.active') : t('online.links.expired')) },
                    { header: t('online.links.visitsHead'), end: true, text: (l) => l.visits }, { header: t('online.links.formsHead'), end: true, text: (l) => l.submissions },
                ])]} />
                <Button variant="primary" icon={<Plus className="size-4" />} onClick={() => setCreating(true)} data-testid="new-link">{t('online.links.new')}</Button>
            </>}>
            {links.length === 0 ? (
                <EmptyState title={t('online.links.empty')} description={t('online.links.emptyHint')}
                    action={<Button variant="primary" icon={<Plus className="size-4" />} onClick={() => setCreating(true)}>{t('online.links.new')}</Button>} />
            ) : (
                <ul className="grid gap-3 md:grid-cols-2 2xl:grid-cols-3" data-testid="links">
                    {links.map((l) => (
                        <li key={l.id} className="flex flex-col rounded-[18px] border border-line bg-surface p-4 shadow-[var(--shadow-xs)]">
                            <div className="flex items-start gap-3">
                                <span className="grid size-10 shrink-0 place-items-center rounded-[12px] bg-accent-soft text-accent"><QrCode className="size-5" aria-hidden /></span>
                                <div className="min-w-0 flex-1">
                                    <p dir="auto" className="truncate text-[15px] font-semibold text-ink">{l.name}</p>
                                    <p className="text-[12px] text-ink-3">{t(`online.links.page.${l.page}` as MessageKey)} · {t(`online.channel.${l.channel}` as MessageKey)} · {l.branch ?? t('online.links.allBranchesShort')}</p>
                                </div>
                                {!l.is_active ? <Badge tone="neutral">{t('online.links.paused')}</Badge> : !l.live ? <Badge tone="warning">{t('online.links.expired')}</Badge> : l.is_default ? <Badge tone="accent">{t('online.links.default')}</Badge> : null}
                            </div>
                            <button type="button" onClick={() => copy(l.url)} className="mt-3 flex items-center gap-2 rounded-[10px] bg-surface-2 px-3 py-2 text-start hover:bg-hover" title={t('online.links.copy')}>
                                <span dir="ltr" className="min-w-0 flex-1 truncate font-mono text-[13px] text-ink-2">{l.url.replace(/^https?:\/\//, '')}</span>
                                <Copy className="size-4 shrink-0 text-ink-3" aria-hidden />
                            </button>
                            <div className="mt-3 flex items-center gap-3 text-[12px] text-ink-3">
                                <span>{t('online.links.visits', { n: l.visits })}</span><span>·</span><span>{t('online.links.submissions', { n: l.submissions })}</span>
                                {l.coupon_code ? <span className="ms-auto ltr-iso font-mono text-accent">{l.coupon_code}</span> : null}
                            </div>
                            <div className="mt-3 flex flex-wrap gap-2 border-t border-line pt-3">
                                <Button size="sm" variant="secondary" icon={<MessageCircle className="size-4" />} onClick={() => copy(l.whatsapp)}>{t('online.links.copyWa')}</Button>
                                <Popover label={t('online.links.downloads')} role="menu" trigger={(p) => <Button size="sm" variant="ghost" icon={<Download className="size-4" />} {...p}>{t('online.links.downloads')}</Button>}>
                                    <MenuItem icon={<QrCode className="size-4" />} onClick={() => { window.location.href = `/online/links/${l.id}/qr`; }}>{t('online.links.qr')}</MenuItem>
                                    <MenuItem icon={<FileText className="size-4" />} onClick={() => window.open(`/online/links/${l.id}/poster`, '_blank', 'noopener')}>{t('online.links.poster')}</MenuItem>
                                    {png ? <MenuItem icon={<Image className="size-4" />} onClick={() => { window.location.href = `/online/links/${l.id}/poster?format=png`; }}>{t('online.links.posterPng')}</MenuItem> : null}
                                    <MenuSeparator />
                                    <MenuItem icon={<ExternalLink className="size-4" />} onClick={() => window.open(l.url, '_blank', 'noopener')}>{t('online.links.open')}</MenuItem>
                                </Popover>
                                <Button size="sm" variant="ghost" className="ms-auto" icon={l.is_active ? <Pause className="size-4" /> : <Play className="size-4" />} onClick={() => toggle(l)}>
                                    {l.is_active ? t('online.links.pause') : t('online.links.resume')}
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <Modal open={creating} onClose={() => setCreating(false)} title={t('online.links.new')} size="md">
                {creating ? <CreateForm branches={branches} allBranches={all_branches_allowed} onDone={() => setCreating(false)} /> : null}
            </Modal>
        </AppLayout>
    );
}

function CreateForm({ branches, allBranches, onDone }: { branches: { value: string; label: string }[]; allBranches: boolean; onDone: () => void }) {
    const { t } = useT();
    const form = useForm({ name: '', page: 'register', channel: 'facebook', branch_id: branches.length === 1 ? (branches[0]?.value ?? '') : '', coupon_code: '', expires_on: '', utm_campaign: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/online/links', { preserveScroll: true, onSuccess: onDone });
    };
    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            <Input label={t('online.links.name')} required maxLength={120} placeholder={t('online.links.namePh')} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
            <div className="grid gap-3 sm:grid-cols-2">
                <Select label={t('online.links.page')} value={form.data.page} onChange={(e) => form.setData('page', e.target.value)} options={PAGES.map((p) => ({ value: p, label: t(`online.links.page.${p}` as MessageKey) }))} error={form.errors.page} />
                <Select label={t('online.links.channel')} value={form.data.channel} onChange={(e) => form.setData('channel', e.target.value)} options={CHANNELS.map((c) => ({ value: c, label: t(`online.channel.${c}` as MessageKey) }))} error={form.errors.channel} />
            </div>
            {branches.length > 1 || allBranches ? (
                <Select label={t('online.links.branch')} value={form.data.branch_id} onChange={(e) => form.setData('branch_id', e.target.value)} error={form.errors.branch_id}
                    options={[...(allBranches ? [{ value: '', label: t('online.links.allBranches') }] : []), ...branches]} />
            ) : null}
            <div className="grid gap-3 sm:grid-cols-2">
                <Input label={t('online.links.coupon')} dir="ltr" className="uppercase" maxLength={40} required={form.data.page === 'offer'} value={form.data.coupon_code}
                    onChange={(e) => form.setData('coupon_code', e.target.value.toUpperCase().replace(/[^A-Z0-9-]/g, ''))} error={form.errors.coupon_code} />
                <Input label={t('online.links.expires')} type="date" value={form.data.expires_on} onChange={(e) => form.setData('expires_on', e.target.value)} error={form.errors.expires_on} />
            </div>
            <Input label={t('online.links.utm')} dir="ltr" maxLength={80} value={form.data.utm_campaign} onChange={(e) => form.setData('utm_campaign', e.target.value)} error={form.errors.utm_campaign} />
            <div className="flex justify-end gap-2 pt-2">
                <Button variant="ghost" onClick={onDone}>{t('online.show.cancel')}</Button>
                <Button type="submit" variant="primary" loading={form.processing}>{t('online.links.create')}</Button>
            </div>
        </form>
    );
}
