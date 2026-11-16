import * as React from 'react';
import { cva, type VariantProps } from 'class-variance-authority';
import { Slot } from 'radix-ui';

import { cn } from '@/lib/utils';

const buttonVariants = cva(
    "inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-xl text-sm font-semibold transition-all outline-none focus-visible:ring-3 focus-visible:ring-ring/25 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
    {
        variants: {
            variant: {
                default:
                    'bg-primary text-primary-foreground shadow-xs hover:bg-[#004AAD] hover:shadow-sm active:scale-[0.99] font-semibold tracking-tight',
                outline:
                    'border border-input bg-card text-foreground hover:bg-accent hover:text-accent-foreground shadow-2xs active:scale-[0.99]',
                secondary:
                    'border border-primary/20 bg-primary/5 text-primary hover:bg-primary/10 shadow-2xs active:scale-[0.99]',
                ghost: 'text-foreground hover:bg-accent hover:text-foreground active:scale-[0.99]',
                destructive:
                    'bg-destructive text-destructive-foreground shadow-xs hover:bg-destructive/90 active:scale-[0.99] font-semibold',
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
