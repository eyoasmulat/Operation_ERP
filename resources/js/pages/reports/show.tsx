import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import ReportDispatcher from '../report';

export default function ReportShow(props: any) {
    return <ReportDispatcher {...props} />;
}

ReportShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
