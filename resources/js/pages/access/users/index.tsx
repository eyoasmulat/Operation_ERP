import AccessShell from '../../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'name', title: 'Name' },
    { data: 'email', title: 'Email' },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'roles', title: 'Roles', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function UsersIndex() {
    return (
        <AccessShell
            title="User access"
            description="Choose a person to assign their roles and to add direct, temporary or denied permissions. Creating login accounts is done separately under User Accounts."
        >
            <YajraTable ajaxUrl="/access/users/data" columns={columns} emptyMessage="No one matches." searchPlaceholder="Search by name or email" />
        </AccessShell>
    );
}
