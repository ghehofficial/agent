import { useCallback, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type ConfirmOptions = {
    title: string;
    description?: ReactNode;
    actionLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
};

/**
 * Promise-based confirm. Render `confirmDialog` once:
 * `if (await confirm({ title: 'Delete?' })) { ... }`
 */
export function useConfirm() {
    const [options, setOptions] = useState<ConfirmOptions | null>(null);
    const resolver = useRef<((value: boolean) => void) | null>(null);

    const confirm = useCallback((next: ConfirmOptions) => {
        setOptions(next);

        return new Promise<boolean>((resolve) => {
            resolver.current = resolve;
        });
    }, []);

    // Through a ref so a stray onOpenChange can't resolve twice.
    const settle = useCallback((value: boolean) => {
        resolver.current?.(value);
        resolver.current = null;
        setOptions(null);
    }, []);

    const confirmDialog = (
        <Dialog
            open={options !== null}
            onOpenChange={(open) => !open && settle(false)}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{options?.title}</DialogTitle>
                    {options?.description !== undefined && (
                        <DialogDescription>
                            {options.description}
                        </DialogDescription>
                    )}
                </DialogHeader>
                <DialogFooter className="gap-2">
                    <Button variant="secondary" onClick={() => settle(false)}>
                        {options?.cancelLabel ?? 'Cancel'}
                    </Button>
                    <Button
                        variant={
                            options?.destructive ? 'destructive' : 'default'
                        }
                        onClick={() => settle(true)}
                    >
                        {options?.actionLabel ?? 'Confirm'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );

    return { confirm, confirmDialog };
}
