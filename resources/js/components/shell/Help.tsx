import { lazy, Suspense, useEffect, useState } from 'react';
import { CircleHelp } from 'lucide-react';
import { IconButton } from '@/components/ui';
import { useHotkey } from '@/hooks/useHotkey';
import { useT } from '@/lib/i18n';

const HelpDialog = lazy(() => import('@/components/shell/HelpDialog'));
const OPEN = 'ims:help';

/** Opens the help at a topic; without one, at the topic of the page on screen. */
export function openHelp(topic?: string): void {
    window.dispatchEvent(new CustomEvent(OPEN, { detail: topic }));
}

export function HelpButton() {
    const { t } = useT();
    return <IconButton label={t('help.open')} icon={<CircleHelp className="size-[18px]" aria-hidden />} onClick={() => openHelp()} aria-keyshortcuts="?" data-testid="help-button" />;
}

/** Mounted once in the app shell. The dialog and its texts are loaded when the help is opened for the first time. */
export function HelpHost() {
    const [state, setState] = useState<{ topic?: string } | null>(null);
    const byKey = () => {
        if (!document.querySelector('[aria-modal="true"]')) openHelp();
    };
    useHotkey('shift+?', byKey);
    useHotkey('shift+؟', byKey); // Urdu keyboard

    useEffect(() => {
        const open = (e: Event) => setState({ topic: (e as CustomEvent<string | null>).detail ?? undefined });
        window.addEventListener(OPEN, open);
        return () => window.removeEventListener(OPEN, open);
    }, []);

    return state ? (
        <Suspense fallback={null}>
            <HelpDialog topic={state.topic} onClose={() => setState(null)} />
        </Suspense>
    ) : null;
}
