import type { InputHTMLAttributes } from 'react';
import { fieldClass } from '../../lib/utils';

type Props = InputHTMLAttributes<HTMLInputElement> & { hasError?: boolean };

export default function Input({ hasError, className = '', ...rest }: Props) {
    return <input className={`${fieldClass(hasError)} ${className}`} {...rest} />;
}