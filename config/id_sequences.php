<?php

return [
    'employee' => ['prefix' => 'EMP', 'padding' => 4, 'yearly' => false],
    'project' => ['prefix' => 'PRJ', 'padding' => 4, 'yearly' => true],
    'project_task_escalation' => ['prefix' => 'ESC', 'padding' => 5, 'yearly' => true],
    'task' => ['prefix' => 'TSK', 'padding' => 4, 'yearly' => true],
    'ticket' => ['prefix' => 'TKT', 'padding' => 4, 'yearly' => true],
    'weekly_plan' => ['prefix' => 'WPL', 'padding' => 4, 'yearly' => true],
    'weekly_plan_report' => ['prefix' => 'WPR', 'padding' => 4, 'yearly' => true],
    'monthly_plan' => ['prefix' => 'MPL', 'padding' => 4, 'yearly' => true],
    'monthly_plan_report' => ['prefix' => 'MPR', 'padding' => 4, 'yearly' => true],
    'meeting' => ['prefix' => 'MTG', 'padding' => 4, 'yearly' => true],

    // CRM — paddings match the historical CRM number format (PREFIX-000001).
    'crm_lead' => ['prefix' => 'LEAD', 'padding' => 6, 'yearly' => false],
    'crm_organization' => ['prefix' => 'ORG', 'padding' => 6, 'yearly' => false],
    'crm_contact' => ['prefix' => 'CON', 'padding' => 6, 'yearly' => false],
    'crm_customer' => ['prefix' => 'CUS', 'padding' => 6, 'yearly' => false],
    'crm_opportunity' => ['prefix' => 'OPP', 'padding' => 6, 'yearly' => false],
    'crm_activity' => ['prefix' => 'ACT', 'padding' => 6, 'yearly' => false],
    'crm_ticket' => ['prefix' => 'TCK', 'padding' => 6, 'yearly' => false],
    'crm_campaign' => ['prefix' => 'CMP', 'padding' => 6, 'yearly' => true],
    'crm_school' => ['prefix' => 'SCH', 'padding' => 5, 'yearly' => false],
    'crm_lead_import_batch' => ['prefix' => 'LIMP', 'padding' => 5, 'yearly' => true],

    // Inventory Module sequences
    'inventory_movement' => ['prefix' => 'MOV', 'padding' => 6, 'yearly' => true],
    'inventory_request' => ['prefix' => 'MRQ', 'padding' => 6, 'yearly' => true],
    'inventory_transfer' => ['prefix' => 'TRF', 'padding' => 6, 'yearly' => true],
    'inventory_adjustment' => ['prefix' => 'ADJ', 'padding' => 4, 'yearly' => true],
    'inventory_reservation' => ['prefix' => 'RSV', 'padding' => 4, 'yearly' => true],
    // Finance
    'finance_invoice' => ['prefix' => 'INV', 'padding' => 5, 'yearly' => true],
    'finance_credit_note' => ['prefix' => 'CN', 'padding' => 5, 'yearly' => true],
    'finance_payment' => ['prefix' => 'PAY', 'padding' => 5, 'yearly' => true],
    'finance_vendor' => ['prefix' => 'VND', 'padding' => 5, 'yearly' => false],
    'finance_bill' => ['prefix' => 'BILL', 'padding' => 5, 'yearly' => true],
    'finance_bill_payment' => ['prefix' => 'BPAY', 'padding' => 5, 'yearly' => true],
    'finance_journal' => ['prefix' => 'JRN', 'padding' => 5, 'yearly' => true],
    'finance_expense' => ['prefix' => 'EXP', 'padding' => 5, 'yearly' => true],
    'finance_reconciliation' => ['prefix' => 'REC', 'padding' => 5, 'yearly' => true],
    'finance_budget_batch' => ['prefix' => 'BDG', 'padding' => 5, 'yearly' => true],
    'revenue_target_batch' => ['prefix' => 'RTB', 'padding' => 5, 'yearly' => true],
    'finance_import_batch' => ['prefix' => 'IMP', 'padding' => 5, 'yearly' => true],

    // Procurement
    'procurement_requisition' => ['prefix' => 'PR', 'padding' => 5, 'yearly' => true],
    'procurement_order' => ['prefix' => 'PO', 'padding' => 5, 'yearly' => true],
    'procurement_receipt' => ['prefix' => 'GRN', 'padding' => 5, 'yearly' => true],
];
