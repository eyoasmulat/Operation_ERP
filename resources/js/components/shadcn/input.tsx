import * as React from 'react';

import { cn } from '@/lib/utils';

function Input({ className, type, ...props }: React.ComponentProps<'input'>) {
    return (
        <input
            type={type}
            data-slot="input"
            className={cn(
                'flex h-10 w-full min-w-0 rounded-xl border border-input bg-card px-3.5 text-sm text-foreground shadow-2xs outline-none transition-all placeholder:text-muted-foreground/70 hover:border-primary/40 disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground',
                'focus-visible:border-primary focus-visible:ring-3 focus-visible:ring-primary/15',
                'aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/15',
                className,
            )}
            {...props}
        />
    );
}

export { Input };
