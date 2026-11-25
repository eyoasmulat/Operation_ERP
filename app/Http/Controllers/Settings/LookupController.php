<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Lookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LookupController extends Controller
{
    public const TYPES = [
        'lead_sources' => [
            'label' => 'Lead Sources',
            'group' => 'crm',
            'has_behavioral_flags' => false,
            'table' => 'lead_sources',
        ],
        'lead_statuses' => [
            'label' => 'Lead Statuses',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal', 'is_converted'],
        ],
        'customer_account_statuses' => [
            'label' => 'Customer Account Statuses',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal'],
        ],
        'organization_types' => [
            'label' => 'Organization Types',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'industries' => [
            'label' => 'Industries',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'closed_lost_reasons' => [
            'label' => 'Closed Lost Reasons',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'product_types' => [
            'label' => 'Product Types',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'product_tiers' => [
            'label' => 'Product Tiers',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'activity_types' => [
            'label' => 'Activity Types',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['requires_due_date', 'requires_start_end', 'counts_as_lead_response'],
        ],
        'activity_statuses' => [
            'label' => 'Activity Statuses',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal'],
        ],
        'document_categories' => [
            'label' => 'Document Categories',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'priorities' => [
            'label' => 'Priorities',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'risk_categories' => [
            'label' => 'Risk Categories',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'ticket_kinds' => [
            'label' => 'Ticket Kinds',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'ticket_priorities' => [
            'label' => 'Ticket Priorities',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'ticket_severities' => [
            'label' => 'Ticket Severities',
            'group' => 'operations',
            'has_behavioral_flags' => false,
        ],
        'attendance_statuses' => [
            'label' => 'Attendance Statuses',
            'group' => 'hr',
            'has_behavioral_flags' => false,
        ],
        'commitment_statuses' => [
            'label' => 'Weekly Commitment Statuses',
            'group' => 'operations',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal'],
        ],
        'campaign_types' => [
            'label' => 'Campaign Types',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'campaign_statuses' => [
            'label' => 'Campaign Statuses',
            'group' => 'crm',
            'has_behavioral_flags' => true,
            'flags' => ['is_terminal'],
        ],
        'school_types' => [
            'label' => 'School Types',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
        'school_document_types' => [
            'label' => 'Required School Documents',
            'group' => 'crm',
            'has_behavioral_flags' => false,
        ],
    ];

    public const MODULE_CONTEXTS = [
        'lead_sources' => [
            'module' => 'crm',
            'entity' => 'leads',
            'title' => 'CRM · Leads',
            'nav' => [
                ['label' => 'All Leads', 'href' => '/crm/leads', 'exact' => true],
                ['label' => 'Lead Sources', 'href' => '/crm/leads/sources'],
                ['label' => 'Lead Statuses', 'href' => '/crm/leads/statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/leads'],
                ['label' => 'Leads', 'href' => '/crm/leads'],
                ['label' => 'Lead Sources'],
            ],
            'description' => 'Manage active lead source options and referral attribution channels.',
        ],
        'lead_statuses' => [
            'module' => 'crm',
            'entity' => 'leads',
            'title' => 'CRM · Leads',
            'nav' => [
                ['label' => 'All Leads', 'href' => '/crm/leads', 'exact' => true],
                ['label' => 'Lead Sources', 'href' => '/crm/leads/sources'],
                ['label' => 'Lead Statuses', 'href' => '/crm/leads/statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/leads'],
                ['label' => 'Leads', 'href' => '/crm/leads'],
                ['label' => 'Lead Statuses'],
            ],
            'description' => 'Manage lead qualification stages, terminal outcomes, and conversion triggers.',
        ],
        'organization_types' => [
            'module' => 'crm',
            'entity' => 'organizations',
            'title' => 'CRM · Organizations',
            'nav' => [
                ['label' => 'All Organizations', 'href' => '/crm/organizations', 'exact' => true],
                ['label' => 'Organization Types', 'href' => '/crm/organizations/types'],
                ['label' => 'Industries', 'href' => '/crm/organizations/industries'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/organizations'],
                ['label' => 'Organizations', 'href' => '/crm/organizations'],
                ['label' => 'Organization Types'],
            ],
            'description' => 'Configure legal and operational entity types for client organizations.',
        ],
        'industries' => [
            'module' => 'crm',
            'entity' => 'organizations',
            'title' => 'CRM · Organizations',
            'nav' => [
                ['label' => 'All Organizations', 'href' => '/crm/organizations', 'exact' => true],
                ['label' => 'Organization Types', 'href' => '/crm/organizations/types'],
                ['label' => 'Industries', 'href' => '/crm/organizations/industries'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/organizations'],
                ['label' => 'Organizations', 'href' => '/crm/organizations'],
                ['label' => 'Industries'],
            ],
            'description' => 'Business sector classifications for market segmentation and reporting.',
        ],
        'customer_account_statuses' => [
            'module' => 'crm',
            'entity' => 'customers',
            'title' => 'CRM · Customers',
            'nav' => [
                ['label' => 'All Customers', 'href' => '/crm/customers', 'exact' => true],
                ['label' => 'Account Statuses', 'href' => '/crm/customers/statuses'],
                ['label' => 'Document Categories', 'href' => '/crm/customers/document-categories'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/customers'],
                ['label' => 'Customers', 'href' => '/crm/customers'],
                ['label' => 'Account Statuses'],
            ],
            'description' => 'Lifecycle statuses for active and archived customer accounts.',
        ],
        'document_categories' => [
            'module' => 'crm',
            'entity' => 'customers',
            'title' => 'CRM · Customers',
            'nav' => [
                ['label' => 'All Customers', 'href' => '/crm/customers', 'exact' => true],
                ['label' => 'Account Statuses', 'href' => '/crm/customers/statuses'],
                ['label' => 'Document Categories', 'href' => '/crm/customers/document-categories'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/customers'],
                ['label' => 'Customers', 'href' => '/crm/customers'],
                ['label' => 'Document Categories'],
            ],
            'description' => 'Taxonomy for classifying customer-attached contracts, NDAs, and proposals.',
        ],
        'closed_lost_reasons' => [
            'module' => 'crm',
            'entity' => 'opportunities',
            'title' => 'CRM · Opportunities',
            'nav' => [
                ['label' => 'All Opportunities', 'href' => '/crm/opportunities', 'exact' => true],
                ['label' => 'Kanban Board', 'href' => '/crm/opportunities/board'],
                ['label' => 'Pipeline Stages', 'href' => '/crm/opportunities/stages'],
                ['label' => 'Closed Lost Reasons', 'href' => '/crm/opportunities/lost-reasons'],
                ['label' => 'Products Catalog', 'href' => '/crm/products'],
                ['label' => 'Product Types', 'href' => '/crm/products/types'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/opportunities'],
                ['label' => 'Opportunities', 'href' => '/crm/opportunities'],
                ['label' => 'Closed Lost Reasons'],
            ],
            'description' => 'Standardized loss reasons required when moving opportunities to Closed Lost.',
        ],
        'product_types' => [
            'module' => 'crm',
            'entity' => 'opportunities',
            'title' => 'CRM · Products Catalog',
            'nav' => [
                ['label' => 'All Opportunities', 'href' => '/crm/opportunities', 'exact' => true],
                ['label' => 'Kanban Board', 'href' => '/crm/opportunities/board'],
                ['label' => 'Pipeline Stages', 'href' => '/crm/opportunities/stages'],
                ['label' => 'Closed Lost Reasons', 'href' => '/crm/opportunities/lost-reasons'],
                ['label' => 'Products Catalog', 'href' => '/crm/products'],
                ['label' => 'Product Types', 'href' => '/crm/products/types'],
                ['label' => 'Product Tiers', 'href' => '/crm/products/tiers'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/opportunities'],
                ['label' => 'Products Catalog', 'href' => '/crm/products'],
                ['label' => 'Product Types'],
            ],
            'description' => 'Classifications for products, services, licenses, and subscriptions in the commercial catalog.',
        ],
        'product_tiers' => [
            'module' => 'crm',
            'entity' => 'opportunities',
            'title' => 'CRM · Product Tiers',
            'nav' => [
                ['label' => 'All Opportunities', 'href' => '/crm/opportunities', 'exact' => true],
                ['label' => 'Kanban Board', 'href' => '/crm/opportunities/board'],
                ['label' => 'Pipeline Stages', 'href' => '/crm/opportunities/stages'],
                ['label' => 'Closed Lost Reasons', 'href' => '/crm/opportunities/lost-reasons'],
                ['label' => 'Products Catalog', 'href' => '/crm/products'],
                ['label' => 'Product Types', 'href' => '/crm/products/types'],
                ['label' => 'Product Tiers', 'href' => '/crm/products/tiers'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/opportunities'],
                ['label' => 'Products Catalog', 'href' => '/crm/products'],
                ['label' => 'Product Tiers'],
            ],
            'description' => 'Dynamic product versions and pricing tiers (e.g. Normal, Pro, Premium, Enterprise) available when configuring products.',
        ],
        'activity_types' => [
            'module' => 'crm',
            'entity' => 'activities',
            'title' => 'CRM · Activities',
            'nav' => [
                ['label' => 'All Activities', 'href' => '/crm/activities', 'exact' => true],
                ['label' => 'Activity Types', 'href' => '/crm/activities/types'],
                ['label' => 'Activity Statuses', 'href' => '/crm/activities/statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/activities'],
                ['label' => 'Activities', 'href' => '/crm/activities'],
                ['label' => 'Activity Types'],
            ],
            'description' => 'Activity classifications, scheduling constraints, and lead first-response triggers.',
        ],
        'activity_statuses' => [
            'module' => 'crm',
            'entity' => 'activities',
            'title' => 'CRM · Activities',
            'nav' => [
                ['label' => 'All Activities', 'href' => '/crm/activities', 'exact' => true],
                ['label' => 'Activity Types', 'href' => '/crm/activities/types'],
                ['label' => 'Activity Statuses', 'href' => '/crm/activities/statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/activities'],
                ['label' => 'Activities', 'href' => '/crm/activities'],
                ['label' => 'Activity Statuses'],
            ],
            'description' => 'Execution states for tasks, calls, meetings, and follow-ups.',
        ],
        'campaign_types' => [
            'module' => 'crm',
            'entity' => 'campaigns',
            'title' => 'CRM · Marketing Campaigns',
            'nav' => [
                ['label' => 'All Campaigns', 'href' => '/crm/campaigns', 'exact' => true],
                ['label' => 'Audience Segments', 'href' => '/crm/segments'],
                ['label' => 'Campaign Types', 'href' => '/crm/campaigns/types'],
                ['label' => 'Campaign Statuses', 'href' => '/crm/campaigns/statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/campaigns'],
                ['label' => 'Campaigns', 'href' => '/crm/campaigns'],
                ['label' => 'Campaign Types'],
            ],
            'description' => 'Configure channels and tactical formats for marketing initiatives (e.g. Email, Paid Ads, Events).',
        ],
        'campaign_statuses' => [
            'module' => 'crm',
            'entity' => 'campaigns',
            'title' => 'CRM · Marketing Campaigns',
            'nav' => [
                ['label' => 'All Campaigns', 'href' => '/crm/campaigns', 'exact' => true],
                ['label' => 'Audience Segments', 'href' => '/crm/segments'],
                ['label' => 'Campaign Types', 'href' => '/crm/campaigns/types'],
                ['label' => 'Campaign Statuses', 'href' => '/crm/campaigns/statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/campaigns'],
                ['label' => 'Campaigns', 'href' => '/crm/campaigns'],
                ['label' => 'Campaign Statuses'],
            ],
            'description' => 'Manage operational lifecycle phases for campaigns (e.g. Draft, Planned, Active, Paused, Completed).',
        ],
        'priorities' => [
            'module' => 'operations',
            'entity' => 'tasks',
            'title' => 'Operations · Tasks & Projects',
            'nav' => [
                ['label' => 'All Tasks', 'href' => '/tasks', 'exact' => true],
                ['label' => 'Priorities', 'href' => '/tasks/priorities'],
            ],
            'breadcrumbs' => [
                ['label' => 'Operations', 'href' => '/tasks'],
                ['label' => 'Tasks', 'href' => '/tasks'],
                ['label' => 'Priorities'],
            ],
            'description' => 'Priority levels and badge tones used across tasks and project deliverables.',
        ],
        'risk_categories' => [
            'module' => 'operations',
            'entity' => 'projects',
            'title' => 'Operations · Projects',
            'nav' => [
                ['label' => 'All Projects', 'href' => '/projects', 'exact' => true],
                ['label' => 'Risk Categories', 'href' => '/projects/risk-categories'],
            ],
            'breadcrumbs' => [
                ['label' => 'Operations', 'href' => '/projects'],
                ['label' => 'Projects', 'href' => '/projects'],
                ['label' => 'Risk Categories'],
            ],
            'description' => 'Risk assessment and mitigation categories for project governance.',
        ],
        'ticket_kinds' => [
            'module' => 'operations',
            'entity' => 'tickets',
            'title' => 'Operations · Tickets',
            'nav' => [
                ['label' => 'All Tickets', 'href' => '/tickets', 'exact' => true],
                ['label' => 'Analytics', 'href' => '/tickets/analytics'],
                ['label' => 'Ticket Types', 'href' => '/tickets/types'],
                ['label' => 'Categories', 'href' => '/tickets/categories'],
                ['label' => 'Priorities', 'href' => '/tickets/priorities'],
                ['label' => 'Severities', 'href' => '/tickets/severities'],
                ['label' => 'Statuses', 'href' => '/tickets/statuses'],
                ['label' => 'Settings', 'href' => '/tickets/settings'],
            ],
            'breadcrumbs' => [
                ['label' => 'Operations', 'href' => '/tickets'],
                ['label' => 'Tickets', 'href' => '/tickets'],
                ['label' => 'Ticket Kinds'],
            ],
            'description' => 'Operational classification for issues, risks, blockers, and change requests.',
        ],
        'ticket_priorities' => [
            'module' => 'operations',
            'entity' => 'tickets',
            'title' => 'Operations · Tickets',
            'nav' => [
                ['label' => 'All Tickets', 'href' => '/tickets', 'exact' => true],
                ['label' => 'Analytics', 'href' => '/tickets/analytics'],
                ['label' => 'Ticket Types', 'href' => '/tickets/types'],
                ['label' => 'Categories', 'href' => '/tickets/categories'],
                ['label' => 'Priorities', 'href' => '/tickets/priorities'],
                ['label' => 'Severities', 'href' => '/tickets/severities'],
                ['label' => 'Statuses', 'href' => '/tickets/statuses'],
                ['label' => 'Settings', 'href' => '/tickets/settings'],
            ],
            'breadcrumbs' => [
                ['label' => 'Operations', 'href' => '/tickets'],
                ['label' => 'Tickets', 'href' => '/tickets'],
                ['label' => 'Priorities'],
            ],
            'description' => 'Urgency levels for ticket triage, SLA targets, and escalation rules.',
        ],
        'ticket_severities' => [
            'module' => 'operations',
            'entity' => 'tickets',
            'title' => 'Operations · Tickets',
            'nav' => [
                ['label' => 'All Tickets', 'href' => '/tickets', 'exact' => true],
                ['label' => 'Analytics', 'href' => '/tickets/analytics'],
                ['label' => 'Ticket Types', 'href' => '/tickets/types'],
                ['label' => 'Categories', 'href' => '/tickets/categories'],
                ['label' => 'Priorities', 'href' => '/tickets/priorities'],
                ['label' => 'Severities', 'href' => '/tickets/severities'],
                ['label' => 'Statuses', 'href' => '/tickets/statuses'],
                ['label' => 'Settings', 'href' => '/tickets/settings'],
            ],
            'breadcrumbs' => [
                ['label' => 'Operations', 'href' => '/tickets'],
                ['label' => 'Tickets', 'href' => '/tickets'],
                ['label' => 'Severities'],
            ],
            'description' => 'Business or technical impact levels for tickets.',
        ],
        'commitment_statuses' => [
            'module' => 'operations',
            'entity' => 'weekly-plans',
            'title' => 'Operations · Weekly Planning',
            'nav' => [
                ['label' => 'All plans', 'href' => '/weekly-plans', 'exact' => true],
                ['label' => 'My week', 'href' => '/weekly-plans/my-week'],
                ['label' => 'Awaiting review', 'href' => '/weekly-plans/review'],
                ['label' => 'Week rollup', 'href' => '/weekly-plans/rollup'],
                ['label' => 'Commitment statuses', 'href' => '/weekly-plans/commitment-statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'Operations', 'href' => '/weekly-plans'],
                ['label' => 'Weekly Planning', 'href' => '/weekly-plans'],
                ['label' => 'Commitment Statuses'],
            ],
            'description' => 'Execution and delivery states for individual weekly commitments.',
        ],
        'attendance_statuses' => [
            'module' => 'hr',
            'entity' => 'attendance',
            'title' => 'HR · Attendance',
            'nav' => [
                ['label' => 'Records', 'href' => '/attendance', 'exact' => true],
                ['label' => 'Correction requests', 'href' => '/attendance/corrections'],
                ['label' => 'Work schedules', 'href' => '/attendance/schedules'],
                ['label' => 'Attendance statuses', 'href' => '/attendance/statuses'],
            ],
            'breadcrumbs' => [
                ['label' => 'HR', 'href' => '/attendance'],
                ['label' => 'Attendance', 'href' => '/attendance'],
                ['label' => 'Attendance Statuses'],
            ],
            'description' => 'Daily attendance and punctuality statuses configured for work records.',
        ],
        'school_types' => [
            'module' => 'crm',
            'entity' => 'schools',
            'title' => 'CRM · Schools',
            'nav' => [
                ['label' => 'All Schools', 'href' => '/crm/schools', 'exact' => true],
                ['label' => 'Executive Dashboard', 'href' => '/crm/schools/dashboard'],
                ['label' => 'KYC Queue', 'href' => '/crm/schools/kyc'],
                ['label' => 'School Types', 'href' => '/crm/schools/types'],
                ['label' => 'Required Documents', 'href' => '/crm/schools/document-types'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/schools'],
                ['label' => 'Schools', 'href' => '/crm/schools'],
                ['label' => 'School Types'],
            ],
            'description' => 'Academic institution categories for school onboarding and reporting.',
        ],
        'school_document_types' => [
            'module' => 'crm',
            'entity' => 'schools',
            'title' => 'CRM · Schools',
            'nav' => [
                ['label' => 'All Schools', 'href' => '/crm/schools', 'exact' => true],
                ['label' => 'Executive Dashboard', 'href' => '/crm/schools/dashboard'],
                ['label' => 'KYC Queue', 'href' => '/crm/schools/kyc'],
                ['label' => 'School Types', 'href' => '/crm/schools/types'],
                ['label' => 'Required Documents', 'href' => '/crm/schools/document-types'],
            ],
            'breadcrumbs' => [
                ['label' => 'CRM', 'href' => '/crm/schools'],
                ['label' => 'Schools', 'href' => '/crm/schools'],
                ['label' => 'Required Documents'],
            ],
            'description' => 'Required KYC, legal, and bank/merchant onboarding documents for schools.',
        ],
    ];

    public function index(Request $request, ?string $type = null): Response
    {
        $type = $type ?: 'lead_sources';
        abort_unless(isset(self::TYPES[$type]), 404);

        $this->authorizeAccess($request, $type);

        $typeMeta = self::TYPES[$type];
        $moduleContext = self::MODULE_CONTEXTS[$type] ?? null;

        return Inertia::render('settings/lookups/index', [
            'type' => $type,
            'typeMeta' => $typeMeta,
            'moduleContext' => $moduleContext,
            'types' => collect(self::TYPES)->map(fn ($meta, $key) => [
                'key' => $key,
                'label' => $meta['label'],
                'group' => $meta['group'],
            ])->values(),
            'colorPalette' => Lookup::COLOR_PALETTE,
            'can' => [
                'manage' => $this->canManage($request, $type),
            ],
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $this->authorizeManage($request, $type);
        abort_unless(isset(self::TYPES[$type]), 404);

        $typeMeta = self::TYPES[$type];
        $isLeadSource = $type === 'lead_sources';

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string'],
            'color' => ['nullable', 'string', 'max:32'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_converted' => ['nullable', 'boolean'],
            'requires_due_date' => ['nullable', 'boolean'],
            'requires_start_end' => ['nullable', 'boolean'],
            'counts_as_lead_response' => ['nullable', 'boolean'],
        ]);

        $code = filled($data['code'] ?? null)
            ? Str::slug($data['code'], '_')
            : Str::slug($data['name'], '_');

        if (empty($code)) {
            $code = 'opt_'.uniqid();
        }

        $color = filled($data['color'] ?? null)
            ? $data['color']
            : Lookup::nextAvailableColor($type);

        if ($isLeadSource) {
            $existing = LeadSource::where('code', $code)->first();
            if ($existing) {
                throw ValidationException::withMessages([
                    'code' => "A lead source with code '{$code}' already exists.",
                ]);
            }

            $maxPosition = LeadSource::max('position') ?? -1;

            LeadSource::create([
                'name' => $data['name'],
                'code' => $code,
                'description' => $data['description'] ?? null,
                'color' => $color,
                'position' => $maxPosition + 1,
                'is_active' => true,
            ]);
        } else {
            $existing = Lookup::where('type', $type)->where('code', $code)->first();
            if ($existing) {
                throw ValidationException::withMessages([
                    'code' => "A lookup item with code '{$code}' already exists in this category.",
                ]);
            }

            $maxPosition = Lookup::where('type', $type)->max('position') ?? -1;

            Lookup::create([
                'type' => $type,
                'code' => $code,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'color' => $color,
                'position' => $maxPosition + 1,
                'is_active' => true,
                'is_terminal' => (bool) ($data['is_terminal'] ?? false),
                'is_converted' => (bool) ($data['is_converted'] ?? false),
                'requires_due_date' => (bool) ($data['requires_due_date'] ?? false),
                'requires_start_end' => (bool) ($data['requires_start_end'] ?? false),
                'counts_as_lead_response' => (bool) ($data['counts_as_lead_response'] ?? false),
            ]);

            Lookup::flushCache($type);
        }

        return back()->with('status', 'Lookup item created.');
    }

    public function update(Request $request, string $type, int|string $id): RedirectResponse
    {
        $this->authorizeManage($request, $type);
        abort_unless(isset(self::TYPES[$type]), 404);

        $typeMeta = self::TYPES[$type];
        $isLeadSource = $type === 'lead_sources';

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'color' => ['nullable', 'string', 'max:32'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_converted' => ['nullable', 'boolean'],
            'requires_due_date' => ['nullable', 'boolean'],
            'requires_start_end' => ['nullable', 'boolean'],
            'counts_as_lead_response' => ['nullable', 'boolean'],
        ]);

        if ($isLeadSource) {
            $item = LeadSource::findOrFail($id);
            $item->update(array_filter([
                'name' => $data['name'] ?? null,
                'description' => array_key_exists('description', $data) ? $data['description'] : null,
                'color' => $data['color'] ?? null,
            ], fn ($v) => $v !== null));
        } else {
            $item = Lookup::where('type', $type)->findOrFail($id);
            $item->update(array_filter([
                'name' => $data['name'] ?? null,
                'description' => array_key_exists('description', $data) ? $data['description'] : null,
                'color' => $data['color'] ?? null,
                'is_terminal' => array_key_exists('is_terminal', $data) ? (bool) $data['is_terminal'] : null,
                'is_converted' => array_key_exists('is_converted', $data) ? (bool) $data['is_converted'] : null,
                'requires_due_date' => array_key_exists('requires_due_date', $data) ? (bool) $data['requires_due_date'] : null,
                'requires_start_end' => array_key_exists('requires_start_end', $data) ? (bool) $data['requires_start_end'] : null,
                'counts_as_lead_response' => array_key_exists('counts_as_lead_response', $data) ? (bool) $data['counts_as_lead_response'] : null,
            ], fn ($v) => $v !== null));

            Lookup::flushCache($type);
        }

        return back()->with('status', 'Lookup item updated.');
    }

    public function reorder(Request $request, string $type): RedirectResponse
    {
        $this->authorizeManage($request, $type);
        abort_unless(isset(self::TYPES[$type]), 404);

        if (! $request->has('ordered_ids') && $request->has('ids')) {
            $request->merge(['ordered_ids' => $request->input('ids')]);
        }

        $data = $request->validate([
            'ordered_ids' => ['required', 'array'],
            'ordered_ids.*' => ['integer'],
        ]);

        $isLeadSource = $type === 'lead_sources';

        DB::transaction(function () use ($isLeadSource, $type, $data) {
            foreach ($data['ordered_ids'] as $position => $id) {
                if ($isLeadSource) {
                    LeadSource::where('id', $id)->update(['position' => $position]);
                } else {
                    Lookup::where('type', $type)->where('id', $id)->update(['position' => $position]);
                }
            }
        });

        if (! $isLeadSource) {
            Lookup::flushCache($type);
        }

        return back()->with('status', 'Order saved.');
    }

    public function toggle(Request $request, string $type, int|string $id): RedirectResponse
    {
        $this->authorizeManage($request, $type);
        abort_unless(isset(self::TYPES[$type]), 404);

        $isLeadSource = $type === 'lead_sources';

        if ($isLeadSource) {
            $item = LeadSource::findOrFail($id);
            $item->is_active = ! $item->is_active;
            $item->save();
        } else {
            $item = Lookup::where('type', $type)->findOrFail($id);
            $item->is_active = ! $item->is_active;
            $item->save();

            Lookup::flushCache($type);
        }

        return back()->with('status', 'Item active state updated.');
    }

    public function destroy(Request $request, string $type, int|string $id): RedirectResponse
    {
        $this->authorizeManage($request, $type);
        abort_unless(isset(self::TYPES[$type]), 404);

        $isLeadSource = $type === 'lead_sources';

        if ($isLeadSource) {
            $item = LeadSource::findOrFail($id);

            $usedCount = Lead::where('source_id', $item->id)->count();
            if ($usedCount > 0) {
                throw ValidationException::withMessages([
                    'lead_source' => "Cannot delete lead source '{$item->name}' because {$usedCount} lead(s) reference it. Deactivate it instead.",
                ]);
            }

            $item->delete();
        } else {
            $item = Lookup::where('type', $type)->findOrFail($id);
            $item->delete();
            Lookup::flushCache($type);
        }

        return back()->with('status', 'Item deleted.');
    }

    private function authorizeAccess(Request $request, string $type): void
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        if ($user->can('crm_settings.manage') || $user->can('system_settings.update') || $user->can('workflow.manage')) {
            return;
        }

        $allowed = match ($type) {
            'lead_sources', 'lead_statuses' => $user->can('crm_leads.manage_settings'),
            'organization_types', 'industries' => $user->can('crm_organizations.manage_settings'),
            'customer_account_statuses', 'document_categories', 'school_types', 'school_document_types' => $user->can('crm_customers.manage_settings') || $user->can('crm_customers.update'),
            'closed_lost_reasons', 'product_types', 'product_tiers' => $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.view') || $user->can('crm_opportunities.view'),
            'campaign_types', 'campaign_statuses' => $user->can('crm_campaigns.manage_settings'),
            'activity_types', 'activity_statuses' => $user->can('crm_activities.manage_settings'),
            'priorities' => $user->can('tasks.manage_settings') || $user->can('tasks.manage') || $user->can('projects.manage'),
            'risk_categories' => $user->can('projects.manage_settings') || $user->can('projects.manage_risks') || $user->can('projects.manage'),
            'ticket_kinds', 'ticket_priorities', 'ticket_severities' => $user->can('tickets.manage_settings') || $user->can('tickets.manage_types') || $user->can('tickets.create'),
            'commitment_statuses' => $user->can('weekly_plans.manage_settings') || $user->can('weekly_plans.manage'),
            'attendance_statuses' => $user->can('attendance.manage_settings') || $user->can('attendance.manage'),
            default => false,
        };

        if ($allowed) {
            return;
        }

        abort(403);
    }

    private function canManage(Request $request, string $type): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        if ($user->can('crm_settings.manage') || $user->can('system_settings.update') || $user->can('workflow.manage')) {
            return true;
        }

        return match ($type) {
            'lead_sources', 'lead_statuses' => $user->can('crm_leads.manage_settings'),
            'organization_types', 'industries' => $user->can('crm_organizations.manage_settings'),
            'customer_account_statuses', 'document_categories', 'school_types', 'school_document_types' => $user->can('crm_customers.manage_settings') || $user->can('crm_customers.update'),
            'closed_lost_reasons', 'product_types', 'product_tiers' => $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.view') || $user->can('crm_opportunities.view'),
            'campaign_types', 'campaign_statuses' => $user->can('crm_campaigns.manage_settings'),
            'activity_types', 'activity_statuses' => $user->can('crm_activities.manage_settings'),
            'priorities' => $user->can('tasks.manage_settings') || $user->can('tasks.manage'),
            'risk_categories' => $user->can('projects.manage_settings') || $user->can('projects.manage_risks') || $user->can('projects.manage'),
            'ticket_kinds', 'ticket_priorities', 'ticket_severities' => $user->can('tickets.manage_settings') || $user->can('tickets.manage_types'),
            'commitment_statuses' => $user->can('weekly_plans.manage_settings') || $user->can('weekly_plans.manage'),
            'attendance_statuses' => $user->can('attendance.manage_settings') || $user->can('attendance.manage'),
            default => false,
        };
    }

    private function authorizeManage(Request $request, string $type): void
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        if ($user->can('crm_settings.manage') || $user->can('system_settings.update') || $user->can('workflow.manage')) {
            return;
        }

        $allowed = match ($type) {
            'lead_sources', 'lead_statuses' => $user->can('crm_leads.manage_settings'),
            'organization_types', 'industries' => $user->can('crm_organizations.manage_settings'),
            'customer_account_statuses', 'document_categories', 'school_types', 'school_document_types' => $user->can('crm_customers.manage_settings') || $user->can('crm_customers.update'),
            'closed_lost_reasons', 'product_types', 'product_tiers' => $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.view') || $user->can('crm_opportunities.view'),
            'campaign_types', 'campaign_statuses' => $user->can('crm_campaigns.manage_settings'),
            'activity_types', 'activity_statuses' => $user->can('crm_activities.manage_settings'),
            'priorities' => $user->can('tasks.manage_settings') || $user->can('tasks.manage'),
            'risk_categories' => $user->can('projects.manage_settings') || $user->can('projects.manage_risks') || $user->can('projects.manage'),
            'ticket_kinds', 'ticket_priorities', 'ticket_severities' => $user->can('tickets.manage_settings') || $user->can('tickets.manage_types'),
            'commitment_statuses' => $user->can('weekly_plans.manage_settings') || $user->can('weekly_plans.manage'),
            'attendance_statuses' => $user->can('attendance.manage_settings') || $user->can('attendance.manage'),
            default => false,
        };

        if ($allowed) {
            return;
        }

        abort(403);
    }
}
