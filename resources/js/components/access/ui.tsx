import { ReactNode } from 'react';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/shadcn/alert-dialog';
import { Button } from '@/components/shadcn/button';
import { cn } from '@/lib/utils';

export const inputClass =
    'h-11 w-full rounded-lg border border-input bg-card px-3.5 text-sm text-foreground outline-none transition placeholder:text-muted-foreground focus:border-ring focus:ring-[3px] focus:ring-ring/20 disabled:bg-muted disabled:text-muted-foreground';

export const primaryButton =
    'inline-flex h-10 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-60';

export const linkButton = 'text-sm font-semibold text-primary hover:underline disabled:opacity-60';

export const dangerButton = 'text-sm font-semibold text-destructive hover:underline disabled:opacity-60';

const badgeStyles = {
    cobalt: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
    emerald: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]',
    amber: 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]',
    rose: 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]',
    slate: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]',
    blue: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
    green: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]',
    red: 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]',
    indigo: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
    purple: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
    violet: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
    cyan: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
    orange: 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]',
    teal: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]',
} as const;

export function Badge({ tone = 'slate', children }: { tone?: keyof typeof badgeStyles; children: ReactNode }) {
    return (
        <span className={cn('inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap', badgeStyles[tone])}>
            <span aria-hidden className="size-1.5 rounded-full bg-current" />
            {children}
        </span>
    );
}

export function Card({ title, description, children }: { title?: string; description?: string; children: ReactNode }) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6">
            {title && <h2 className="text-base font-bold tracking-tight text-foreground">{title}</h2>}
            {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
            <div className={title ? 'mt-5' : ''}>{children}</div>
        </section>
    );
}

/** Kept API-compatible with the old modal; now built on the shadcn AlertDialog. */
export function ConfirmationModal({
    open,
    title,
    description,
    confirmLabel,
    confirmClassName = primaryButton,
    onConfirm,
    onCancel,
}: {
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    confirmClassName?: string;
    onConfirm: () => void;
    onCancel: () => void;
}) {
    return (
        <AlertDialog open={open} onOpenChange={(next) => !next && onCancel()}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>{description}</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button type="button" variant={confirmClassName === dangerButton ? 'destructive' : 'default'} onClick={onConfirm}>
                        {confirmLabel}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}

export function Field({ label, htmlFor, error, hint, children }: { label: string; htmlFor: string; error?: string; hint?: string; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={htmlFor} className="mb-1.5 block text-sm font-semibold text-foreground">
                {label}
            </label>
            {children}
            {hint && !error && <p className="mt-1.5 text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="mt-1.5 text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export function Table({ children }: { children: ReactNode }) {
    return (
        <div className="overflow-x-auto rounded-xl border border-border bg-card">
            <table className="min-w-full divide-y divide-border text-sm">{children}</table>
        </div>
    );
}

export function statusTone(status: string): keyof typeof badgeStyles {
    switch (status) {
        case 'active':
            return 'green';
        case 'scheduled':
        case 'pending':
            return 'amber';
        default:
            return 'slate';
    }
}

/** datetime-local value (browser time) -> ISO-8601 UTC for the server; empty stays empty. */
export function toIsoUtc(value: string): string {
    return value === '' ? '' : new Date(value).toISOString();
}

export function formatDateTime(value: string | null): string {
    return value === null ? 'No expiry' : new Date(value).toLocaleString();
}
