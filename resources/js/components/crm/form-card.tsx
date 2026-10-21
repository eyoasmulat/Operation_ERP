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
        <form onSubmit={onSubmit} className="space-y-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200" noValidate>
            <ValidationSummary errors={errors} />
            {children}
        </form>
    );
}
