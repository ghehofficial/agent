import type { ReactNode } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCloseGuard } from '@/hooks/use-close-guard';
import { cn } from '@/lib/utils';

// View/edit drawer: full width on phones, a side panel on desktop; guards unsaved work
export function Drawer({
    open,
    onClose,
    dirty = false,
    title,
    description,
    children,
    footer,
    wide = false,
}: {
    open: boolean;
    onClose: () => void;
    dirty?: boolean;
    title: ReactNode;
    description?: ReactNode;
    children: ReactNode;
    footer?: ReactNode;
    wide?: boolean;
}) {
    const { requestClose, closeGuardDialog } = useCloseGuard(
        dirty && open,
        onClose,
    );

    return (
        <>
            <Sheet open={open} onOpenChange={(o) => !o && void requestClose()}>
                <SheetContent
                    side="right"
                    className={cn(
                        'w-full gap-0 p-0 sm:max-w-lg',
                        wide && 'sm:max-w-2xl',
                    )}
                >
                    <SheetHeader className="border-b pr-12">
                        <SheetTitle>{title}</SheetTitle>
                        {description && (
                            <SheetDescription>{description}</SheetDescription>
                        )}
                    </SheetHeader>
                    <div className="min-h-0 flex-1 overflow-y-auto p-4">
                        {children}
                    </div>
                    {footer && (
                        <div className="flex flex-wrap justify-end gap-2 border-t p-4">
                            {footer}
                        </div>
                    )}
                </SheetContent>
            </Sheet>
            {closeGuardDialog}
        </>
    );
}
