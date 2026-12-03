@php
    $currency = (string) ($snapshot['currency'] ?? 'ETB');
    $headline = $snapshot['headline'] ?? [];
@endphp
{{ $isTest ? 'TEST: ' : '' }}EXECUTIVE AWARENESS DIGEST — OPERATION ERP
Date: {{ $snapshot['report_date'] ?? '' }} ({{ $snapshot['timezone'] ?? '' }})
Status: {{ strtoupper((string) ($headline['status'] ?? 'healthy')) }}
====================================================================
@if($isTest)
NOTE: This is a test message. No scheduled run was created.

@endif
@forelse(($snapshot['sections'] ?? []) as $key => $section)

--- {{ strtoupper((string) config("executive_digest.sections.{$key}", $key)) }} ---
@if($key === 'finance')
Cash in (30d):  {{ number_format((float) ($section['cash_in'] ?? 0), 2) }} {{ $currency }}
Cash out (30d): {{ number_format((float) ($section['cash_out'] ?? 0), 2) }} {{ $currency }}
Net cash (30d): {{ number_format((float) ($section['net_cash_flow'] ?? 0), 2) }} {{ $currency }}
Overdue AR:     {{ number_format((float) ($section['overdue_ar'] ?? 0), 2) }} {{ $currency }} ({{ (int) ($section['overdue_ar_count'] ?? 0) }} invoices)
Overdue AP:     {{ number_format((float) ($section['overdue_ap'] ?? 0), 2) }} {{ $currency }} ({{ (int) ($section['overdue_ap_count'] ?? 0) }} bills)
@if(!empty($section['top_overdue_invoices']))
Top Overdue Invoices:
@foreach($section['top_overdue_invoices'] as $inv)
  * {{ $inv['invoice_number'] }} — {{ $inv['customer_name'] }}: {{ number_format((float) $inv['balance_due'], 2) }} {{ $currency }} ({{ $inv['days_overdue'] }}d overdue)
@endforeach
@endif
@if(!empty($section['top_overdue_bills']))
Top Overdue Vendor Bills:
@foreach($section['top_overdue_bills'] as $bill)
  * {{ $bill['bill_number'] }} — {{ $bill['vendor_name'] }}: {{ number_format((float) $bill['balance_due'], 2) }} {{ $currency }} ({{ $bill['days_overdue'] }}d overdue)
@endforeach
@endif
Cost centers >= {{ $section['budget_threshold_percent'] ?? 80 }}% budget:
@forelse(($section['cost_centers_near_budget'] ?? []) as $center)
  * {{ $center['name'] }}: {{ number_format((float) $center['utilization_percent'], 1) }}%
@empty
  * None flagged.
@endforelse
@elseif($key === 'revenue')
@if(empty($section['target_batch']))
No posted revenue target batch covers this date.
@else
{{ $section['target_batch'] }}: {{ number_format((float) $section['won_revenue'], 2) }} / {{ number_format((float) $section['target_amount'], 2) }} {{ $currency }} ({{ number_format((float) $section['achievement_percent'], 1) }}%, {{ $section['won_count'] }} wins)
@foreach(($section['teams'] ?? []) as $team)
  * {{ $team['name'] }} ({{ ucfirst($team['deal_type']) }}): {{ number_format((float) $team['won_revenue'], 2) }} / {{ number_format((float) $team['target_amount'], 2) }} {{ $currency }} ({{ number_format((float) $team['achievement_percent'], 1) }}%)
@endforeach
@endif
@if(!empty($section['pipeline']))
CRM Pipeline: {{ number_format((float) ($section['pipeline']['open_pipeline_value'] ?? 0), 2) }} {{ $currency }} across {{ (int) ($section['pipeline']['open_deals_count'] ?? 0) }} open deal(s) | {{ (int) ($section['pipeline']['new_leads_7d'] ?? 0) }} new leads (7d)
@endif
@elseif($key === 'operations')
At-risk projects:               {{ $section['at_risk_projects'] ?? 0 }}
Overdue projects:               {{ $section['overdue_projects'] ?? 0 }}
Overdue high/critical tasks:    {{ $section['overdue_high_priority_tasks'] ?? 0 }}
Overdue open tickets:           {{ $section['overdue_open_tickets'] ?? 0 }}
SLA-breached open tickets:      {{ $section['sla_breached_open_tickets'] ?? 0 }}
Pending Ops escalations:        {{ $section['pending_escalations'] ?? 0 }} (> {{ $section['escalation_threshold_hours'] ?? 24 }}h)
@if(!empty($section['flagged_projects']))
Flagged Projects:
@foreach($section['flagged_projects'] as $proj)
  * {{ $proj['project_number'] }} {{ $proj['name'] }} ({{ $proj['unit'] }}, Lead: {{ $proj['lead'] }})
@endforeach
@endif
@if(!empty($section['top_overdue_tasks']))
Top Overdue High/Critical Tasks:
@foreach($section['top_overdue_tasks'] as $task)
  * [{{ strtoupper($task['priority']) }}] {{ $task['task_number'] }} {{ $task['title'] }} ({{ $task['assignee'] }}, {{ $task['days_overdue'] }}d overdue)
@endforeach
@endif
@elseif($key === 'approvals')
Total pending approvals:        {{ $section['total'] ?? 0 }}
  * Expense claims:             {{ $section['expense_claims'] ?? 0 }}
  * Procurement requisitions:   {{ $section['procurement_requisitions'] ?? 0 }}
  * Leave requests:             {{ $section['leave_requests'] ?? 0 }}
  * Weekly plans:               {{ $section['weekly_plans'] ?? 0 }}
  * Business documents:         {{ $section['business_documents'] ?? 0 }}
  * Project scope changes:      {{ $section['project_scope_changes'] ?? 0 }}
@if(!empty($section['items']))
Items Awaiting Approval:
@foreach($section['items'] as $item)
  * [{{ strtoupper($item['category_label']) }}] {{ $item['title'] }} ({{ $item['reference'] }} · {{ $item['requester'] }} · {{ $item['meta'] }})
@endforeach
@endif
@endif
@empty
No report sections are enabled.
@endforelse
