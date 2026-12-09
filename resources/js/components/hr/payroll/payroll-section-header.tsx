
import DetailHeader, {
    type DetailTab,
} from '@/components/common/detail-header';

type PayrollSectionHeaderProps = {
    activeTab: 'employee-components';
};

const tabs: DetailTab[] = [
    {
        key: 'employee-components',
        label: 'Employee Salary Components',
        href: '/hr/payroll/employee-salary-components',
    },
];

export default function PayrollSectionHeader({
    activeTab,
}: PayrollSectionHeaderProps) {
    const activeLabel =
        tabs.find((tab) => tab.key === activeTab)?.label ?? 'Payroll';

    return (
        <DetailHeader
            breadcrumbs={[
                { label: 'HR' },
                { label: 'Payroll', href: '/hr/payroll' },
                { label: activeLabel },
            ]}
            avatar="PR"
            title="Payroll"
            meta="Employee compensation and payroll processing"
            tabs={tabs}
            activeTab={activeTab}
        />
    );
}
