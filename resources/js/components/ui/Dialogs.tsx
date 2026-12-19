import { createContext, useCallback, useContext, useMemo, useRef, useState, type ReactNode } from 'react';
import { AlertTriangle, CheckCircle2, Info, ShieldAlert, XCircle } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { Textarea } from '@/components/ui/Field';
import { Modal } from '@/components/ui/Modal';
import { t } from '@/lib/i18n';
import { HttpError } from '@/lib/http';
import { classifyFailure, cue, levelForFailure } from '@/lib/feedback';
import { cn } from '@/lib/cn';

export type DialogTone = 'info' | 'success' | 'warning' | 'danger';

export interface ConfirmOptions {
    title: string;
    description?: ReactNode;
    confirmLabel?: string;
    cancelLabel?: string;
    /** Red confirm button + warning icon for destructive actions (void, delete, revoke). */
    danger?: boolean;
    /** Ask for a reason (audit trail: voids, refunds, fee changes). */
    reason?: { label?: string; required?: boolean; minLength?: number };
}

export type ConfirmResult = { confirmed: false } | { confirmed: true; reason: string };

export interface AlertOptions {
    title: string;
    message?: ReactNode;
    tone?: DialogTone;
    okLabel?: string;
    /** Small grey code line (e.g. the business `reason`), helps support. */
    code?: string | null;
}

export interface DialogApi {
    /** `const r = await dialog.confirm({ title, danger: true, reason: { required: true } }); if (r.confirmed) ...` */
    confirm: (o: ConfirmOptions) => Promise<ConfirmResult>;
    /** Blocking message modal (errors, important notices). */
    alert: (o: AlertOptions) => Promise<void>;
    /** Error modal from anything thrown (HttpError, Error, string). */
    error: (err: unknown, title?: string) => Promise<void>;
    /** Business-rule modal from `RuleViolation` (`{reason, message}`). */
    rule: (r: { reason: string; message: string }) => Promise<void>;
}

type Pending =
    | { kind: 'confirm'; o: ConfirmOptions; resolve: (r: ConfirmResult) => void }
    | { kind: 'alert'; o: AlertOptions; resolve: () => void };

const DialogContext = createContext<DialogApi | null>(null);

const toneIcon: Record<DialogTone, ReactNode> = {
    info: <Info className="size-6" aria-hidden />,
    success: <CheckCircle2 className="size-6" aria-hidden />,
    warning: <AlertTriangle className="size-6" aria-hidden />,
    danger: <XCircle className="size-6" aria-hidden />,
};
const toneBg: Record<DialogTone, string> = {
    info: 'bg-accent-soft text-accent',
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
};

function ToneIcon({ tone, children }: { tone: DialogTone; children?: ReactNode }) {
    return <span className={cn('grid size-12 place-items-center rounded-full', toneBg[tone])}>{children ?? toneIcon[tone]}</span>;
}

/** Human message for anything thrown. */
export function errorMessage(err: unknown): string {
    if (err instanceof HttpError) {
        if (err.status === 0) return t('errors.network');
        if (err.status === 403) return t('errors.forbidden');
        if (err.status === 422 && Object.keys(err.errors).length) return t('errors.validation');
        return err.message || t('common.error');
    }
    if (err instanceof Error) return err.message;
    if (typeof err === 'string') return err;
    return t('common.error');
}

/**
 * One app-wide queue of blocking dialogs: confirmations, error modals, business-rule violations. Mounted once in AppProviders.
 * NEVER use window.alert/confirm.
 */
