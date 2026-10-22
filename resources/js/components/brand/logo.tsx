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
    wordmarkClassName = 'text-white',
}: LogoProps) {
    return (
        <div className={`flex items-center gap-2.5 ${className}`}>
            <img
                src="/AITpreview.png"
                alt="AIT Technology"
                className={`size-8 shrink-0 rounded-lg ${markClassName}`}
            />
            {showWordmark && <span className={`text-sm font-semibold tracking-tight ${wordmarkClassName}`}>Operation ERP</span>}
        </div>
    );
}
