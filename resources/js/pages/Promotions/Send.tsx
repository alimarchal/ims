import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, MessageCircle, Search, Send as SendIcon, Smartphone, X } from 'lucide-react';
import { Badge, Button, Card, Checkbox, EmptyState, Input, RadioGroup, SegmentedControl, Select, Textarea, useDialog } from '@/components/ui';
import { CardImage } from '@/components/promotions/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { api, HttpError } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

type Channel = 'whatsapp' | 'sms' | 'email';
interface Person { type: 'student' | 'lead' | 'contact'; id: string; name: string; sub: string; channels: Record<Channel, boolean> }
interface OfferOpt { id: string; name: string; value: string; headline: string; until: string | null; design: string; coupons: { id: string; code: string }[] }
interface Preview { message: string; subject: string; code: string | null; new_code: boolean; people: Person[]; card: { png: boolean; coupon: string | null } }
interface Props { offers: OfferOpt[]; people: Person[]; selectedOffer: string | null; bodies: { en: string; ur: string }; png: boolean }

const CHANNELS: Channel[] = ['whatsapp', 'sms', 'email'];
const PLACEHOLDERS = ['student_name', 'offer', 'code', 'expiry', 'link', 'institute'];

export default function SendOffer({ offers, people: initial, selectedOffer, bodies }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [offerId, setOfferId] = useState(offers.find((o) => o.id === selectedOffer)?.id ?? offers[0]?.id ?? '');
    const [couponId, setCouponId] = useState('');
    const [people, setPeople] = useState<Person[]>(initial);
    const [channels, setChannels] = useState<Channel[]>(['whatsapp']);
    const [locale, setLocale] = useState<'en' | 'ur'>('en');
    const [body, setBody] = useState(bodies.en);
    const [edited, setEdited] = useState(false);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [busy, setBusy] = useState(false);
    const offer = offers.find((o) => o.id === offerId);
    const bodyRef = useRef<HTMLTextAreaElement>(null);

    useEffect(() => { if (!edited) setBody(bodies[locale]); }, [locale, edited, bodies]);
    useEffect(() => { setCouponId(''); }, [offerId]);

    const refs = useMemo(() => people.map((p) => ({ type: p.type, id: p.id })), [people]);

    // live preview (debounced): the exact message for the first person, who can be reached where, the card
    useEffect(() => {
        if (!offerId || people.length === 0 || body.trim().length < 10) { setPreview(null); return; }
        const h = setTimeout(() => {
            api.post<Preview>('/promotions/send/preview', { offer_id: offerId, coupon_id: couponId || null, recipients: refs, channels, locale, body })
                .then(setPreview).catch(() => setPreview(null));
        }, 350);
        return () => clearTimeout(h);
    }, [offerId, couponId, refs, locale, body, channels, people.length]);

    const reach = useMemo(() => Object.fromEntries(CHANNELS.map((c) => [c, people.filter((p) => p.channels[c]).length])) as Record<Channel, number>, [people]);
    const willQueue = useMemo(() => people.reduce((n, p) => n + channels.filter((c) => p.channels[c]).length, 0), [people, channels]);
    const willSkip = people.length * channels.length - willQueue;

    const insert = useCallback((ph: string) => {
        const el = bodyRef.current;
        const at = el?.selectionStart ?? body.length;
        setBody(body.slice(0, at) + `{${ph}}` + body.slice(el?.selectionEnd ?? at));
        setEdited(true);
    }, [body]);

    const send = async () => {
        if (!offer) return;
        const r = await dialog.confirm({
            title: t('promotions.send.confirmTitle', { n: people.length }),
            description: t('promotions.send.confirmBody', { queued: willQueue, skipped: willSkip }),
            confirmLabel: t('promotions.send.now'),
        });
        if (!r.confirmed) return;
        setBusy(true);
        router.post('/promotions/send', { offer_id: offerId, coupon_id: couponId || null, recipients: refs, channels, locale, body, subject: preview?.subject ?? null }, { onFinish: () => setBusy(false) });
    };

    const canSend = !!offer && people.length > 0 && channels.length > 0 && body.trim().length >= 10 && willQueue > 0;

    if (offers.length === 0) {
        return <AppLayout title={t('promotions.send.title')} backHref="/promotions"><EmptyState title={t('promotions.send.noOffers')} description={t('promotions.send.noOffersHint')} /></AppLayout>;
    }

    return (
        <AppLayout title={t('promotions.send.title')} subtitle={t('promotions.send.subtitle')} backHref="/promotions" wide>
            <div className="grid gap-4 lg:grid-cols-[1fr_400px]">
                <div className="flex flex-col gap-4">
                    <Card className="flex flex-col gap-4">
                        <Step n={1} title={t('promotions.send.step1')} />
                        <Select label={t('promotions.send.offer')} value={offerId} onChange={(e) => setOfferId(e.target.value)} data-testid="send-offer"
                            options={offers.map((o) => ({ value: o.id, label: `${o.name} · ${o.value}` }))} />
                        <RadioGroup label={t('promotions.send.coupon')} value={couponId} onChange={setCouponId} columns={1}
                            options={[
                                { value: '', label: t('promotions.send.personal'), description: t('promotions.send.personalHint') },
                                ...(offer?.coupons ?? []).map((c) => ({ value: c.id, label: c.code, description: t('promotions.send.sharedHint') })),
                            ]} />
                    </Card>

                    <Card className="flex flex-col gap-3">
                        <Step n={2} title={t('promotions.send.step2')} />
                        <PeoplePicker people={people} onChange={setPeople} />
                    </Card>

                    <Card className="flex flex-col gap-4">
                        <Step n={3} title={t('promotions.send.step3')} />
                        <fieldset className="flex flex-col gap-1.5">
                            <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('promotions.send.channels')}</legend>
                            <div className="flex flex-wrap gap-x-6 gap-y-1">
                                {CHANNELS.map((c) => (
                                    <Checkbox key={c} checked={channels.includes(c)} onChange={(e) => setChannels((cur) => (e.target.checked ? [...cur, c] : cur.filter((x) => x !== c)))}
                                        label={<span>{t(`promotions.channel.${c}` as MessageKey)} <span className="text-[12px] text-ink-3">({people.length ? `${reach[c]}/${people.length}` : '—'})</span></span>} />
                                ))}
                            </div>
                            <p className="text-[12.5px] text-ink-3">{t('promotions.send.consentHint')}</p>
                        </fieldset>
                        <div className="flex flex-wrap items-center gap-3">
                            <SegmentedControl label={t('promotions.send.language')} value={locale} onChange={(v) => { setLocale(v); setEdited(false); }} size="sm" options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} />
                        </div>
                        <Textarea ref={bodyRef} label={t('promotions.send.message')} rows={4} maxLength={1000} dir={locale === 'ur' ? 'rtl' : 'ltr'} value={body} data-testid="send-body"
                            onChange={(e) => { setBody(e.target.value); setEdited(true); }} hint={t('promotions.send.messageHint')} />
                        <div className="flex flex-wrap gap-1.5">
                            {PLACEHOLDERS.map((p) => <button key={p} type="button" onClick={() => insert(p)} className="ltr-iso rounded-full bg-active px-2.5 py-1 font-mono text-[12px] text-ink-2 hover:bg-hover">{`{${p}}`}</button>)}
                        </div>
                    </Card>
                </div>

                <div className="flex flex-col gap-4 lg:sticky lg:top-24 lg:h-fit">
                    <Card className="flex flex-col gap-3">
                        <h3 className="text-[15px] font-semibold">{t('promotions.send.previewTitle')}</h3>
                        {preview ? (
                            <>
                                <div className="rounded-2xl rounded-ss-sm bg-[#dcf8c6] px-3.5 py-2.5 text-[14px] leading-relaxed whitespace-pre-wrap text-[#111] shadow-sm dark:bg-[#1f3a2c] dark:text-[#e6f5ea]" dir={locale === 'ur' ? 'rtl' : 'ltr'} data-testid="send-preview">{preview.message}</div>
                                {preview.new_code ? <p className="text-[12.5px] text-ink-3">{t('promotions.send.newCode')}</p> : null}
                                {channels.includes('email') ? <p className="text-[12.5px] text-ink-3"><b>{t('promotions.send.subject')}:</b> {preview.subject}</p> : null}
                                <CardImage src={`/promotions/offers/${offerId}/card-preview.png?design=${offer?.design ?? 'classic'}&lang=${locale === 'ur' ? 'both' : 'both'}${preview.card.coupon ? `&coupon=${preview.card.coupon}` : ''}`} alt={t('promotions.card.title')} />
                                <ul className="flex flex-col gap-1 text-[13px]">
                                    {preview.people.slice(0, 6).map((p) => (
                                        <li key={p.id} className="flex flex-wrap items-center gap-1.5"><span className="font-medium">{p.name}</span>{CHANNELS.filter((c) => channels.includes(c)).map((c) => <Badge key={c} tone={p.channels[c] ? 'success' : 'warning'}>{t(`promotions.channel.${c}` as MessageKey)} {p.channels[c] ? <Check className="inline size-3" aria-hidden /> : <X className="inline size-3" aria-hidden />}</Badge>)}</li>
                                    ))}
                                    {preview.people.length > 6 ? <li className="text-ink-3">+{preview.people.length - 6}</li> : null}
                                </ul>
                            </>
                        ) : <p className="text-[13px] text-ink-3">{t('promotions.send.previewEmpty')}</p>}
                    </Card>
                    <Card className="flex flex-col gap-2">
                        <p className="text-[13px] text-ink-2" data-testid="send-summary">{t('promotions.send.summary', { people: people.length, queued: willQueue, skipped: willSkip })}</p>
                        <Button variant="primary" icon={<SendIcon className="size-4" aria-hidden />} onClick={() => void send()} disabled={!canSend} loading={busy} block data-testid="send-now">{t('promotions.send.now')}</Button>
                        <p className="text-[12px] text-ink-3">{t('promotions.send.decide')}</p>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

