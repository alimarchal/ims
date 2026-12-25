import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button, Card, EmptyState, Input, Select, Switch, Tabs } from '@/components/ui';
import { TimeInput } from '@/components/form';
import { ActiveBadge, FormModal, kindKey, statusFilter, useActivator } from '@/components/catalog/parts';
import { Toolbar } from '@/components/catalog/Toolbar';
import type { FilterDef } from '@/components/datalist';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Br { id: string; name: string; code: string }
interface Room { id: string; name: string; kind: string; capacity: number; equipment_notes: string | null; booked: number; is_active: boolean; branch: Br | null }
interface Slot { id: string; label: string; starts_at: string; ends_at: string; sort: number; is_active: boolean; branch: Br | null }
interface Props { rooms: Room[]; slots: Slot[]; kinds: string[]; categories: string[]; rules: Record<string, string[]>; branch_ready: boolean; filters: Record<string, string>; tab: 'rooms' | 'slots'; can: { manage: boolean } }
const BLANK_ROOM = { name: '', kind: 'classroom', capacity: '20', equipment_notes: '', is_active: true };
const BLANK_SLOT = { label: '', starts_at: '09:00', ends_at: '10:00', sort: '0', is_active: true };

export default function RoomsIndex({ rooms, slots, kinds, categories, rules, branch_ready, filters, tab: initial, can }: Props) {
    const { t } = useT();
    const toggle = useActivator();
    const [tab, setTab] = useState<'rooms' | 'slots'>(initial);
    const [room, setRoom] = useState<Room | 'new' | null>(null);
    const [slot, setSlot] = useState<Slot | 'new' | null>(null);
    const rf = useForm(BLANK_ROOM);
    const sf = useForm(BLANK_SLOT);
    const addDisabled = !branch_ready;
    const [rulesOpen, setRulesOpen] = useState(false);
    const rulesForm = useForm<{ rules: Record<string, string[]> }>({ rules });
    const toggleRule = (cat: string, kind: string) => {
        const cur = rulesForm.data.rules[cat] ?? [];
        rulesForm.setData('rules', { ...rulesForm.data.rules, [cat]: cur.includes(kind) ? cur.filter((k) => k !== kind) : [...cur, kind] });
    };

    const openRoom = (r: Room | 'new') => { rf.clearErrors(); rf.setData(r === 'new' ? BLANK_ROOM : { name: r.name, kind: r.kind, capacity: String(r.capacity), equipment_notes: r.equipment_notes ?? '', is_active: r.is_active }); setRoom(r); };
    const openSlot = (s: Slot | 'new') => { sf.clearErrors(); sf.setData(s === 'new' ? BLANK_SLOT : { label: s.label, starts_at: s.starts_at, ends_at: s.ends_at, sort: String(s.sort), is_active: s.is_active }); setSlot(s); };
    const saveRoom = () => {
        const o = { preserveScroll: true, onSuccess: () => setRoom(null) };
        if (room === 'new') rf.post('/academics/rooms', o); else if (room) rf.put(`/academics/rooms/${room.id}`, o);
    };
    const saveSlot = () => {
        const o = { preserveScroll: true, onSuccess: () => setSlot(null) };
        if (slot === 'new') sf.post('/academics/slots', o); else if (slot) sf.put(`/academics/slots/${slot.id}`, o);
    };
    const switchTab = (k: 'rooms' | 'slots') => { setTab(k); load(k, {}); };
    const load = (k: 'rooms' | 'slots', f: Record<string, string>) => router.get('/academics/rooms', { ...(k === 'slots' ? { tab: 'slots' } : {}), ...(Object.keys(f).length ? { filter: f } : {}) },
        { preserveState: true, preserveScroll: true, replace: true, only: ['rooms', 'slots', 'filters', 'tab'] });
    const kindOpts = kinds.map((k) => ({ value: k, label: t(kindKey('catalog.roomKind', k)) }));
    const defs: FilterDef[] = tab === 'rooms' ? [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'kind', label: t('catalog.room.kind'), type: 'multiselect', options: kindOpts },
        { key: 'seats', label: t('catalog.room.capacity'), type: 'numberRange', minKey: 'seats_min', maxKey: 'seats_max' },
        statusFilter(),
    ] : [{ key: 'q', label: t('catalog.search'), type: 'text' }, statusFilter()];
    const filtered = Object.keys(filters).length > 0;
    const place = (b: Br | null) => b?.name;
    const print = <PagePrint title={t(tab === 'rooms' ? 'catalog.room.tab' : 'catalog.slot.tab')} filters={defs} values={filters} disabled={(tab === 'rooms' ? rooms : slots).length === 0}
        sections={() => [tab === 'rooms'
            ? section(rooms, [
                { header: t('catalog.room.name'), text: (r) => r.name }, { header: t('catalog.room.kind'), text: (r) => t(kindKey('catalog.roomKind', r.kind)) },
                { header: t('catalog.room.capacity'), end: true, text: (r) => r.capacity }, { header: t('catalog.room.equipment'), text: (r) => r.equipment_notes },
                { header: t('catalog.rate.branch'), text: (r) => place(r.branch) }, { header: t('catalog.status'), text: (r) => t(r.is_active ? 'catalog.active' : 'catalog.inactive') },
            ])
            : section(slots, [
                { header: t('catalog.slot.label'), text: (s) => s.label }, { header: t('catalog.slot.from'), text: (s) => s.starts_at.slice(0, 5) }, { header: t('catalog.slot.to'), text: (s) => s.ends_at.slice(0, 5) },
                { header: t('catalog.rate.branch'), text: (s) => place(s.branch) }, { header: t('catalog.status'), text: (s) => t(s.is_active ? 'catalog.active' : 'catalog.inactive') },
            ])]} />;
    const none = <Card><EmptyState title={t('catalog.rooms.none')} description={t('catalog.rooms.noneHint')} action={<Button onClick={() => load(tab, {})}>{t('filters.clearAll')}</Button>} /></Card>;

    return (
        <AppLayout
            title={t('catalog.rooms')} subtitle={t('catalog.rooms.hint')}
            actions={<>{print}{can.manage ? <><Button variant="secondary" onClick={() => setRulesOpen(true)} data-testid="room-rules">{t('catalog.rules.open')}</Button><Button variant="primary" icon={<Plus className="size-4" aria-hidden />} disabled={addDisabled} onClick={() => (tab === 'rooms' ? openRoom('new') : openSlot('new'))} data-testid="new-room">{tab === 'rooms' ? t('catalog.room.new') : t('catalog.slot.new')}</Button></> : null}</>}
        >
            {can.manage && addDisabled ? <p className="mb-4 rounded-xl bg-warning-soft px-4 py-3 text-[14px] text-warning" role="status">{t('catalog.rooms.pickBranch')}</p> : null}
            <Tabs label={t('catalog.rooms')} value={tab} onChange={switchTab} tabs={[{ key: 'rooms', label: t('catalog.room.tab'), count: rooms.length }, { key: 'slots', label: t('catalog.slot.tab'), count: slots.length }]} className="mb-4" />
            <Toolbar key={tab} id={`rooms-${tab}`} filters={defs} value={filters} onChange={(f) => load(tab, f)} searchKey="q" searchPlaceholder={tab === 'rooms' ? t('catalog.rooms.searchHint') : t('catalog.slots.searchHint')} />
            {tab === 'rooms' ? (
                rooms.length === 0 ? filtered ? none : <Card><EmptyState title={t('catalog.room.empty')} description={t('catalog.room.emptyHint')} /></Card> : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                        {rooms.map((r) => (
                            <li key={r.id}>
                                <Card interactive={can.manage} className="h-full">
                                    <button type="button" disabled={!can.manage} onClick={() => openRoom(r)} className="block w-full text-start disabled:cursor-default">
                                        <span className="flex items-start justify-between gap-2"><span className="text-[16px] font-semibold text-ink">{r.name}</span><ActiveBadge active={r.is_active} /></span>
                                        <span className="mt-1 block text-[13px] text-ink-3">{t(kindKey('catalog.roomKind', r.kind))} · {t('catalog.room.seats', { n: r.capacity })}</span>
                                        {r.equipment_notes ? <span className="mt-1 block text-[12px] text-ink-2">{r.equipment_notes}</span> : null}
                                        {r.branch ? <span className="mt-1 block text-[12px] text-ink-3">{r.branch.name}</span> : null}
                                    </button>
                                    {can.manage ? <div className="mt-3 flex justify-end"><Button size="sm" variant={r.is_active ? 'ghost' : 'tinted'} onClick={() => void toggle(`/academics/rooms/${r.id}`, r.name, r.is_active, [r.booked ? t('catalog.deactivate.roomBooked', { n: r.booked }) : '', t('catalog.deactivate.room')].filter(Boolean).join(' '))}>{r.is_active ? t('catalog.deactivate') : t('catalog.activate')}</Button></div> : null}
                                </Card>
                            </li>
                        ))}
                    </ul>
                )
            ) : slots.length === 0 ? filtered ? none : <Card><EmptyState title={t('catalog.slot.empty')} description={t('catalog.slot.emptyHint')} /></Card> : (
                <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    {slots.map((s) => (
                        <li key={s.id}>
                            <Card interactive={can.manage} className="h-full">
                                <button type="button" disabled={!can.manage} onClick={() => openSlot(s)} className="block w-full text-start disabled:cursor-default">
                                    <span className="flex items-start justify-between gap-2"><span className="text-[16px] font-semibold text-ink">{s.label}</span><ActiveBadge active={s.is_active} /></span>
                                    <span className="ltr-iso mt-1 block text-[15px] tabular-nums text-ink-2">{s.starts_at} – {s.ends_at}</span>
                                    {s.branch ? <span className="mt-1 block text-[12px] text-ink-3">{s.branch.name}</span> : null}
                                </button>
                                {can.manage ? <div className="mt-3 flex justify-end"><Button size="sm" variant={s.is_active ? 'ghost' : 'tinted'} onClick={() => void toggle(`/academics/slots/${s.id}`, s.label, s.is_active)}>{s.is_active ? t('catalog.deactivate') : t('catalog.activate')}</Button></div> : null}
                            </Card>
                        </li>
                    ))}
                </ul>
            )}

            <FormModal open={room !== null} onClose={() => setRoom(null)} title={room === 'new' ? t('catalog.room.new') : t('catalog.room.edit')} onSubmit={saveRoom} busy={rf.processing}>
                <Input label={t('catalog.room.name')} required data-autofocus value={rf.data.name} error={rf.errors.name} onChange={(e) => rf.setData('name', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Select label={t('catalog.room.kind')} value={rf.data.kind} options={kindOpts} onChange={(e) => rf.setData('kind', e.target.value)} />
                    <Input label={t('catalog.room.capacity')} required type="number" min={1} max={500} value={rf.data.capacity} error={rf.errors.capacity} onChange={(e) => rf.setData('capacity', e.target.value)} />
                </div>
                <Input label={t('catalog.room.equipment')} value={rf.data.equipment_notes} hint={t('catalog.room.equipmentHint')} error={rf.errors.equipment_notes} onChange={(e) => rf.setData('equipment_notes', e.target.value)} />
                <Switch label={t('catalog.active')} checked={rf.data.is_active} onChange={(v) => rf.setData('is_active', v)} />
            </FormModal>
            <FormModal open={rulesOpen} onClose={() => setRulesOpen(false)} title={t('catalog.rules.title')} description={t('catalog.rules.hint')} size="lg" busy={rulesForm.processing}
                onSubmit={() => rulesForm.put('/academics/rooms/rules', { preserveScroll: true, onSuccess: () => setRulesOpen(false) })}>
                <div className="space-y-3">
                    {categories.map((c) => (
                        <fieldset key={c} className="rounded-xl border border-line px-3 py-2">
                            <legend className="px-1 text-[13px] font-semibold text-ink">{t(`catalog.category.${c}` as MessageKey)}{(rulesForm.data.rules[c] ?? []).length === 0 ? <span className="ms-2 text-[11px] font-normal text-ink-3">{t('catalog.rules.any')}</span> : null}</legend>
                            <div className="flex flex-wrap gap-x-4 gap-y-1">
                                {kinds.map((k) => (
                                    <label key={k} className="flex items-center gap-1.5 text-[13px] text-ink-2">
                                        <input type="checkbox" className="size-4 accent-[var(--color-accent)]" checked={(rulesForm.data.rules[c] ?? []).includes(k)} onChange={() => toggleRule(c, k)} />{t(kindKey('catalog.roomKind', k))}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                </div>
            </FormModal>
            <FormModal open={slot !== null} onClose={() => setSlot(null)} title={slot === 'new' ? t('catalog.slot.new') : t('catalog.slot.edit')} onSubmit={saveSlot} busy={sf.processing}>
                <Input label={t('catalog.slot.label')} required data-autofocus value={sf.data.label} error={sf.errors.label} onChange={(e) => sf.setData('label', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <TimeInput label={t('catalog.slot.from')} required value={sf.data.starts_at} error={sf.errors.starts_at} onChange={(v) => sf.setData('starts_at', v)} />
                    <TimeInput label={t('catalog.slot.to')} required value={sf.data.ends_at} error={sf.errors.ends_at} onChange={(v) => sf.setData('ends_at', v)} />
                </div>
                <Switch label={t('catalog.active')} checked={sf.data.is_active} onChange={(v) => sf.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}
