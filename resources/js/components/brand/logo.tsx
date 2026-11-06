type LogoProps = {
    className?: string;
    markClassName?: string;
    showWordmark?: boolean;
    wordmarkClassName?: string;
};

export default function Logo({
    className = '',
    markClassName = '',
    showWordmark = true,
    wordmarkClassName = 'text-brand-navy',
}: LogoProps) {
    const heightClass = /h-\d+/.test(markClassName) ? '' : 'h-10';

    return (
        <div className={`flex items-center justify-center gap-2.5 ${className}`}>
            <img
                src="/AITpreview.png"
                alt="AIT Technology"
                className={`w-auto shrink-0 object-contain rounded-lg ${heightClass} ${markClassName}`}
            />
            {showWordmark && <span className={`text-[15px] font-bold tracking-tight ${wordmarkClassName}`}></span>}
        </div>
    );
}
