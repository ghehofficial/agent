import { useCallback, useEffect } from 'react';
import { useConfirm } from '@/hooks/use-confirm';
import type { ConfirmOptions } from '@/hooks/use-confirm';

/** Warns on browser close/reload while `active`. */
export function useBeforeUnload(active: boolean) {
    useEffect(() => {
        if (!active) {
            return;
        }

        // Browsers show their own wording; the event just has to be answered.
        const warn = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [active]);
}

export const DISCARD: ConfirmOptions = {
    title: 'Discard your changes?',
    description: 'What you typed here has not been saved.',
    actionLabel: 'Discard',
    cancelLabel: 'Keep editing',
    destructive: true,
};

/**
 * Stops a drawer or dialog closing over unsaved work.
 * Route the X, Escape and outside click through `requestClose`.
 */
export function useCloseGuard(dirty: boolean, close: () => void) {
    const { confirm, confirmDialog } = useConfirm();

    useBeforeUnload(dirty);

    const requestClose = useCallback(async () => {
        if (dirty && !(await confirm(DISCARD))) {
            return;
        }

        close();
    }, [dirty, confirm, close]);

    return { requestClose, closeGuardDialog: confirmDialog };
}
