type LogoProps = {
    className?: string;
    markClassName?: string;
    showWordmark?: boolean;
    wordmarkClassName?: string;
};

export default function Logo({
    className = '',
    markClassName = 'bg-brand-teal text-white',
    showWordmark = true,
    wordmarkClassName = 'text-white',
}: LogoProps) {
    return (
        <div className={`flex items-center gap-2.5 ${className}`}>
            <span
                className={`inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-sm font-bold ${markClassName}`}
                aria-hidden
            >
                O
            </span>
            {showWordmark && <span className={`text-sm font-semibold tracking-tight ${wordmarkClassName}`}>Operation ERP</span>}
        </div>
    );
}
