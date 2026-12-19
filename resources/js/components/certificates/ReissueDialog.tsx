import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button, Input, Modal, SegmentedControl, Select, Switch } from '@/components/ui';
import { LANGUAGES, type Language, type Option } from '@/components/certificates/types';
import { useT } from '@/lib/i18n';

export interface ReissueTarget {
    id: string;
    serial: string;
    holder: string;
    template: string | null;
    language: string;
    bw: boolean;
}

/** Reissue: the old certificate is revoked (with the reason) and a new one is issued with a new serial and code. */
export function ReissueDialog({ target, templates, onClose }: { target: ReissueTarget | null; templates: Option[]; onClose: () => void }) {
    const { t } = useT();
    const [template, setTemplate] = useState<string | null>(null);
    const [language, setLanguage] = useState<Language | null>(null);
    const [bw, setBw] = useState<boolean | null>(null);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);

    const close = () => {
        setReason('');
        setTemplate(null);
        setLanguage(null);
        setBw(null);
        onClose();
    };

    const submit = () => {
        if (!target) return;
        router.post(
            `/certificates/${target.id}/reissue`,
            { template: template ?? target.template ?? templates[0]?.value, language: language ?? target.language, bw: bw ?? target.bw, reason },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: close },
        );
    };

    return (
        <Modal
            open={target !== null}
            onClose={close}
            size="md"
            title={t('cert.issued.reissueTitle')}
            description={target ? `${target.serial} · ${target.holder}` : undefined}
            footer={
                <>
                    <Button variant="ghost" onClick={close}>{t('common.cancel')}</Button>
                    <Button variant="primary" loading={busy} disabled={reason.trim().length < 3} onClick={submit}>{t('cert.issued.reissue')}</Button>
                </>
            }
        >
            {target ? (
                <div className="flex flex-col gap-4">
                    <p className="text-[14px] text-ink-2">{t('cert.issued.reissueHint')}</p>
                    <Input label={t('cert.issued.reason')} required value={reason} maxLength={200} onChange={(e) => setReason(e.target.value)} data-autofocus />
                    <Select label={t('cert.issue.design')} value={template ?? target.template ?? ''} options={templates} onChange={(e) => setTemplate(e.target.value)} />
                    <SegmentedControl<Language> label={t('cert.issue.language')} value={(language ?? target.language) as Language} onChange={setLanguage} options={LANGUAGES.map((l) => ({ value: l, label: t(`cert.lang.${l}` as 'cert.lang.en') }))} />
                    <Switch checked={bw ?? target.bw} onChange={setBw} label={t('cert.issue.bw')} />
                </div>
            ) : null}
        </Modal>
    );
}
