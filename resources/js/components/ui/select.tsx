import type { SelectHTMLAttributes } from 'react';
import { fieldClass } from '../../lib/utils';

type Props = SelectHTMLAttributes<HTMLSelectElement> & { hasError?: boolean };

export default function Select({ hasError, className = '', children, ...rest }: Props) {
    return (
        <select className={`${fieldClass(hasError)} ${className}`} {...rest}>
            {children}
        </select>
    );
}