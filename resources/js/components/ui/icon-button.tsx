import { Link } from '@inertiajs/react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';

type Tone = 'default' | 'danger' | 'success';

const tones: Record<Tone, string> = {
    default: 'text-slate-500 hover:bg-slate-100 hover:text-slate-800',
    danger: 'text-red-600 hover:bg-red-50 hover:text-red-700',
    success: 'text-brand-teal hover:bg-brand-teal-soft hover:text-brand-teal',
};

type BaseProps = {
    label: string;
    icon: ReactNode;
    tone?: Tone;
    className?: string;
};

type ButtonProps = BaseProps & ButtonHTMLAttributes<HTMLButtonElement> & { href?: never };
type LinkProps = BaseProps & { href: string; onClick?: never; disabled?: never; type?: never };

export default function IconButton(props: ButtonProps | LinkProps) {
    const { label, icon, tone = 'default', className = '' } = props;
    const classes = `inline-flex size-8 items-center justify-center rounded-lg transition disabled:cursor-not-allowed disabled:opacity-40 ${tones[tone]} ${className}`;

    if ('href' in props && props.href) {
        return (
            <Link href={props.href} className={classes} title={label} aria-label={label}>
                {icon}
            </Link>
        );
    }

    const { onClick, disabled, type = 'button', ...rest } = props as ButtonProps;

    return (
        <button type={type} onClick={onClick} disabled={disabled} className={classes} title={label} aria-label={label} {...rest}>
            {icon}
        </button>
    );
}