export function DialogProvider({ children }: { children: ReactNode }) {
    const [queue, setQueue] = useState<Pending[]>([]);
    const [reason, setReason] = useState('');
    const [touched, setTouched] = useState(false);
    const queueRef = useRef<Pending[]>([]);

    const push = useCallback((p: Pending) => {
        queueRef.current = [...queueRef.current, p];
        setQueue(queueRef.current);
    }, []);
    const pop = useCallback(() => {
        queueRef.current = queueRef.current.slice(1);
        setQueue(queueRef.current);
        setReason('');
        setTouched(false);
    }, []);

    const api = useMemo<DialogApi>(() => {
        const alert = (o: AlertOptions) => {
            cue(o.tone ?? 'info', 'own');
            return new Promise<void>((resolve) => push({ kind: 'alert', o, resolve }));
        };
        return {
            confirm: (o) => new Promise<ConfirmResult>((resolve) => push({ kind: 'confirm', o, resolve })),
            alert,
            error: (err, title) =>
                alert({
                    title: title ?? (err instanceof HttpError && err.status === 0 ? t('errors.networkTitle') : t('errors.title')),
                    message: errorMessage(err),
                    tone: levelForFailure(classifyFailure(err)) === 'warning' ? 'warning' : 'danger',
                    code: err instanceof HttpError ? err.reason : null,
                }),
            rule: (r) => alert({ title: t('errors.ruleTitle'), message: r.message, tone: 'warning', code: r.reason }),
        };
    }, [push]);

    const head = queue[0];
    const settleConfirm = (r: ConfirmResult) => {
        if (head?.kind === 'confirm') head.resolve(r);
        pop();
    };
    const settleAlert = () => {
        if (head?.kind === 'alert') head.resolve();
        pop();
    };

    let modal: ReactNode = null;
    if (head?.kind === 'confirm') {
        const o = head.o;
        const min = o.reason?.minLength ?? 3;
        const needs = Boolean(o.reason?.required);
        const invalid = needs && reason.trim().length < min;
        const submit = () => {
            setTouched(true);
            if (invalid) return;
            settleConfirm({ confirmed: true, reason: reason.trim() });
        };
        modal = (
            <Modal
                open
                onClose={() => settleConfirm({ confirmed: false })}
                title={o.title}
                description={o.description}
                size="sm"
                centered
                icon={<ToneIcon tone={o.danger ? 'danger' : 'info'}>{o.danger ? <ShieldAlert className="size-6" aria-hidden /> : undefined}</ToneIcon>}
                data-testid="confirm-dialog"
                footer={
                    <>
                        <Button onClick={() => settleConfirm({ confirmed: false })} className="sm:min-w-28">
                            {o.cancelLabel ?? t('common.cancel')}
                        </Button>
                        <Button variant={o.danger ? 'danger' : 'primary'} onClick={submit} data-testid="confirm-ok" data-autofocus={o.reason ? undefined : true} className="sm:min-w-28">
                            {o.confirmLabel ?? t('common.confirm')}
                        </Button>
                    </>
                }
            >
                {o.reason ? (
                    <Textarea
                        label={o.reason.label ?? t('confirm.reason')}
                        value={reason}
                        required={needs}
                        data-autofocus
                        onChange={(e) => setReason(e.target.value)}
                        error={touched && invalid ? t('confirm.reasonMin', { n: min }) : undefined}
                    />
                ) : null}
            </Modal>
        );
    } else if (head?.kind === 'alert') {
        const o = head.o;
        const tone = o.tone ?? 'info';
        modal = (
            <Modal
                open
                onClose={settleAlert}
                title={o.title}
                description={o.message}
                size="sm"
                centered
                icon={<ToneIcon tone={tone} />}
                data-testid="alert-dialog"
                footer={
                    <Button variant="primary" onClick={settleAlert} data-autofocus block className="sm:w-auto sm:min-w-32">
                        {o.okLabel ?? t('common.ok')}
                    </Button>
                }
            >
                {o.code ? <p className="text-center text-[11px] text-ink-3"><span className="ltr-iso font-mono">{o.code}</span></p> : null}
            </Modal>
        );
    }

    return (
        <DialogContext.Provider value={api}>
            {children}
            {modal}
        </DialogContext.Provider>
    );
}

export function useDialog(): DialogApi {
    const ctx = useContext(DialogContext);
    if (!ctx) throw new Error('useDialog must be used inside <DialogProvider>');
    return ctx;
}

/** Shorthand used by ported code: `const confirm = useConfirm(); await confirm({...})`. */
export function useConfirm(): DialogApi['confirm'] {
    return useDialog().confirm;
}

interface ConfirmDialogProps extends Omit<ConfirmOptions, 'reason'> {
    open: boolean;
    onCancel: () => void;
    onConfirm: () => void;
    busy?: boolean;
}

/** Declarative confirm (when the open state already lives in the page). */
export function ConfirmDialog({ open, onCancel, onConfirm, busy, title, description, confirmLabel, cancelLabel, danger }: ConfirmDialogProps) {
    return (
        <Modal
            open={open}
            onClose={onCancel}
            title={title}
            description={description}
            size="sm"
            centered
            icon={<ToneIcon tone={danger ? 'danger' : 'info'} />}
            footer={
                <>
                    <Button onClick={onCancel} disabled={busy} className="sm:min-w-28">
                        {cancelLabel ?? t('common.cancel')}
                    </Button>
                    <Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm} loading={busy} data-autofocus className="sm:min-w-28">
                        {confirmLabel ?? t('common.confirm')}
                    </Button>
                </>
            }
        />
    );
}
