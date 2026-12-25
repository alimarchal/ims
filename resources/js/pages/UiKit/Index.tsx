import { useMemo, useState, type ReactNode } from 'react';
import {
    Banknote, BookOpen, CalendarClock, Eye, FileText, GraduationCap, Inbox, MessageCircle, Pencil, Plus, Printer, Smartphone, Trash2, UserPlus, Users, Wallet,
} from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';
import {
    Avatar, Badge, Button, Card, CardHeader, Checkbox, DescriptionList, EmptyState, IconButton, Input, Modal, RadioGroup, SegmentedControl, Select, Sheet,
    Skeleton, SkeletonText, Stat, StatusPill, Switch, Tabs, Textarea, Tooltip, useDialog, useToast, Wizard,
} from '@/components/ui';
import {
    AsyncSelect, CameraCapture, CnicInput, CodeInput, Combobox, EmailInput, LandlineInput, PercentInput, DateInput, FileDrop, FormSection, FullRow, MoneyInput, MultiSelect, PhoneInput, staticLoader, type ComboOption,
} from '@/components/form';
import { DataList, useFetchList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { PdfPreview, PrintMenu } from '@/components/print';
import { HttpError } from '@/lib/http';
import { formatDate, formatMoney, formatPhone } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { MockShared } from '@/lib/shared';
import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types/core';
import { demoFetcher, demoPdfUrl, PROGRAMS, STUDENTS, type DemoStudent } from '@/pages/UiKit/demoData';

/** Visual QA page for the design system (local environment only: routes/public/ui.php). Mock shell props unless signed in. */
export default function UiKitPage() {
    const props = usePage<SharedProps>().props as Partial<SharedProps>;
    return (
        <MockShared enabled={!props.auth?.user}>
            <UiKit />
        </MockShared>
    );
}

function UiKit() {
    const { pick, t } = useT();
    const L = (en: string, ur: string) => pick({ en, ur });
    const toast = useToast();
    const dialog = useDialog();

    // form demo state
    const [name, setName] = useState('Ali Raza');
    const [program, setProgram] = useState('');
    const [pace, setPace] = useState('regular');
    const [notes, setNotes] = useState('');
    const [agree, setAgree] = useState(true);
    const [sms, setSms] = useState(true);
    const [wa, setWa] = useState(false);
    const [dob, setDob] = useState('2004-05-17');
    const [fee, setFee] = useState('12500');
    const [phone, setPhone] = useState('+923001234567');
    const [cnic, setCnic] = useState('8210312345671');
    const [landline, setLandline] = useState('+925822123456');
    const [email, setEmail] = useState('');
    const [pct, setPct] = useState('12.5');
    const [code, setCode] = useState('');
    const [course, setCourse] = useState<ComboOption | null>(null);
    const [student, setStudent] = useState<ComboOption | null>(null);
    const [channels, setChannels] = useState<string[]>(['sms', 'whatsapp']);
    const [files, setFiles] = useState<File[]>([]);
    const [photo, setPhoto] = useState<File | null>(null);
    const [view, setView] = useState<'day' | 'week' | 'month'>('week');
    const [tab, setTab] = useState('overview');

    // overlays
    const [modal, setModal] = useState(false);
    const [sheet, setSheet] = useState(false);
    const [pdf, setPdf] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const courseOptions = useMemo<ComboOption[]>(() => PROGRAMS.map((p, i) => ({ value: String(i), label: p, description: i % 2 ? L('Short course', 'مختصر کورس') : L('Diploma', 'ڈپلومہ') })), [pick]); // eslint-disable-line react-hooks/exhaustive-deps
    const studentLoader = useMemo(() => staticLoader(STUDENTS.map((s) => ({ value: s.uuid, label: s.name, description: `${s.admission_no} · ${formatPhone(s.phone)}` }))), []);

    const list = useFetchList<DemoStudent>('/demo/students', { fetcher: demoFetcher, defaults: { sort: '-admitted_on', perPage: 10 } });

    const columns: DataListColumn<DemoStudent>[] = [
        {
            key: 'name', header: L('Student', 'طالب علم'), sortKey: 'name', required: true, card: 'title',
            cell: (s) => (
                <span className="flex items-center gap-3">
                    <Avatar name={s.name} size="sm" />
                    <span className="min-w-0">
                        <span className="block truncate font-medium">{s.name}</span>
                        <span className="block truncate text-[12px] text-ink-3 max-md:hidden">{s.father}</span>
                    </span>
                </span>
            ),
            value: (s) => s.name,
        },
        { key: 'adm', header: L('Admission no.', 'داخلہ نمبر'), sortKey: 'admission_no', card: 'subtitle', cell: (s) => <span className="ltr-iso tabular-nums">{s.admission_no}</span>, value: (s) => s.admission_no },
        { key: 'program', header: L('Program', 'پروگرام'), cell: (s) => s.program, show: 'lg' },
        { key: 'phone', header: L('Mobile', 'موبائل'), cell: (s) => <span className="ltr-iso tabular-nums">{formatPhone(s.phone)}</span>, value: (s) => formatPhone(s.phone), show: 'xl' },
        { key: 'admitted', header: L('Admitted', 'داخلہ تاریخ'), sortKey: 'admitted_on', cell: (s) => formatDate(s.admitted_on) },
        { key: 'balance', header: L('Balance', 'بقایا'), sortKey: 'balance', align: 'end', cell: (s) => (s.balance > 0 ? <span className="font-medium text-danger">{formatMoney(s.balance)}</span> : <span className="text-ink-3">—</span>), value: (s) => s.balance },
        { key: 'status', header: L('Status', 'حیثیت'), card: 'badge', cell: (s) => <StatusPill status={s.status} /> },
        { key: 'branch', header: L('Branch', 'برانچ'), cell: (s) => s.branch, defaultHidden: true },
    ];

    const filters: FilterDef[] = [
        { key: 'q', type: 'text', label: L('Search', 'تلاش') },
        { key: 'status', type: 'multiselect', label: L('Status', 'حیثیت'), options: ['active', 'applicant', 'completed', 'frozen', 'dropped'].map((s) => ({ value: s, label: t(`status.${s}` as 'status.active') })) },
        { key: 'program', type: 'select', label: L('Program', 'پروگرام'), options: PROGRAMS.map((p) => ({ value: p, label: p })) },
        { key: 'admitted', type: 'dateRange', label: L('Admitted', 'داخلہ'), fromKey: 'admitted_from', toKey: 'admitted_to' },
        { key: 'balance', type: 'numberRange', label: L('Balance', 'بقایا'), minKey: 'balance_min', maxKey: 'balance_max', step: 500 },
        { key: 'branch', type: 'select', label: L('Branch', 'برانچ'), options: [{ value: 'Main Campus', label: 'Main Campus' }, { value: 'City Branch', label: 'City Branch' }] },
        { key: 'has_balance', type: 'boolean', label: L('Only with dues', 'صرف بقایا والے') },
    ];

    const confirmVoid = async () => {
        const r = await dialog.confirm({
            title: L('Void receipt R-26-000431?', 'رسید R-26-000431 منسوخ کریں؟'),
            description: L('The payment is reversed in the books. This cannot be undone.', 'ادائیگی کھاتوں سے واپس ہو جائے گی۔ یہ عمل واپس نہیں ہو سکتا۔'),
            danger: true,
            confirmLabel: L('Void receipt', 'رسید منسوخ کریں'),
            reason: { required: true, minLength: 5 },
        });
        if (r.confirmed) toast.success(L('Receipt voided', 'رسید منسوخ ہو گئی'));
    };

    return (
        <AppLayout
            title={L('Design system', 'ڈیزائن سسٹم')}
            subtitle={L('Every component of the IMS UI kit, light / dark / Urdu RTL. Local environment only.', 'IMS UI کٹ کے تمام اجزاء، روشن / تاریک / اردو۔ صرف لوکل ماحول۔')}
            crumbs={[{ label: L('Developer', 'ڈویلپر'), href: '/ui-kit' }, { label: 'UI kit' }]}
            actions={
                <>
                    <PrintMenu title="UI kit" url={async () => demoPdfUrl()} thermal={false} color={false} />
                    <Button variant="primary" icon={<UserPlus className="size-4" aria-hidden />} onClick={() => setSheet(true)}>
                        {L('New admission', 'نیا داخلہ')}
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-8">
                {/* KPI tiles */}
                <section aria-label="Stats" className="grid grid-cols-1 gap-4 min-[420px]:grid-cols-2 xl:grid-cols-4">
                    <Stat label={L('Active students', 'فعال طلبہ')} value="1,284" delta="+4.2%" hint={L('vs last month', 'پچھلے ماہ کے مقابلے')} icon={<Users className="size-[18px]" aria-hidden />} />
                    <Stat label={L('Collected today', 'آج وصولی')} value={formatMoney(186500)} delta="+12%" tone="success" icon={<Wallet className="size-[18px]" aria-hidden />} />
                    <Stat label={L('Overdue fees', 'واجب الادا فیس')} value={formatMoney(342000)} delta="+3" deltaGood={false} tone="danger" icon={<Banknote className="size-[18px]" aria-hidden />} />
                    <Stat label={L('Courses starting', 'شروع ہونے والے کورسز')} value="7" hint={L('next 7 days', 'اگلے 7 دن')} tone="info" icon={<CalendarClock className="size-[18px]" aria-hidden />} />
                </section>

                {/* DataList */}
                <section aria-label="DataList">
                    <DataList
                        id="uikit-students"
                        title={L('Students', 'طلبہ')}
                        list={list}
                        rows={list.rows}
                        meta={list.meta}
                        columns={columns}
                        rowKey={(s) => s.uuid}
                        filters={filters}
                        searchKey="q"
                        searchPlaceholder={L('Name, admission no. or mobile', 'نام، داخلہ نمبر یا موبائل')}
                        onRowClick={(s) => toast.info(s.name)}
                        rowActions={(s) => [
                            { key: 'view', label: t('common.view'), icon: <Eye className="size-4" aria-hidden />, onClick: () => toast.info(s.name) },
                            { key: 'edit', label: t('common.edit'), icon: <Pencil className="size-4" aria-hidden />, onClick: () => setSheet(true) },
                            { key: 'receipt', label: L('Receive fee', 'فیس وصول کریں'), icon: <Wallet className="size-4" aria-hidden />, onClick: () => toast.success(L('Fee received', 'فیس وصول ہو گئی')), hidden: s.balance === 0 },
                            { key: 'delete', label: t('common.delete'), icon: <Trash2 className="size-4" aria-hidden />, danger: true, onClick: () => void confirmVoid() },
                        ]}
                        bulkActions={(rows, clear) => (
                            <Button size="sm" variant="tinted" icon={<MessageCircle className="size-4" aria-hidden />} onClick={() => { toast.success(L(`Reminder queued for ${rows.length}`, `${rows.length} کو یاد دہانی`)); clear(); }}>
                                {L('Send reminder', 'یاد دہانی بھیجیں')}
                            </Button>
                        )}
                        exports={[{ label: 'Excel (server)', onClick: (qs) => toast.info(`GET /students/export?${qs}`) }]}
                        emptyAction={<Button variant="primary" icon={<Plus className="size-4" aria-hidden />}>{L('New admission', 'نیا داخلہ')}</Button>}
                    />
                </section>

                <div className="grid gap-8 xl:grid-cols-2">
                    {/* Buttons */}
                    <Card>
                        <CardHeader title={L('Buttons', 'بٹن')} description={L('One primary action per screen. Large touch targets on phones.', 'ہر اسکرین پر ایک بنیادی بٹن۔ فون پر بڑے بٹن۔')} />
                        <div className="flex flex-wrap items-center gap-2.5">
                            <Button variant="primary">{L('Save', 'محفوظ کریں')}</Button>
                            <Button>{L('Secondary', 'ثانوی')}</Button>
                            <Button variant="tinted">{L('Tinted', 'ہلکا')}</Button>
                            <Button variant="ghost">{L('Ghost', 'سادہ')}</Button>
                            <Button variant="danger">{L('Delete', 'حذف')}</Button>
                            <Button variant="danger-ghost">{L('Void', 'منسوخ')}</Button>
                            <Button variant="primary" loading>{L('Saving', 'محفوظ ہو رہا ہے')}</Button>
                            <Button disabled>{L('Disabled', 'غیر فعال')}</Button>
                        </div>
                        <div className="mt-4 flex flex-wrap items-center gap-2.5">
                            <Button size="sm" icon={<Plus className="size-4" aria-hidden />}>{L('Small', 'چھوٹا')}</Button>
                            <Button size="lg" variant="primary" icon={<Wallet className="size-5" aria-hidden />}>{L('Receive fee', 'فیس وصول کریں')}</Button>
                            <IconButton label={L('Print', 'پرنٹ')} icon={<Printer className="size-[18px]" aria-hidden />} />
                            <IconButton label={L('Messages', 'پیغامات')} variant="secondary" icon={<Inbox className="size-[18px]" aria-hidden />} badge={4} />
                            <Tooltip content={L('Opens the WhatsApp chat', 'WhatsApp چیٹ کھولتا ہے')}>
                                <IconButton label="WhatsApp" variant="tinted" icon={<MessageCircle className="size-[18px]" aria-hidden />} />
                            </Tooltip>
                        </div>
                    </Card>

                    {/* Overlays */}
                    <Card>
                        <CardHeader title={L('Modals, sheets and messages', 'موڈل، شیٹ اور پیغامات')} description={L('Errors and confirmations are always frosted modals; success is a toast.', 'غلطیاں اور تصدیق ہمیشہ موڈل میں؛ کامیابی ٹوسٹ میں۔')} />
                        <div className="flex flex-wrap gap-2.5">
                            <Button onClick={() => setModal(true)} data-testid="open-modal">{L('Dialog', 'ڈائیلاگ')}</Button>
                            <Button onClick={() => setSheet(true)}>{L('Side sheet', 'سائیڈ شیٹ')}</Button>
                            <Button variant="danger-ghost" onClick={() => void confirmVoid()} data-testid="open-confirm">{L('Confirm (danger)', 'تصدیق (خطرہ)')}</Button>
                            <Button onClick={() => void dialog.error(new HttpError(0, 'offline', 'network'))}>{L('Error modal', 'خرابی موڈل')}</Button>
                            <Button onClick={() => void dialog.rule({ reason: 'seat_full', message: L('Lab 2 is full at 4-5 pm on 05-Jan-2027. Next free seat: 5-6 pm.', 'لیب 2 میں 05-جنوری-2027 کو 4-5 بجے جگہ نہیں۔ اگلی خالی نشست: 5-6 بجے۔') })} data-testid="open-rule">
                                {L('Rule violation', 'قاعدہ کی خلاف ورزی')}
                            </Button>
                            <Button variant="tinted" onClick={() => toast.success(L('Admission saved. Receipt R-26-000432 printed.', 'داخلہ محفوظ۔ رسید R-26-000432 پرنٹ ہو گئی۔'))} data-testid="open-toast">
                                {L('Success toast', 'کامیابی ٹوسٹ')}
                            </Button>
                            <Button onClick={() => void toast.promise(new Promise((r) => window.setTimeout(r, 1200)), { loading: L('Sending SMS…', 'SMS بھیجا جا رہا ہے…'), success: L('SMS sent', 'SMS بھیج دیا') })}>{L('Loading toast', 'لوڈنگ ٹوسٹ')}</Button>
                            <Button icon={<FileText className="size-4" aria-hidden />} onClick={() => setPdf(demoPdfUrl())}>{L('PDF preview', 'PDF پیش نظارہ')}</Button>
                        </div>
                    </Card>
                </div>

                {/* Form controls */}
                <Card>
                    <CardHeader title={L('Form controls', 'فارم کنٹرولز')} description={L('Labels above fields, hints below, errors in red. Native date picker, PKR and +92 inputs.', 'لیبل اوپر، اشارہ نیچے، غلطی سرخ۔')} icon={<Pencil className="size-[18px]" aria-hidden />} />
                    <div className="flex flex-col gap-8">
                        <FormSection title={L('Student', 'طالب علم')}>
                            <Input label={L('Full name', 'پورا نام')} required value={name} onChange={(e) => setName(e.target.value)} hint={L('As written on CNIC / B-form', 'جیسا شناختی کارڈ / ب-فارم پر ہے')} />
                            <Input label={L('Father name', 'والد کا نام')} required value="" onChange={() => undefined} error={L('Father name is required.', 'والد کا نام ضروری ہے۔')} />
                            <CnicInput bForm label="CNIC / B-form" value={cnic} onChange={setCnic} labelAside={t('common.optional')} />
                            <DateInput label={L('Date of birth', 'تاریخ پیدائش')} value={dob} onChange={setDob} hint={formatDate(dob)} />
                            <PhoneInput kind="mobile" label={L('Mobile', 'موبائل')} required value={phone} onChange={(v) => setPhone(v)} />
                            <LandlineInput label={L('Landline', 'لینڈ لائن')} value={landline} onChange={(v) => setLandline(v)} />
                            <EmailInput label={L('E-mail', 'ای میل')} value={email} onChange={setEmail} />
                            <PercentInput label={L('Discount', 'رعایت')} value={pct} onChange={setPct} />
                            <CodeInput label={L('Receipt no.', 'رسید نمبر')} value={code} onChange={setCode} placeholder="RCP-2026-00012" />
                            <Select label={L('Program', 'پروگرام')} placeholder={t('combo.choose')} value={program} onChange={(e) => setProgram(e.target.value)} options={PROGRAMS.map((p) => ({ value: p, label: p }))} />
                            <Combobox label={L('Course (searchable)', 'کورس (تلاش)')} value={course} onChange={setCourse} options={courseOptions} />
                            <AsyncSelect label={L('Find student', 'طالب علم تلاش کریں')} value={student} onChange={setStudent} loader={studentLoader} footerAction={{ label: L('+ Register new student', '+ نیا طالب علم'), onClick: () => setSheet(true) }} />
                            <MoneyInput label={L('Monthly fee', 'ماہانہ فیس')} value={fee} onChange={setFee} hint={formatMoney(fee)} />
                            <MultiSelect
                                label={L('Send messages by', 'پیغامات بذریعہ')}
                                value={channels}
                                onChange={setChannels}
                                options={[{ value: 'sms', label: 'SMS' }, { value: 'whatsapp', label: 'WhatsApp' }, { value: 'email', label: L('E-mail', 'ای میل') }, { value: 'call', label: L('Phone call', 'فون کال') }]}
                            />
                            <FullRow>
                                <Textarea label={L('Notes', 'نوٹس')} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder={L('Anything reception should remember', 'استقبالیہ کے لیے کوئی بات')} />
                            </FullRow>
                        </FormSection>

                        <RadioGroup
                            label={L('Pace plan', 'رفتار پلان')}
                            variant="cards"
                            columns={3}
                            value={pace}
                            onChange={setPace}
                            options={[
                                { value: 'regular', label: L('Regular', 'ریگولر'), description: L('1 hour a day · about 1 month per course', 'روزانہ 1 گھنٹہ · فی کورس تقریباً 1 ماہ'), icon: <BookOpen className="size-5" aria-hidden /> },
                                { value: 'fast_track', label: L('Fast track', 'فاسٹ ٹریک'), description: L('2 hours a day · about 2 weeks', 'روزانہ 2 گھنٹے · تقریباً 2 ہفتے'), icon: <GraduationCap className="size-5" aria-hidden /> },
                                { value: 'crash', label: L('Crash', 'کریش'), description: L('4 hours a day · about 1 week', 'روزانہ 4 گھنٹے · تقریباً 1 ہفتہ'), icon: <CalendarClock className="size-5" aria-hidden /> },
                            ]}
                        />

                        <div className="grid gap-6 md:grid-cols-2">
                            <div className="flex flex-col gap-3 rounded-2xl bg-surface-2 p-4">
                                <Switch label="SMS" description={L('Fee reminders by SMS', 'فیس یاد دہانی بذریعہ SMS')} checked={sms} onChange={setSms} />
                                <Switch label="WhatsApp" description={L('Receipts on WhatsApp', 'رسیدیں WhatsApp پر')} checked={wa} onChange={setWa} />
                                <Checkbox label={L('Student agrees to the institute rules', 'طالب علم ادارے کے قواعد سے متفق ہے')} checked={agree} onChange={(e) => setAgree(e.target.checked)} />
                            </div>
                            <div className="flex flex-col gap-4">
                                <SegmentedControl label="View" value={view} onChange={setView} options={[{ value: 'day', label: L('Day', 'دن') }, { value: 'week', label: L('Week', 'ہفتہ') }, { value: 'month', label: L('Month', 'مہینہ') }]} />
                                <Tabs
                                    label="Tabs"
                                    value={tab}
                                    onChange={setTab}
                                    tabs={[
                                        { key: 'overview', label: L('Overview', 'جائزہ') },
                                        { key: 'fees', label: L('Fees', 'فیس'), count: 3 },
                                        { key: 'schedule', label: L('Schedule', 'شیڈول') },
                                        { key: 'docs', label: L('Documents', 'دستاویزات') },
                                    ]}
                                />
                                <Tabs label="Pills" variant="pill" value={tab} onChange={setTab} tabs={[{ key: 'overview', label: L('Overview', 'جائزہ') }, { key: 'fees', label: L('Fees', 'فیس') }, { key: 'schedule', label: L('Schedule', 'شیڈول') }]} />
                            </div>
                        </div>

                        <div className="grid gap-6 md:grid-cols-2">
                            <CameraCapture label={L('Student photo', 'طالب علم کی تصویر')} value={photo} onChange={setPhoto} hint={L('Camera or upload; saved as an 800 px JPEG', 'کیمرہ یا اپ لوڈ؛ 800 px JPEG')} />
                            <FileDrop label={L('CNIC copy', 'شناختی کارڈ کی کاپی')} files={files} onChange={setFiles} accept="image/*,application/pdf" maxSizeMb={4} />
                        </div>
                    </div>
                </Card>

                <div className="grid gap-8 xl:grid-cols-2">
                    {/* Badges, avatars, descriptions */}
                    <Card>
                        <CardHeader title={L('Status and identity', 'حیثیت اور شناخت')} />
                        <div className="flex flex-wrap gap-2">
                            {['active', 'applicant', 'running', 'partial', 'overdue', 'paid', 'frozen', 'void', 'completed'].map((s) => (
                                <StatusPill key={s} status={s} />
                            ))}
                        </div>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Badge>{L('Neutral', 'عام')}</Badge>
                            <Badge tone="accent" icon={<Smartphone className="size-3" aria-hidden />}>Jazz</Badge>
                            <Badge tone="success">{L('Scholarship 20%', 'وظیفہ 20%')}</Badge>
                            <Badge tone="warning">{L('Price locked', 'قیمت مقفل')}</Badge>
                            <Badge tone="danger">{L('2 overdue', '2 واجب الادا')}</Badge>
                            <Badge tone="info">Fast track</Badge>
                        </div>
                        <div className="mt-5 flex items-center gap-3">
                            {['Ayesha Khan', 'Hamza Awan', 'Sana Mir', 'Bilal Butt', 'Noor Shah'].map((n, i) => (
                                <Avatar key={n} name={n} size={(['xs', 'sm', 'md', 'lg', 'xl'] as const)[i]} />
                            ))}
                        </div>
                        <div className="mt-6 border-t border-line pt-5">
                            <DescriptionList
                                items={[
                                    { label: L('Admission no.', 'داخلہ نمبر'), value: <span className="ltr-iso">MCSIT-26-00123</span> },
                                    { label: L('Program', 'پروگرام'), value: 'DIT (1 year)' },
                                    { label: L('Joined', 'شمولیت'), value: formatDate('2026-09-01') },
                                    { label: L('Balance', 'بقایا'), value: <span className="font-semibold text-danger">{formatMoney(7500)}</span> },
                                ]}
                            />
                        </div>
                    </Card>

                    {/* Loading / empty */}
                    <Card>
                        <CardHeader title={L('Loading and empty states', 'لوڈنگ اور خالی حالت')} />
                        <div className="flex items-center gap-3">
                            <Skeleton className="size-10 rounded-full" />
                            <div className="flex-1">
                                <SkeletonText lines={2} />
                            </div>
                        </div>
                        <EmptyState
                            icon={Inbox}
                            title={L('No admissions today', 'آج کوئی داخلہ نہیں')}
                            description={L('New admissions appear here as soon as they are saved.', 'نئے داخلے محفوظ ہوتے ہی یہاں نظر آئیں گے۔')}
                            action={<Button variant="primary" icon={<UserPlus className="size-4" aria-hidden />}>{L('New admission', 'نیا داخلہ')}</Button>}
                        />
                    </Card>
                </div>

                {/* Wizard */}
                <Card>
                    <CardHeader title={L('Wizard', 'وزرڈ')} description={L('Few fields per step; Continue validates before moving on.', 'ہر مرحلے میں کم خانے؛ جاری رکھیں سے پہلے جانچ۔')} />
                    <Wizard
                        busy={busy}
                        onFinish={async () => {
                            setBusy(true);
                            await new Promise((r) => window.setTimeout(r, 800));
                            setBusy(false);
                            toast.success(L('Admission complete', 'داخلہ مکمل'));
                        }}
                        finishLabel={L('Save admission', 'داخلہ محفوظ کریں')}
                        steps={[
                            { key: 'student', title: L('Student', 'طالب علم'), description: L('Name and contact', 'نام اور رابطہ'), render: () => <Demo>{L('Step 1: name, father name, mobile.', 'مرحلہ 1: نام، والد کا نام، موبائل۔')}</Demo> },
                            { key: 'program', title: L('Program', 'پروگرام'), description: L('Course and pace', 'کورس اور رفتار'), render: () => <Demo>{L('Step 2: program, pace plan, joining date.', 'مرحلہ 2: پروگرام، رفتار، شمولیت کی تاریخ۔')}</Demo> },
                            { key: 'schedule', title: L('Schedule', 'شیڈول'), description: L('Room and slot', 'کمرہ اور وقت'), render: () => <Demo>{L('Step 3: room + time slot with free seats.', 'مرحلہ 3: کمرہ اور وقت، خالی نشستیں۔')}</Demo> },
                            { key: 'fees', title: L('Fees', 'فیس'), description: L('Plan and first payment', 'پلان اور پہلی ادائیگی'), render: () => <Demo>{L('Step 4: fee schedule preview and first receipt.', 'مرحلہ 4: فیس شیڈول اور پہلی رسید۔')}</Demo> },
                        ]}
                    />
                </Card>

                {/* Tokens */}
                <Card>
                    <CardHeader title={L('Design tokens', 'ڈیزائن ٹوکن')} description="bg-surface · text-ink · border-line · accent · success · warning · danger · info" />
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
                        {[
                            ['bg', 'bg-bg'], ['surface', 'bg-surface'], ['surface-2', 'bg-surface-2'], ['accent', 'bg-accent-solid'],
                            ['success', 'bg-success-solid'], ['warning', 'bg-warning-solid'], ['danger', 'bg-danger-solid'], ['info', 'bg-info'],
                        ].map(([n, c]) => (
                            <div key={n} className="overflow-hidden rounded-xl shadow-[var(--shadow-sm)]">
                                <div className={`h-14 ${c}`} />
                                <p className="bg-surface px-2.5 py-1.5 font-mono text-[11px] text-ink-2">{n}</p>
                            </div>
                        ))}
                    </div>
                    <div className="mt-6 flex flex-col gap-1">
                        <p className="text-[30px] font-bold tracking-tight">{L('Large title 30', 'بڑا عنوان')}</p>
                        <p className="text-[19px] font-semibold">{L('Title 19 semibold', 'عنوان')}</p>
                        <p className="text-[15px]">{L('Body 15 (14 on desktop) — Inter variable, bundled locally.', 'متن — نوٹو نستعلیق، مقامی فونٹ۔')}</p>
                        <p className="text-[13px] text-ink-3">{L('Caption 13 secondary', 'ذیلی متن')}</p>
                    </div>
                </Card>
            </div>

            <Modal
                open={modal}
                onClose={() => setModal(false)}
                title={L('Receive fee', 'فیس وصول کریں')}
                description={L('Ali Raza · MCSIT-26-00123 · balance Rs 7,500', 'علی رضا · MCSIT-26-00123 · بقایا 7,500 روپے')}
                data-testid="demo-modal"
                footer={
                    <>
                        <Button onClick={() => setModal(false)}>{t('common.cancel')}</Button>
                        <Button variant="primary" onClick={() => { setModal(false); toast.success(L('Receipt R-26-000433 saved', 'رسید R-26-000433 محفوظ')); }}>{L('Save receipt', 'رسید محفوظ کریں')}</Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <MoneyInput label={L('Amount', 'رقم')} value={fee} onChange={setFee} data-autofocus />
                    <RadioGroup label={L('Method', 'طریقہ')} variant="cards" columns={2} value="cash" onChange={() => undefined} options={[{ value: 'cash', label: L('Cash', 'نقد') }, { value: 'bank', label: L('Bank', 'بینک') }, { value: 'jazzcash', label: 'JazzCash' }, { value: 'easypaisa', label: 'Easypaisa' }]} />
                </div>
            </Modal>

            <Sheet open={sheet} onClose={() => setSheet(false)} title={L('Quick admission', 'فوری داخلہ')} description={L('Only the essentials; the rest can be added later.', 'صرف ضروری معلومات؛ باقی بعد میں۔')}
                footer={<><Button onClick={() => setSheet(false)}>{t('common.cancel')}</Button><Button variant="primary" onClick={() => setSheet(false)}>{t('common.save')}</Button></>}
            >
                <div className="flex flex-col gap-4">
                    <Input label={L('Full name', 'پورا نام')} required data-autofocus />
                    <PhoneInput label={L('Mobile', 'موبائل')} value={phone} onChange={(v) => setPhone(v)} />
                    <Select label={L('Program', 'پروگرام')} placeholder={t('combo.choose')} options={PROGRAMS.map((p) => ({ value: p, label: p }))} />
                </div>
            </Sheet>

            <PdfPreview open={pdf !== null} onClose={() => setPdf(null)} title={L('Certificate preview', 'سند کا پیش نظارہ')} src={pdf} downloadName="demo.pdf" />
        </AppLayout>
    );
}

function Demo({ children }: { children: ReactNode }) {
    return <div className="rounded-2xl bg-surface-2 p-6 text-[15px] text-ink-2">{children}</div>;
}
