import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { Mail, MessageCircle, Send } from 'lucide-react';
import { Button, Modal, RadioGroup, Select, Sheet, Textarea, useDialog, useToast } from '@/components/ui';
import { HttpError, http } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { ContactEditor } from '@/components/students/ContactEditor';
import { DuplicateModal } from '@/components/students/DuplicateModal';
import { GuardianEditor } from '@/components/students/GuardianEditor';
import {
    blankContact, blankGuardian, contactFromRow, contactPayload, guardianFromRow, guardianPayload,
    type ContactDraft, type DuplicateMatch, type GuardianDraft, type StudentDetail, type StudentOptions,
} from '@/components/students/types';

/** Change status with a mandatory reason (appends to the status history). */
export function StatusModal({ open, onClose, student, options }: { open: boolean; onClose: () => void; student: StudentDetail; options: StudentOptions }) {
    const { t, pick } = useT();
    const [status, setStatus] = useState('');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    useEffect(() => {
        if (open) {
            setStatus('');
            setReason('');
            setErrors({});
        }
    }, [open]);
    const submit = () => {
        router.post(`/students/${student.uuid}/status`, { status_id: status, reason }, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: (e) => setErrors(e as Record<string, string>),
            onSuccess: () => onClose(),
        });
    };
    return (
        <Modal
            open={open}
            onClose={onClose}
            title={t('students.status.change')}
            description={t('students.status.current', { status: student.status ? pick(student.status) : '—' })}
            footer={<><Button onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={!status || reason.trim().length < 3} onClick={submit}>{t('common.save')}</Button></>}
        >
            <div className="flex flex-col gap-4">
                <Select label={t('students.status.new')} value={status} required placeholder={t('students.choose')} error={errors.status_id}
                    options={options.statuses.filter((s) => s.value !== student.status?.id).map((s) => ({ value: s.value, label: pick(s) }))}
                    onChange={(e) => setStatus(e.target.value)} data-autofocus />
                <Textarea label={t('students.status.reason')} value={reason} required rows={3} maxLength={255} error={errors.reason} onChange={(e) => setReason(e.target.value)} />
            </div>
        </Modal>
    );
}

