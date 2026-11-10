import { ReactNode } from 'react';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/shadcn/alert-dialog';
import { Button } from '@/components/shadcn/button';
import { cn } from '@/lib/utils';

export const inputClass =
    'h-11 w-full rounded-xl border border-[#C8DCF8] bg-white px-3.5 text-sm text-[#0A1F44] outline-none transition-all placeholder:text-[#889AB5] shadow-2xs hover:border-[#BED6F7] focus:border-[#0057C6] focus:ring-4 focus:ring-[#0057C6]/15 disabled:bg-muted disabled:text-muted-foreground';

export const primaryButton =
    'inline-flex h-10 items-center justify-center rounded-[10px] bg-[linear-gradient(135deg,#0057C6_0%,#1E88E5_100%)] px-4 text-sm font-semibold text-white shadow-glow transition-all hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-60';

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

export function Card({ title, description, actions, children }: { title?: string; description?: string; actions?: ReactNode; children: ReactNode }) {
    return (
        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
            {(title || actions) && (
                <div className="border-b border-border bg-(--ait-card-header-well) px-6 py-4">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            {title && (
                                <h2 className="flex items-center gap-2 text-base font-bold tracking-tight text-foreground">
                                    <span className="h-4 w-1 rounded-full bg-primary" aria-hidden />
                                    {title}
                                </h2>
                            )}
                            {description && <p className="mt-1 max-w-3xl text-sm text-muted-foreground">{description}</p>}
                        </div>
                        {actions && <div className="shrink-0">{actions}</div>}
                    </div>
                </div>
            )}
            <div className="p-6">{children}</div>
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
        <div className="space-y-2">
            <label htmlFor={htmlFor} className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                {label}
            </label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="text-sm font-medium text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export function Table({ children }: { children: ReactNode }) {
    return (
        <div className="overflow-x-auto rounded-2xl border border-border bg-card shadow-xs">
            <table className="min-w-full divide-y divide-border text-sm [&_tbody_td]:px-6 [&_tbody_td]:py-4 [&_tbody_tr:hover]:bg-[#F7FAFF] [&_thead_th]:border-b-2 [&_thead_th]:border-b-[#0057C6]/25 [&_thead_th]:bg-[#F3F8FE] [&_thead_th]:px-6 [&_thead_th]:py-3.5 [&_thead_th]:text-[11px] [&_thead_th]:font-bold [&_thead_th]:uppercase [&_thead_th]:tracking-[0.06em] [&_thead_th]:text-[#0A1F44]">{children}</table>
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
