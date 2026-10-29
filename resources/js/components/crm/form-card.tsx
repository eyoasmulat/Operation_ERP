import type { FormEvent, ReactNode } from 'react';
import ValidationSummary from '../ui/validation-summary';

export default function FormCard({
    onSubmit,
    errors,
    children,
}: {
    onSubmit: (event: FormEvent) => void;
    errors: Record<string, string>;
    children: ReactNode;
}) {
    return (
        <form onSubmit={onSubmit} className="max-w-4xl space-y-6 rounded-2xl border border-border bg-card p-6" noValidate>
            <ValidationSummary errors={errors} />
            {children}
        </form>
    );
}