/** Edit all contact points of the student (side sheet). Duplicate numbers of another student ask for confirmation. */
export function ContactsSheet({ open, onClose, student, options }: { open: boolean; onClose: () => void; student: StudentDetail; options: StudentOptions }) {
    const { t } = useT();
    const toast = useToast();
    const dialog = useDialog();
    const [rows, setRows] = useState<ContactDraft[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [dups, setDups] = useState<DuplicateMatch[] | null>(null);
    useEffect(() => {
        if (open) {
            setRows(student.contacts.length ? student.contacts.map(contactFromRow) : [blankContact('mobile', true)]);
            setErrors({});
        }
    }, [open, student.contacts]);

    const save = async (confirm = false) => {
        setBusy(true);
        setErrors({});
        try {
            await http('PUT', `/students/${student.uuid}/contacts`, { body: { contacts: contactPayload(rows), confirm_duplicates: confirm } });
            toast.success(t('students.contact.saved'));
            onClose();
            router.reload({ only: ['student', 'timeline'] });
        } catch (e) {
            if (e instanceof HttpError && e.status === 422 && Object.keys(e.errors).length) setErrors(e.firstErrors);
            else if (e instanceof HttpError && e.reason === 'duplicate_phone') {
                const phones = contactPayload(rows).filter((c) => c.kind === 'mobile').map((c) => c.value);
                const res = await http<{ matches: DuplicateMatch[] }>('POST', '/students/check-duplicates', { body: { phones, except: student.uuid } }).catch(() => ({ matches: [] }));
                if (res.matches.length) setDups(res.matches);
                else void dialog.rule({ reason: e.reason, message: e.message });
            } else if (e instanceof HttpError && e.reason) void dialog.rule({ reason: e.reason, message: e.message });
            else void dialog.error(e);
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <Sheet open={open} onClose={onClose} size="lg" title={t('students.contact.edit')} description={t('students.contact.help')}
                footer={<><Button onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={() => void save()}>{t('common.save')}</Button></>}>
                <ContactEditor value={rows} onChange={setRows} networks={options.networks} prefix="contacts" errors={errors} />
            </Sheet>
            <DuplicateModal open={dups !== null} matches={dups ?? []} onClose={() => setDups(null)} onContinue={() => { setDups(null); void save(true); }} />
        </>
    );
}

export function GuardiansSheet({ open, onClose, student, options }: { open: boolean; onClose: () => void; student: StudentDetail; options: StudentOptions }) {
    const { t } = useT();
    const toast = useToast();
    const dialog = useDialog();
    const [rows, setRows] = useState<GuardianDraft[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        if (open) {
            setRows(student.guardians.length ? student.guardians.map(guardianFromRow) : [blankGuardian(true)]);
            setErrors({});
        }
    }, [open, student.guardians]);
    const save = async () => {
        setBusy(true);
        setErrors({});
        try {
            await http('PUT', `/students/${student.uuid}/guardians`, { body: { guardians: guardianPayload(rows) } });
            toast.success(t('students.guardian.saved'));
            onClose();
            router.reload({ only: ['student'] });
        } catch (e) {
            if (e instanceof HttpError && e.status === 422 && Object.keys(e.errors).length) setErrors(e.firstErrors);
            else if (e instanceof HttpError && e.reason) void dialog.rule({ reason: e.reason, message: e.message });
            else void dialog.error(e);
        } finally {
            setBusy(false);
        }
    };
    return (
        <Sheet open={open} onClose={onClose} size="lg" title={t('students.guardian.edit')} description={t('students.guardian.help')}
            footer={<><Button onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={() => void save()}>{t('common.save')}</Button></>}>
            <GuardianEditor value={rows} onChange={setRows} networks={options.networks} errors={errors} />
        </Sheet>
    );
}

/** Send the admission profile by WhatsApp or e-mail: queued through messaging when available, else opens wa.me / mail app. */
export function ShareModal({ open, onClose, student }: { open: boolean; onClose: () => void; student: StudentDetail }) {
    const { t } = useT();
    const toast = useToast();
    const dialog = useDialog();
    const [channel, setChannel] = useState<'whatsapp' | 'email'>('whatsapp');
    const [contactId, setContactId] = useState('');
    const [busy, setBusy] = useState(false);
    const candidates = student.contacts.filter((c) => (channel === 'email' ? c.kind === 'email' : c.kind === 'mobile'));
    useEffect(() => setContactId(candidates.find((c) => c.is_primary)?.id ?? candidates[0]?.id ?? ''), [channel, open]); // eslint-disable-line react-hooks/exhaustive-deps
    const send = async () => {
        setBusy(true);
        try {
            const res = await http<{ queued: number; link: string | null }>('POST', `/students/${student.uuid}/share`, { body: { channel, contact_id: contactId || null } });
            if (res.queued > 0) toast.success(t('students.share.queued'));
            if (res.link && (res.queued === 0 || channel === 'whatsapp')) window.open(res.link, '_blank', 'noopener');
            onClose();
        } catch (e) {
            if (e instanceof HttpError && e.reason) void dialog.rule({ reason: e.reason, message: e.message });
            else void dialog.error(e);
        } finally {
            setBusy(false);
        }
    };
    return (
        <Modal open={open} onClose={onClose} title={t('students.share.title')} description={t('students.share.hint')}
            footer={<><Button onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" icon={<Send className="size-4" aria-hidden />} loading={busy} disabled={!contactId} onClick={() => void send()}>{t('students.share.send')}</Button></>}>
            <div className="flex flex-col gap-4">
                <RadioGroup label={t('students.share.channel')} variant="cards" value={channel} onChange={(v) => setChannel(v as 'whatsapp' | 'email')}
                    options={[
                        { value: 'whatsapp', label: 'WhatsApp', icon: <MessageCircle className="size-5" aria-hidden /> },
                        { value: 'email', label: t('students.contact.email'), icon: <Mail className="size-5" aria-hidden /> },
                    ]} />
                {candidates.length ? (
                    <Select label={t('students.share.to')} value={contactId} options={candidates.map((c) => ({ value: c.id, label: c.display + (c.is_primary ? ` (${t('students.contact.primary')})` : '') }))} onChange={(e) => setContactId(e.target.value)} />
                ) : (
                    <p className="rounded-xl bg-warning-soft px-3 py-2 text-[13px] text-warning">{t('students.share.none')}</p>
                )}
            </div>
        </Modal>
    );
}
