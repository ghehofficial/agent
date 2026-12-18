import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';
import { DISCARD, useBeforeUnload } from '@/hooks/use-close-guard';
import { useConfirm } from '@/hooks/use-confirm';

/**
 * Holds a page with unsaved work: browser close/reload and in-app
 * links (GET visits only, so the form's own save goes through).
 * Call `release()` before a save that navigates away.
 */
export function useLeaveGuard(dirty: boolean) {
    const { confirm, confirmDialog } = useConfirm();
    const released = useRef(false);

    useBeforeUnload(dirty);

    useEffect(() => {
        released.current = false;
    }, [dirty]);

    useEffect(
        () =>
            router.on('before', (event) => {
                const visit = event.detail.visit;

                if (!dirty || released.current || visit.method !== 'get') {
                    return;
                }

                event.preventDefault();

                void confirm(DISCARD).then((leave) => {
                    if (leave) {
                        released.current = true;
                        router.visit(visit.url.href);
                    }
                });
            }),
        [dirty, confirm],
    );

    const release = useCallback(() => {
        released.current = true;
    }, []);

    return { leaveGuardDialog: confirmDialog, release };
}
