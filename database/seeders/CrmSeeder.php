<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Statuses, allowed transitions and lead sources for CRM.
 * Safe to run more than once: rows are upserted, never duplicated.
 */
class CrmSeeder extends Seeder
{
    public function run(): void
    {
        $statuses = [
            'lead' => [
                'new' => 'New',
                'contacted' => 'Contacted',
                'qualified' => 'Qualified',
                'unqualified' => 'Unqualified',
                'converted' => 'Converted',
            ],
            'customer' => [
                'active' => 'Active',
                'inactive' => 'Inactive',
            ],
            'opportunity' => [
                'prospecting' => 'Prospecting',
                'proposal' => 'Proposal',
                'negotiation' => 'Negotiation',
                'won' => 'Won',
                'lost' => 'Lost',
            ],
        ];

        $transitions = [
            'lead' => [
                ['new', 'contacted'],
                ['new', 'unqualified'],
                ['contacted', 'qualified'],
                ['contacted', 'unqualified'],
                ['qualified', 'converted'],
                ['qualified', 'unqualified'],
                ['unqualified', 'new'],
            ],
            'customer' => [
                ['active', 'inactive'],
                ['inactive', 'active'],
            ],
            'opportunity' => [
                ['prospecting', 'proposal'],
                ['prospecting', 'lost'],
                ['proposal', 'negotiation'],
                ['proposal', 'lost'],
                ['negotiation', 'won'],
                ['negotiation', 'lost'],
                ['lost', 'prospecting'],
            ],
        ];

        $now = now();

        $leadMeta = [
            'new' => ['color' => 'blue', 'is_terminal' => false, 'is_closed' => false, 'requires_reason' => false],
            'contacted' => ['color' => 'amber', 'is_terminal' => false, 'is_closed' => false, 'requires_reason' => false],
            'qualified' => ['color' => 'emerald', 'is_terminal' => false, 'is_closed' => false, 'requires_reason' => false],
            'unqualified' => ['color' => 'rose', 'is_terminal' => true, 'is_closed' => false, 'requires_reason' => true],
            'converted' => ['color' => 'purple', 'is_terminal' => true, 'is_closed' => true, 'requires_reason' => false],
        ];

        $statusRows = [];
        foreach ($statuses as $type => $items) {
            $order = 0;
            foreach ($items as $key => $label) {
                $meta = ($type === 'lead' && isset($leadMeta[$key])) ? $leadMeta[$key] : [];
                $statusRows[] = [
                    'type' => $type,
                    'key' => $key,
                    'label' => $label,
                    'color' => $meta['color'] ?? 'slate',
                    'is_active' => true,
                    'is_terminal' => $meta['is_terminal'] ?? false,
                    'is_closed' => $meta['is_closed'] ?? false,
                    'requires_reason' => $meta['requires_reason'] ?? false,
                    'gates_dependencies' => false,
                    'sort_order' => $order++,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        DB::table('statuses')->upsert($statusRows, ['type', 'key'], ['label', 'color', 'is_active', 'is_terminal', 'is_closed', 'requires_reason', 'sort_order', 'updated_at']);

        DB::table('workflows')->updateOrInsert(
            ['entity_type' => 'lead'],
            [
                'name' => 'Lead qualification workflow',
                'description' => 'Configurable statuses and transition rules for qualifying and nurturing CRM leads.',
                'version' => 1,
                'trigger' => 'status_change',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $transitionRows = [];
        foreach ($transitions as $type => $pairs) {
            foreach ($pairs as [$from, $to]) {
                $transitionRows[] = [
                    'type' => $type,
                    'from_key' => $from,
                    'to_key' => $to,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        DB::table('status_transitions')->upsert($transitionRows, ['type', 'from_key', 'to_key'], ['updated_at']);

        $sources = ['Website', 'Referral', 'Social media', 'Email campaign', 'Trade show', 'Cold call', 'Other'];
        $sourceRows = array_map(fn (string $name) => [
            'name' => $name,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sources);
        DB::table('lead_sources')->upsert($sourceRows, ['name'], ['is_active', 'updated_at']);
    }
}
