import { useEffect, useRef, useState } from 'react';
import { ZoomIn } from 'lucide-react';
import { Card, CardHeader, Modal, SegmentedControl, Select, Switch } from '@/components/ui';
import { httpBlob } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { LANGUAGES, type Language, type Option } from './types';

/** The unsaved certificate settings drawn as a real certificate: sample student, own institute, logo, signers and seal. */
export function LivePreview({ settings, templates, initial }: { settings: object; templates: Option[]; initial: string }) {
    const { t } = useT();
    const [tpl, setTpl] = useState(initial);
    const [lang, setLang] = useState<Language>('en');
    const [bw, setBw] = useState(false);
    const [img, setImg] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const [large, setLarge] = useState(false);
    const last = useRef<string | null>(null);
    const key = JSON.stringify({ ...settings, template: tpl, language: lang, bw });

    useEffect(() => {
        const ctl = new AbortController();
        const id = window.setTimeout(() => {
            setBusy(true);
            httpBlob('POST', '/certificates/settings/preview', { body: JSON.parse(key), signal: ctl.signal })
                .then(({ blob }) => {
                    if (last.current) URL.revokeObjectURL(last.current);
                    last.current = URL.createObjectURL(blob);
                    setImg(last.current);
                    setFailed(false);
                })
                .catch(() => { if (!ctl.signal.aborted) setFailed(true); })
                .finally(() => { if (!ctl.signal.aborted) setBusy(false); });
        }, 450);
        return () => { window.clearTimeout(id); ctl.abort(); };
    }, [key]);
    useEffect(() => () => { if (last.current) URL.revokeObjectURL(last.current); }, []);

    return (
        <Card className="flex flex-col gap-3" data-testid="cert-live-preview">
            <CardHeader title={t('cert.print.preview')} description={t('cert.print.previewHint')} />
            <Select label={t('cert.issue.design')} value={tpl} options={templates} onChange={(e) => setTpl(e.target.value)} />
            <SegmentedControl<Language> label={t('cert.issue.language')} value={lang} onChange={setLang} options={LANGUAGES.map((l) => ({ value: l, label: t(`cert.lang.${l}` as 'cert.lang.en') }))} />
            <Switch checked={bw} onChange={setBw} label={t('cert.issue.bw')} />
            <div className="relative min-h-40 overflow-hidden rounded-xl border border-line bg-surface-2">
                {img ? (
                    <button type="button" onClick={() => setLarge(true)} aria-label={t('cert.print.enlarge')} className="group block w-full cursor-zoom-in">
                        <img src={img} alt={t('cert.print.preview')} className={`w-full ${busy ? 'opacity-60' : ''}`} />
                        <span className="absolute end-2 bottom-2 grid size-9 place-items-center rounded-full bg-surface text-ink shadow-[var(--shadow-md)]"><ZoomIn className="size-4" aria-hidden /></span>
                    </button>
                ) : null}
                {failed ? <p role="alert" className="p-4 text-[13px] text-danger">{t('cert.print.previewFail')}</p> : null}
            </div>
            <Modal open={large} onClose={() => setLarge(false)} title={t('cert.print.preview')} size="xl">
                {img ? <img src={img} alt={t('cert.print.preview')} className="mx-auto max-h-[75dvh] w-auto max-w-full rounded-lg" /> : null}
            </Modal>
        </Card>
    );
}
