<?php

use App\Models\EmployeeProfile;
use App\Models\FinanceBill;
use App\Models\FinanceExpense;
use App\Models\FinanceInvoice;
use App\Models\FinanceVendor;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;

return [

    /*
    | Document numbers, e.g. AIT-SOP-202610-0007. Every part comes from Settings > Documents & numbering.
    | Tokens: {COMPANY} {TYPE} {YYYY} {YY} {MM} {SEQ}. {SEQ} is required, so numbers can never repeat.
    | A new document takes the pattern in force when it is created; issued numbers never change.
    */
    'numbering' => [
        'pattern' => env('DOCUMENT_NUMBER_PATTERN', '{COMPANY}-{TYPE}-{YYYY}{MM}-{SEQ}'),
        // AUTO = derived from the company name (Settings > General), e.g. "AIT Technology" gives AIT.
        'company_code' => env('DOCUMENT_COMPANY_CODE', 'AUTO'),
        'padding' => 4,
        // monthly | yearly | never: when {SEQ} starts again at 1.
        'reset' => 'monthly',
    ],

    // Private disk only. Executable and scriptable types (svg, html, js, php) are deliberately not allowed.
    'upload' => [
        'disk' => 'local',
        'directory' => 'controlled-documents',
        'max_kb' => 20480,
        'mimes' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'webp'],
    ],

    'statuses' => [
        'draft' => 'draft',
        'in_review' => 'in_review',
        'approved' => 'approved',
        'rejected' => 'rejected',
        // A new version of an approved document needs approval again.
        'new_version_resets_to' => 'draft',
        // Statuses in which the file, metadata and links may still be edited.
        'editable' => ['draft', 'rejected'],
    ],

    // Whether the person who uploaded the current version may also approve it.
    'allow_self_approval' => false,

    'confidentiality' => ['internal', 'confidential'],

    'reminders' => [
        // Days before expiry / review date that people are warned, then every day until handled.
        'expiry_days' => 30,
        'review_days' => 14,
        // Review date proposed for approved documents when no review date was given (months). 0 = none.
        'default_review_months' => 0,
    ],

    /*
    | Dynamic Linkable Record Registry.
    | Add any ERP model here to automatically enable linking, search, labels, URLs, and
    | <LinkedDocuments type="..." id={...} /> across the application without code changes.
    */
    'linkable' => [
        'project' => [
            'model' => Project::class,
            'permission' => 'projects.view',
            'label' => 'Project',
            'url' => '/projects/{id}',
            'scope' => 'visibleTo',
            'search_columns' => ['name', 'project_number'],
            'label_columns' => ['project_number', 'name'],
        ],
        'task' => [
            'model' => Task::class,
            'permission' => 'tasks.view',
            'label' => 'Task',
            'url' => '/tasks/{id}',
            'scope' => 'visibleTo',
            'search_columns' => ['title', 'task_number'],
            'label_columns' => ['task_number', 'title'],
        ],
        'ticket' => [
            'model' => Ticket::class,
            'permission' => 'tickets.view',
            'label' => 'Ticket',
            'url' => '/tickets/{id}',
            'scope' => 'visibleTo',
            'search_columns' => ['title', 'ticket_number'],
            'label_columns' => ['ticket_number', 'title'],
        ],
        'employee' => [
            'model' => EmployeeProfile::class,
            'permission' => 'employees.view',
            'label' => 'Employee',
            'url' => '/employees/{id}',
            'scope' => 'accessibleBy',
            'search_columns' => ['full_name', 'employee_number'],
            'label_columns' => ['full_name', 'employee_number'],
        ],
        // Finance
        'finance_vendor' => [
            'model' => FinanceVendor::class,
            'permission' => 'finance_payables.view',
            'label' => 'Vendor',
            'url' => '/finance/vendors',
            'scope' => null,
            'search_columns' => ['name', 'vendor_number', 'tax_id'],
            'label_columns' => ['vendor_number', 'name'],
        ],
        'finance_invoice' => [
            'model' => FinanceInvoice::class,
            'permission' => 'finance_invoices.view',
            'label' => 'Customer Invoice',
            'url' => '/finance/invoices/{id}',
            'scope' => null,
            'search_columns' => ['invoice_number', 'notes'],
            'label_columns' => ['invoice_number'],
        ],
        'finance_bill' => [
            'model' => FinanceBill::class,
            'permission' => 'finance_payables.view',
            'label' => 'Vendor Bill',
            'url' => '/finance/bills/{id}',
            'scope' => null,
            'search_columns' => ['bill_number', 'vendor_reference', 'notes'],
            'label_columns' => ['bill_number', 'vendor_reference'],
        ],
        'finance_expense' => [
            'model' => FinanceExpense::class,
            'permission' => 'finance_expenses.view',
            'label' => 'Expense Claim',
            'url' => '/finance/expenses/{id}',
            'scope' => null,
            'search_columns' => ['expense_number', 'title', 'merchant'],
            'label_columns' => ['expense_number', 'title'],
        ],
        // Procurement
        'procurement_requisition' => [
            'model' => ProcurementRequisition::class,
            'permission' => 'procurement_requisitions.view',
            'label' => 'Purchase Requisition',
            'url' => '/procurement/requisitions/{id}',
            'scope' => null,
            'search_columns' => ['requisition_number', 'title'],
            'label_columns' => ['requisition_number', 'title'],
        ],
        'procurement_order' => [
            'model' => ProcurementOrder::class,
            'permission' => 'procurement_orders.view',
            'label' => 'Purchase Order',
            'url' => '/procurement/orders/{id}',
            'scope' => null,
            'search_columns' => ['po_number', 'notes'],
            'label_columns' => ['po_number'],
        ],
    ],

];
