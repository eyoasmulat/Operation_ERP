
import type { ReactNode } from 'react';
import FormField from '@/components/ui/form-field';

/** A label + control + optional hint / error, in the spacing the attendance forms use. */
export function FormRow({
    label,
    htmlFor,
    error,
    hint,
    required = false,
    children,
    className,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: string;
    required?: boolean;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={className}>
            <FormField
                label={label}
                htmlFor={htmlFor}
                error={error}
                required={required}
            >
                {children}
                {!error && hint && (
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        {hint}
                    </p>
                )}
            </FormField>
        </div>
    );
}

/** The white form card (title, one line of help, fields) used by the record pages. */
export function FormCard({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6 shadow-xs">
            <h2 className="text-lg font-bold tracking-tight text-foreground">
                {title}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{description}</p>
            <div className="mt-5">{children}</div>
        </section>
    );
}

/** The narrow card beside the form. */
export function SideCard({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <aside className="rounded-2xl border border-border bg-card p-6 shadow-xs">
            <h2 className="text-lg font-bold tracking-tight text-foreground">
                {title}
            </h2>
            <div className="mt-3 text-sm leading-relaxed text-muted-foreground">
                {children}
            </div>
        </aside>
    );
}
