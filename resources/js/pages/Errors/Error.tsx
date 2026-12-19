import { Head } from '@inertiajs/react';
import { ErrorView } from '@/components/shell/ErrorView';
import { t, type MessageKey } from '@/lib/i18n';

/**
 * Error page for 403 / 404 / 419 / 429 / 500 / 503, rendered by bootstrap/app.php `->withExceptions()->respond()` for Inertia
 * visits as `Inertia::render('Errors/Error', ['status' => $status, 'message' => ?string])`.
 */
export default function ErrorPage({ status = 500, message }: { status?: number; message?: string | null }) {
    const known = [403, 404, 419, 429, 500, 503].includes(status) ? status : 500;
    return (
        <div className="min-h-dvh bg-bg">
            <Head title={t(`errors.${known}.title` as MessageKey)} />
            <ErrorView status={status} message={message} />
        </div>
    );
}
