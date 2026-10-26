import type { ReactNode } from 'react';
import { primaryButton } from '@/components/access/ui';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/shadcn/dialog';

type Props = {
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    onConfirm: () => void;
    onCancel: () => void;
    children: ReactNode;
};

/** A confirmation dialog that can hold form fields (reason, comment). Focus is trapped and Esc closes it. */
export default function FormDialog({ open, title, description, confirmLabel, onConfirm, onCancel, children }: Props) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onCancel()}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <div className="mt-4">{children}</div>
                <div className="mt-6 flex justify-end gap-3">
                    <button type="button" className="text-sm font-semibold text-muted-foreground hover:underline" onClick={onCancel}>
                        Cancel
                    </button>
                    <button type="button" className={primaryButton} onClick={onConfirm}>
                        {confirmLabel}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
