<?php

namespace Database\Seeders;

use App\Models\Lookup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LookupSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            'lead_statuses' => [
                ['code' => 'new', 'name' => 'New', 'color' => 'blue', 'is_terminal' => false, 'is_converted' => false],
                ['code' => 'contacted', 'name' => 'Contacted', 'color' => 'amber', 'is_terminal' => false, 'is_converted' => false],
                ['code' => 'qualified', 'name' => 'Qualified', 'color' => 'emerald', 'is_terminal' => false, 'is_converted' => false],
                ['code' => 'unqualified', 'name' => 'Unqualified', 'color' => 'slate', 'is_terminal' => true, 'is_converted' => false],
                ['code' => 'converted', 'name' => 'Converted', 'color' => 'indigo', 'is_terminal' => true, 'is_converted' => true],
            ],
            'customer_account_statuses' => [
                ['code' => 'active', 'name' => 'Active', 'color' => 'emerald', 'is_terminal' => false],
                ['code' => 'inactive', 'name' => 'Inactive', 'color' => 'slate', 'is_terminal' => true],
            ],
            'organization_types' => [
                ['code' => 'corporation', 'name' => 'Corporation', 'color' => 'blue'],
                ['code' => 'sme', 'name' => 'SME', 'color' => 'emerald'],
                ['code' => 'government', 'name' => 'Government', 'color' => 'indigo'],
                ['code' => 'ngo', 'name' => 'NGO', 'color' => 'teal'],
                ['code' => 'sole_proprietorship', 'name' => 'Sole Proprietorship', 'color' => 'purple'],
                ['code' => 'partner', 'name' => 'Partner', 'color' => 'cyan'],
                ['code' => 'other', 'name' => 'Other', 'color' => 'slate'],
            ],
            'industries' => [
                ['code' => 'technology', 'name' => 'Technology', 'color' => 'blue'],
                ['code' => 'finance', 'name' => 'Finance', 'color' => 'emerald'],
                ['code' => 'healthcare', 'name' => 'Healthcare', 'color' => 'rose'],
                ['code' => 'manufacturing', 'name' => 'Manufacturing', 'color' => 'amber'],
                ['code' => 'retail', 'name' => 'Retail', 'color' => 'purple'],
                ['code' => 'construction', 'name' => 'Construction', 'color' => 'orange'],
                ['code' => 'education', 'name' => 'Education', 'color' => 'indigo'],
                ['code' => 'real_estate', 'name' => 'Real Estate', 'color' => 'teal'],
                ['code' => 'hospitality', 'name' => 'Hospitality', 'color' => 'cyan'],
                ['code' => 'logistics', 'name' => 'Logistics', 'color' => 'blue'],
                ['code' => 'other', 'name' => 'Other', 'color' => 'slate'],
            ],
            'closed_lost_reasons' => [
                ['code' => 'budget_constraints', 'name' => 'Budget constraints', 'color' => 'amber'],
                ['code' => 'chose_competitor', 'name' => 'Chose competitor', 'color' => 'rose'],
                ['code' => 'no_decision_stalled', 'name' => 'No decision / stalled', 'color' => 'slate'],
                ['code' => 'timing_not_right', 'name' => 'Timing not right', 'color' => 'purple'],
                ['code' => 'missing_features', 'name' => 'Missing features', 'color' => 'orange'],
                ['code' => 'unresponsive', 'name' => 'Unresponsive', 'color' => 'slate'],
                ['code' => 'other', 'name' => 'Other', 'color' => 'slate'],
            ],
            'product_types' => [
                ['code' => 'service', 'name' => 'Service', 'color' => 'blue'],
                ['code' => 'subscription', 'name' => 'Subscription', 'color' => 'indigo'],
                ['code' => 'physical', 'name' => 'Physical Product', 'color' => 'emerald'],
                ['code' => 'license', 'name' => 'License', 'color' => 'purple'],
            ],
            'campaign_types' => [
                ['code' => 'email', 'name' => 'Email Marketing', 'color' => 'blue'],
                ['code' => 'paid_search', 'name' => 'Paid Search (SEM)', 'color' => 'amber'],
                ['code' => 'paid_social', 'name' => 'Paid Social', 'color' => 'purple'],
                ['code' => 'event', 'name' => 'In-Person Event', 'color' => 'emerald'],
                ['code' => 'webinar', 'name' => 'Webinar', 'color' => 'indigo'],
                ['code' => 'content', 'name' => 'Content Marketing', 'color' => 'teal'],
                ['code' => 'referral', 'name' => 'Referral Program', 'color' => 'cyan'],
                ['code' => 'outbound', 'name' => 'Outbound Prospecting', 'color' => 'orange'],
            ],
            'campaign_statuses' => [
                ['code' => 'draft', 'name' => 'Draft', 'color' => 'slate', 'is_terminal' => false],
                ['code' => 'planned', 'name' => 'Planned', 'color' => 'blue', 'is_terminal' => false],
                ['code' => 'active', 'name' => 'Active', 'color' => 'emerald', 'is_terminal' => false],
                ['code' => 'paused', 'name' => 'Paused', 'color' => 'amber', 'is_terminal' => false],
                ['code' => 'completed', 'name' => 'Completed', 'color' => 'indigo', 'is_terminal' => true],
                ['code' => 'cancelled', 'name' => 'Cancelled', 'color' => 'rose', 'is_terminal' => true],
            ],
            'activity_types' => [
                [
                    'code' => 'task',
                    'name' => 'Task',
                    'color' => 'blue',
                    'requires_due_date' => true,
                    'requires_start_end' => false,
                    'counts_as_lead_response' => false,
                ],
                [
                    'code' => 'call',
                    'name' => 'Call',
                    'color' => 'emerald',
                    'requires_due_date' => false,
                    'requires_start_end' => false,
                    'counts_as_lead_response' => true,
                ],
                [
                    'code' => 'meeting',
                    'name' => 'Meeting',
                    'color' => 'purple',
                    'requires_due_date' => false,
                    'requires_start_end' => true,
                    'counts_as_lead_response' => true,
                ],
                [
                    'code' => 'follow_up',
                    'name' => 'Follow up',
                    'color' => 'amber',
                    'requires_due_date' => true,
                    'requires_start_end' => false,
                    'counts_as_lead_response' => false,
                ],
            ],
            'activity_statuses' => [
                ['code' => 'open', 'name' => 'Open', 'color' => 'blue', 'is_terminal' => false],
                ['code' => 'completed', 'name' => 'Completed', 'color' => 'emerald', 'is_terminal' => true],
                ['code' => 'cancelled', 'name' => 'Cancelled', 'color' => 'slate', 'is_terminal' => true],
            ],
            'document_categories' => [
                ['code' => 'contract', 'name' => 'Contract', 'color' => 'emerald'],
                ['code' => 'proposal', 'name' => 'Proposal', 'color' => 'blue'],
                ['code' => 'nda', 'name' => 'NDA', 'color' => 'purple'],
                ['code' => 'invoice', 'name' => 'Invoice', 'color' => 'amber'],
                ['code' => 'specification', 'name' => 'Specification', 'color' => 'indigo'],
                ['code' => 'correspondence', 'name' => 'Correspondence', 'color' => 'teal'],
                ['code' => 'other', 'name' => 'Other', 'color' => 'slate'],
            ],
            'priorities' => [
                ['code' => 'low', 'name' => 'Low', 'color' => 'slate'],
                ['code' => 'medium', 'name' => 'Medium', 'color' => 'blue'],
                ['code' => 'high', 'name' => 'High', 'color' => 'amber'],
                ['code' => 'critical', 'name' => 'Critical', 'color' => 'rose'],
            ],
            'risk_categories' => [
                ['code' => 'schedule', 'name' => 'Schedule', 'color' => 'amber'],
                ['code' => 'budget', 'name' => 'Budget', 'color' => 'rose'],
                ['code' => 'scope', 'name' => 'Scope', 'color' => 'blue'],
                ['code' => 'resources', 'name' => 'Resources', 'color' => 'purple'],
                ['code' => 'technical', 'name' => 'Technical', 'color' => 'indigo'],
                ['code' => 'compliance', 'name' => 'Compliance', 'color' => 'teal'],
                ['code' => 'external', 'name' => 'External', 'color' => 'orange'],
                ['code' => 'other', 'name' => 'Other', 'color' => 'slate'],
            ],
            'ticket_kinds' => [
                ['code' => 'issue', 'name' => 'Issue', 'color' => 'amber'],
                ['code' => 'risk', 'name' => 'Risk', 'color' => 'rose'],
                ['code' => 'blocker', 'name' => 'Blocker', 'color' => 'rose'],
                ['code' => 'request', 'name' => 'Request', 'color' => 'blue'],
                ['code' => 'other', 'name' => 'Other', 'color' => 'slate'],
            ],
            'attendance_statuses' => [
                ['code' => 'present', 'name' => 'Present', 'color' => 'emerald'],
                ['code' => 'late', 'name' => 'Late', 'color' => 'amber'],
                ['code' => 'half_day', 'name' => 'Half day', 'color' => 'blue'],
                ['code' => 'remote', 'name' => 'Remote', 'color' => 'indigo'],
                ['code' => 'absent', 'name' => 'Absent', 'color' => 'rose'],
            ],
            'commitment_statuses' => [
                ['code' => 'planned', 'name' => 'Planned', 'color' => 'slate', 'is_terminal' => false],
                ['code' => 'in_progress', 'name' => 'In progress', 'color' => 'blue', 'is_terminal' => false],
                ['code' => 'done', 'name' => 'Done', 'color' => 'emerald', 'is_terminal' => false],
                ['code' => 'Validation', 'name' => 'Validation', 'color' => 'amber', 'is_terminal' => false],
                ['code' => 'Completed', 'name' => 'Completed', 'color' => 'emerald', 'is_terminal' => true],
                ['code' => 'carried_over', 'name' => 'Carried over', 'color' => 'amber', 'is_terminal' => true],
                ['code' => 'dropped', 'name' => 'Dropped', 'color' => 'rose', 'is_terminal' => true],
            ],
        ];

        foreach ($data as $type => $items) {
            foreach ($items as $position => $item) {
                Lookup::query()->updateOrInsert(
                    [
                        'type' => $type,
                        'code' => $item['code'],
                    ],
                    [
                        'name' => $item['name'],
                        'description' => $item['description'] ?? null,
                        'color' => $item['color'] ?? 'slate',
                        'position' => $position,
                        'is_active' => true,
                        'is_terminal' => $item['is_terminal'] ?? false,
                        'is_converted' => $item['is_converted'] ?? false,
                        'requires_due_date' => $item['requires_due_date'] ?? false,
                        'requires_start_end' => $item['requires_start_end'] ?? false,
                        'counts_as_lead_response' => $item['counts_as_lead_response'] ?? false,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }
        }

        // Also backfill distinct industries from organizations if not already present
        if (DB::getSchemaBuilder()->hasTable('organizations')) {
            $industries = DB::table('organizations')
                ->whereNotNull('industry')
                ->where('industry', '!=', '')
                ->distinct()
                ->pluck('industry');

            foreach ($industries as $industry) {
                $code = Str::slug($industry, '_');
                if (! Lookup::query()->where('type', 'industries')->where('code', $code)->exists()) {
                    Lookup::query()->create([
                        'type' => 'industries',
                        'code' => $code,
                        'name' => ucfirst($industry),
                        'color' => 'slate',
                        'position' => 99,
                        'is_active' => true,
                    ]);
                }
            }
        }

        Lookup::flushCache();
    }
}
