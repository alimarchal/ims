import { useEffect, useRef } from 'react';
import { useDialog, useToast } from '@/components/ui';
import { useShared } from '@/lib/shared';

/** Server flash -> UI: `success` / `warning` / `info` = toast (each with its own sound), `error` = error modal, `rule` (RuleViolation) = rule modal. Each flash shows once. */
export function FlashBridge() {
    const { flash } = useShared();
    const toast = useToast();
    const dialog = useDialog();
    const last = useRef<string>('');
    useEffect(() => {
        const sig = JSON.stringify(flash ?? {});
        if (!flash || sig === last.current) return;
        last.current = sig;
        if (flash.success) toast.success(flash.success);
        if (flash.warning) toast.warning(flash.warning);
        if (flash.info) toast.info(flash.info);
        if (flash.rule) void dialog.rule(flash.rule);
        else if (flash.error) void dialog.error(flash.error);
    }, [flash, toast, dialog]);
    return null;
}
