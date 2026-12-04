import { ReactNode } from 'react';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/shadcn/alert-dialog';
import { Button } from '@/components/shadcn/button';
import { cn } from '@/lib/utils';

export const inputClass =
    'h-10 w-full rounded-xl border border-input bg-card py-2 px-3.5 text-sm text-foreground outline-none transition-all placeholder:text-muted-foreground/70 shadow-2xs hover:border-primary/40 focus:border-primary focus:ring-3 focus:ring-primary/15 disabled:bg-muted disabled:text-muted-foreground';

export const selectClass =
    'h-10 w-full appearance-none rounded-xl border border-input bg-card pl-3.5 pr-10 text-sm text-foreground outline-none transition-all placeholder:text-muted-foreground/70 shadow-2xs hover:border-primary/40 focus:border-primary focus:ring-3 focus:ring-primary/15 disabled:bg-muted disabled:text-muted-foreground bg-[url("data:image/svg+xml;charset=utf-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%2216%22%20height%3D%2216%22%20viewBox%3D%220%200%2024%2024%22%20fill%3D%22none%22%20stroke%3D%22%2364748b%22%20stroke-width%3D%222%22%20stroke-linecap%3D%22round%22%20stroke-linejoin%3D%22round%22%3E%3Cpath%20d%3D%22m6%209%206%206%206-6%22%2F%3E%3C%2Fsvg%3E")] bg-[length:16px_16px] bg-[right_12px_center] bg-no-repeat cursor-pointer';

export const textareaClass =
    'min-h-[100px] w-full rounded-xl border border-input bg-card px-3.5 py-2.5 text-sm leading-relaxed text-foreground outline-none transition-all placeholder:text-muted-foreground/70 shadow-2xs hover:border-primary/40 focus:border-primary focus:ring-3 focus:ring-primary/15 disabled:bg-muted disabled:text-muted-foreground resize-y';

export const primaryButton =
    'inline-flex h-10 items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground shadow-xs transition-all hover:bg-[#004AAD] hover:shadow-sm active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60';

export const linkButton = 'text-sm font-semibold text-primary hover:underline disabled:opacity-60';

export const dangerButton = 'text-sm font-semibold text-destructive hover:underline disabled:opacity-60';

const blue = 'border border-primary/20 bg-primary/5 text-primary';
const emerald = 'border border-emerald-600/20 bg-emerald-600/10 text-emerald-700';
const amber = 'border border-amber-600/20 bg-amber-600/10 text-amber-700';
const rose = 'border border-rose-600/20 bg-rose-600/10 text-rose-700';
const slate = 'border border-border bg-muted/40 text-muted-foreground';

const badgeStyles = {
    cobalt: blue,
    emerald: emerald,
    amber: amber,
    rose: rose,
    slate: slate,
    blue: blue,
    green: emerald,
    red: rose,
    indigo: blue,
    purple: blue,
    violet: blue,
    cyan: blue,
    orange: amber,
    teal: emerald,
} as const;

export function Badge({ tone = 'slate', children }: { tone?: keyof typeof badgeStyles; children: ReactNode }) {
    return (
        <span className={cn('inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap', badgeStyles[tone])}>
            <span aria-hidden className="size-1.5 rounded-full bg-current opacity-80" />
            {children}
        </span>
    );
}

export function Card({
    title,
    description,
    actions,
    children,
    noTopAccent = false,
    className,
}: {
    title?: string;
    description?: string;
    actions?: ReactNode;
    children: ReactNode;
    noTopAccent?: boolean;
    className?: string;
}) {
    return (
        <section className={cn('relative overflow-hidden rounded-2xl border border-border bg-card shadow-xs', className)}>
            {!noTopAccent && (
                <span
                    className="absolute inset-x-0 top-0 h-1 bg-linear-to-r from-[#0057C6] to-[#4DA3FF]"
                    aria-hidden="true"
                />
            )}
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

export function Field({
    label,
    htmlFor,
    error,
    hint,
    required = false,
    className,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: string;
    required?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('space-y-2', className)}>
            <label htmlFor={htmlFor} className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                {label} {required && <span className="text-destructive font-bold">*</span>}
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
