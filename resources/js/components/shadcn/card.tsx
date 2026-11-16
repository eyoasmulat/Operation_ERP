import * as React from 'react';

import { cn } from '@/lib/utils';

function Card({ className, children, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card"
            className={cn('relative overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-xs', className)}
            {...props}
        >
            <span
                className="absolute inset-x-0 top-0 h-1 bg-linear-to-r from-[#0057C6] to-[#4DA3FF]"
                aria-hidden="true"
            />
            {children}
        </div>
    );
}

function CardHeader({ className, ...props }: React.ComponentProps<'div'>) {
    return <div data-slot="card-header" className={cn('flex flex-col gap-1 border-b border-border bg-(--ait-card-header-well) px-6 py-4', className)} {...props} />;
}

function CardTitle({ className, ...props }: React.ComponentProps<'h2'>) {
    return <h2 data-slot="card-title" className={cn('flex items-center gap-2 text-base font-bold tracking-tight text-foreground', className)} {...props} />;
}

function CardDescription({ className, ...props }: React.ComponentProps<'p'>) {
    return <p data-slot="card-description" className={cn('text-sm text-muted-foreground', className)} {...props} />;
}

function CardContent({ className, ...props }: React.ComponentProps<'div'>) {
    return <div data-slot="card-content" className={cn('p-6', className)} {...props} />;
}

function CardFooter({ className, ...props }: React.ComponentProps<'div'>) {
    return <div data-slot="card-footer" className={cn('flex items-center border-t border-border px-6 py-4', className)} {...props} />;
}

export { Card, CardHeader, CardTitle, CardDescription, CardContent, CardFooter };
