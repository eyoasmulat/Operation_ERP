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
    return (
        <div className={`flex items-center gap-2.5 ${className}`}>
            <img
                src="/AITpreview.png"
                alt="AIT Technology"
                className={`h-8 w-auto shrink-0 object-contain rounded-lg ${markClassName}`}
            />
            {showWordmark && <span className={`text-[15px] font-bold tracking-tight ${wordmarkClassName}`}></span>}
        </div>
    );
}
