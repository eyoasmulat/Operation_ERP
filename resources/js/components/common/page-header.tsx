import type { ReactNode } from 'react';

type Props = { title: string; description?: string; actions?: ReactNode };

export default function PageHeader({ title, description, actions }: Props) {
    return (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 className="text-2xl font-semibold text-slate-900">{title}</h1>
                {description && <p className="mt-1 text-sm text-slate-500">{description}</p>}
            </div>
            {actions && <div className="flex items-center gap-2">{actions}</div>}
        </div>
    );
}