function Step({ n, title }: { n: number; title: string }) {
    return <h3 className="flex items-center gap-2 text-[15px] font-semibold"><span className="grid size-6 place-items-center rounded-full bg-accent-solid text-[12px] text-white">{n}</span>{title}</h3>;
}

function PeoplePicker({ people, onChange }: { people: Person[]; onChange: (p: Person[]) => void }) {
    const { t } = useT();
    const [q, setQ] = useState('');
    const [found, setFound] = useState<Person[]>([]);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (q.trim().length < 2) { setFound([]); return; }
        setLoading(true);
        const h = setTimeout(() => {
            api.get<{ data: Person[] }>('/promotions/send/people', { q }).then((r) => setFound(r.data)).catch((e) => { if (!(e instanceof HttpError)) throw e; setFound([]); }).finally(() => setLoading(false));
        }, 250);
        return () => clearTimeout(h);
    }, [q]);

    const has = (p: Person) => people.some((x) => x.id === p.id && x.type === p.type);
    return (
        <div className="flex flex-col gap-3">
            <Input label={t('promotions.send.search')} hideLabel leading={<Search className="size-4" aria-hidden />} value={q} placeholder={t('promotions.send.searchPh')} onChange={(e) => setQ(e.target.value)} data-testid="people-search" />
            {q.trim().length >= 2 ? (
                <ul className="max-h-56 overflow-auto rounded-xl border border-line" data-testid="people-results">
                    {found.length === 0 ? <li className="px-3 py-2 text-[13px] text-ink-3">{loading ? '…' : t('promotions.send.noResults')}</li> : found.map((p) => (
                        <li key={`${p.type}-${p.id}`}>
                            <button type="button" disabled={has(p)} onClick={() => { onChange([...people, p]); setQ(''); }} className="flex w-full items-center gap-3 px-3 py-2 text-start hover:bg-hover disabled:opacity-50">
                                <span className="min-w-0 flex-1"><span className="block truncate text-[14px] font-medium">{p.name}</span><span className="block truncate text-[12px] text-ink-3">{p.sub}</span></span>
                                <Badge tone={p.type === 'student' ? 'accent' : 'info'}>{t(`promotions.person.${p.type}` as MessageKey)}</Badge>
                            </button>
                        </li>
                    ))}
                </ul>
            ) : null}
            {people.length === 0 ? <p className="rounded-xl border border-dashed border-line-strong px-3 py-4 text-center text-[13px] text-ink-3">{t('promotions.send.nobody')}</p> : (
                <ul className="flex flex-wrap gap-2" data-testid="people-chosen">
                    {people.map((p) => (
                        <li key={`${p.type}-${p.id}`} className={cn('flex items-center gap-2 rounded-full bg-active py-1 ps-3 pe-1 text-[13px]')}>
                            <span className="font-medium">{p.name}</span>
                            <span className="flex gap-1 text-ink-3">
                                <MessageCircle className={cn('size-3.5', p.channels.whatsapp ? 'text-success' : 'opacity-30')} aria-label="WhatsApp" />
                                <Smartphone className={cn('size-3.5', p.channels.sms ? 'text-success' : 'opacity-30')} aria-label="SMS" />
                                <span className={cn('text-[11px] font-semibold', p.channels.email ? 'text-success' : 'opacity-30')} aria-label="Email">@</span>
                            </span>
                            <button type="button" aria-label={t('promotions.send.remove', { name: p.name })} onClick={() => onChange(people.filter((x) => !(x.id === p.id && x.type === p.type)))} className="grid size-6 place-items-center rounded-full hover:bg-hover"><X className="size-3.5" aria-hidden /></button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
