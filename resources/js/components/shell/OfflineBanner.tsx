import { useSyncExternalStore } from 'react';
import { WifiOff } from 'lucide-react';
import { t } from '@/lib/i18n';

function useOnline(): boolean {
    return useSyncExternalStore(
        (cb) => {
            window.addEventListener('online', cb);
            window.addEventListener('offline', cb);
            return () => {
                window.removeEventListener('online', cb);
                window.removeEventListener('offline', cb);
            };
        },
        () => navigator.onLine,
        () => true,
    );
}

/** Thin banner when the device loses its network (the app keeps working against a local server; this warns about cloud features). */
export function OfflineBanner() {
    const online = useOnline();
    if (online) return null;
    return (
        <div role="status" className="no-print flex items-center justify-center gap-2 bg-warning-soft px-4 py-1.5 text-[13px] font-medium text-warning">
            <WifiOff className="size-4" aria-hidden />
            {t('shell.offline')}
        </div>
    );
}
