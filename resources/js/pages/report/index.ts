import { createElement, type ComponentType, type ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';

import TicketReport from './Ticket';
import TaskReport from './Task';
import AgentReport from './Agent';
import DepartmentReport from './Department';
import SlaReport from './SLA';
import DailyOperationsReport from './DailyOperations';
import MonthlyManagementReport from './MonthlyManagement';
import PlannedVsActualReport from './PlannedVsActual';
import OverdueWorkReport from './OverdueWork';
import EmployeeWorkloadReport from './EmployeeWorkload';
import ProjectReport from './Project';
import ProjectMilestoneReport from './ProjectMilestone';
import TimesheetReport from './Timesheet';
import DocumentReport from './Document';
import MeetingReport from './Meeting';
import CrmPipelineReport from './CrmPipeline';
import CrmCampaignRoiReport from './CrmCampaignRoi';
import CrmCustomerHealthReport from './CrmCustomerHealth';
import CrmServiceRenewalsReport from './CrmServiceRenewals';
import SchoolReport from './School';
import HrSummaryReport from './HrSummary';
import PerformanceReviewReport from './PerformanceReview';

export {
    TicketReport,
    TaskReport,
    AgentReport,
    DepartmentReport,
    SlaReport,
    DailyOperationsReport,
    MonthlyManagementReport,
    PlannedVsActualReport,
    OverdueWorkReport,
    EmployeeWorkloadReport,
    ProjectReport,
    ProjectMilestoneReport,
    TimesheetReport,
    DocumentReport,
    MeetingReport,
    CrmPipelineReport,
    CrmCampaignRoiReport,
    CrmCustomerHealthReport,
    CrmServiceRenewalsReport,
    SchoolReport,
    HrSummaryReport,
    PerformanceReviewReport,
};

export const reportComponentRegistry: Record<string, ComponentType<any>> = {
    'tickets': TicketReport,
    'task-completion': TaskReport,
    'bpo-service-desk': AgentReport,
    'weekly-department': DepartmentReport,
    'sla': SlaReport,
    'daily-operations': DailyOperationsReport,
    'monthly-management': MonthlyManagementReport,
    'planned-vs-actual': PlannedVsActualReport,
    'overdue-work': OverdueWorkReport,
    'employee-workload': EmployeeWorkloadReport,
    'weekly-project': ProjectReport,
    'project-milestones': ProjectMilestoneReport,
    'timesheet-compliance': TimesheetReport,
    'document-compliance': DocumentReport,
    'meeting-actions': MeetingReport,
    'crm-pipeline': CrmPipelineReport,
    'crm-campaign-roi': CrmCampaignRoiReport,
    'crm-customer-health': CrmCustomerHealthReport,
    'crm-service-renewals': CrmServiceRenewalsReport,
    'school-report': SchoolReport,
    'hr-summary': HrSummaryReport,
    'performance-reviews': PerformanceReviewReport,
    'ticket-sla': SlaReport,
    'timesheet-hours-utilization': TimesheetReport,
};

export default function ReportDispatcher(props: any) {
    const Component = reportComponentRegistry[props.report?.key] ?? TicketReport;
    return createElement(Component, props);
}

ReportDispatcher.layout = (page: ReactNode) => createElement(AppLayout, null, page);
