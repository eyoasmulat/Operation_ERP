import { router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/shadcn/dropdown-menu';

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
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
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
