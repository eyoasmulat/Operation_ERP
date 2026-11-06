import * as React from 'react';
import { Label as LabelPrimitive } from 'radix-ui';

import { cn } from '@/lib/utils';

function Label({ className, ...props }: React.ComponentProps<typeof LabelPrimitive.Root>) {
    return (
        <LabelPrimitive.Root
            data-slot="label"
            className={cn('mb-2 block text-xs leading-none font-bold uppercase tracking-wider text-[#33466B] select-none', className)}
            {...props}
        />
    );
}

export { Label };
