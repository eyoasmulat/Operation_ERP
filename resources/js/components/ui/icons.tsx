import type { SVGProps } from 'react';

type IconProps = SVGProps<SVGSVGElement> & { className?: string };

function base({ className = 'size-4', ...props }: IconProps) {
    return { className, fill: 'none' as const, stroke: 'currentColor', strokeWidth: 2, viewBox: '0 0 24 24', ...props };
}

export function IconSearch(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-3.5-3.5" strokeLinecap="round" />
        </svg>
    );
}

export function IconDownload(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="M12 3v12M7 10l5 5 5-5M5 21h14" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export function IconPlus(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="M12 5v14M5 12h14" strokeLinecap="round" />
        </svg>
    );
}

export function IconEye(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" strokeLinejoin="round" />
            <circle cx="12" cy="12" r="3" />
        </svg>
    );
}

export function IconPencil(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5Z" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export function IconCopy(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <rect x="9" y="9" width="11" height="11" rx="2" />
            <path d="M5 15V5a2 2 0 0 1 2-2h10" strokeLinecap="round" />
        </svg>
    );
}

export function IconBan(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <circle cx="12" cy="12" r="9" />
            <path d="m6.5 6.5 11 11" strokeLinecap="round" />
        </svg>
    );
}

export function IconCheckCircle(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <circle cx="12" cy="12" r="9" />
            <path d="m8.5 12.5 2.5 2.5 5-5" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export function IconMoreVertical(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <circle cx="12" cy="5" r="1" fill="currentColor" stroke="none" />
            <circle cx="12" cy="12" r="1" fill="currentColor" stroke="none" />
            <circle cx="12" cy="19" r="1" fill="currentColor" stroke="none" />
        </svg>
    );
}

export function IconChevronUp(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="m6 14 6-6 6 6" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export function IconChevronDown(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="m6 10 6 6 6-6" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export function IconCheck(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="m5 12 5 5L20 7" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export function IconX(props: IconProps) {
    return (
        <svg {...base(props)} aria-hidden>
            <path d="M18 6 6 18M6 6l12 12" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}
