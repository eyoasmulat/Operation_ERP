import * as React from 'react';

import { cn } from '@/lib/utils';

function Textarea({ className, ...props }: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            data-slot="textarea"
            className={cn(
                'flex min-h-20 w-full rounded-xl border border-input bg-card px-3.5 py-2.5 text-sm text-foreground shadow-2xs outline-none transition-all placeholder:text-muted-foreground/70 hover:border-primary/40 disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground',
                'focus-visible:border-primary focus-visible:ring-3 focus-visible:ring-primary/15',
                'aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/15',
                className,
            )}
            {...props}
        />
    );
}

export { Textarea };
