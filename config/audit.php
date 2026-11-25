<?php

use App\Models\Activity;
use App\Models\AttendanceRecord;
use App\Models\BusinessDocument;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\CrmSchool;
use App\Models\CrmSegment;
use App\Models\Customer;
use App\Models\EmployeeProfile;
use App\Models\FinanceAccount;
use App\Models\FinanceBankAccount;
use App\Models\FinanceBankReconciliation;
use App\Models\FinanceBill;
use App\Models\FinanceBillPayment;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCreditNote;
use App\Models\FinanceExpense;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Models\FinancePayment;
use App\Models\FinanceProjectBillingRate;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Models\FinanceVendor;
use App\Models\JobTitle;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Lookup;
use App\Models\Meeting;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;

return [

    'fail_closed' => env('AUDIT_FAIL_CLOSED', true),

    'per_page' => 25,

    // Years each retention class is kept. Stored as retention_class on every entry; nothing is pruned in this release.
    'retention_years' => [
        'security' => 7,
        'hr' => 7,
        'operational' => 3,
        'access_noise' => 1,
    ],

    // Modules whose entries are always treated as sensitive, even if an entry was written without the catalog flag.
    'sensitive_modules' => [
        'employee_profile', 'employee_lifecycle_case', 'performance_goal', 'performance_review', 'performance_cycle', 'performance_criterion',
        'performance_rating', 'performance_evidence', 'performance_feedback', 'performance_feedback_request',
        'performance_development_plan', 'performance_development_item', 'performance_training_recommendation',
    ],

    // "Viewed" events (documents/HR fields, performance reviews, the audit log itself, confidential reports)
    // are written at most once per person and subject in this many minutes.
    'view_dedupe_minutes' => 10,

    // Report names (route names) treated as confidential: opening them is audited as report.viewed.
    'confidential_reports' => [],

    // 403 responses are audited at most once per person and route per minute so they cannot flood the table.
    'denied_throttle_seconds' => 60,

    'export' => [
        'max_rows' => (int) env('AUDIT_EXPORT_MAX_ROWS', 50000),
    ],

    // Nightly seal (audit:seal) and verification (audit:verify). seal_anchor is a hook only: set it to a
    // class name implementing App\Services\Audit\SealAnchor to copy each day's seal_hash somewhere private.
    'seal_anchor' => null,

    'alerts' => [
        'failed_logins' => ['threshold' => 5, 'window_minutes' => 10],
        'admin_role_change' => ['enabled' => true, 'window_minutes' => 10],
        'bulk_deletes' => ['threshold' => 10, 'window_minutes' => 5],
        'bulk_exports' => ['threshold' => 3, 'window_minutes' => 60],
        'seal_failure' => ['enabled' => true, 'window_minutes' => 60],
        'write_failure' => ['enabled' => true, 'window_minutes' => 15],
    ],

    'redacted_value' => '[REDACTED]',

    'sensitive_keys' => [
        'password', 'passwd', 'secret', 'token', 'apikey', 'authorization', 'cookie',
        'credential', 'privatekey', 'accesskey', 'otp', 'cardnumber', 'cvv',
    ],

    'subjects' => [
        'business_document' => BusinessDocument::class,
        'project' => Project::class,
        'task' => Task::class,
        'ticket' => Ticket::class,
        'meeting' => Meeting::class,
        'weekly_plan' => WeeklyPlan::class,
        'leave_request' => LeaveRequest::class,
        'attendance_record' => AttendanceRecord::class,
        'employee' => EmployeeProfile::class,
        'finance_account' => FinanceAccount::class,
        'finance_bank_account' => FinanceBankAccount::class,
        'finance_bank_reconciliation' => FinanceBankReconciliation::class,
        'finance_bill' => FinanceBill::class,
        'finance_bill_payment' => FinanceBillPayment::class,
        'finance_cost_center' => FinanceCostCenter::class,
        'finance_credit_note' => FinanceCreditNote::class,
        'finance_expense' => FinanceExpense::class,
        'finance_expense_category' => FinanceExpenseCategory::class,
        'finance_fiscal_period' => FinanceFiscalPeriod::class,
        'finance_invoice' => FinanceInvoice::class,
        'finance_journal_entry' => FinanceJournalEntry::class,
        'finance_payment' => FinancePayment::class,
        'finance_project_billing_rate' => FinanceProjectBillingRate::class,
        'finance_tax_rate' => FinanceTaxRate::class,
        'finance_tax_type' => FinanceTaxType::class,
        'finance_vendor' => FinanceVendor::class,
        'job_title' => JobTitle::class,
        'unit' => OrganizationalUnit::class,
        'customer' => Customer::class,
        'lead' => Lead::class,
        'lookup' => Lookup::class,
        'opportunity' => Opportunity::class,
        'contact' => Contact::class,
        'organization' => Organization::class,
        'crm_activity' => Activity::class,
        'campaign' => Campaign::class,
        'crm_segment' => CrmSegment::class,
        'crm_school' => CrmSchool::class,
        'role' => Role::class,
        'user' => User::class,
    ],
];
