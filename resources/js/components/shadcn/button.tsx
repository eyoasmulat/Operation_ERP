import * as React from 'react';
import { cva, type VariantProps } from 'class-variance-authority';
import { Slot } from 'radix-ui';

import { cn } from '@/lib/utils';

const buttonVariants = cva(
    "inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-xl text-sm font-semibold transition-all outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
    {
        variants: {
            variant: {
                default:
                    'bg-[#0057C6] text-white shadow-[0_4px_14px_rgba(0,87,198,0.35)] hover:bg-[#004AAD] hover:shadow-[0_6px_20px_rgba(0,87,198,0.45)] hover:-translate-y-0.5 active:translate-y-0 font-bold tracking-tight',
                outline:
                    'border border-[#C8DCF8] bg-white text-[#0A1F44] hover:bg-[#EEF4FB] hover:border-[#BED6F7] shadow-2xs active:translate-y-0',
                secondary:
                    'border border-[#C8DCF8] bg-[#E8F1FF] text-[#003F94] hover:bg-[#D8E8FF] shadow-2xs active:translate-y-0',
                ghost: 'text-[#0A1F44] hover:bg-[#EEF4FB] hover:text-[#0057C6]',
                destructive:
                    'bg-destructive text-white shadow-[0_4px_14px_rgba(180,35,24,0.35)] hover:shadow-[0_6px_20px_rgba(180,35,24,0.45)] hover:-translate-y-0.5 active:translate-y-0 font-bold',
                link: 'text-primary underline-offset-4 hover:underline',
            },
            size: {
                default: 'h-10 px-4',
                sm: 'h-9 px-3 text-xs',
                lg: 'h-11 px-6',
                icon: 'size-10',
            },
        },
        defaultVariants: { variant: 'default', size: 'default' },
    },
);

function Button({
    className,
    variant,
    size,
    asChild = false,
    ...props
}: React.ComponentProps<'button'> & VariantProps<typeof buttonVariants> & { asChild?: boolean }) {
    const Comp = asChild ? Slot.Root : 'button';

    return <Comp data-slot="button" className={cn(buttonVariants({ variant, size, className }))} {...props} />;
}

export { Button, buttonVariants };
