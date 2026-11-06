import * as React from 'react';

import { cn } from '@/lib/utils';

function Input({ className, type, ...props }: React.ComponentProps<'input'>) {
    return (
        <input
            type={type}
            data-slot="input"
            className={cn(
                'flex h-11 w-full min-w-0 rounded-xl border border-[#C8DCF8] bg-white px-3.5 text-sm text-[#0A1F44] shadow-2xs outline-none transition-all placeholder:text-[#889AB5] hover:border-[#BED6F7] disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground',
                'focus-visible:border-[#0057C6] focus-visible:ring-4 focus-visible:ring-[#0057C6]/15',
                'aria-invalid:border-destructive aria-invalid:ring-4 aria-invalid:ring-destructive/15',
                className,
            )}
            {...props}
        />
    );
}

export { Input };
