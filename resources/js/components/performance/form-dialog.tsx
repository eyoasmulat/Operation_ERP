import type { ReactNode } from 'react';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { cn } from '@/lib/utils';

type Props = {
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    onConfirm: () => void;
    onCancel: () => void;
    children: ReactNode;
    /** Disables the confirm button (e.g. while a request is running or a required field is empty). */
    confirmDisabled?: boolean;
    /** For read-only dialogs where the only button is "Close". */
    hideCancel?: boolean;
    className?: string;
};

/** The modal of the Performance design: title, one line of help, fields, Cancel + the main button. Focus is trapped and Esc closes it. */
export default function FormDialog({ open, title, description, confirmLabel, onConfirm, onCancel, children, confirmDisabled, hideCancel, className }: Props) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onCancel()}>
            <DialogContent className={cn('max-h-[92vh] gap-0 overflow-hidden p-0 sm:max-w-[560px]', className)}>
                <DialogHeader className="px-7 pt-6 pb-4">
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>

                <div className="max-h-[62vh] overflow-y-auto px-7 pb-2">{children}</div>

                <DialogFooter className="px-7 pt-4 pb-6">
                    {!hideCancel && (
                        <Button type="button" variant="outline" onClick={onCancel}>
                            Cancel
                        </Button>
                    )}
                    <Button type="button" onClick={onConfirm} disabled={confirmDisabled}>
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
