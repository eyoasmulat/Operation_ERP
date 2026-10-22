import { type ReactNode } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/shadcn/dropdown-menu';


export default function RowActionMenu({ rect, onClose, children, className = 'w-52' }: { rect: DOMRect; onClose: () => void; children: ReactNode; className?: string }) {
    return (
        <DropdownMenu open onOpenChange={(open) => !open && onClose()}>
            <DropdownMenuTrigger asChild>
                <span aria-hidden style={{ position: 'fixed', left: rect.left, top: rect.top, width: rect.width, height: rect.height, pointerEvents: 'none' }} />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className={className}>
                {children}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
