<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\AttendanceRecord;
use App\Models\BusinessDocument;
use App\Models\Contact;
use App\Models\ContractedService;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldOption;
use App\Models\CustomFieldValue;
use App\Models\EmployeeProfile;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Lookup;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingAgendaItem;
use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\OpportunityStageHistory;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceCycle;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\PipelineStage;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectMilestone;
use App\Models\ProjectRisk;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Models\WorkSchedule;
use App\Services\IdSequenceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;

class CrmDemoDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $ids = app(IdSequenceService::class);
            $now = now();

            // -----------------------------------------------------------------
            // 1. Roles, Permissions, Organizational Units & Host Users
            // -----------------------------------------------------------------
            $allPermissions = Permission::query()->pluck('name')->all();

            $adminRole = Role::query()->updateOrCreate(
                ['name' => 'Company Administrator', 'guard_name' => 'web'],
                ['description' => 'Full access across ERP and CRM modules', 'is_active' => true, 'data_scope' => 'all']
            );
            $adminRole->syncPermissions($allPermissions);

            $salesManagerRole = Role::query()->updateOrCreate(
                ['name' => 'Sales Manager', 'guard_name' => 'web'],
                ['description' => 'Manages CRM pipeline, forecasts, team leads, and conversions', 'is_active' => true, 'data_scope' => 'all']
            );
            $salesManagerRole->syncPermissions(array_values(array_filter(
                $allPermissions,
                fn (string $p) => str_starts_with($p, 'crm_') || str_starts_with($p, 'projects.') || str_starts_with($p, 'tasks.') || str_starts_with($p, 'meetings.') || str_starts_with($p, 'tickets.') || str_starts_with($p, 'reports.')
            )));

            $aeRole = Role::query()->updateOrCreate(
                ['name' => 'Account Executive', 'guard_name' => 'web'],
                ['description' => 'Manages opportunities, accounts, and customer relationships', 'is_active' => true, 'data_scope' => 'unit']
            );
            $aeRole->syncPermissions(array_values(array_filter(
                $allPermissions,
                fn (string $p) => (str_starts_with($p, 'crm_') && ! str_starts_with($p, 'crm_settings.')) || str_starts_with($p, 'tasks.') || str_starts_with($p, 'meetings.') || str_starts_with($p, 'tickets.view') || str_starts_with($p, 'tickets.create')
            )));

            $sdrRole = Role::query()->updateOrCreate(
                ['name' => 'Sales Development Representative', 'guard_name' => 'web'],
                ['description' => 'Captures, responds to, and qualifies inbound/outbound leads', 'is_active' => true, 'data_scope' => 'unit']
            );
            $sdrRole->syncPermissions(array_values(array_filter(
                $allPermissions,
                fn (string $p) => str_starts_with($p, 'crm_leads.') || str_starts_with($p, 'crm_activities.') || str_starts_with($p, 'crm_contacts.') || str_starts_with($p, 'crm_organizations.view')
            )));

            $supportRole = Role::query()->updateOrCreate(
                ['name' => 'Customer Support Specialist', 'guard_name' => 'web'],
                ['description' => 'Handles customer support tickets, SLAs, and delivery follow-ups', 'is_active' => true, 'data_scope' => 'all']
            );
            $supportRole->syncPermissions(array_values(array_filter(
                $allPermissions,
                fn (string $p) => str_starts_with($p, 'tickets.') || str_starts_with($p, 'crm_customers.') || str_starts_with($p, 'crm_contacts.view') || str_starts_with($p, 'crm_organizations.view') || str_starts_with($p, 'crm_activities.') || str_starts_with($p, 'projects.view') || str_starts_with($p, 'tasks.')
            )));

            // Organizational Units
            $execUnit = OrganizationalUnit::query()->updateOrCreate(
                ['code' => 'EXEC'],
                ['name' => 'Executive Leadership', 'type' => 'division', 'is_active' => true, 'starts_on' => $now->copy()->subYears(2)->toDateString()]
            );
            $salesUnit = OrganizationalUnit::query()->updateOrCreate(
                ['code' => 'REV-SLS'],
                ['parent_id' => $execUnit->id, 'name' => 'Revenue & Commercial Sales', 'type' => 'department', 'is_active' => true, 'starts_on' => $now->copy()->subYears(2)->toDateString()]
            );
            $supportUnit = OrganizationalUnit::query()->updateOrCreate(
                ['code' => 'CUS-OPS'],
                ['parent_id' => $execUnit->id, 'name' => 'Customer Success & Support', 'type' => 'department', 'is_active' => true, 'starts_on' => $now->copy()->subYears(2)->toDateString()]
            );
            $deliveryUnit = OrganizationalUnit::query()->updateOrCreate(
                ['code' => 'ENG-DEL'],
                ['parent_id' => $execUnit->id, 'name' => 'Engineering & Delivery', 'type' => 'department', 'is_active' => true, 'starts_on' => $now->copy()->subYears(2)->toDateString()]
            );

            $defaultPassword = Hash::make('password');

            // Ensure default test@example.com has full admin role & employee profile
            $testUser = User::query()->updateOrCreate(
                ['email' => 'test@example.com'],
                ['name' => 'Alex Morgan (Admin)', 'password' => $defaultPassword, 'email_verified_at' => $now]
            );
            $testUser->syncRoles([$adminRole]);

            $userSpecs = [
                'director' => [
                    'name' => 'Elena Rostova',
                    'email' => 'elena.rostova@operation-erp.test',
                    'title' => 'VP of Revenue & Sales Director',
                    'unit' => $salesUnit,
                    'role' => $salesManagerRole,
                    'skills' => ['Enterprise Sales', 'Forecasting', 'Contract Negotiation', 'Revenue Operations'],
                    'start' => $now->copy()->subMonths(24),
                ],
                'ae1' => [
                    'name' => 'Marcus Vance',
                    'email' => 'marcus.vance@operation-erp.test',
                    'title' => 'Senior Account Executive',
                    'unit' => $salesUnit,
                    'role' => $aeRole,
                    'skills' => ['B2B SaaS', 'ERP Consulting', 'Solution Architecture'],
                    'start' => $now->copy()->subMonths(18),
                ],
                'ae2' => [
                    'name' => 'Hannah Abbott',
                    'email' => 'hannah.abbott@operation-erp.test',
                    'title' => 'Enterprise Account Executive',
                    'unit' => $salesUnit,
                    'role' => $aeRole,
                    'skills' => ['Healthcare IT', 'Logistics ERP', 'Account Expansion'],
                    'start' => $now->copy()->subMonths(14),
                ],
                'sdr' => [
                    'name' => 'Devon Brooks',
                    'email' => 'devon.brooks@operation-erp.test',
                    'title' => 'Business Development Representative',
                    'unit' => $salesUnit,
                    'role' => $sdrRole,
                    'skills' => ['Outbound Prospecting', 'Lead Qualification', 'Discovery Calls'],
                    'start' => $now->copy()->subMonths(9),
                ],
                'support' => [
                    'name' => 'Nadia Karim',
                    'email' => 'nadia.karim@operation-erp.test',
                    'title' => 'Lead Customer Support & Delivery Specialist',
                    'unit' => $supportUnit,
                    'role' => $supportRole,
                    'skills' => ['SLA Management', 'ERP Implementation', 'Incident Resolution'],
                    'start' => $now->copy()->subMonths(16),
                ],
            ];

            /** @var array<string, User> $users */
            $users = ['admin' => $testUser];
            /** @var array<string, EmployeeProfile> $profiles */
            $profiles = [];

            $adminProfile = EmployeeProfile::query()->updateOrCreate(
                ['user_id' => $testUser->id],
                [
                    'employee_number' => EmployeeProfile::query()->where('user_id', $testUser->id)->value('employee_number') ?? $ids->next('employee'),
                    'full_name' => $testUser->name,
                    'work_email' => $testUser->email,
                    'job_title' => 'Chief Operating Officer',
                    'employment_status' => 'active',
                    'organizational_unit_id' => $execUnit->id,
                    'phone' => '+1-555-0100',
                    'start_date' => $now->copy()->subMonths(30)->toDateString(),
                    'skills' => 'Executive Operations, ERP Governance, Strategic Planning',
                ]
            );
            $profiles['admin'] = $adminProfile;

            $phoneIndex = 101;
            foreach ($userSpecs as $key => $spec) {
                $user = User::query()->updateOrCreate(
                    ['email' => $spec['email']],
                    ['name' => $spec['name'], 'password' => $defaultPassword, 'email_verified_at' => $now]
                );
                $user->syncRoles([$spec['role'], $adminRole]);
                $users[$key] = $user;

                $profiles[$key] = EmployeeProfile::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'employee_number' => EmployeeProfile::query()->where('user_id', $user->id)->value('employee_number') ?? $ids->next('employee'),
                        'full_name' => $spec['name'],
                        'work_email' => $spec['email'],
                        'job_title' => $spec['title'],
                        'employment_status' => 'active',
                        'organizational_unit_id' => $spec['unit']->id,
                        'reporting_manager_id' => $key === 'director' ? $adminProfile->id : ($profiles['director']->id ?? $adminProfile->id),
                        'phone' => '+1-555-0'.$phoneIndex++,
                        'start_date' => $spec['start']->toDateString(),
                        'skills' => implode(', ', $spec['skills']),
                    ]
                );
            }

            $execUnit->update(['lead_employee_profile_id' => $profiles['admin']->id]);
            $salesUnit->update(['lead_employee_profile_id' => $profiles['director']->id]);
            $supportUnit->update(['lead_employee_profile_id' => $profiles['support']->id]);
            $deliveryUnit->update(['lead_employee_profile_id' => $profiles['ae1']->id]);

            // -----------------------------------------------------------------
            // 2. Host Products & Custom Field Definitions
            // -----------------------------------------------------------------
            $productSpecs = [
                ['sku' => 'SVC-IMPL', 'name' => 'ERP Implementation & Onboarding', 'unit_price' => 15000.00, 'currency' => 'USD', 'unit' => 'project', 'description' => 'Full-lifecycle ERP configuration, workflow mapping, and team training.'],
                ['sku' => 'SVC-SUP', 'name' => 'Enterprise Support & SLA Retainer', 'unit_price' => 1800.00, 'currency' => 'USD', 'unit' => 'month', 'description' => '24/7 priority incident response, dedicated CSM, and quarterly reviews.'],
                ['sku' => 'LIC-ENT', 'name' => 'Operation ERP Enterprise Suite License', 'unit_price' => 24000.00, 'currency' => 'USD', 'unit' => 'year', 'description' => 'Annual multi-department license including CRM, Projects, HR, and Analytics.'],
                ['sku' => 'SVC-MIG', 'name' => 'Legacy Data Migration & Cleansing', 'unit_price' => 6500.00, 'currency' => 'USD', 'unit' => 'package', 'description' => 'Automated ETL pipelines and relational validation from legacy systems.'],
                ['sku' => 'LIC-PRO', 'name' => 'CRM & Pipeline Growth Pack', 'unit_price' => 4800.00, 'currency' => 'USD', 'unit' => 'year', 'description' => 'Focused commercial CRM package for small-to-midsize revenue teams.'],
                ['sku' => 'SVC-INT', 'name' => 'Custom API & Webhook Integration', 'unit_price' => 8500.00, 'currency' => 'USD', 'unit' => 'project', 'description' => 'Bespoke bi-directional integration with accounting and logistics platforms.'],
            ];

            /** @var array<string, Product> $products */
            $products = [];
            foreach ($productSpecs as $p) {
                $products[$p['sku']] = Product::query()->updateOrCreate(
                    ['sku' => $p['sku']],
                    [
                        'name' => $p['name'],
                        'description' => $p['description'],
                        'unit_price' => $p['unit_price'],
                        'currency' => $p['currency'],
                        'is_active' => true,
                    ]
                );
            }

            $tierField = CustomFieldDefinition::query()->updateOrCreate(
                ['entity_type' => 'organization', 'key' => 'account_tier'],
                ['name' => 'Strategic Account Tier', 'field_type' => 'select', 'is_required' => false, 'is_active' => true, 'sort_order' => 1]
            );
            foreach (['Tier 1 - Enterprise', 'Tier 2 - Mid-Market', 'Tier 3 - Commercial'] as $idx => $label) {
                CustomFieldOption::query()->updateOrCreate(
                    ['definition_id' => $tierField->id, 'value' => $label],
                    ['label' => $label, 'sort_order' => $idx + 1, 'is_active' => true]
                );
            }

            $budgetField = CustomFieldDefinition::query()->updateOrCreate(
                ['entity_type' => 'lead', 'key' => 'estimated_budget_usd'],
                ['name' => 'Estimated Annual Budget (USD)', 'field_type' => 'number', 'is_required' => false, 'is_active' => true, 'sort_order' => 1]
            );

            // -----------------------------------------------------------------
            // 3. Lookups, Stages & Lead Sources Map
            // -----------------------------------------------------------------
            $industries = Lookup::query()->where('type', 'industries')->pluck('id', 'code');
            $industryNames = Lookup::query()->where('type', 'industries')->pluck('name', 'code');
            $orgTypes = Lookup::query()->where('type', 'organization_types')->pluck('id', 'code');
            $lostReasons = Lookup::query()->where('type', 'closed_lost_reasons')->pluck('id', 'code');
            $docCategories = Lookup::query()->where('type', 'document_categories')->pluck('id', 'code');
            $stages = PipelineStage::query()->pluck('id', 'slug');
            $sources = LeadSource::query()->pluck('id', 'name');

            // -----------------------------------------------------------------
            // 4. Organizations (8 B2B Companies)
            //    - 4 Converted Paying B2B Clients (org1..org4)
            //    - 2 Active Negotiation Prospects (org5..org6)
            //    - 2 Directory Partners / Vendors (org7..org8)
            // -----------------------------------------------------------------
            $orgSpecs = [
                'org1' => ['name' => 'Apex Cloud Technologies', 'email' => 'contact@apexcloud.io', 'phone' => '+1-415-890-2100', 'website' => 'https://apexcloud.io', 'industry_code' => 'technology', 'type_code' => 'corporation', 'city' => 'San Francisco', 'country' => 'United States', 'address' => '450 Mission St, Suite 1200', 'owner' => $users['ae1'], 'tier' => 'Tier 1 - Enterprise', 'notes' => 'Flagship enterprise SaaS client running multi-department ERP and CRM workflows.'],
                'org2' => ['name' => 'Meridian Health Systems', 'email' => 'procurement@meridianhealth.org', 'phone' => '+1-617-442-8800', 'website' => 'https://meridianhealth.org', 'industry_code' => 'healthcare', 'type_code' => 'corporation', 'city' => 'Boston', 'country' => 'United States', 'address' => '210 Boylston Ave', 'owner' => $users['ae2'], 'tier' => 'Tier 1 - Enterprise', 'notes' => 'Regional hospital and clinic network with strict SLA and compliance requirements.'],
                'org3' => ['name' => 'Vanguard Global Logistics', 'email' => 'ops@vanguardlogistics.com', 'phone' => '+1-312-775-1900', 'website' => 'https://vanguardlogistics.com', 'industry_code' => 'logistics', 'type_code' => 'corporation', 'city' => 'Chicago', 'country' => 'United States', 'address' => '800 W Fulton Market', 'owner' => $users['ae1'], 'tier' => 'Tier 2 - Mid-Market', 'notes' => 'Freight forwarding and supply-chain operator utilizing project & fleet tracking.'],
                'org4' => ['name' => 'Ironforge Precision Manufacturing', 'email' => 'info@ironforgemfg.com', 'phone' => '+1-313-510-4400', 'website' => 'https://ironforgemfg.com', 'industry_code' => 'manufacturing', 'type_code' => 'sme', 'city' => 'Detroit', 'country' => 'United States', 'address' => '1420 Industrial Pkwy', 'owner' => $users['ae2'], 'tier' => 'Tier 2 - Mid-Market', 'notes' => 'Precision industrial components manufacturer onboarded in Q3.'],
                'org5' => ['name' => 'Luminary Retail Group', 'email' => 'digital@luminaryretail.com', 'phone' => '+1-212-630-9900', 'website' => 'https://luminaryretail.com', 'industry_code' => 'retail', 'type_code' => 'corporation', 'city' => 'New York', 'country' => 'United States', 'address' => '350 Fifth Ave, Floor 22', 'owner' => $users['ae1'], 'tier' => 'Tier 1 - Enterprise', 'notes' => 'Omnichannel retail brand currently in final contract negotiation for ERP rollout.'],
                'org6' => ['name' => 'Stratos Financial Advisors', 'email' => 'it-ops@stratosfinance.com', 'phone' => '+1-704-398-7200', 'website' => 'https://stratosfinance.com', 'industry_code' => 'finance', 'type_code' => 'sme', 'city' => 'Charlotte', 'country' => 'United States', 'address' => '100 N Tryon St', 'owner' => $users['ae2'], 'tier' => 'Tier 2 - Mid-Market', 'notes' => 'Wealth management firm evaluating CRM and document compliance modules.'],
                'org7' => ['name' => 'Nexus Systems Integrators', 'email' => 'alliances@nexussi.com', 'phone' => '+1-512-901-3300', 'website' => 'https://nexussi.com', 'industry_code' => 'technology', 'type_code' => 'partner', 'city' => 'Austin', 'country' => 'United States', 'address' => '600 Congress Ave', 'owner' => $users['director'], 'tier' => 'Tier 2 - Mid-Market', 'notes' => 'Certified implementation and referral channel partner.'],
                'org8' => ['name' => 'Atlas Urban Construction', 'email' => 'bids@atlasconstruction.com', 'phone' => '+1-303-554-6100', 'website' => 'https://atlasconstruction.com', 'industry_code' => 'construction', 'type_code' => 'sme', 'city' => 'Denver', 'country' => 'United States', 'address' => '1700 Lincoln St', 'owner' => $users['ae1'], 'tier' => 'Tier 3 - Commercial', 'notes' => 'Commercial construction firm; previous Q2 opportunity closed lost due to budget freeze.'],
            ];

            /** @var array<string, Organization> $orgs */
            $orgs = [];
            foreach ($orgSpecs as $key => $spec) {
                $existingNumber = Organization::withTrashed()->where('name', $spec['name'])->value('number');
                $org = Organization::withTrashed()->updateOrCreate(
                    ['name' => $spec['name']],
                    [
                        'number' => $existingNumber ?? $ids->next('crm_organization'),
                        'email' => $spec['email'],
                        'phone' => $spec['phone'],
                        'website' => $spec['website'],
                        'industry' => $industryNames[$spec['industry_code']] ?? 'Technology',
                        'industry_id' => $industries[$spec['industry_code']] ?? null,
                        'organization_type_id' => $orgTypes[$spec['type_code']] ?? null,
                        'city' => $spec['city'],
                        'country' => $spec['country'],
                        'address' => $spec['address'],
                        'notes' => $spec['notes'],
                        'owner_id' => $spec['owner']->id,
                        'deleted_at' => null,
                    ]
                );
                $orgs[$key] = $org;

                CustomFieldValue::query()->updateOrCreate(
                    ['definition_id' => $tierField->id, 'entity_type' => 'organization', 'entity_id' => $org->id],
                    ['value_text' => $spec['tier']]
                );
            }

            // -----------------------------------------------------------------
            // 5. Contacts (18 Total: 14 across the 8 Organizations + 4 Standalone)
            // -----------------------------------------------------------------
            $contactSpecs = [
                // Org 1 (Apex Cloud) - 2 contacts
                'c_org1_primary' => ['org' => $orgs['org1'], 'first' => 'Victor', 'last' => 'Sterling', 'email' => 'v.sterling@apexcloud.io', 'phone' => '+1-415-890-2101', 'title' => 'Chief Technology Officer', 'owner' => $users['ae1'], 'notes' => 'Primary executive sponsor and technical decision maker.'],
                'c_org1_sec' => ['org' => $orgs['org1'], 'first' => 'Maya', 'last' => 'Lin', 'email' => 'm.lin@apexcloud.io', 'phone' => '+1-415-890-2102', 'title' => 'VP of Finance & Procurement', 'owner' => $users['ae1'], 'notes' => 'Handles license renewals and invoicing sign-off.'],
                // Org 2 (Meridian Health) - 2 contacts
                'c_org2_primary' => ['org' => $orgs['org2'], 'first' => 'Dr. Arthur', 'last' => 'Pendelton', 'email' => 'a.pendelton@meridianhealth.org', 'phone' => '+1-617-442-8801', 'title' => 'Chief Information Officer', 'owner' => $users['ae2'], 'notes' => 'Primary stakeholder for clinical operations ERP rollout.'],
                'c_org2_sec' => ['org' => $orgs['org2'], 'first' => 'Simone', 'last' => 'Rousseau', 'email' => 's.rousseau@meridianhealth.org', 'phone' => '+1-617-442-8802', 'title' => 'Director of Vendor Operations', 'owner' => $users['ae2'], 'notes' => 'Coordinates weekly implementation checkpoints.'],
                // Org 3 (Vanguard Logistics) - 2 contacts
                'c_org3_primary' => ['org' => $orgs['org3'], 'first' => 'Carlos', 'last' => 'Mendoza', 'email' => 'c.mendoza@vanguardlogistics.com', 'phone' => '+1-312-775-1901', 'title' => 'VP of Supply Chain Operations', 'owner' => $users['ae1'], 'notes' => 'Primary operational champion for Vanguard Logistics.'],
                'c_org3_sec' => ['org' => $orgs['org3'], 'first' => 'Tanya', 'last' => 'Kowalski', 'email' => 't.kowalski@vanguardlogistics.com', 'phone' => '+1-312-775-1902', 'title' => 'IT Systems Manager', 'owner' => $users['ae1'], 'notes' => 'Point of contact for API integrations and SSO.'],
                // Org 4 (Ironforge Mfg) - 2 contacts
                'c_org4_primary' => ['org' => $orgs['org4'], 'first' => 'Gregory', 'last' => 'Holt', 'email' => 'g.holt@ironforgemfg.com', 'phone' => '+1-313-510-4401', 'title' => 'Plant Operations Director', 'owner' => $users['ae2'], 'notes' => 'Primary contact overseeing plant floor ERP adoption.'],
                'c_org4_sec' => ['org' => $orgs['org4'], 'first' => 'Rebecca', 'last' => 'Shaw', 'email' => 'r.shaw@ironforgemfg.com', 'phone' => '+1-313-510-4402', 'title' => 'Controller', 'owner' => $users['ae2'], 'notes' => 'Reviews billing milestones and annual maintenance contracts.'],
                // Org 5 (Luminary Retail - Active Negotiation) - 2 contacts
                'c_org5_primary' => ['org' => $orgs['org5'], 'first' => 'Olivia', 'last' => 'Chen', 'email' => 'o.chen@luminaryretail.com', 'phone' => '+1-212-630-9901', 'title' => 'SVP of Digital Transformation', 'owner' => $users['ae1'], 'notes' => 'Primary buyer leading the Q4 ERP vendor selection.'],
                'c_org5_sec' => ['org' => $orgs['org5'], 'first' => 'Julian', 'last' => 'Mercer', 'email' => 'j.mercer@luminaryretail.com', 'phone' => '+1-212-630-9902', 'title' => 'Lead Enterprise Architect', 'owner' => $users['ae1'], 'notes' => 'Completed technical security review.'],
                // Org 6 (Stratos Financial - Active Proposal) - 2 contacts
                'c_org6_primary' => ['org' => $orgs['org6'], 'first' => 'Raymond', 'last' => 'Cross', 'email' => 'r.cross@stratosfinance.com', 'phone' => '+1-704-398-7201', 'title' => 'Managing Partner', 'owner' => $users['ae2'], 'notes' => 'Primary decision maker for CRM & compliance suite.'],
                'c_org6_sec' => ['org' => $orgs['org6'], 'first' => 'p.patel@stratosfinance.com', 'last' => 'Patel', 'email' => 'p.patel@stratosfinance.com', 'phone' => '+1-704-398-7202', 'title' => 'Chief Compliance Officer', 'owner' => $users['ae2'], 'notes' => 'Evaluating audit log and permission controls.'],
                // Org 7 (Nexus SI - Partner) - 1 contact
                'c_org7_primary' => ['org' => $orgs['org7'], 'first' => 'Derek', 'last' => 'Thorne', 'email' => 'd.thorne@nexussi.com', 'phone' => '+1-512-901-3301', 'title' => 'Head of Strategic Alliances', 'owner' => $users['director'], 'notes' => 'Primary partner manager referring enterprise leads.'],
                // Org 8 (Atlas Construction) - 1 contact
                'c_org8_primary' => ['org' => $orgs['org8'], 'first' => 'Frank', 'last' => 'Castellano', 'email' => 'f.castellano@atlasconstruction.com', 'phone' => '+1-303-554-6101', 'title' => 'VP of Field Operations', 'owner' => $users['ae1'], 'notes' => 'Interested in revisiting ERP deployment in next fiscal year.'],
                // 4 Standalone Individual Contacts (organization_id = null)
                'c_ind1' => ['org' => null, 'first' => 'Sophia', 'last' => 'Laurent', 'email' => 'sophia@laurent-advisory.io', 'phone' => '+1-310-650-4110', 'title' => 'Independent Executive Consultant', 'owner' => $users['ae1'], 'notes' => 'Standalone individual client subscribing to Growth Pack & advisory tools.'],
                'c_ind2' => ['org' => null, 'first' => 'Liam', 'last' => 'O\'Connor', 'email' => 'liam@oconnor-architects.net', 'phone' => '+1-206-412-9080', 'title' => 'Principal Architect (Sole Proprietor)', 'owner' => $users['ae2'], 'notes' => 'Individual customer using project & deliverable tracking for boutique studio.'],
                'c_ind3' => ['org' => null, 'first' => 'Amira', 'last' => 'Haddad', 'email' => 'amira@haddadlegal.org', 'phone' => '+1-202-588-3319', 'title' => 'Independent Legal Counsel', 'owner' => $users['sdr'], 'notes' => 'Unconverted standalone prospect exploring document management workflow.'],
                'c_ind4' => ['org' => null, 'first' => 'Jonas', 'last' => 'Lindqvist', 'email' => 'jonas@nordicdesign.studio', 'phone' => '+1-646-719-0042', 'title' => 'Creative Director', 'owner' => $users['sdr'], 'notes' => 'Standalone contact from webinar series.'],
            ];
            $contactSpecs['c_org6_sec']['first'] = 'Priya';

            /** @var array<string, Contact> $contacts */
            $contacts = [];
            foreach ($contactSpecs as $key => $spec) {
                $existingNumber = Contact::withTrashed()->where('email', $spec['email'])->value('number');
                $contacts[$key] = Contact::withTrashed()->updateOrCreate(
                    ['email' => $spec['email']],
                    [
                        'number' => $existingNumber ?? $ids->next('crm_contact'),
                        'organization_id' => $spec['org']?->id,
                        'first_name' => $spec['first'],
                        'last_name' => $spec['last'],
                        'phone' => $spec['phone'],
                        'title' => $spec['title'],
                        'notes' => $spec['notes'],
                        'owner_id' => $spec['owner']->id,
                        'assigned_to_id' => $spec['owner']->id,
                        'deleted_at' => null,
                    ]
                );
            }

            // -----------------------------------------------------------------
            // 6. Customers (6 Total — Strict XOR Identity Invariant)
            //    - 4 B2B Customers (party_type = 'organization', organization_id set, contact_id = NULL)
            //    - 2 B2C Customers (party_type = 'individual', contact_id set, organization_id = NULL)
            // -----------------------------------------------------------------
            $b2bSpecs = [
                'cust_org1' => ['org' => $orgs['org1'], 'owner' => $users['ae1'], 'assigned' => $users['support'], 'status' => 'active', 'notes' => 'Enterprise B2B account on annual suite + 24/7 support retainer.'],
                'cust_org2' => ['org' => $orgs['org2'], 'owner' => $users['ae2'], 'assigned' => $users['support'], 'status' => 'active', 'notes' => 'Healthcare network B2B account with active multi-phase implementation.'],
                'cust_org3' => ['org' => $orgs['org3'], 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'status' => 'active', 'notes' => 'Logistics B2B customer expanding into custom warehouse API integrations.'],
                'cust_org4' => ['org' => $orgs['org4'], 'owner' => $users['ae2'], 'assigned' => $users['support'], 'status' => 'active', 'notes' => 'Manufacturing B2B account onboarded after Q3 pilot.'],
            ];

            /** @var array<string, Customer> $customers */
            $customers = [];
            foreach ($b2bSpecs as $key => $spec) {
                $existingNumber = Customer::withTrashed()->where('organization_id', $spec['org']->id)->value('number');
                $customers[$key] = Customer::withTrashed()->updateOrCreate(
                    ['organization_id' => $spec['org']->id],
                    [
                        'number' => $existingNumber ?? $ids->next('crm_customer'),
                        'party_type' => 'organization',
                        'contact_id' => null,
                        'status' => $spec['status'],
                        'notes' => $spec['notes'],
                        'owner_id' => $spec['owner']->id,
                        'assigned_to_id' => $spec['assigned']->id,
                        'deleted_at' => null,
                    ]
                );
            }

            $b2cSpecs = [
                'cust_ind1' => ['contact' => $contacts['c_ind1'], 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'status' => 'active', 'notes' => 'Individual B2C advisory consultant account.'],
                'cust_ind2' => ['contact' => $contacts['c_ind2'], 'owner' => $users['ae2'], 'assigned' => $users['support'], 'status' => 'active', 'notes' => 'Individual B2C architecture studio customer.'],
            ];

            foreach ($b2cSpecs as $key => $spec) {
                $existingNumber = Customer::withTrashed()->where('contact_id', $spec['contact']->id)->value('number');
                $customers[$key] = Customer::withTrashed()->updateOrCreate(
                    ['contact_id' => $spec['contact']->id],
                    [
                        'number' => $existingNumber ?? $ids->next('crm_customer'),
                        'party_type' => 'individual',
                        'organization_id' => null,
                        'status' => $spec['status'],
                        'notes' => $spec['notes'],
                        'owner_id' => $spec['owner']->id,
                        'assigned_to_id' => $spec['assigned']->id,
                        'deleted_at' => null,
                    ]
                );
            }

            // Contracted Services & Customer Documents for active Customers
            $serviceSpecs = [
                ['customer' => $customers['cust_org1'], 'product' => $products['LIC-ENT'], 'status' => 'active', 'starts_on' => $now->copy()->subMonths(6)->toDateString(), 'ends_on' => $now->copy()->addMonths(6)->toDateString(), 'notes' => 'Annual Enterprise Suite subscription (250 seats).'],
                ['customer' => $customers['cust_org1'], 'product' => $products['SVC-SUP'], 'status' => 'active', 'starts_on' => $now->copy()->subMonths(6)->toDateString(), 'ends_on' => $now->copy()->addMonths(6)->toDateString(), 'notes' => '24/7 Gold Support SLA Retainer.'],
                ['customer' => $customers['cust_org2'], 'product' => $products['SVC-IMPL'], 'status' => 'active', 'starts_on' => $now->copy()->subMonths(3)->toDateString(), 'ends_on' => $now->copy()->addMonths(3)->toDateString(), 'notes' => 'Phase 1 & 2 Hospital ERP Implementation.'],
                ['customer' => $customers['cust_org3'], 'product' => $products['LIC-ENT'], 'status' => 'active', 'starts_on' => $now->copy()->subMonths(4)->toDateString(), 'ends_on' => $now->copy()->addMonths(8)->toDateString(), 'notes' => 'Logistics Operations Suite License.'],
                ['customer' => $customers['cust_ind1'], 'product' => $products['LIC-PRO'], 'status' => 'active', 'starts_on' => $now->copy()->subMonths(2)->toDateString(), 'ends_on' => $now->copy()->addMonths(10)->toDateString(), 'notes' => 'Individual Consultant CRM Growth Pack.'],
            ];

            foreach ($serviceSpecs as $srv) {
                ContractedService::query()->updateOrCreate(
                    ['customer_id' => $srv['customer']->id, 'product_id' => $srv['product']->id],
                    ['status' => $srv['status'], 'starts_on' => $srv['starts_on'], 'ends_on' => $srv['ends_on'], 'notes' => $srv['notes']]
                );
            }

            $docSpecs = [
                ['customer' => $customers['cust_org1'], 'filename' => 'ApexCloud_Master_Services_Agreement_2026.pdf', 'cat' => 'contract', 'size' => 482910, 'user' => $users['ae1']],
                ['customer' => $customers['cust_org1'], 'filename' => 'ApexCloud_Mutual_NDA_Signed.pdf', 'cat' => 'nda', 'size' => 194200, 'user' => $users['ae1']],
                ['customer' => $customers['cust_org2'], 'filename' => 'MeridianHealth_HIPAA_BAA_and_SLA.pdf', 'cat' => 'contract', 'size' => 612400, 'user' => $users['ae2']],
                ['customer' => $customers['cust_org3'], 'filename' => 'Vanguard_API_Integration_Spec_v2.pdf', 'cat' => 'specification', 'size' => 328150, 'user' => $users['support']],
            ];

            foreach ($docSpecs as $doc) {
                CustomerDocument::withTrashed()->updateOrCreate(
                    ['customer_id' => $doc['customer']->id, 'original_filename' => $doc['filename']],
                    [
                        'disk' => 'local',
                        'path' => 'crm/customer-documents/'.$doc['customer']->id.'/'.$doc['filename'],
                        'mime_type' => 'application/pdf',
                        'size_bytes' => $doc['size'],
                        'uploaded_by' => $doc['user']->id,
                        'document_category_id' => $docCategories[$doc['cat']] ?? null,
                        'deleted_at' => null,
                    ]
                );
            }

            // -----------------------------------------------------------------
            // 7. Opportunities (8 Total), Line Items & Stage Histories
            //    - 2 Closed Won (opp1, opp2)
            //    - 1 Closed Lost (opp3)
            //    - 5 Active across qualification, proposal, negotiation (opp4..opp8)
            //    Strict alignment: customer.organization_id === opportunity.organization_id
            // -----------------------------------------------------------------
            $oppSpecs = [
                'opp1' => [
                    'name' => 'Apex Cloud — Enterprise ERP & Multi-Region Rollout',
                    'customer' => $customers['cust_org1'],
                    'org' => $orgs['org1'],
                    'contact' => $contacts['c_org1_primary'],
                    'stage' => 'won',
                    'amount' => 60600.00,
                    'close_date' => $now->copy()->subDays(45)->toDateString(),
                    'won_at' => $now->copy()->subDays(45),
                    'lost_at' => null,
                    'lost_reason' => null,
                    'lost_reason_code' => null,
                    'owner' => $users['ae1'],
                    'notes' => 'Signed 12-month enterprise agreement including full implementation and 24/7 SLA retainer.',
                    'items' => [
                        ['product' => $products['LIC-ENT'], 'qty' => 1, 'price' => 24000.00, 'discount' => 0],
                        ['product' => $products['SVC-IMPL'], 'qty' => 1, 'price' => 15000.00, 'discount' => 0],
                        ['product' => $products['SVC-SUP'], 'qty' => 12, 'price' => 1800.00, 'discount' => 0],
                    ],
                    'history' => ['qualification', 'proposal', 'negotiation', 'won'],
                ],
                'opp2' => [
                    'name' => 'Meridian Health — Clinical Operations & HR Suite',
                    'customer' => $customers['cust_org2'],
                    'org' => $orgs['org2'],
                    'contact' => $contacts['c_org2_primary'],
                    'stage' => 'won',
                    'amount' => 45500.00,
                    'close_date' => $now->copy()->subDays(25)->toDateString(),
                    'won_at' => $now->copy()->subDays(25),
                    'lost_at' => null,
                    'lost_reason' => null,
                    'lost_reason_code' => null,
                    'owner' => $users['ae2'],
                    'notes' => 'Closed won following clinical security audit and executive board approval.',
                    'items' => [
                        ['product' => $products['LIC-ENT'], 'qty' => 1, 'price' => 24000.00, 'discount' => 0],
                        ['product' => $products['SVC-IMPL'], 'qty' => 1, 'price' => 15000.00, 'discount' => 0],
                        ['product' => $products['SVC-MIG'], 'qty' => 1, 'price' => 6500.00, 'discount' => 0],
                    ],
                    'history' => ['qualification', 'proposal', 'negotiation', 'won'],
                ],
                'opp3' => [
                    'name' => 'Atlas Urban Construction — Field Project Suite',
                    'customer' => null,
                    'org' => $orgs['org8'],
                    'contact' => $contacts['c_org8_primary'],
                    'stage' => 'lost',
                    'amount' => 21500.00,
                    'close_date' => $now->copy()->subDays(18)->toDateString(),
                    'won_at' => null,
                    'lost_at' => $now->copy()->subDays(18),
                    'lost_reason' => 'Capital expenditure frozen for Q3/Q4 due to municipal bond delays; revisit in Q1.',
                    'lost_reason_code' => 'budget_constraints',
                    'owner' => $users['ae1'],
                    'notes' => 'Strong technical fit, but CFO paused non-field software spend until next fiscal cycle.',
                    'items' => [
                        ['product' => $products['SVC-IMPL'], 'qty' => 1, 'price' => 15000.00, 'discount' => 0],
                        ['product' => $products['SVC-MIG'], 'qty' => 1, 'price' => 6500.00, 'discount' => 0],
                    ],
                    'history' => ['qualification', 'proposal', 'lost'],
                ],
                'opp4' => [
                    'name' => 'Vanguard Logistics — Warehouse ERP & EDI Integration',
                    'customer' => $customers['cust_org3'],
                    'org' => $orgs['org3'],
                    'contact' => $contacts['c_org3_primary'],
                    'stage' => 'negotiation',
                    'amount' => 32500.00,
                    'close_date' => $now->copy()->addDays(14)->toDateString(),
                    'won_at' => null,
                    'lost_at' => null,
                    'lost_reason' => null,
                    'lost_reason_code' => null,
                    'owner' => $users['ae1'],
                    'notes' => 'Redlining final SOW for custom EDI webhook integration and Phase 2 warehouse rollout.',
                    'items' => [
                        ['product' => $products['SVC-INT'], 'qty' => 2, 'price' => 8500.00, 'discount' => 5],
                        ['product' => $products['SVC-IMPL'], 'qty' => 1, 'price' => 15000.00, 'discount' => 0],
                    ],
                    'history' => ['qualification', 'proposal', 'negotiation'],
                ],
                'opp5' => [
                    'name' => 'Luminary Retail — Omnichannel Operations Transformation',
                    'customer' => null,
                    'org' => $orgs['org5'],
                    'contact' => $contacts['c_org5_primary'],
                    'stage' => 'negotiation',
                    'amount' => 54000.00,
                    'close_date' => $now->copy()->addDays(21)->toDateString(),
                    'won_at' => null,
                    'lost_at' => null,
                    'lost_reason' => null,
                    'lost_reason_code' => null,
                    'owner' => $users['ae1'],
                    'notes' => 'Prospect organization in final commercial negotiation; legal reviewing MSA.',
                    'items' => [
                        ['product' => $products['LIC-ENT'], 'qty' => 1, 'price' => 24000.00, 'discount' => 0],
                        ['product' => $products['SVC-IMPL'], 'qty' => 1, 'price' => 15000.00, 'discount' => 0],
                        ['product' => $products['SVC-INT'], 'qty' => 1, 'price' => 8500.00, 'discount' => 0],
                        ['product' => $products['SVC-MIG'], 'qty' => 1, 'price' => 6500.00, 'discount' => 0],
                    ],
                    'history' => ['qualification', 'proposal', 'negotiation'],
                ],
                'opp6' => [
                    'name' => 'Stratos Financial — Wealth Advisory CRM & Audit Compliance',
                    'customer' => null,
                    'org' => $orgs['org6'],
                    'contact' => $contacts['c_org6_primary'],
                    'stage' => 'proposal',
                    'amount' => 30500.00,
                    'close_date' => $now->copy()->addDays(35)->toDateString(),
                    'won_at' => null,
                    'lost_at' => null,
                    'lost_reason' => null,
                    'lost_reason_code' => null,
                    'owner' => $users['ae2'],
                    'notes' => 'Delivered formal proposal and security whitepaper to Managing Partner & CCO.',
                    'items' => [
                        ['product' => $products['LIC-ENT'], 'qty' => 1, 'price' => 24000.00, 'discount' => 0],
                        ['product' => $products['SVC-MIG'], 'qty' => 1, 'price' => 6500.00, 'discount' => 0],
                    ],
                    'history' => ['qualification', 'proposal'],
                ],
                'opp7' => [
                    'name' => 'Ironforge Manufacturing — Plant Floor Analytics Expansion',
                    'customer' => $customers['cust_org4'],
                    'org' => $orgs['org4'],
                    'contact' => $contacts['c_org4_primary'],
                    'stage' => 'proposal',
                    'amount' => 23500.00,
                    'close_date' => $now->copy()->addDays(40)->toDateString(),
                    'won_at' => null,
                    'lost_at' => null,
                    'lost_reason' => null,
                    'lost_reason_code' => null,
                    'owner' => $users['ae2'],
                    'notes' => 'Upsell proposal for real-time telemetry integration and annual support upgrade.',
                    'items' => [
                        ['product' => $products['SVC-INT'], 'qty' => 1, 'price' => 8500.00, 'discount' => 0],
                        ['product' => $products['SVC-IMPL'], 'qty' => 1, 'price' => 15000.00, 'discount' => 0],
                    ],
                    'history' => ['qualification', 'proposal'],
                ],
                'opp8' => [
                    'name' => 'Sophia Laurent Advisory — Executive Practice Expansion',
                    'customer' => $customers['cust_ind1'],
                    'org' => null,
                    'contact' => $contacts['c_ind1'],
                    'stage' => 'qualification',
                    'amount' => 11300.00,
                    'close_date' => $now->copy()->addDays(50)->toDateString(),
                    'won_at' => null,
                    'lost_at' => null,
                    'lost_reason' => null,
                    'lost_reason_code' => null,
                    'owner' => $users['ae1'],
                    'notes' => 'Individual B2C client qualifying custom client-portal workflow automation.',
                    'items' => [
                        ['product' => $products['LIC-PRO'], 'qty' => 1, 'price' => 4800.00, 'discount' => 0],
                        ['product' => $products['SVC-MIG'], 'qty' => 1, 'price' => 6500.00, 'discount' => 0],
                    ],
                    'history' => ['qualification'],
                ],
            ];

            /** @var array<string, Opportunity> $opportunities */
            $opportunities = [];
            foreach ($oppSpecs as $key => $spec) {
                $existingNumber = Opportunity::withTrashed()->where('name', $spec['name'])->value('number');
                $opp = Opportunity::withTrashed()->updateOrCreate(
                    ['name' => $spec['name']],
                    [
                        'number' => $existingNumber ?? $ids->next('crm_opportunity'),
                        'customer_id' => $spec['customer']?->id,
                        'organization_id' => $spec['org']?->id,
                        'primary_contact_id' => $spec['contact']?->id,
                        'pipeline_stage_id' => $stages[$spec['stage']],
                        'estimated_amount' => $spec['amount'],
                        'currency' => 'USD',
                        'expected_close_date' => $spec['close_date'],
                        'notes' => $spec['notes'],
                        'won_at' => $spec['won_at'],
                        'lost_at' => $spec['lost_at'],
                        'lost_reason' => $spec['lost_reason'],
                        'closed_lost_reason_id' => $spec['lost_reason_code'] ? ($lostReasons[$spec['lost_reason_code']] ?? null) : null,
                        'owner_id' => $spec['owner']->id,
                        'assigned_to_id' => $spec['owner']->id,
                        'deleted_at' => null,
                    ]
                );
                $opportunities[$key] = $opp;

                // Sync Line Items cleanly
                OpportunityLineItem::query()->where('opportunity_id', $opp->id)->delete();
                foreach ($spec['items'] as $idx => $item) {
                    OpportunityLineItem::query()->create([
                        'opportunity_id' => $opp->id,
                        'product_id' => $item['product']->id,
                        'description' => $item['product']->name,
                        'quantity' => $item['qty'],
                        'unit_price' => $item['price'],
                        'currency' => 'USD',
                        'sort_order' => $idx + 1,
                    ]);
                }

                // Sync Stage Progression History
                OpportunityStageHistory::query()->where('opportunity_id', $opp->id)->delete();
                $prevStageId = null;
                $totalSteps = count($spec['history']);
                foreach ($spec['history'] as $stepIdx => $stageSlug) {
                    $stageId = $stages[$stageSlug];
                    OpportunityStageHistory::query()->create([
                        'opportunity_id' => $opp->id,
                        'from_stage_id' => $prevStageId,
                        'to_stage_id' => $stageId,
                        'changed_by' => $spec['owner']->id,
                        'lost_reason' => $stageSlug === 'lost' ? $spec['lost_reason'] : null,
                        'note' => $prevStageId === null
                            ? 'Opportunity initialized in pipeline.'
                            : "Advanced stage to {$stageSlug} after stakeholder milestone review.",
                        'created_at' => $now->copy()->subDays(($totalSteps - $stepIdx) * 12),
                    ]);
                    $prevStageId = $stageId;
                }
            }

            // -----------------------------------------------------------------
            // 8. Leads (12 Total: 4 Converted, 3 Qualified, 3 Contacted, 2 New)
            // -----------------------------------------------------------------
            $leadSpecs = [
                // 4 Converted Leads (linked to converted Org, Contact, Customer, and Opportunity)
                'lead1' => [
                    'first' => 'Victor', 'last' => 'Sterling', 'email' => 'v.sterling@apexcloud.io', 'phone' => '+1-415-890-2101',
                    'company' => 'Apex Cloud Technologies', 'title' => 'Chief Technology Officer', 'status' => 'converted', 'source' => 'Website',
                    'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'budget' => 65000,
                    'first_resp_at' => $now->copy()->subDays(75), 'first_resp_ch' => 'call', 'first_resp_by' => $users['sdr']->id,
                    'last_contact_at' => $now->copy()->subDays(46), 'last_contact_ch' => 'meeting',
                    'converted_at' => $now->copy()->subDays(60),
                    'org' => $orgs['org1'], 'contact' => $contacts['c_org1_primary'], 'customer' => $customers['cust_org1'], 'opp' => $opportunities['opp1'],
                    'notes' => 'Inbound enterprise demo request; converted into flagship B2B customer and Closed Won deal.',
                ],
                'lead2' => [
                    'first' => 'Dr. Arthur', 'last' => 'Pendelton', 'email' => 'a.pendelton@meridianhealth.org', 'phone' => '+1-617-442-8801',
                    'company' => 'Meridian Health Systems', 'title' => 'Chief Information Officer', 'status' => 'converted', 'source' => 'Partner',
                    'owner' => $users['ae2'], 'assigned' => $users['ae2'], 'budget' => 50000,
                    'first_resp_at' => $now->copy()->subDays(65), 'first_resp_ch' => 'email', 'first_resp_by' => $users['ae2']->id,
                    'last_contact_at' => $now->copy()->subDays(26), 'last_contact_ch' => 'meeting',
                    'converted_at' => $now->copy()->subDays(50),
                    'org' => $orgs['org2'], 'contact' => $contacts['c_org2_primary'], 'customer' => $customers['cust_org2'], 'opp' => $opportunities['opp2'],
                    'notes' => 'Referred by Nexus Systems Integrators; converted to Meridian Health B2B account.',
                ],
                'lead3' => [
                    'first' => 'Carlos', 'last' => 'Mendoza', 'email' => 'c.mendoza@vanguardlogistics.com', 'phone' => '+1-312-775-1901',
                    'company' => 'Vanguard Global Logistics', 'title' => 'VP of Supply Chain Operations', 'status' => 'converted', 'source' => 'Event / trade show',
                    'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'budget' => 35000,
                    'first_resp_at' => $now->copy()->subDays(40), 'first_resp_ch' => 'call', 'first_resp_by' => $users['sdr']->id,
                    'last_contact_at' => $now->copy()->subDays(5), 'last_contact_ch' => 'call',
                    'converted_at' => $now->copy()->subDays(30),
                    'org' => $orgs['org3'], 'contact' => $contacts['c_org3_primary'], 'customer' => $customers['cust_org3'], 'opp' => $opportunities['opp4'],
                    'notes' => 'Met at North American Supply Chain Expo; converted to active B2B customer & expansion opportunity.',
                ],
                'lead4' => [
                    'first' => 'Sophia', 'last' => 'Laurent', 'email' => 'sophia@laurent-advisory.io', 'phone' => '+1-310-650-4110',
                    'company' => null, 'title' => 'Independent Executive Consultant', 'status' => 'converted', 'source' => 'Referral',
                    'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'budget' => 12000,
                    'first_resp_at' => $now->copy()->subDays(35), 'first_resp_ch' => 'call', 'first_resp_by' => $users['ae1']->id,
                    'last_contact_at' => $now->copy()->subDays(7), 'last_contact_ch' => 'email',
                    'converted_at' => $now->copy()->subDays(28),
                    'org' => null, 'contact' => $contacts['c_ind1'], 'customer' => $customers['cust_ind1'], 'opp' => $opportunities['opp8'],
                    'notes' => 'Individual B2C referral; converted to standalone Contact, Individual Customer, and expansion opportunity.',
                ],
                // 3 Qualified Leads
                'lead5' => [
                    'first' => 'Henrik', 'last' => 'Lindstrom', 'email' => 'h.lindstrom@nordicmaritime.se', 'phone' => '+46-8-501-2200',
                    'company' => 'Nordic Maritime Freight', 'title' => 'Director of Fleet Operations', 'status' => 'qualified', 'source' => 'Website',
                    'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'budget' => 42000,
                    'first_resp_at' => $now->copy()->subDays(10), 'first_resp_ch' => 'call', 'first_resp_by' => $users['sdr']->id,
                    'last_contact_at' => $now->copy()->subDays(2), 'last_contact_ch' => 'meeting',
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'BANT qualified ($42k budget approved, Q4 timeline). Ready for conversion and discovery workshop.',
                ],
                'lead6' => [
                    'first' => 'keiko.tanaka@kireibiotech.jp', 'last' => 'Tanaka', 'email' => 'keiko.tanaka@kireibiotech.jp', 'phone' => '+81-3-5550-1920',
                    'company' => 'Kirei Biotech Labs', 'title' => 'VP of Research Operations', 'status' => 'qualified', 'source' => 'Exhibition',
                    'owner' => $users['ae2'], 'assigned' => $users['ae2'], 'budget' => 38000,
                    'first_resp_at' => $now->copy()->subDays(8), 'first_resp_ch' => 'email', 'first_resp_by' => $users['sdr']->id,
                    'last_contact_at' => $now->copy()->subDays(1), 'last_contact_ch' => 'call',
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'Qualified lead seeking laboratory project milestone and compliance document tracking.',
                ],
                'lead7' => [
                    'first' => 'Marcus', 'last' => 'Bellamy', 'email' => 'm.bellamy@solaris-energy.co', 'phone' => '+1-512-440-8190',
                    'company' => 'Solaris Renewable Grid', 'title' => 'Head of Infrastructure', 'status' => 'qualified', 'source' => 'Partner',
                    'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'budget' => 55000,
                    'first_resp_at' => $now->copy()->subDays(6), 'first_resp_ch' => 'call', 'first_resp_by' => $users['ae1']->id,
                    'last_contact_at' => $now->copy()->subDays(1), 'last_contact_ch' => 'meeting',
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'Co-selling with Nexus SI; technical requirements validated.',
                ],
                // 3 Contacted Leads
                'lead8' => [
                    'first' => 'Claire', 'last' => 'Dubois', 'email' => 'c.dubois@atelier-luxe.fr', 'phone' => '+33-1-4268-5500',
                    'company' => 'Atelier Luxe Paris', 'title' => 'Operations Manager', 'status' => 'contacted', 'source' => 'Instagram',
                    'owner' => $users['sdr'], 'assigned' => $users['sdr'], 'budget' => 18000,
                    'first_resp_at' => $now->copy()->subDays(5), 'first_resp_ch' => 'email', 'first_resp_by' => $users['sdr']->id,
                    'last_contact_at' => $now->copy()->subDays(3), 'last_contact_ch' => 'call',
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'Initial discovery call completed; scheduled follow-up to confirm multi-warehouse scope.',
                ],
                'lead9' => [
                    'first' => 'Tariq', 'last' => 'Al-Mansoor', 'email' => 'tariq@oasis-hospitality.ae', 'phone' => '+971-4-312-8800',
                    'company' => 'Oasis Hospitality Group', 'title' => 'Regional IT Director', 'status' => 'contacted', 'source' => 'Inbound email',
                    'owner' => $users['sdr'], 'assigned' => $users['sdr'], 'budget' => 29000,
                    'first_resp_at' => $now->copy()->subDays(4), 'first_resp_ch' => 'call', 'first_resp_by' => $users['sdr']->id,
                    'last_contact_at' => $now->copy()->subDays(2), 'last_contact_ch' => 'email',
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'Sent product deck and pricing matrix; awaiting feedback from hospitality GM.',
                ],
                'lead10' => [
                    'first' => 'Elena', 'last' => 'Vasquez', 'email' => 'e.vasquez@verdebio.es', 'phone' => '+34-91-555-0192',
                    'company' => 'Verde Agritech', 'title' => 'Procurement Lead', 'status' => 'contacted', 'source' => 'Cold call',
                    'owner' => $users['sdr'], 'assigned' => $users['sdr'], 'budget' => 15000,
                    'first_resp_at' => $now->copy()->subDays(3), 'first_resp_ch' => 'call', 'first_resp_by' => $users['sdr']->id,
                    'last_contact_at' => $now->copy()->subDays(3), 'last_contact_ch' => 'call',
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'Spoke with Elena regarding Q1 ERP replacement; follow-up call booked for next week.',
                ],
                // 2 New Leads (Uncontacted inbound)
                'lead11' => [
                    'first' => 'Daniel', 'last' => 'Kimmerle', 'email' => 'd.kimmerle@alpinelogistics.ch', 'phone' => '+41-44-580-1122',
                    'company' => 'Alpine Cold-Chain Logistics', 'title' => 'COO', 'status' => 'new', 'source' => 'Website',
                    'owner' => $users['director'], 'assigned' => $users['sdr'], 'budget' => 48000,
                    'first_resp_at' => null, 'first_resp_ch' => null, 'first_resp_by' => null,
                    'last_contact_at' => null, 'last_contact_ch' => null,
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'Fresh website pricing request submitted this morning; SLA first-response pending.',
                ],
                'lead12' => [
                    'first' => 'Nolan', 'last' => 'Harper', 'email' => 'nolan@harper-studio.ca', 'phone' => '+1-416-809-3341',
                    'company' => null, 'title' => 'Independent Product Consultant', 'status' => 'new', 'source' => 'Social media',
                    'owner' => $users['director'], 'assigned' => $users['sdr'], 'budget' => 6000,
                    'first_resp_at' => null, 'first_resp_ch' => null, 'first_resp_by' => null,
                    'last_contact_at' => null, 'last_contact_ch' => null,
                    'converted_at' => null, 'org' => null, 'contact' => null, 'customer' => null, 'opp' => null,
                    'notes' => 'Inbound B2C individual lead inquiring about standalone project & billing suite.',
                ],
            ];
            $leadSpecs['lead6']['first'] = 'Keiko';

            /** @var array<string, Lead> $leads */
            $leads = [];
            foreach ($leadSpecs as $key => $spec) {
                $existingNumber = Lead::withTrashed()->where('email', $spec['email'])->value('number');
                $lead = Lead::withTrashed()->updateOrCreate(
                    ['email' => $spec['email']],
                    [
                        'number' => $existingNumber ?? $ids->next('crm_lead'),
                        'source_id' => $sources[$spec['source']] ?? $sources->first(),
                        'status' => $spec['status'],
                        'first_name' => $spec['first'],
                        'last_name' => $spec['last'],
                        'phone' => $spec['phone'],
                        'company_name' => $spec['company'],
                        'title' => $spec['title'],
                        'notes' => $spec['notes'],
                        'organization_id' => $spec['org']?->id,
                        'contact_id' => $spec['contact']?->id,
                        'owner_id' => $spec['owner']->id,
                        'assigned_to_id' => $spec['assigned']->id,
                        'first_response_at' => $spec['first_resp_at'],
                        'first_response_channel' => $spec['first_resp_ch'],
                        'first_response_by' => $spec['first_resp_by'],
                        'last_contacted_at' => $spec['last_contact_at'],
                        'last_contacted_channel' => $spec['last_contact_ch'],
                        'converted_at' => $spec['converted_at'],
                        'converted_organization_id' => $spec['org']?->id,
                        'converted_contact_id' => $spec['contact']?->id,
                        'converted_customer_id' => $spec['customer']?->id,
                        'converted_opportunity_id' => $spec['opp']?->id,
                        'deleted_at' => null,
                    ]
                );
                $leads[$key] = $lead;

                CustomFieldValue::query()->updateOrCreate(
                    ['definition_id' => $budgetField->id, 'entity_type' => 'lead', 'entity_id' => $lead->id],
                    ['value_number' => $spec['budget']]
                );
            }

            // Back-link converted leads to their opportunities
            $opportunities['opp1']->update(['lead_id' => $leads['lead1']->id]);
            $opportunities['opp2']->update(['lead_id' => $leads['lead2']->id]);
            $opportunities['opp4']->update(['lead_id' => $leads['lead3']->id]);
            $opportunities['opp8']->update(['lead_id' => $leads['lead4']->id]);

            // -----------------------------------------------------------------
            // 9. CRM Activities (22 Chronological Interactions & Follow-ups)
            // -----------------------------------------------------------------
            $activitySpecs = [
                ['key' => 'seed-act-01', 'type' => 'call', 'subject' => 'Initial Enterprise Discovery Call — Apex Cloud', 'status' => 'completed', 'related_type' => 'lead', 'related_id' => $leads['lead1']->id, 'owner' => $users['sdr'], 'assigned' => $users['sdr'], 'due' => $now->copy()->subDays(75), 'completed' => $now->copy()->subDays(75), 'duration' => 35, 'outcome' => 'Confirmed 250-seat scope and executive sponsorship with CTO.', 'location' => 'Zoom Audio'],
                ['key' => 'seed-act-02', 'type' => 'meeting', 'subject' => 'Solution Architecture Workshop — Apex Cloud', 'status' => 'completed', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp1']->id, 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'due' => $now->copy()->subDays(55), 'completed' => $now->copy()->subDays(55), 'duration' => 90, 'outcome' => 'Approved SSO, RBAC, and multi-department ERP rollout architecture.', 'location' => 'San Francisco HQ / Hybrid'],
                ['key' => 'seed-act-03', 'type' => 'call', 'subject' => 'Final MSA & SLA Commercial Review — Apex Cloud', 'status' => 'completed', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp1']->id, 'owner' => $users['ae1'], 'assigned' => $users['director'], 'due' => $now->copy()->subDays(46), 'completed' => $now->copy()->subDays(46), 'duration' => 45, 'outcome' => 'Signed off on annual billing terms; ready to close won.', 'location' => 'Google Meet'],
                ['key' => 'seed-act-04', 'type' => 'meeting', 'subject' => 'QBR & Executive Health Check — Apex Cloud', 'status' => 'open', 'related_type' => 'customer', 'related_id' => $customers['cust_org1']->id, 'owner' => $users['ae1'], 'assigned' => $users['support'], 'due' => $now->copy()->addDays(7), 'completed' => null, 'duration' => 60, 'outcome' => null, 'location' => 'Executive Boardroom / Zoom'],
                ['key' => 'seed-act-05', 'type' => 'meeting', 'subject' => 'HIPAA Security & Clinical Workflow Demo — Meridian Health', 'status' => 'completed', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp2']->id, 'owner' => $users['ae2'], 'assigned' => $users['ae2'], 'due' => $now->copy()->subDays(32), 'completed' => $now->copy()->subDays(32), 'duration' => 75, 'outcome' => 'Passed clinical IT security review with zero blockers.', 'location' => 'Boston Medical Campus'],
                ['key' => 'seed-act-06', 'type' => 'task', 'subject' => 'Deliver Phase 2 Data Migration Runbook — Meridian Health', 'status' => 'open', 'related_type' => 'customer', 'related_id' => $customers['cust_org2']->id, 'owner' => $users['support'], 'assigned' => $users['support'], 'due' => $now->copy()->addDays(3), 'completed' => null, 'duration' => null, 'outcome' => null, 'location' => null],
                ['key' => 'seed-act-07', 'type' => 'call', 'subject' => 'EDI Webhook Throughput Scoping — Vanguard Logistics', 'status' => 'completed', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp4']->id, 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'due' => $now->copy()->subDays(6), 'completed' => $now->copy()->subDays(6), 'duration' => 40, 'outcome' => 'Confirmed peak 15,000 daily shipment manifests; updated SOW.', 'location' => 'Microsoft Teams'],
                ['key' => 'seed-act-08', 'type' => 'follow_up', 'subject' => 'Follow up on Redlined SOW — Vanguard Logistics', 'status' => 'open', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp4']->id, 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'due' => $now->copy()->addDays(2), 'completed' => null, 'duration' => null, 'outcome' => null, 'location' => null],
                ['key' => 'seed-act-09', 'type' => 'meeting', 'subject' => 'Omnichannel Retail Executive Presentation — Luminary Retail', 'status' => 'completed', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp5']->id, 'owner' => $users['ae1'], 'assigned' => $users['director'], 'due' => $now->copy()->subDays(4), 'completed' => $now->copy()->subDays(4), 'duration' => 60, 'outcome' => 'SVP Digital Transformation selected Operation ERP as preferred vendor.', 'location' => 'New York Fifth Ave Office'],
                ['key' => 'seed-act-10', 'type' => 'task', 'subject' => 'Send Final Commercial Order Form — Luminary Retail', 'status' => 'open', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp5']->id, 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'due' => $now->copy()->addDays(4), 'completed' => null, 'duration' => null, 'outcome' => null, 'location' => null],
                ['key' => 'seed-act-11', 'type' => 'call', 'subject' => 'Compliance & Audit Log Walkthrough — Stratos Financial', 'status' => 'completed', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp6']->id, 'owner' => $users['ae2'], 'assigned' => $users['ae2'], 'due' => $now->copy()->subDays(5), 'completed' => $now->copy()->subDays(5), 'duration' => 50, 'outcome' => 'CCO validated immutable hash-chained audit logs.', 'location' => 'Zoom'],
                ['key' => 'seed-act-12', 'type' => 'follow_up', 'subject' => 'Check in with Managing Partner on Proposal — Stratos Financial', 'status' => 'open', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp6']->id, 'owner' => $users['ae2'], 'assigned' => $users['ae2'], 'due' => $now->copy()->addDays(5), 'completed' => null, 'duration' => null, 'outcome' => null, 'location' => null],
                ['key' => 'seed-act-13', 'type' => 'call', 'subject' => 'Plant Telemetry Expansion Discovery — Ironforge Mfg', 'status' => 'completed', 'related_type' => 'opportunity', 'related_id' => $opportunities['opp7']->id, 'owner' => $users['ae2'], 'assigned' => $users['ae2'], 'due' => $now->copy()->subDays(8), 'completed' => $now->copy()->subDays(8), 'duration' => 30, 'outcome' => 'Scoped custom API connector for Detroit plant floor sensors.', 'location' => 'Phone'],
                ['key' => 'seed-act-14', 'type' => 'call', 'subject' => 'Post-Loss Q1 Budget Check-in — Atlas Construction', 'status' => 'open', 'related_type' => 'organization', 'related_id' => $orgs['org8']->id, 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'due' => $now->copy()->addDays(15), 'completed' => null, 'duration' => 20, 'outcome' => null, 'location' => 'Phone'],
                ['key' => 'seed-act-15', 'type' => 'meeting', 'subject' => 'Quarterly Partner Pipeline Sync — Nexus SI', 'status' => 'completed', 'related_type' => 'organization', 'related_id' => $orgs['org7']->id, 'owner' => $users['director'], 'assigned' => $users['director'], 'due' => $now->copy()->subDays(9), 'completed' => $now->copy()->subDays(9), 'duration' => 45, 'outcome' => 'Reviewed 3 co-selling enterprise opportunities for Q4.', 'location' => 'Austin / Hybrid'],
                ['key' => 'seed-act-16', 'type' => 'call', 'subject' => 'BANT Qualification Call — Nordic Maritime Freight', 'status' => 'completed', 'related_type' => 'lead', 'related_id' => $leads['lead5']->id, 'owner' => $users['sdr'], 'assigned' => $users['ae1'], 'due' => $now->copy()->subDays(2), 'completed' => $now->copy()->subDays(2), 'duration' => 30, 'outcome' => 'Qualified $42k budget and Q4 decision timeline; handed off to AE.', 'location' => 'Microsoft Teams'],
                ['key' => 'seed-act-17', 'type' => 'call', 'subject' => 'Lab Compliance Discovery — Kirei Biotech', 'status' => 'completed', 'related_type' => 'lead', 'related_id' => $leads['lead6']->id, 'owner' => $users['sdr'], 'assigned' => $users['ae2'], 'due' => $now->copy()->subDays(1), 'completed' => $now->copy()->subDays(1), 'duration' => 35, 'outcome' => 'Confirmed multi-lab milestone tracking requirements.', 'location' => 'Zoom'],
                ['key' => 'seed-act-18', 'type' => 'meeting', 'subject' => 'Joint Technical Scoping — Solaris Renewable Grid', 'status' => 'completed', 'related_type' => 'lead', 'related_id' => $leads['lead7']->id, 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'due' => $now->copy()->subDays(1), 'completed' => $now->copy()->subDays(1), 'duration' => 60, 'outcome' => 'Validated infrastructure project governance needs; ready to convert.', 'location' => 'Google Meet'],
                ['key' => 'seed-act-19', 'type' => 'follow_up', 'subject' => 'Warehouse Count Confirmation — Atelier Luxe Paris', 'status' => 'open', 'related_type' => 'lead', 'related_id' => $leads['lead8']->id, 'owner' => $users['sdr'], 'assigned' => $users['sdr'], 'due' => $now->copy()->addDays(1), 'completed' => null, 'duration' => null, 'outcome' => null, 'location' => null],
                ['key' => 'seed-act-20', 'type' => 'follow_up', 'subject' => 'Pricing Matrix Review Follow-up — Oasis Hospitality', 'status' => 'open', 'related_type' => 'lead', 'related_id' => $leads['lead9']->id, 'owner' => $users['sdr'], 'assigned' => $users['sdr'], 'due' => $now->copy()->addDays(2), 'completed' => null, 'duration' => null, 'outcome' => null, 'location' => null],
                ['key' => 'seed-act-21', 'type' => 'task', 'subject' => 'SLA First Response Outreach — Alpine Cold-Chain Logistics', 'status' => 'open', 'related_type' => 'lead', 'related_id' => $leads['lead11']->id, 'owner' => $users['sdr'], 'assigned' => $users['sdr'], 'due' => $now->copy()->addHours(4), 'completed' => null, 'duration' => null, 'outcome' => null, 'location' => null],
                ['key' => 'seed-act-22', 'type' => 'call', 'subject' => 'Advisory Portal Workflow Check-in — Sophia Laurent', 'status' => 'completed', 'related_type' => 'contact', 'related_id' => $contacts['c_ind1']->id, 'owner' => $users['ae1'], 'assigned' => $users['ae1'], 'due' => $now->copy()->subDays(7), 'completed' => $now->copy()->subDays(7), 'duration' => 25, 'outcome' => 'Scoped B2C practice expansion requirements.', 'location' => 'Phone'],
            ];

            foreach ($activitySpecs as $act) {
                $existingNumber = Activity::withTrashed()->where('idempotency_key', $act['key'])->value('number');
                Activity::withTrashed()->updateOrCreate(
                    ['idempotency_key' => $act['key']],
                    [
                        'number' => $existingNumber ?? $ids->next('crm_activity'),
                        'type' => $act['type'],
                        'subject' => $act['subject'],
                        'body' => $act['outcome'] ?? 'Scheduled operational CRM activity.',
                        'status' => $act['status'],
                        'due_at' => $act['due'],
                        'completed_at' => $act['completed'],
                        'related_type' => $act['related_type'],
                        'related_id' => $act['related_id'],
                        'owner_id' => $act['owner']->id,
                        'assigned_to_id' => $act['assigned']->id,
                        'outcome' => $act['outcome'],
                        'duration_minutes' => $act['duration'],
                        'location' => $act['location'],
                        'deleted_at' => null,
                    ]
                );
            }

            // -----------------------------------------------------------------
            // 10. Interconnected ERP Projects, Milestones, Deliverables, Risks & Tasks
            //     (Linked directly to converted B2B Customers via customer_project)
            // -----------------------------------------------------------------
            $projectSpecs = [
                'proj1' => [
                    'name' => 'Apex Cloud Multi-Region ERP Deployment',
                    'desc' => 'Full enterprise deployment of Operation ERP across Apex Cloud North America and EMEA divisions.',
                    'obj' => 'Consolidate legacy billing, project tracking, and CRM pipelines into a single unified platform.',
                    'unit' => $deliveryUnit, 'owner' => $users['director'], 'lead' => $users['support'],
                    'start' => $now->copy()->subDays(40)->toDateString(), 'end' => $now->copy()->addDays(50)->toDateString(),
                    'priority' => 'high', 'status' => 'active', 'customer' => $customers['cust_org1'],
                ],
                'proj2' => [
                    'name' => 'Meridian Health Clinical Operations Onboarding',
                    'desc' => 'Phased onboarding of 4 regional hospital facilities onto Operation ERP HR, Leave, and Support modules.',
                    'obj' => 'Achieve 100% clinical staff scheduling compliance and automated SLA escalation.',
                    'unit' => $deliveryUnit, 'owner' => $users['ae2'], 'lead' => $users['support'],
                    'start' => $now->copy()->subDays(20)->toDateString(), 'end' => $now->copy()->addDays(70)->toDateString(),
                    'priority' => 'critical', 'status' => 'active', 'customer' => $customers['cust_org2'],
                ],
                'proj3' => [
                    'name' => 'Vanguard Logistics EDI & Warehouse Telemetry Pilot',
                    'desc' => 'Bespoke bi-directional webhook integration between Vanguard WMS and Operation ERP.',
                    'obj' => 'Automate real-time shipment milestone updates and customer ticket creation.',
                    'unit' => $deliveryUnit, 'owner' => $users['ae1'], 'lead' => $users['ae1'],
                    'start' => $now->copy()->subDays(10)->toDateString(), 'end' => $now->copy()->addDays(35)->toDateString(),
                    'priority' => 'medium', 'status' => 'planned', 'customer' => $customers['cust_org3'],
                ],
            ];

            /** @var array<string, Project> $projects */
            $projects = [];
            foreach ($projectSpecs as $key => $spec) {
                $existingNumber = Project::query()->where('name', $spec['name'])->value('project_number');
                $proj = Project::query()->updateOrCreate(
                    ['name' => $spec['name']],
                    [
                        'project_number' => $existingNumber ?? $ids->next('project'),
                        'description' => $spec['desc'],
                        'business_objective' => $spec['obj'],
                        'organizational_unit_id' => $spec['unit']->id,
                        'owner_user_id' => $spec['owner']->id,
                        'lead_user_id' => $spec['lead']->id,
                        'start_date' => $spec['start'],
                        'planned_end_date' => $spec['end'],
                        'original_planned_end_date' => $spec['end'],
                        'priority' => $spec['priority'],
                        'status' => $spec['status'],
                        'visibility' => 'organization',
                        'reporting_frequency' => 'weekly',
                        'reporting_requirements' => 'Weekly milestone burn-down and SLA risk log.',
                        'created_by' => $users['admin']->id,
                    ]
                );
                $projects[$key] = $proj;

                DB::table('customer_project')->updateOrInsert(
                    ['customer_id' => $spec['customer']->id, 'project_id' => $proj->id],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }

            // Milestones, Deliverables & Risks for Project 1 & Project 2
            $m1 = ProjectMilestone::query()->updateOrCreate(
                ['project_id' => $projects['proj1']->id, 'title' => 'Phase 1: Core Identity, SSO & RBAC Provisioning'],
                ['description' => 'Configure SAML 2.0 SSO, organizational hierarchy, and Spatie role matrices.', 'due_date' => $now->copy()->subDays(15)->toDateString(), 'status' => 'completed', 'completed_at' => $now->copy()->subDays(16), 'sort_order' => 1, 'progress_weight' => 40]
            );
            $m2 = ProjectMilestone::query()->updateOrCreate(
                ['project_id' => $projects['proj1']->id, 'title' => 'Phase 2: Legacy CRM Data Migration & UAT'],
                ['description' => 'Migrate 25,000 historical accounts and validate pipeline reporting accuracy.', 'due_date' => $now->copy()->addDays(15)->toDateString(), 'status' => 'in_progress', 'completed_at' => null, 'sort_order' => 2, 'progress_weight' => 60]
            );
            $m3 = ProjectMilestone::query()->updateOrCreate(
                ['project_id' => $projects['proj2']->id, 'title' => 'Phase 1: Clinical Staff & Work Schedule Import'],
                ['description' => 'Onboard 1,200 hospital staff profiles and shift work schedules.', 'due_date' => $now->copy()->addDays(10)->toDateString(), 'status' => 'in_progress', 'completed_at' => null, 'sort_order' => 1, 'progress_weight' => 50]
            );

            $d1 = ProjectDeliverable::query()->updateOrCreate(
                ['project_id' => $projects['proj1']->id, 'title' => 'Signed Security & RBAC Matrix Blueprint'],
                ['milestone_id' => $m1->id, 'description' => 'Approved permission matrix for 6 Apex Cloud departments.', 'due_date' => $now->copy()->subDays(15)->toDateString(), 'status' => 'accepted', 'accepted_at' => $now->copy()->subDays(15), 'accepted_by' => $users['director']->id, 'progress_weight' => 40]
            );
            $d2 = ProjectDeliverable::query()->updateOrCreate(
                ['project_id' => $projects['proj1']->id, 'title' => 'Validated Production ETL Migration Runbook'],
                ['milestone_id' => $m2->id, 'description' => 'Zero-loss relational migration runbook signed off by Apex Cloud CTO.', 'due_date' => $now->copy()->addDays(12)->toDateString(), 'status' => 'in_progress', 'accepted_at' => null, 'accepted_by' => null, 'progress_weight' => 60]
            );

            ProjectRisk::query()->updateOrCreate(
                ['project_id' => $projects['proj1']->id, 'title' => 'Legacy CSV Export Encoding Inconsistencies'],
                [
                    'description' => 'Historical EMEA contact records contain mixed UTF-8/ISO-8859-1 characters.',
                    'category' => 'technical',
                    'probability' => 'medium',
                    'impact' => 'medium',
                    'status' => 'mitigating',
                    'owner_user_id' => $users['support']->id,
                    'mitigation_plan' => 'Added automated UTF-8 normalization step in pre-import staging script.',
                    'contingency_plan' => 'Run manual exception batch repair prior to final cutover.',
                    'target_resolution_date' => $now->copy()->addDays(7)->toDateString(),
                    'created_by' => $users['support']->id,
                ]
            );

            // Tasks (6 interconnected tasks across Projects)
            $taskSpecs = [
                't1' => ['proj' => $projects['proj1'], 'ms' => $m1, 'del' => $d1, 'title' => 'Configure Okta SAML 2.0 & Role Mapping for Apex Cloud', 'unit' => $deliveryUnit, 'owner' => $users['director'], 'assignee' => $users['support'], 'priority' => 'high', 'status' => 'completed', 'start' => $now->copy()->subDays(30), 'due' => $now->copy()->subDays(18), 'completed' => $now->copy()->subDays(19), 'hours' => 16],
                't2' => ['proj' => $projects['proj1'], 'ms' => $m2, 'del' => $d2, 'title' => 'Execute Dry-Run #2 of Apex Cloud CRM Organization & Contact Import', 'unit' => $deliveryUnit, 'owner' => $users['support'], 'assignee' => $users['support'], 'priority' => 'high', 'status' => 'in_progress', 'start' => $now->copy()->subDays(5), 'due' => $now->copy()->addDays(4), 'completed' => null, 'hours' => 24],
                't3' => ['proj' => $projects['proj1'], 'ms' => $m2, 'del' => $d2, 'title' => 'Conduct UAT Training Session for Apex Cloud Revenue Operations', 'unit' => $salesUnit, 'owner' => $users['ae1'], 'assignee' => $users['ae1'], 'priority' => 'medium', 'status' => 'todo', 'start' => $now->copy()->addDays(2), 'due' => $now->copy()->addDays(10), 'completed' => null, 'hours' => 12],
                't4' => ['proj' => $projects['proj2'], 'ms' => $m3, 'del' => null, 'title' => 'Configure Meridian Health 24/7 Clinical Shift Schedules & Leave Rules', 'unit' => $deliveryUnit, 'owner' => $users['ae2'], 'assignee' => $users['support'], 'priority' => 'critical', 'status' => 'in_progress', 'start' => $now->copy()->subDays(8), 'due' => $now->copy()->addDays(5), 'completed' => null, 'hours' => 20],
                't5' => ['proj' => $projects['proj2'], 'ms' => $m3, 'del' => null, 'title' => 'Validate HIPAA Audit Trail Verification Alerting for Meridian Health', 'unit' => $supportUnit, 'owner' => $users['support'], 'assignee' => $users['support'], 'priority' => 'high', 'status' => 'in_review', 'start' => $now->copy()->subDays(6), 'due' => $now->copy()->addDays(2), 'completed' => null, 'hours' => 10],
                't6' => ['proj' => $projects['proj3'], 'ms' => null, 'del' => null, 'title' => 'Draft OpenAPI 3.1 Specification for Vanguard WMS Webhook Endpoint', 'unit' => $deliveryUnit, 'owner' => $users['ae1'], 'assignee' => $users['ae1'], 'priority' => 'medium', 'status' => 'todo', 'start' => $now->copy()->addDays(1), 'due' => $now->copy()->addDays(12), 'completed' => null, 'hours' => 14],
            ];

            /** @var array<string, Task> $tasks */
            $tasks = [];
            foreach ($taskSpecs as $key => $spec) {
                $existingNumber = Task::query()->where('title', $spec['title'])->value('task_number');
                $tasks[$key] = Task::query()->updateOrCreate(
                    ['title' => $spec['title']],
                    [
                        'task_number' => $existingNumber ?? $ids->next('task'),
                        'project_id' => $spec['proj']->id,
                        'milestone_id' => $spec['ms']?->id,
                        'deliverable_id' => $spec['del']?->id,
                        'description' => $spec['title'].' — tracked as part of customer implementation.',
                        'organizational_unit_id' => $spec['unit']->id,
                        'owner_user_id' => $spec['owner']->id,
                        'assignee_user_id' => $spec['assignee']->id,
                        'reviewer_user_id' => $users['director']->id,
                        'priority' => $spec['priority'],
                        'status' => $spec['status'],
                        'start_date' => $spec['start']->toDateString(),
                        'due_date' => $spec['due']->toDateString(),
                        'original_due_date' => $spec['due']->toDateString(),
                        'completed_at' => $spec['completed'],
                        'estimated_hours' => $spec['hours'],
                        'expected_output' => 'Verified configuration and sign-off documentation.',
                        'progress_weight' => 20,
                        'created_by' => $users['admin']->id,
                    ]
                );
            }

            // -----------------------------------------------------------------
            // 11. Customer Support Tickets (5 Tickets linked to Customers & Projects)
            // -----------------------------------------------------------------
            $ticketTypes = [
                'incident' => TicketType::query()->updateOrCreate(['code' => 'INC'], ['name' => 'Production Incident', 'kind' => 'incident', 'description' => 'Service disruption or SLA-impacting defect.', 'is_active' => true]),
                'request' => TicketType::query()->updateOrCreate(['code' => 'SRQ'], ['name' => 'Service & Configuration Request', 'kind' => 'service_request', 'description' => 'Customer configuration, onboarding, or feature request.', 'is_active' => true]),
                'problem' => TicketType::query()->updateOrCreate(['code' => 'PRB'], ['name' => 'Root Cause Problem', 'kind' => 'problem', 'description' => 'Underlying technical investigation.', 'is_active' => true]),
            ];

            $ticketSpecs = [
                [
                    'title' => 'Apex Cloud — EMEA SSO Group Claim Mapping Delay',
                    'type' => $ticketTypes['incident'], 'status' => 'in_progress', 'severity' => 'high', 'priority' => 'high',
                    'unit' => $supportUnit, 'proj' => $projects['proj1'], 'task' => $tasks['t2'],
                    'reporter' => $users['ae1'], 'owner' => $users['support'], 'customer' => $customers['cust_org1'],
                    'reported_on' => $now->copy()->subDays(2)->toDateString(), 'target_on' => $now->copy()->addDays(1)->toDateString(),
                    'desc' => 'EMEA sales users logging in via Okta receive default viewer scope until group claims refresh.',
                    'resolved_at' => null, 'closed_at' => null, 'resolution' => null,
                ],
                [
                    'title' => 'Meridian Health — Custom Clinical Leave Accrual Rule Request',
                    'type' => $ticketTypes['request'], 'status' => 'triaged', 'severity' => 'medium', 'priority' => 'medium',
                    'unit' => $supportUnit, 'proj' => $projects['proj2'], 'task' => $tasks['t4'],
                    'reporter' => $users['ae2'], 'owner' => $users['support'], 'customer' => $customers['cust_org2'],
                    'reported_on' => $now->copy()->subDays(3)->toDateString(), 'target_on' => $now->copy()->addDays(4)->toDateString(),
                    'desc' => 'Request to configure 12-hour nursing shift leave pro-rating for Boston General campus.',
                    'resolved_at' => null, 'closed_at' => null, 'resolution' => null,
                ],
                [
                    'title' => 'Vanguard Logistics — Sandbox Webhook Rate-Limit Threshold Increase',
                    'type' => $ticketTypes['request'], 'status' => 'resolved', 'severity' => 'low', 'priority' => 'medium',
                    'unit' => $supportUnit, 'proj' => $projects['proj3'], 'task' => $tasks['t6'],
                    'reporter' => $users['ae1'], 'owner' => $users['support'], 'customer' => $customers['cust_org3'],
                    'reported_on' => $now->copy()->subDays(9)->toDateString(), 'target_on' => $now->copy()->subDays(5)->toDateString(),
                    'desc' => 'Increase sandbox API burst rate limit to 500 req/min for Vanguard load testing.',
                    'resolved_at' => $now->copy()->subDays(6), 'closed_at' => null,
                    'resolution' => 'Updated tenant API rate limiter profile to Enterprise Burst (600 req/min).',
                ],
                [
                    'title' => 'Ironforge Mfg — Custom PDF Invoice Header Logo Alignment',
                    'type' => $ticketTypes['request'], 'status' => 'closed', 'severity' => 'low', 'priority' => 'low',
                    'unit' => $supportUnit, 'proj' => null, 'task' => null,
                    'reporter' => $users['ae2'], 'owner' => $users['support'], 'customer' => $customers['cust_org4'],
                    'reported_on' => $now->copy()->subDays(18)->toDateString(), 'target_on' => $now->copy()->subDays(14)->toDateString(),
                    'desc' => 'Adjust vector logo padding on exported commercial quote PDFs.',
                    'resolved_at' => $now->copy()->subDays(15), 'closed_at' => $now->copy()->subDays(14),
                    'resolution' => 'Applied updated print stylesheet margin and verified with Ironforge Controller.',
                ],
                [
                    'title' => 'Liam O\'Connor Architecture — Deliverable Sign-off Notification Email',
                    'type' => $ticketTypes['incident'], 'status' => 'new', 'severity' => 'medium', 'priority' => 'medium',
                    'unit' => $supportUnit, 'proj' => null, 'task' => null,
                    'reporter' => $users['ae2'], 'owner' => $users['support'], 'customer' => $customers['cust_ind2'],
                    'reported_on' => $now->toDateString(), 'target_on' => $now->copy()->addDays(2)->toDateString(),
                    'desc' => 'Individual customer reported external client milestone notification landed in spam filter; needs DKIM verification check.',
                    'resolved_at' => null, 'closed_at' => null, 'resolution' => null,
                ],
            ];

            foreach ($ticketSpecs as $tSpec) {
                $existingNumber = Ticket::query()->where('title', $tSpec['title'])->value('ticket_number');
                Ticket::query()->updateOrCreate(
                    ['title' => $tSpec['title']],
                    [
                        'ticket_number' => $existingNumber ?? $ids->next('ticket'),
                        'ticket_type_id' => $tSpec['type']->id,
                        'description' => $tSpec['desc'],
                        'status' => $tSpec['status'],
                        'severity' => $tSpec['severity'],
                        'priority' => $tSpec['priority'],
                        'organizational_unit_id' => $tSpec['unit']->id,
                        'project_id' => $tSpec['proj']?->id,
                        'task_id' => $tSpec['task']?->id,
                        'customer_id' => $tSpec['customer']->id,
                        'reporter_user_id' => $tSpec['reporter']->id,
                        'owner_user_id' => $tSpec['owner']->id,
                        'reviewer_user_id' => $users['director']->id,
                        'reported_on' => $tSpec['reported_on'],
                        'target_resolution_on' => $tSpec['target_on'],
                        'resolution' => $tSpec['resolution'],
                        'resolved_at' => $tSpec['resolved_at'],
                        'closed_at' => $tSpec['closed_at'],
                        'created_by' => $tSpec['reporter']->id,
                    ]
                );
            }

            // -----------------------------------------------------------------
            // 12. ERP Meetings, Weekly Plans, HR Leave, Attendance, Docs & Performance
            // -----------------------------------------------------------------
            $existingMtgNum = Meeting::query()->where('title', 'Weekly Revenue & Customer Delivery Alignment')->value('meeting_number');
            $meeting = Meeting::query()->updateOrCreate(
                ['title' => 'Weekly Revenue & Customer Delivery Alignment'],
                [
                    'meeting_number' => $existingMtgNum ?? $ids->next('meeting'),
                    'description' => 'Cross-functional sync between Sales, Customer Success, and Delivery Engineering.',
                    'starts_at' => $now->copy()->subDays(2)->setTime(10, 0),
                    'ends_at' => $now->copy()->subDays(2)->setTime(11, 0),
                    'location' => 'Executive Conference Room A / Google Meet',
                    'organizational_unit_id' => $salesUnit->id,
                    'project_id' => $projects['proj1']->id,
                    'organizer_user_id' => $users['director']->id,
                    'agenda' => "1. Q4 Pipeline Forecast & Luminary Retail Closing\n2. Apex Cloud Migration Dry-Run #2\n3. Meridian Health Shift Schedule Rules",
                    'notes' => 'Team aligned on closing Luminary Retail ($54k) and Vanguard Logistics ($32.5k) within 21 days.',
                    'decisions' => 'Prioritize Apex Cloud UTF-8 migration sanitizer before Friday UAT cutover.',
                    'status' => 'completed',
                    'created_by' => $users['director']->id,
                ]
            );

            MeetingAgendaItem::query()->updateOrCreate(
                ['meeting_id' => $meeting->id, 'topic' => 'Q4 Enterprise Pipeline Closing Strategy'],
                ['decision' => 'Elena and Marcus to co-host final legal review with Luminary Retail SVP.', 'sort_order' => 1]
            );
            MeetingActionItem::query()->updateOrCreate(
                ['meeting_id' => $meeting->id, 'title' => 'Complete Apex Cloud EMEA UTF-8 Dry-Run Validation'],
                ['notes' => 'Verify all 14,000 EMEA contact records import cleanly.', 'owner_user_id' => $users['support']->id, 'due_date' => $now->copy()->addDays(4)->toDateString(), 'status' => 'in_progress', 'task_id' => $tasks['t2']->id, 'sort_order' => 1]
            );

            // Weekly Plan & Commitments
            $weekStart = $now->copy()->startOfWeek()->toDateString();
            $weekEnd = $now->copy()->endOfWeek()->toDateString();
            $existingPlanNum = WeeklyPlan::query()->where('title', 'Commercial & Customer Delivery Sprint — Current Week')->value('plan_number');
            $weeklyPlan = WeeklyPlan::query()->updateOrCreate(
                ['title' => 'Commercial & Customer Delivery Sprint — Current Week'],
                [
                    'plan_number' => $existingPlanNum ?? $ids->next('weekly_plan'),
                    'notes' => 'Weekly execution commitments across Sales and Customer Delivery teams.',
                    'period_start' => $weekStart,
                    'period_end' => $weekEnd,
                    'organizational_unit_id' => $salesUnit->id,
                    'project_id' => $projects['proj1']->id,
                    'owner_user_id' => $users['director']->id,
                    'reviewer_user_id' => $users['admin']->id,
                    'capacity_hours_per_assignee' => 40,
                    'status' => 'active',
                    'created_by' => $users['director']->id,
                ]
            );

            WeeklyCommitment::query()->updateOrCreate(
                ['weekly_plan_id' => $weeklyPlan->id, 'title' => 'Finalize Vanguard Logistics SOW & Order Form'],
                [
                    'description' => 'Deliver final redlined SOW for $32,500 EDI integration opportunity.',
                    'expected_output' => 'Counter-signed SOW PDF uploaded to Customer Documents.',
                    'assignee_user_id' => $users['ae1']->id,
                    'priority' => 'high',
                    'due_date' => $now->copy()->addDays(3)->toDateString(),
                    'task_id' => $tasks['t6']->id,
                    'status' => 'in_progress',
                    'estimated_hours' => 14,
                    'progress_percent' => 65,
                    'sort_order' => 1,
                ]
            );

            WeeklyCommitment::query()->updateOrCreate(
                ['weekly_plan_id' => $weeklyPlan->id, 'title' => 'Complete Apex Cloud CRM Migration Dry-Run #2'],
                [
                    'description' => 'Run staging ETL and resolve EMEA encoding ticket.',
                    'expected_output' => 'Zero-error migration verification log.',
                    'assignee_user_id' => $users['support']->id,
                    'priority' => 'high',
                    'due_date' => $now->copy()->addDays(4)->toDateString(),
                    'task_id' => $tasks['t2']->id,
                    'project_deliverable_id' => $d2->id,
                    'status' => 'in_progress',
                    'estimated_hours' => 20,
                    'progress_percent' => 50,
                    'sort_order' => 2,
                ]
            );

            // Leave Types, Leave Requests & Attendance Records
            $annualLeave = LeaveType::query()->updateOrCreate(
                ['code' => 'AL'],
                ['name' => 'Annual Paid Leave', 'description' => 'Standard annual vacation entitlement.', 'annual_days' => 22, 'requires_approval' => true, 'allows_half_day' => true, 'is_active' => true, 'day_counting' => 'working_days', 'requires_document' => false]
            );

            LeaveRequest::query()->updateOrCreate(
                ['employee_profile_id' => $profiles['ae2']->id, 'start_date' => $now->copy()->addDays(18)->toDateString()],
                [
                    'leave_type_id' => $annualLeave->id,
                    'end_date' => $now->copy()->addDays(20)->toDateString(),
                    'is_half_day' => false,
                    'days' => 3,
                    'reason' => 'Family autumn getaway (accounts covered by Marcus Vance).',
                    'status' => 'approved',
                    'requested_by' => $users['ae2']->id,
                    'reviewed_by' => $users['director']->id,
                    'reviewed_at' => $now->copy()->subDays(1),
                    'review_comment' => 'Approved — Meridian Health handoff notes confirmed.',
                ]
            );

            $schedule = WorkSchedule::query()->first();
            foreach ([$profiles['director'], $profiles['ae1'], $profiles['ae2'], $profiles['sdr'], $profiles['support']] as $emp) {
                for ($d = 1; $d <= 3; $d++) {
                    $workDate = $now->copy()->subDays($d);
                    if ($workDate->isWeekend()) {
                        continue;
                    }
                    AttendanceRecord::query()->updateOrCreate(
                        ['employee_profile_id' => $emp->id, 'work_date' => $workDate->toDateString()],
                        [
                            'check_in_at' => $workDate->copy()->setTime(8, 55),
                            'check_out_at' => $workDate->copy()->setTime(17, 35),
                            'status' => 'present',
                            'source' => 'web',
                            'note' => 'Regular office shift',
                            'recorded_by' => $emp->user_id,
                            'work_schedule_id' => $schedule?->id,
                            'late_minutes' => 0,
                            'early_departure_minutes' => 0,
                        ]
                    );
                }
            }

            // Business Documents & Performance Cycle
            BusinessDocument::withTrashed()->updateOrCreate(
                ['document_number' => 'DOC-2026-0001'],
                [
                    'title' => 'Enterprise Commercial Playbook & SLA Governance Standard v3.2',
                    'description' => 'Standard operating procedures for lead response SLAs, pipeline stage gates, and enterprise customer onboarding.',
                    'document_type' => 'policy',
                    'category' => 'operations',
                    'tags' => ['crm', 'sla', 'governance', 'onboarding'],
                    'path' => 'documents/DOC-2026-0001-Enterprise-Playbook.pdf',
                    'original_name' => 'Enterprise_Commercial_Playbook_v3.2.pdf',
                    'mime_type' => 'application/pdf',
                    'size' => 845120,
                    'owner_id' => $users['director']->id,
                    'uploaded_by' => $users['director']->id,
                    'document_date' => $now->copy()->subDays(30)->toDateString(),
                    'organizational_unit_id' => $salesUnit->id,
                    'status' => 'approved',
                    'confidentiality' => 'internal',
                    'reviewer_user_id' => $users['admin']->id,
                    'submitted_at' => $now->copy()->subDays(29),
                    'decided_by' => $users['admin']->id,
                    'decided_at' => $now->copy()->subDays(28),
                    'decision_note' => 'Approved for company-wide commercial and delivery teams.',
                    'current_version' => 1,
                    'deleted_at' => null,
                ]
            );

            $cycle = PerformanceCycle::query()->updateOrCreate(
                ['name' => 'FY2026 H2 Commercial & Operational Excellence Review'],
                [
                    'period_start' => $now->copy()->subMonths(3)->startOfMonth()->toDateString(),
                    'period_end' => $now->copy()->addMonths(3)->endOfMonth()->toDateString(),
                    'self_assessment_due' => $now->copy()->addMonths(2)->toDateString(),
                    'manager_due' => $now->copy()->addMonths(2)->addDays(14)->toDateString(),
                    'approval_due' => $now->copy()->addMonths(3)->toDateString(),
                    'requires_self_assessment' => true,
                    'status' => 'open',
                    'scope_type' => 'company',
                    'opened_at' => $now->copy()->subMonths(2),
                    'created_by' => $users['admin']->id,
                ]
            );

            $review = PerformanceReview::query()->updateOrCreate(
                ['employee_profile_id' => $profiles['ae1']->id, 'performance_cycle_id' => $cycle->id],
                [
                    'reviewer_id' => $profiles['director']->id,
                    'approver_id' => $profiles['admin']->id,
                    'title' => 'H2 Senior Account Executive Performance Review — Marcus Vance',
                    'period_start' => $cycle->period_start,
                    'period_end' => $cycle->period_end,
                    'due_date' => $cycle->manager_due,
                    'self_assessment_due' => $cycle->self_assessment_due,
                    'manager_due' => $cycle->manager_due,
                    'approval_due' => $cycle->approval_due,
                    'status' => 'in_progress',
                    'overall_rating' => 4,
                    'self_summary' => 'Closed Apex Cloud ($60.6k) and advanced Luminary Retail ($54k) and Vanguard Logistics ($32.5k) to final negotiation.',
                ]
            );

            PerformanceGoal::query()->updateOrCreate(
                ['performance_review_id' => $review->id, 'title' => 'Achieve $150,000 Closed-Won Enterprise ARR in H2'],
                [
                    'description' => 'Close flagship B2B enterprise opportunities while maintaining >= 95% CRM pipeline hygiene.',
                    'target' => '$150,000 ARR',
                    'deadline' => $cycle->period_end,
                    'status' => 'in_progress',
                    'goal_type' => 'individual',
                    'employee_profile_id' => $profiles['ae1']->id,
                    'organizational_unit_id' => $salesUnit->id,
                    'performance_cycle_id' => $cycle->id,
                    'measure_type' => 'currency',
                    'unit' => 'USD',
                    'baseline' => 0,
                    'target_value' => 150000,
                    'current_value' => 60600,
                    'weight' => 100,
                    'start_date' => $cycle->period_start,
                    'proposed_by' => $users['director']->id,
                    'agreed_at' => $now->copy()->subMonths(2),
                    'agreed_by' => $users['ae1']->id,
                    'created_by' => $users['director']->id,
                ]
            );
        });
    }
}
