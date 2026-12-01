import { Download } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '../shadcn/dropdown-menu';

type FinanceExportMenuProps = {
    onExport: (format: 'csv' | 'xlsx') => void;
    label?: string;
};

export default function FinanceExportMenu({ onExport, label = 'Export' }: FinanceExportMenuProps) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-xs transition-colors hover:bg-secondary"
                    aria-label="Export options"
                >
                    <Download className="size-3.5 text-muted-foreground" />
                    <span>{label}</span>
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-52">
                <DropdownMenuLabel>Export Table Data</DropdownMenuLabel>
                <DropdownMenuItem onClick={() => onExport('csv')}>Download CSV (.csv)</DropdownMenuItem>
                <DropdownMenuItem onClick={() => onExport('xlsx')}>Download Excel (.xlsx)</DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
