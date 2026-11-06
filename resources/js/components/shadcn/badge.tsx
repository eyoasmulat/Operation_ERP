import * as React from 'react';
import { cva, type VariantProps } from 'class-variance-authority';

import { cn } from '@/lib/utils';

const badgeVariants = cva('inline-flex h-6 w-fit shrink-0 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap', {
    variants: {
        variant: {
            default: 'bg-secondary text-secondary-foreground',
            secondary: 'bg-muted text-muted-foreground',
            accent: 'bg-brand-amber-soft text-brand-amber-ink',
            muted: 'bg-muted text-muted-foreground',
            outline: 'border border-input bg-card text-foreground',
        },
    },
    defaultVariants: { variant: 'default' },
});

function Badge({ className, variant, dot = true, children, ...props }: React.ComponentProps<'span'> & VariantProps<typeof badgeVariants> & { dot?: boolean }) {
    return (
        <span data-slot="badge" className={cn(badgeVariants({ variant }), className)} {...props}>
            {dot && <span aria-hidden className="size-1.5 rounded-full bg-current" />}
            {children}
        </span>
    );
}

export { Badge, badgeVariants };
