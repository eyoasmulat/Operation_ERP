import { router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu';
import { IconDownload } from '@/components/ui/icons';

type RowMenu = {
    id: number;
    name: string;
    rect: DOMRect;
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Name' },
    { data: 'email', title: 'Email' },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'roles', title: 'Roles', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function UsersIndex() {
    const [menu, setMenu] = useState<RowMenu | null>(null);

    function onAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action !== 'row-menu') {
            return;
        }

        setMenu({
            id: Number(data.id),
            name: data.name ?? '',
            rect: element.getBoundingClientRect(),
        });
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/access/users/export?${params.toString()}`;
    }

    const toolbar = (
        <div className="flex items-center gap-2">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-10 gap-2 rounded-[10px] border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/15"
                    >
                        <IconDownload className="size-3.5 text-muted-foreground" />
                        <span>Export</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs font-semibold">Direct Download</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')} className="cursor-pointer text-xs">
                        Download CSV (.csv)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')} className="cursor-pointer text-xs">
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="User access"
            description="Choose a person to assign their roles and to add direct, temporary or denied permissions. Creating login accounts is done separately under User Accounts."
        >
            <YajraTable
                ajaxUrl="/access/users/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={20}
                variant="table"
                toolbar={toolbar}
                onAction={onAction}
                emptyMessage="No one matches."
                searchPlaceholder="Search by name or email"
            />

            {menu && (
                <DropdownMenu open onOpenChange={(open) => !open && setMenu(null)}>
                    <DropdownMenuTrigger asChild>
                        <span
                            aria-hidden
                            style={{ position: 'fixed', left: menu.rect.left, top: menu.rect.top, width: menu.rect.width, height: menu.rect.height, pointerEvents: 'none' }}
                        />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-48">
                        <DropdownMenuItem onSelect={() => router.visit(`/access/users/${menu.id}`)}>
                            <KeyRound /> Manage access
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
        </AccessShell>
    );
}
